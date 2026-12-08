<?php

namespace App\Services;

use App\Engine\BetGenuinePpgModel;
use App\Engine\BetGenuineSiteModel;
use App\Models\Fixture;
use App\Models\Odd;
use App\Models\Prediction;
use App\Models\Setting;
use Illuminate\Support\Collection;

/**
 * Runs the BetGenuine engine for fixtures that haven't started and aren't
 * locked, and stores one prediction row per market (build spec, "The engine").
 *
 * As on betgenuine.com: a match gets tips when BetGenuine's server engine
 * (BG-PPG-SCIENTIFIC-V1: 2+ of each team's last 6 games, not game week 1–2)
 * publishes it; the tips shown are then BetGenuine's site model
 * (BetGenuineSiteModel: goal averages, the bookmaker's prices, its draw rule),
 * worked out from the prices of that first prediction, kept as BetGenuine keeps
 * them. Matches without 1X2 prices keep the server engine's own tips.
 */
class PredictionService
{
    /** BetGenuine keeps the prices of a match's first prediction once it is this many days from today (Lagos) or nearer. */
    public const HORIZON_DAYS = 3;

    private BetGenuineSiteModel $site;

    public function __construct(private BetGenuinePpgModel $model, private FormTables $forms)
    {
        $this->site = new BetGenuineSiteModel;
    }

    /** @return array{predicted:int, skipped:int} */
    public function run(?int $days = null): array
    {
        $days ??= (int) config('footballpredict.footystats.days_ahead', 3);
        $lockAt = now()->addMinutes((int) Setting::get('lock_minutes', 60));
        $ids = Fixture::query()
            ->where('status', 'scheduled')
            ->where('kickoff_at', '>', $lockAt)
            ->where('kickoff_at', '<', now()->addDays($days + 1))
            ->whereHas('league', fn ($q) => $q->where('is_active', true))
            ->orderBy('kickoff_at')
            ->pluck('id');

        $predicted = 0;
        $skipped = 0;
        // in batches: the form tables read each batch's teams' past games at once
        foreach ($ids->chunk(150) as $chunk) {
            $fixtures = Fixture::with(['league', 'odds', 'predictions'])->whereIn('id', $chunk)->get();
            $forms = $this->forms->forFixtures($fixtures);
            foreach ($fixtures as $fixture) {
                $this->predictFixture($fixture, $forms[$fixture->id] ?? null) ? $predicted++ : $skipped++;
            }
        }

        return ['predicted' => $predicted, 'skipped' => $skipped];
    }

    /** True when the engine produced a tip; FAV (bookmaker favourite) is written whenever odds exist. */
    public function predictFixture(Fixture $fixture, ?array $form = null): bool
    {
        $odds = $fixture->odds->groupBy('market')->map(fn (Collection $c) => $c->pluck('odds', 'selection')->map(fn ($v) => (float) $v)->all())->all();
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

        $site = $this->sitePrediction($fixture, $odds, $form);
        if ($site) {
            $mainPrice = self::priceFor('MAIN', $site['main'][0], $odds);
            // ratings as betgenuine.com: each tip by its own price (the correct score by the main tip's)
            $rate = fn (string $m, string $sel) => BetGenuineSiteModel::rating(self::priceFor($m, $sel, $odds));
            $rows = [
                'MAIN' => [$site['main'][0], BetGenuineSiteModel::rating($mainPrice), $site['main'][1]],
                'DC' => [$site['dc'][0], $rate('DC', $site['dc'][0]), $site['dc'][1]],
                'OU25' => [$site['ou25'][0], $rate('OU25', $site['ou25'][0]), $site['ou25'][1]],
                'BTTS' => [$site['btts'][0], $rate('BTTS', $site['btts'][0]), $site['btts'][1]],
                'CS' => [$site['cs'][0], BetGenuineSiteModel::rating($mainPrice), $site['cs'][1]],
            ];
            $common = ['predicted_score' => $site['cs'][0], 'model_version' => BetGenuineSiteModel::VERSION] + $common;
        } else {
            $rows = [
                'MAIN' => [$out['main']['selection'], $out['main']['rating'], null],
                'DC' => [$out['dc']['selection'], $out['dc']['rating'], null],
                'OU25' => [$out['ou25']['selection'], $out['ou25']['rating'], null],
                'BTTS' => [$out['btts']['selection'], $out['btts']['rating'], null],
                'CS' => [$out['score'], $out['main']['rating'], null],
            ];
        }

        foreach ($rows as $market => [$selection, $rating, $chance]) {
            $price = self::priceFor($market, $selection, $odds);
            $this->upsert($fixture, $market, $common + [
                'selection' => $selection,
                'rating' => $rating,
                'odds' => $price,
                'implied_prob' => $price ? round(100 / $price, 2) : null,
                'probability' => $chance,
            ]);
        }

        return true;
    }

    /**
     * BetGenuine's site model for a match the server engine publishes. Its prices are those of the
     * match's first prediction inside BetGenuine's 3-day horizon (kept on the fixture), as
     * BetGenuine keeps the numbers of its first prediction; until then, today's prices.
     */
    private function sitePrediction(Fixture $fixture, array $odds, ?array $form): ?array
    {
        $current = array_intersect_key($odds, array_flip(['1X2', 'DC', 'OU25', 'BTTS']));
        $kept = $fixture->model_odds;
        $use = is_array($kept) ? $kept : $current;
        if (empty($use['1X2'])) {
            // no 1X2 prices kept: BetGenuine's site falls back to the prices of the day (1X2, and GG/NG and goals it lacks)
            $use = ['1X2' => $current['1X2'] ?? [], 'DC' => $use['DC'] ?? ($current['DC'] ?? [])]
                + array_filter(['OU25' => $use['OU25'] ?? ($current['OU25'] ?? null), 'BTTS' => $use['BTTS'] ?? ($current['BTTS'] ?? null)]);
        }
        $form ??= $this->forms->forFixtures([$fixture])[$fixture->id] ?? null;
        $site = $this->site->predict($use, $form);

        $inHorizon = $fixture->kickoff_at->lt(PageRules::today()->addDays(self::HORIZON_DAYS + 1));
        $updates = [];
        if (! is_array($kept) && $inHorizon && ! empty($current['1X2'])) {
            $updates['model_odds'] = $current;
        }
        $probs = $site['probs'] ?? null;
        if ($probs !== $fixture->probs) {
            $updates['probs'] = $probs;
        }
        if ($updates) {
            $fixture->forceFill($updates)->saveQuietly();
        }

        return $site;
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
        if (! array_key_exists('probability', $data)) {
            $data['probability'] = null;
        }
        $p->fill($data)->save();
    }
}
