<?php

namespace App\Services;

use App\Engine\Grader;
use App\Models\Fixture;
use App\Models\HomepagePick;
use App\Models\Prediction;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Tips straight from the bookmaker odds (margin removed), with how often tips
 * of the same strength won over the past year. Helps staff choose picks by
 * hand; nothing here changes a tip.
 */
class TipsDashboard
{
    public const MODES = [
        'all' => 'All (1X2 at 65%+ else DC)',
        '1x2' => '1X2',
        'dc' => 'Double Chance',
        'ou25' => 'Over/Under 2.5',
        'btts' => 'BTTS',
    ];

    private const BAND = 5;

    /**
     * The likeliest tip in a market from a fixture's odds, or null without odds.
     *
     * @return array{market:string,selection:string,chance:float,odds:?float}|null
     */
    public static function tip(array $odds, string $mode): ?array
    {
        $norm = function (array $book): ?array {
            if (count(array_filter($book)) !== count($book)) {
                return null;
            }
            $inv = array_map(fn ($o) => 1 / (float) $o, $book);
            $sum = array_sum($inv);

            return array_map(fn ($v) => $v / $sum, $inv);
        };
        $x12 = isset($odds['1X2']['1'], $odds['1X2']['X'], $odds['1X2']['2']) ? $norm(['1' => $odds['1X2']['1'], 'X' => $odds['1X2']['X'], '2' => $odds['1X2']['2']]) : null;

        $pick = function (string $market, array $probs, array $prices) {
            arsort($probs);
            $sel = (string) array_key_first($probs);

            return ['market' => $market, 'selection' => $sel, 'chance' => round($probs[$sel] * 100, 1), 'odds' => isset($prices[$sel]) ? (float) $prices[$sel] : null];
        };
        $dc = function () use ($x12, $odds, $pick) {
            if (! $x12) {
                return null;
            }
            $probs = ['1X' => $x12['1'] + $x12['X'], 'X2' => $x12['X'] + $x12['2'], '12' => $x12['1'] + $x12['2']];
            $prices = [];
            foreach ($probs as $s => $_) {
                $prices[$s] = $odds['DC'][$s] ?? PredictionService::priceFor('DC', $s, $odds);
            }

            return $pick('DC', $probs, $prices);
        };

        return match ($mode) {
            '1x2' => $x12 ? $pick('MAIN', $x12, $odds['1X2']) : null,
            'dc' => $dc(),
            'ou25' => ($p = isset($odds['OU25']['O'], $odds['OU25']['U']) ? $norm(['O' => $odds['OU25']['O'], 'U' => $odds['OU25']['U']]) : null) ? $pick('OU25', $p, $odds['OU25']) : null,
            'btts' => ($p = isset($odds['BTTS']['GG'], $odds['BTTS']['NG']) ? $norm(['GG' => $odds['BTTS']['GG'], 'NG' => $odds['BTTS']['NG']]) : null) ? $pick('BTTS', $p, $odds['BTTS']) : null,
            default => $x12 && max($x12['1'], $x12['2']) >= 0.65 ? $pick('MAIN', $x12, $odds['1X2']) : $dc(),
        };
    }

    public static function band(float $chance): int
    {
        return (int) min(95, floor($chance / self::BAND) * self::BAND);
    }

    /**
     * Past year of finished matches: for each market mode and strength band,
     * how many odds favourites won (overall and per league). Cached for six
     * hours; "Refresh" clears it.
     */
    public function history(bool $fresh = false): array
    {
        if ($fresh) {
            Cache::forget('fp.tips_dashboard');
        }

        return Cache::remember('fp.tips_dashboard', now()->addHours(6), function () {
            $stats = ['at' => now()->toIso8601String(), 'bands' => [], 'leagues' => [], 'weeks' => []];
            Fixture::with('odds')->where('status', 'finished')->whereNotNull('ft_home')
                ->where('kickoff_at', '>', now()->subYear())->whereHas('odds')
                ->chunkById(500, function ($chunk) use (&$stats) {
                    foreach ($chunk as $f) {
                        $odds = ManualTips::oddsOf($f);
                        $week = $f->kickoff_at->copy()->startOfWeek()->toDateString();
                        foreach (array_keys(self::MODES) as $mode) {
                            $t = self::tip($odds, $mode);
                            if (! $t) {
                                continue;
                            }
                            $won = Grader::grade($t['market'], $t['selection'], (int) $f->ft_home, (int) $f->ft_away) === 'won' ? 1 : 0;
                            $b = self::band($t['chance']);
                            $stats['bands'][$mode][$b][0] = ($stats['bands'][$mode][$b][0] ?? 0) + $won;
                            $stats['bands'][$mode][$b][1] = ($stats['bands'][$mode][$b][1] ?? 0) + 1;
                            $stats['leagues'][$mode][$f->league_id][$b][0] = ($stats['leagues'][$mode][$f->league_id][$b][0] ?? 0) + $won;
                            $stats['leagues'][$mode][$f->league_id][$b][1] = ($stats['leagues'][$mode][$f->league_id][$b][1] ?? 0) + 1;
                            if ($mode === 'all') {
                                $stats['weeks'][$week][0] = ($stats['weeks'][$week][0] ?? 0) + $won;
                                $stats['weeks'][$week][1] = ($stats['weeks'][$week][1] ?? 0) + 1;
                            }
                        }
                    }
                });

            return $stats;
        });
    }

