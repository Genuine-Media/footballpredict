<?php

namespace App\Engine;

/**
 * BetGenuine prediction engine, ruleset BG-PPG-SCIENTIFIC-V1
 * (PPG_LAST6_POINTS_NO_VENUE_RATING_V3 + BG-RATING-CANONICAL-V1).
 *
 * Pure PHP so it can be tested and compared with BetGenuine's Python engine
 * without the framework. All arithmetic is done in hundredths (integers) so
 * the cut-offs (0.24, 0.25, 0.49 ...) are exact.
 *
 * Input: each team's last six completed matches in this competition and
 * season, home and away together, newest first, as 'W', 'D' or 'L'.
 * Output: null (no prediction) or the main tip, double chance, Over/Under 2.5,
 * GG/NG and a predicted score, each with a rating 1 (Low) to 4 (Very High).
 */
final class BetGenuinePpgModel
{
    public const VERSION = 'BG-PPG-SCIENTIFIC-V1';

    public const LOW = 1;
    public const NORMAL = 2;
    public const HIGH = 3;
    public const VERY_HIGH = 4;

    public const RATING_NAMES = [1 => 'Low', 2 => 'Normal', 3 => 'High', 4 => 'Very High'];

    public const MAX_MATCHES = 6;
    public const MIN_MATCHES = 2;

    /**
     * @param  string[]  $homeResults  newest first, W/D/L from the home team's side
     * @param  string[]  $awayResults  newest first, W/D/L from the away team's side
     */
    public function predict(array $homeResults, array $awayResults): ?array
    {
        $home = array_slice(array_values($homeResults), 0, self::MAX_MATCHES);
        $away = array_slice(array_values($awayResults), 0, self::MAX_MATCHES);

        if (count($home) < self::MIN_MATCHES || count($away) < self::MIN_MATCHES) {
            return null;
        }

        $h = self::ppgCents($home);
        $a = self::ppgCents($away);
        $gap = abs($h - $a);
        $homeStronger = $h >= $a; // home on a tie

        // ---- 3. main tip by gap ----
        [$mainTip, $mainRating] = self::mainTip($gap, $homeStronger);

        // ---- 4. predicted score ----
        $hg = self::goalsFromPpg($h);
        $ag = self::goalsFromPpg($a);
        if ($hg === null || $ag === null) {
            return null; // PPG above 3.59 cannot happen with 3 points a win, kept for parity
        }
        if ($gap <= 24) {
            // Close on form: the side with fewer goals gets one more, towards a draw.
            if ($hg < $ag) {
                $hg++;
            } elseif ($ag < $hg) {
                $ag++;
            }
        } elseif ($homeStronger && $hg <= $ag) {
            $hg++;
        } elseif (! $homeStronger && $ag <= $hg) {
            $ag++;
        }

        $btts = ($hg > 0 && $ag > 0) ? 'GG' : 'NG';
        $ou = ($hg + $ag) >= 3 ? 'O' : 'U';

        // ---- 5. double chance (separate market) ----
        if ($gap <= 50) {
            $dc = $homeStronger ? '1X' : 'X2';
        } elseif ($gap <= 100) {
            $dc = '12';
        } else {
            $dc = $homeStronger ? '1X' : 'X2';
        }
        // Not in the written rules: double chance rating follows the gap bands,
        // and "12" is always Low. Confirm against the BetGenuine inspection bundle.
        $dcRating = $dc === '12' ? self::LOW : self::gapRating($gap);

        return [
            'model_version' => self::VERSION,
            'home_ppg' => round($h / 100, 2),
            'away_ppg' => round($a / 100, 2),
            'gap' => round($gap / 100, 2),
            'stronger' => $homeStronger ? 'home' : 'away',
            'main' => ['selection' => $mainTip, 'rating' => $mainRating],
            'dc' => ['selection' => $dc, 'rating' => $dcRating],
            'ou25' => ['selection' => $ou, 'rating' => $ou === 'O' ? self::overRating($h, $a) : self::underRating($h, $a)],
            'btts' => ['selection' => $btts, 'rating' => $btts === 'GG' ? self::ggRating($h, $a) : self::ngRating($h, $a)],
            'score' => $hg.'-'.$ag,
            'home_matches' => count($home),
            'away_matches' => count($away),
        ];
    }

    /** PPG in hundredths: points ÷ matches, rounded to two decimals. */
    public static function ppgCents(array $results): int
    {
        $points = 0;
        foreach ($results as $r) {
            $points += match (strtoupper($r)) {
                'W' => 3,
                'D' => 1,
                default => 0,
            };
        }

        return (int) round($points * 100 / count($results));
    }

    public static function mainTip(int $gap, bool $homeStronger): array
    {
        $win = $homeStronger ? '1' : '2';
        if ($gap <= 24) {
            return ['X', self::LOW];
        }
        if ($gap <= 49) {
            return [$homeStronger ? '1X' : 'X2', self::LOW];
        }

        return [$win, self::gapRating($gap)];
    }

    /** Rating of a Win tip from the gap: ≤0.75 Low, 0.76–1.49 Normal, 1.50–1.99 High, ≥2.00 Very High. */
    public static function gapRating(int $gap): int
    {
        return match (true) {
            $gap >= 200 => self::VERY_HIGH,
            $gap >= 150 => self::HIGH,
            $gap >= 76 => self::NORMAL,
            default => self::LOW,
        };
    }

    public static function goalsFromPpg(int $ppg): ?int
    {
        return match (true) {
            $ppg < 80 => 0,
            $ppg < 160 => 1,
            $ppg < 260 => 2,
            $ppg < 360 => 3,
            default => null,
        };
    }

    public static function ggRating(int $h, int $a): int
    {
        $t = $h + $a;

        return match (true) {
            $h >= 220 && $a >= 220 && $t >= 440 => self::VERY_HIGH,
            $h >= 160 && $a >= 160 && $t >= 320 => self::HIGH,
            $h >= 80 && $a >= 80 && $t >= 240 => self::NORMAL,
            default => self::LOW,
        };
    }

    public static function ngRating(int $h, int $a): int
    {
        $t = $h + $a;

        return match (true) {
            $h <= 40 && $a <= 40 && $t <= 50 => self::VERY_HIGH,
            $h <= 60 && $a <= 60 && $t <= 70 => self::HIGH,
            $h <= 60 || $a <= 60 || ($h < 80 && $a < 80) => self::NORMAL,
            default => self::LOW,
        };
    }

    public static function overRating(int $h, int $a): int
    {
        $t = $h + $a;

        return match (true) {
            $h >= 200 && $a >= 200 && $t >= 400 => self::VERY_HIGH,
            $h >= 120 && $a >= 120 && $t >= 320 => self::HIGH,
            $t >= 240 => self::NORMAL,
            default => self::LOW,
        };
    }

    public static function underRating(int $h, int $a): int
    {
        $t = $h + $a;

        return match (true) {
            $h < 50 && $a < 50 && $t <= 100 => self::VERY_HIGH,
            $h < 80 && $a < 80 && $t <= 140 => self::HIGH,
            $t <= 220 || (($h < 80 || $a < 80) && $t < 240) => self::NORMAL,
            default => self::LOW,
        };
    }
}
