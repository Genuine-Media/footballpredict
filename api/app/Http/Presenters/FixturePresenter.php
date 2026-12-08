<?php

namespace App\Http\Presenters;

use App\Models\Fixture;
use App\Models\Prediction;

/**
 * JSON shapes the front end reads. Ratings and gaps stay internal: every pick
 * shows its odds and its chance (the model's, else 100 ÷ odds).
 */
class FixturePresenter
{
    public static function state(Fixture $f): string
    {
        return match (true) {
            $f->status === 'finished' => 'ft',
            in_array($f->status, ['postponed', 'abandoned'], true) => 'pst',
            $f->status === 'live' && in_array($f->live_status, ['FT', 'AET', 'PEN'], true) => 'ft',
            $f->status === 'live' && $f->live_status === 'HT' => 'ht',
            $f->status === 'live' => 'live',
            default => 'up',
        };
    }

    public static function card(Fixture $f): array
    {
        $state = self::state($f);
        $score = match (true) {
            $f->status === 'finished' => ['home' => $f->ft_home, 'away' => $f->ft_away],
            $f->status === 'live' && $f->live_home !== null => ['home' => $f->live_home, 'away' => $f->live_away],
            default => null,
        };
        $odds = [];
        $opening = [];
        foreach ($f->odds as $o) {
            $odds[$o->market][$o->selection] = $o->odds;
            if ($o->opening_odds && $o->market === '1X2') {
                $opening[$o->market][$o->selection] = $o->opening_odds;
            }
        }
        $tips = [];
        foreach ($f->predictions as $p) {
            $tips[$p->market] = self::tip($p);
        }
        $main = $f->predictions->firstWhere('market', 'MAIN');

        return [
            'id' => $f->id,
            'path' => $f->path(),
            'league' => ['code' => $f->league->code, 'name' => $f->league->name, 'country' => $f->league->country, 'path' => $f->league->path()],
            'kickoff' => $f->kickoff_at->toIso8601ZuluString(),
            'state' => $state,
            'minute' => $state === 'ft' ? 'FT' : ($state === 'pst' ? ($f->status === 'postponed' ? 'PST' : 'ABD') : $f->live_minute),
            'score' => $score,
            'graded' => $f->status === 'finished',
            'home' => $f->home->summary(),
            'away' => $f->away->summary(),
            'odds' => (object) $odds,
            'opening' => (object) $opening,
            'tips' => (object) $tips,
            // the chances the model shows for the match (%): 1x2 [1, X, 2], dc [1X, 12, X2], ou25 [O, U], btts [GG, NG]
            'probs' => $f->probs ? array_filter($f->probs) : null,
            'predicted_score' => $main?->predicted_score,
            'ppg' => $main ? ['home' => $main->home_ppg, 'away' => $main->away_ppg] : null,
            'matchday' => $f->matchday,
            'grading_note' => $f->grading_note,
        ];
    }

    public static function tip(Prediction $p): array
    {
        return [
            'market' => $p->market,
            'selection' => $p->selection,
            'odds' => $p->odds,
            // the model's chance for the tip (BetGenuine's site model), else the chance the odds imply
            'chance' => $p->probability !== null ? (int) round($p->probability) : ($p->odds ? (int) round(100 / $p->odds) : null),
            'result' => $p->result,
            'checked_by' => $p->checked_by,
            'note' => $p->note,
        ];
    }

    /** A small pick for long lists (Results). */
    public static function compact(Prediction $p): array
    {
        $f = $p->fixture;

        return self::tip($p) + ['fixture' => [
            'path' => $f->path(),
            'kickoff' => $f->kickoff_at->toIso8601ZuluString(),
            'state' => self::state($f),
            'score' => $f->status === 'finished' ? ['home' => $f->ft_home, 'away' => $f->ft_away] : null,
            'home' => $f->home->summary(),
            'away' => $f->away->summary(),
            'league' => ['code' => $f->league->code, 'name' => $f->league->name, 'country' => $f->league->country, 'path' => $f->league->path()],
        ]];
    }

    /** A page pick: the tip plus a compact fixture. */
    public static function pick(Prediction $p): array
    {
        return self::tip($p) + ['fixture' => self::card($p->fixture)];
    }

    /** Fixtures grouped by league, in league order (the input is already sorted by league). */
    public static function groups($fixtures): array
    {
        return $fixtures->sortBy(fn ($f) => [$f->league->sort_order, $f->kickoff_at->timestamp])
            ->groupBy(fn ($f) => $f->league->code)->map(function ($list) {
                return ['league' => $list->first()->league->summary(), 'matches' => $list->values()->map(fn ($f) => self::card($f))->all()];
            })->values()->all();
    }
}
