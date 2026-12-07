<?php

namespace App\Engine;

/**
 * Builds one accumulator from the day's picks (build spec, "Slip builder").
 *
 * Pool: rated picks with odds of at least 1.10 that haven't kicked off, one per
 * fixture (the best-rated market), sorted by rating then gap, largest first.
 * Picks are added in that order while the running total is below the range; a
 * pick that would push the total over the top of the range is skipped. The slip
 * is done when the total is inside the range and the leg count is inside its
 * limits. If no mix gets there, there is no slip that day.
 */
final class SlipBuilder
{
    /**
     * @param  array<int, array{id:int, fixture_id:int, rating:int, gap:float, odds:float, kickoff:int}>  $pool  already sorted
     * @param  array{min:float, max:float, legs:array{0:int,1:int}}  $spec
     * @return array<int, array>|null  the chosen legs, or null
     */
    public static function build(array $pool, array $spec): ?array
    {
        // The spec's single greedy pass, then the same pass starting one pick
        // further down each time, so the strongest picks still come first.
        $pool = array_values($pool);
        for ($start = 0; $start < count($pool); $start++) {
            $legs = self::greedy(array_slice($pool, $start), $spec);
            if ($legs) {
                return $legs;
            }
        }

        return null;
    }

    private static function greedy(array $pool, array $spec): ?array
    {
        [$minLegs, $maxLegs] = $spec['legs'];
        $legs = [];
        $total = 1.0;
        $fixtures = [];

        foreach ($pool as $pick) {
            if (isset($fixtures[$pick['fixture_id']])) {
                continue;
            }
            if ($total * $pick['odds'] > $spec['max'] + 1e-9) {
                continue;
            }
            $legs[] = $pick;
            $fixtures[$pick['fixture_id']] = true;
            $total *= $pick['odds'];

            if ($total >= $spec['min'] - 1e-9 && count($legs) >= $minLegs) {
                return $legs;
            }
            if (count($legs) >= $maxLegs) {
                return null;
            }
        }

        return null;
    }

    /** Sort a pool: rating, then gap (largest first), then kick-off. */
    public static function sortPool(array $pool): array
    {
        usort($pool, fn ($x, $y) => [$y['rating'], $y['gap'], $x['kickoff']] <=> [$x['rating'], $x['gap'], $y['kickoff']]);

        return $pool;
    }

    public static function totalOdds(array $legs): float
    {
        return round(array_reduce($legs, fn ($c, $l) => $c * $l['odds'], 1.0), 2);
    }
}