    /** Upcoming matches (next three days) with their odds tip and the past-year win rate of tips that strong. */
    public function upcoming(string $mode, array $history): array
    {
        $fixtures = Fixture::with(['league', 'home', 'away', 'odds', 'predictions'])
            ->where('status', 'scheduled')->whereBetween('kickoff_at', [now(), PageRules::today()->addDays(3)->endOfDay()])
            ->whereHas('league', fn ($q) => $q->where('is_active', true))->orderBy('kickoff_at')->get();
        $homepage = HomepagePick::whereIn('fixture_id', $fixtures->pluck('id'))->pluck('fixture_id')->flip();
        $rows = [];
        $noOdds = 0;
        $admin = 0;
        foreach ($fixtures as $f) {
            $t = self::tip(ManualTips::oddsOf($f), $mode);
            if (! $t) {
                $noOdds++;

                continue;
            }
            $b = self::band($t['chance']);
            $all = $history['bands'][$mode][$b] ?? [0, 0];
            $lg = $history['leagues'][$mode][$f->league_id][$b] ?? [0, 0];
            $hasAdmin = $homepage->has($f->id) || $f->predictions->contains(fn (Prediction $p) => $p->checked_by);
            $admin += $hasAdmin ? 1 : 0;
            $rows[] = [
                'f' => $f, 'tip' => $t, 'band' => $b,
                'past' => $all, 'past_rate' => $all[1] ? round($all[0] / $all[1] * 100) : null,
                'league' => $lg, 'league_rate' => $lg[1] ? round($lg[0] / $lg[1] * 100) : null,
                'admin' => $hasAdmin,
            ];
        }

        return ['rows' => $rows, 'total' => $fixtures->count(), 'no_odds' => $noOdds, 'admin' => $admin];
    }

    /** Win rate of tips by strength band for one market mode. */
    public function strength(string $mode, array $history): array
    {
        $out = [];
        for ($b = 95; $b >= 30; $b -= self::BAND) {
            [$won, $total] = $history['bands'][$mode][$b] ?? [0, 0];
            if ($total) {
                $out[] = ['band' => $b, 'won' => $won, 'total' => $total, 'rate' => round($won / $total * 100, 1)];
            }
        }

        return $out;
    }

    /** The last eight weeks: our main tips and the odds favourites. */
    public function weekly(array $history): Collection
    {
        $from = now()->startOfWeek()->subWeeks(7);
        $main = Prediction::query()->where('predictions.market', 'MAIN')->whereIn('result', ['won', 'lost'])
            ->join('fixtures', 'fixtures.id', '=', 'predictions.fixture_id')->where('fixtures.kickoff_at', '>=', $from)
            ->get(['predictions.result', 'fixtures.kickoff_at'])
            ->groupBy(fn ($p) => Carbon::parse($p->kickoff_at)->startOfWeek()->toDateString());

        return collect(range(0, 7))->map(function ($i) use ($from, $main, $history) {
            $week = $from->copy()->addWeeks($i)->toDateString();
            $m = $main->get($week, collect());
            $won = $m->where('result', 'won')->count();
            [$fw, $ft] = $history['weeks'][$week] ?? [0, 0];

            return [
                'week' => $week, 'settled' => $m->count(), 'won' => $won, 'rate' => $m->count() ? round($won / $m->count() * 100) : null,
                'fav_won' => $fw, 'fav_total' => $ft, 'fav_rate' => $ft ? round($fw / $ft * 100) : null,
            ];
        })->reverse()->values();
    }
}
