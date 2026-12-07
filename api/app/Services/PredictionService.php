<?php

namespace App\Services;

use App\Engine\BetGenuinePpgModel;
use App\Models\Fixture;
use App\Models\Odd;
use App\Models\Prediction;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * Runs the BetGenuine engine for fixtures that haven't started and aren't
 * locked, and stores one prediction row per market (build spec, "The engine").
 */
class PredictionService
{
    public function __construct(private BetGenuinePpgModel $model) {}

    /** @return array{predicted:int, skipped:int} */
    public function run(?int $days = null): array
    {
        $days ??= (int) config('footballpredict.footystats.days_ahead', 3);
        $lockAt = now()->addMinutes((int) Setting::get('lock_minutes', 60));
        $fixtures = Fixture::with(['league', 'odds'])
            ->where('status', 'scheduled')
            ->where('kickoff_at', '>', $lockAt)
            ->where('kickoff_at', '<', now()->addDays($days + 1))
            ->whereHas('league', fn ($q) => $q->where('is_active', true))
            ->get();

        $predicted = 0;
        $skipped = 0;
        foreach ($fixtures as $fixture) {
            $this->predictFixture($fixture) ? $predicted++ : $skipped++;
        }

        return ['predicted' => $predicted, 'skipped' => $skipped];
    }

    /** True when the engine produced a tip; FAV (bookmaker favourite) is written whenever odds exist. */
    public function predictFixture(Fixture $fixture): bool
    {
        $odds = $fixture->odds->groupBy('market')->map(fn (Collection $c) => $c->pluck('odds', 'selection')->all())->all();
        $this->writeFavourite($fixture, $odds);

        // Game weeks 1–2 are predicted by hand in the admin panel.
        if ($fixture->matchday !== null && $fixture->matchday <= 2) {
            return false;
        }

        $out = $this->model->predict(
            $this->lastResults($fixture, $fixture->home_team_id),
            $this->lastResults($fixture, $fixture->away_team_id),
        );
        if (! $out) {
            return false;
        }

        $common = [
            'gap' => $out['gap'],
            'home_ppg' => $out['home_ppg'],
            'away_ppg' => $out['away_ppg'],
            'predicted_score' => $out['score'],
            'model_version' => BetGenuinePpgModel::VERSION,
            'generated_at' => now(),
        ];

        $rows = [
            'MAIN' => [$out['main']['selection'], $out['main']['rating']],
            'DC' => [$out['dc']['selection'], $out['dc']['rating']],
            'OU25' => [$out['ou25']['selection'], $out['ou25']['rating']],
            'BTTS' => [$out['btts']['selection'], $out['btts']['rating']],
            'CS' => [$out['score'], $out['main']['rating']],
        ];

        foreach ($rows as $market => [$selection, $rating]) {
            $price = self::priceFor($market, $selection, $odds);
            $this->upsert($fixture, $market, $common + [
                'selection' => $selection,
                'rating' => $rating,
                'odds' => $price,
                'implied_prob' => $price ? round(100 / $price, 2) : null,
            ]);
        }

        return true;
    }

    /**
     * Each team's last six completed matches in this competition and season,
     * newest first, as W/D/L. A team with none there uses the competition and
     * season of its latest completed match in the previous 60 days.
     */
    public function lastResults(Fixture $fixture, int $teamId): array
    {
        $base = Fixture::query()
            ->where('status', 'finished')
            ->whereNotNull('ft_home')
            ->where('kickoff_at', '<', $fixture->kickoff_at)
            ->where(fn ($q) => $q->where('home_team_id', $teamId)->orWhere('away_team_id', $teamId));

        $seasonId = $fixture->season_id;
        if (! (clone $base)->where('season_id', $seasonId)->exists()) {
            $recent = (clone $base)->where('kickoff_at', '>=', $fixture->kickoff_at->copy()->subDays(60))->latest('kickoff_at')->first();
            if (! $recent) {
                return [];
            }
            $seasonId = $recent->season_id;
        }

        return (clone $base)->where('season_id', $seasonId)
            ->latest('kickoff_at')->limit(BetGenuinePpgModel::MAX_MATCHES)->get()
            ->map(fn (Fixture $f) => self::resultFor($f, $teamId))->all();
    }

    public static function resultFor(Fixture $f, int $teamId): string
    {
        $for = $f->home_team_id === $teamId ? $f->ft_home : $f->ft_away;
        $against = $f->home_team_id === $teamId ? $f->ft_away : $f->ft_home;

        return $for > $against ? 'W' : ($for === $against ? 'D' : 'L');
    }

    /** Price of a selection. Double chance falls back to a price worked out from the 1X2 odds. */
    public static function priceFor(string $market, string $selection, array $odds): ?float
    {
        $m = match ($market) {
            'MAIN' => strlen($selection) === 2 ? 'DC' : '1X2',
            default => $market,
        };
        $price = $odds[$m][$selection] ?? null;
        if ($price) {
            return (float) $price;
        }
        if ($m === 'DC' && isset($odds['1X2']['1'], $odds['1X2']['X'], $odds['1X2']['2'])) {
            $p = ['1' => 1 / $odds['1X2']['1'], 'X' => 1 / $odds['1X2']['X'], '2' => 1 / $odds['1X2']['2']];
            $book = array_sum($p);
            $chance = 0;
            foreach (str_split($selection) as $s) {
                $chance += $p[$s] / $book;
            }
            // same margin as the 1X2 book
            return $chance > 0 ? round(1 / ($chance * $book), 2) : null;
        }

        return null;
    }

    /** FAV: the highest-chance 1, X or 2 by the odds, for the homepage top picks. */
    private function writeFavourite(Fixture $fixture, array $odds): void
    {
        $x = $odds['1X2'] ?? [];
        if (count($x) < 3) {
            return;
        }
        asort($x);
        $sel = (string) array_key_first($x);
        $price = (float) $x[$sel];
        $this->upsert($fixture, 'FAV', [
            'selection' => $sel,
            'rating' => null,
            'odds' => $price,
            'implied_prob' => round(100 / $price, 2),
            'model_version' => 'ODDS',
            'generated_at' => now(),
        ]);
    }

    private function upsert(Fixture $fixture, string $market, array $data): void
    {
        $p = Prediction::firstOrNew(['fixture_id' => $fixture->id, 'market' => $market]);
        if ($p->exists && $p->is_locked) {
            return; // locked by hand or frozen before kick-off: never overwritten
        }
        $p->fill($data)->save();
    }
}
