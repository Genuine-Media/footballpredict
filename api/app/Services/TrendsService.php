<?php

namespace App\Services;

use App\Http\Presenters\FixturePresenter;
use App\Models\Fixture;
use App\Models\TeamStat;
use Illuminate\Support\Collection;

/**
 * Stand-out runs behind a day's tips: each team's current streaks in its
 * league this season, written as plain sentences and tied to that match's tip.
 */
class TrendsService
{
    private const MIN_RUN = 3;

    public function __construct(private PageRules $rules) {}

    public function forDates(array $dates, int $limit = 60): array
    {
        $fixtures = $this->rules->fixturesOn($dates)->filter(fn ($f) => $f->status !== 'postponed');
        $stats = TeamStat::whereIn('season_id', $fixtures->pluck('season_id')->filter()->unique())
            ->get()->keyBy(fn ($s) => $s->team_id.'-'.$s->season_id);

        $out = collect();
        foreach ($fixtures as $f) {
            foreach (['home' => $f->home, 'away' => $f->away] as $side => $team) {
                $s = $stats->get($team->id.'-'.$f->season_id);
                if (! $s || ! $s->streaks) {
                    continue;
                }
                foreach ($this->sentences($team->name, $s->streaks) as $t) {
                    $out->push($t + ['side' => $side, 'team' => $team->summary(), 'fixture' => FixturePresenter::card($f), 'tip' => $this->tipFor($f, $t['kind'], $side)]);
                }
            }
        }

        return $out->sortByDesc('weight')->take($limit)->values()->all();
    }

    private function sentences(string $team, array $st): array
    {
        $out = [];
        $add = function (string $kind, int $n, int $of, string $text, string $category, float $weight) use (&$out) {
            $out[] = ['kind' => $kind, 'stat' => $n.'/'.$of, 'count' => $n, 'text' => $text, 'category' => $category, 'weight' => $weight];
        };
        $w = fn ($n) => self::words($n);
        if ($st['wins'] >= self::MIN_RUN) {
            $add('wins', $st['wins'], $st['wins'], "{$team} have won their last {$w($st['wins'])} league games.", 'form', $st['wins'] + 1);
        } elseif ($st['unbeaten'] >= 5) {
            $add('unbeaten', $st['unbeaten'], $st['unbeaten'], "{$team} are unbeaten in their last {$w($st['unbeaten'])} league games.", 'form', $st['unbeaten'] * 0.7);
        }
        if ($st['losses'] >= self::MIN_RUN) {
            $add('losses', $st['losses'], $st['losses'], "{$team} have lost their last {$w($st['losses'])} league games.", 'form', $st['losses'] + 0.5);
        } elseif ($st['winless'] >= 5) {
            $add('winless', $st['winless'], $st['winless'], "{$team} have not won in their last {$w($st['winless'])} league games.", 'form', $st['winless'] * 0.7);
        }
        if ($st['over25'] >= self::MIN_RUN) {
            $add('over25', $st['over25'], $st['over25'], "{$team}'s last {$w($st['over25'])} league games all had over 2.5 goals.", 'goals', $st['over25']);
        }
        if ($st['under25'] >= 4) {
            $add('under25', $st['under25'], $st['under25'], "{$team}'s last {$w($st['under25'])} league games all had under 2.5 goals.", 'goals', $st['under25'] * 0.8);
        }
        if ($st['btts'] >= self::MIN_RUN) {
            $add('btts', $st['btts'], $st['btts'], "Both teams scored in {$team}'s last {$w($st['btts'])} league games.", 'goals', $st['btts']);
        }
        if ($st['clean_sheets'] >= self::MIN_RUN) {
            $add('clean_sheets', $st['clean_sheets'], $st['clean_sheets'], "{$team} have kept a clean sheet in their last {$w($st['clean_sheets'])} league games.", 'defence', $st['clean_sheets']);
        }
        if ($st['no_goals'] >= self::MIN_RUN) {
            $add('no_goals', $st['no_goals'], $st['no_goals'], "{$team} have failed to score in their last {$w($st['no_goals'])} league games.", 'goals', $st['no_goals']);
        }
        if ($st['played'] >= 8 && $st['scored_in'] >= $st['played'] - 1 && $st['scored'] < $st['played']) {
            $add('scored_in', $st['scored_in'], $st['played'], "{$team} have scored in {$w($st['scored_in'])} of their {$st['played']} league games.", 'goals', $st['scored_in'] * 0.5);
        }

        return $out;
    }

    /** The tip that goes with a trend: goals trends → that goals pick, form trends → the main tip. */
    private function tipFor(Fixture $f, string $kind, string $side): ?array
    {
        $market = match ($kind) {
            'over25', 'under25' => 'OU25',
            'btts', 'no_goals', 'clean_sheets', 'scored_in' => 'BTTS',
            default => 'MAIN',
        };
        $p = $f->predictions->firstWhere('market', $market) ?? $f->predictions->firstWhere('market', 'MAIN');

        return $p ? FixturePresenter::tip($p) : null;
    }

    public static function words(int $n): string
    {
        $w = [1 => 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten'];

        return $w[$n] ?? (string) $n;
    }

    /** Longest current runs across every covered league (homepage lists, statistics page). */
    public function leaders(string $streak, int $limit = 5): array
    {
        return TeamStat::with(['team', 'season.league'])
            ->whereHas('season', fn ($q) => $q->where('is_current', true))
            ->get()
            ->filter(fn ($s) => ($s->streaks[$streak] ?? 0) > 0)
            ->sortByDesc(fn ($s) => $s->streaks[$streak])
            ->take($limit)
            ->map(fn ($s) => ['team' => $s->team->summary(), 'league' => $s->season->league->summary(), 'count' => $s->streaks[$streak]])
            ->values()->all();
    }
}
