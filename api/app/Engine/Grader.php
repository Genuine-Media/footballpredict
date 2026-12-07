<?php

namespace App\Engine;

/**
 * Settles a pick from the full-time score in normal time (stoppage time
 * counts; extra time and penalties don't).
 */
final class Grader
{
    public static function grade(string $market, string $selection, int $home, int $away): string
    {
        $outcome = $home > $away ? '1' : ($home === $away ? 'X' : '2');

        $won = match ($market) {
            // MAIN can hold a straight tip (1, X, 2) or a double chance (1X, X2, 12)
            'MAIN', 'FAV', '1X2', 'DC' => str_contains($selection, $outcome),
            'OU25' => $selection === 'O' ? ($home + $away) >= 3 : ($home + $away) <= 2,
            'OU15' => $selection === 'O' ? ($home + $away) >= 2 : ($home + $away) <= 1,
            'BTTS' => $selection === 'GG' ? ($home > 0 && $away > 0) : ! ($home > 0 && $away > 0),
            'CS' => $selection === $home.'-'.$away,
            default => throw new \InvalidArgumentException("Unknown market {$market}"),
        };

        return $won ? 'won' : 'lost';
    }

    /**
     * A slip is won when every leg that isn't void is won. All legs void → void.
     *
     * @param  string[]  $legResults  won, lost, void or null (not settled yet)
     */
    public static function slip(array $legResults): ?string
    {
        if (in_array('lost', $legResults, true)) {
            return 'lost';
        }
        if (in_array(null, $legResults, true)) {
            return null; // still waiting on a leg
        }
        $live = array_filter($legResults, fn ($r) => $r !== 'void');

        return count($live) === 0 ? 'void' : 'won';
    }
}
