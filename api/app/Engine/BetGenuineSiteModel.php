<?php

namespace App\Engine;

/**
 * BetGenuine's current public prediction model, as betgenuine.com shows it
 * (release bg-ps41, 8 Dec 2026: lib/bg-pick-rules.ts patches 27–41 on top of
 * the BG-PPG-SCIENTIFIC-V1 server engine). Pure PHP, no framework, so it can be
 * compared line by line with BetGenuine's TypeScript.
 *
 * Inputs
 *   odds  the bookmaker prices: 1X2 [1, X, 2], DC [1X, 12, X2], OU25 [O, U], BTTS [GG, NG]
 *   ft    the form tables of the match (BetGenuine's /api/bg/form-tables, see FormTables):
 *         h / a: v (last 10 home / away games), a (last 10 anywhere), s (season home / away games
 *         in this competition), o (last 6 in this competition and season), c (all of them),
 *         each {n, gf, ga}; t: league points and games of both teams; k: "cup" or "league"
 *
 * Steps (BetGenuine patch numbers)
 *   27  the bookmaker's 1X2 numbers (100 / odds), margin-free shares ("fair"); the favourite; a
 *       correct score from a Poisson grid fitted to the 1X2 and Over/Under prices; 1X2 % sharpened
 *       (p^1.16); "single" when the favourite's fair chance is 65%+
 *   31  rule G: a draw when the teams are level in the table, the price favourite is within 10
 *       points of the draw and the goal averages give a draw 28%+ (only without the averages, 38)
 *   32  the 1X2 % rescaled to 100, Double Chance % = their sums
 *   35/41 goal averages: home = (home team's goals for per home game + away team's against per
 *       away game) / 2, away likewise — season home / away games (3+ each), else the last 6 in the
 *       competition (3+ each); cups: the last 6 in that tournament (3+ games each)
 *   38  with the averages: X only when they are 0.15 or less apart and the goals share evenly,
 *       else the side with the higher average; the score from the averages with that side ahead
 *   36  Double Chance: a draw or a win by 2+ goals → that side + X; a win by 1 → the likelier of
 *       that side + X and 12. "All": the straight win when it is also the price favourite at 65%+
 *   39  "All": a straight win when the score is a win by 3+, or a home win by 2 at a home price under 1.70
 *   37  "All" is never X: X + the favourite instead
 *   1X2, Over/Under 2.5 and GG/NG follow the correct score. Rating = the tip's price:
 *   High up to 1.50, Normal 1.51–2.20, Low above.
 */
final class BetGenuineSiteModel
{
    public const VERSION = 'BG-SITE-PS41';

    public const SHARPEN = 1.16;
    public const SINGLE_REAL = 0.65;
    public const DRAW_GAP = 0.25;      // patch 30/36 (kept for the rule G averages)
    public const DRAW_GAP_38 = 0.15;
    public const RULE_G_DRAW = 0.28;
    public const HOME_ODDS_39 = 1.7;

    /** @param array{v38?:bool, v39?:bool, v41?:bool} $flags BetGenuine's switches (all on in its live release) */
    public function __construct(private array $flags = ['v38' => true, 'v39' => true, 'v41' => true]) {}

    /**
     * @return array|null null when the match has no 1X2 prices; else
     *   main [sel, %], dc [sel, %], ou25 [O|U, %], btts [GG|NG, %], cs [score, %], probs (the % shown:
     *   1x2 [1,X,2], dc [1X,12,X2], ou25 [O,U], btts [GG,NG]), averages [h, a]|null, source, rule
     */
    public function predict(array $odds, ?array $ft): ?array
    {
        $x = self::implied3($odds['1X2'] ?? []);
        if (! $x) {
            return null;
        }
        $ou = self::implied2($odds['OU25'] ?? [], 'O', 'U');
        $gg = self::implied2($odds['BTTS'] ?? [], 'GG', 'NG');
        $fair = self::fair($x);
        if (! $fair) {
            return null;
        }
        $ft = ($this->flags['v41'] ?? true) ? self::ps41Ft($ft) : $ft;
        $pO = $ou ? self::pair($ou[0], $ou[1]) : null;

        // ---- patch 31 rule G (on the original prices), patch 27 score, sharpen, Double Chance sums ----
        $g = self::ruleG($fair, $ft);
        $score = self::oddsScore($fair, $pO, $gg ? self::pair($gg[0], $gg[1]) : null);
        $shown = self::sharpen($x);
        $favP = $fair['H'] >= $fair['D'] && $fair['H'] >= $fair['A'] ? $fair['H'] : ($fair['D'] >= $fair['A'] ? $fair['D'] : $fair['A']);
        $single = $favP >= self::SINGLE_REAL;
        $oddsDraw = null;
        if ($g) {
            [$lh, $la] = self::fit($fair['H'], $fair['A'], $pO ?? 0.5);
            $grid = self::grid($lh, $la);
            $best = 1;
            for ($i = 0; $i < 6; $i++) {
                if ($grid[$i][$i] > $grid[$best][$best] + 1e-12) {
                    $best = $i;
                }
            }
            $oddsDraw = ['side' => $g['side'], 'score' => [$best, $best], 'p' => self::js($grid[$best][$best] * 10000) / 100];
        }

        // ---- patch 32: % to 100, Double Chance = sums ----
        $shown = self::norm($shown);
        $dcShown = ['1X' => self::r2($shown[0] + $shown[1]), '12' => self::r2($shown[0] + $shown[2]), 'X2' => self::r2($shown[1] + $shown[2])];

        $avg = self::averages($ft);
        $v38 = ($this->flags['v38'] ?? true) && $avg !== null;
        $favRes = $fair['H'] >= $fair['D'] && $fair['H'] >= $fair['A'] ? 'H' : ($fair['D'] >= $fair['A'] ? 'D' : 'A');

        if ($oddsDraw && ! $avg) {
            // rule G without the averages: X (All: X + favourite), the likeliest draw score of the prices
            $dc = $oddsDraw['side'] === 'H' ? '1X' : 'X2';
            $cs = [$oddsDraw['score'], $oddsDraw['p']];

            return $this->out('X', $dc, ['double_chance', $dc, $dcShown[$dc]], $cs, $shown, $dcShown, $ou, $gg, null, 'odds_draw');
        }

        // ---- patch 36 / 38 ----
        if ($v38) {
            $r38 = self::ps38Result($avg['h'], $avg['a'], $fair);
            $result = $r38['result'];
            $side = $r38['side'];
        } else {
            // patch 36 without 38: rule G or the averages less than 0.25 apart make a draw, else the price favourite
            $side = $favRes;
            $result = $oddsDraw || ($avg !== null && abs($avg['h'] - $avg['a']) < self::DRAW_GAP - 1e-9) ? 'D' : $favRes;
        }
        $favDc = $side === 'H' ? '1X' : ($side === 'A' ? 'X2' : ($fair['H'] >= $fair['A'] ? '1X' : 'X2'));
        $code = $result === 'H' ? '1' : ($result === 'A' ? '2' : 'X');
        $p = $result === 'H' ? $shown[0] : ($result === 'A' ? $shown[2] : $shown[1]);

        if ($avg) {
            $sc = self::make($avg['h'], $avg['a'], $result);
            $g2 = self::grid(min(max($avg['h'], 0.05), 6), min(max($avg['a'], 0.05), 6));
            $total = 0.0;
            foreach ($g2 as $row) {
                foreach ($row as $v) {
                    $total += $v;
                }
            }
            $csP = ($sc[0] < 11 && $sc[1] < 11) ? self::js($g2[$sc[0]][$sc[1]] / $total * 10000) / 100 : 0.0;
            $cs = [$sc, $csP];
        } else {
            $cs = $score; // the odds score has the favourite's result
            $sc = $score[0];
        }
        $margin = abs($sc[0] - $sc[1]);
        $dcKey = $result === 'D' || ! ($margin < 2)
            ? $favDc
            : ($result === 'H' ? ($shown[1] <= $shown[2] ? '12' : '1X') : ($shown[0] <= $shown[1] ? 'X2' : '12'));
        $pdc = $dcShown[$dcKey];
        $isSingle = $single && (! $v38 || $result === $favRes);
        $homeOdds = isset($odds['1X2']['1']) && (float) $odds['1X2']['1'] > 1 ? (float) $odds['1X2']['1'] : null;
        $straight = ! $isSingle && ($this->flags['v39'] ?? true) && $result !== 'D' && self::straight39($result, $margin, $homeOdds);
        if ($result === 'D') {
            // patch 37: never X on "All" — X + the favourite
            $all = ['double_chance', $favDc, $dcShown[$favDc]];
        } elseif ($isSingle || $straight) {
            $all = ['1x2', $code, $p];
        } else {
            $all = ['double_chance', $dcKey, $pdc];
        }

        return $this->out($code, $dcKey, $all, $cs, $shown, $dcShown, $ou, $gg, $avg, $avg ? $avg['src'] : 'odds');
    }

    private function out(string $code, string $dc, array $all, array $cs, array $shown, array $dcShown, ?array $ou, ?array $gg, ?array $avg, string $source): array
    {
        [$sc, $csP] = $cs;
        $over = $sc[0] + $sc[1] > 2.5;
        $both = $sc[0] > 0 && $sc[1] > 0;
        $ouPct = $ou ? self::twoWay($ou[0], $ou[1]) : null;
        $ggPct = $gg ? self::twoWay($gg[0], $gg[1]) : null;
        $result = $sc[0] > $sc[1] ? '1' : ($sc[0] < $sc[1] ? '2' : 'X');

        return [
            'version' => self::VERSION,
            'main' => [$all[1], $all[2]],
            'result' => [$result, $result === '1' ? $shown[0] : ($result === '2' ? $shown[2] : $shown[1])],
            'dc' => [$dc, $dcShown[$dc]],
            'ou25' => [$over ? 'O' : 'U', $ouPct ? ($over ? $ouPct[0] : $ouPct[1]) : null],
            'btts' => [$both ? 'GG' : 'NG', $ggPct ? ($both ? $ggPct[0] : $ggPct[1]) : null],
            'cs' => [$sc[0].'-'.$sc[1], $csP],
            'probs' => ['1x2' => $shown, 'dc' => [$dcShown['1X'], $dcShown['12'], $dcShown['X2']], 'ou25' => $ouPct, 'btts' => $ggPct],
            'averages' => $avg ? [round($avg['h'], 4), round($avg['a'], 4)] : null,
            'source' => $source,
            'code' => $code,
        ];
    }

    /** BetGenuine's rating from the tip's price: 3 High up to 1.50, 2 Normal to 2.20, 1 Low above; null without a price. */
    public static function rating(?float $price): ?int
    {
        if (! $price || $price <= 1) {
            return null;
        }

        return $price <= 1.5 + 1e-9 ? 3 : ($price <= 2.2 + 1e-9 ? 2 : 1);
    }

    // ------------------------------------------------------------------ helpers (as in bg-pick-rules.ts)

    /** JavaScript's Math.round. */
    public static function js(float $v): float
    {
        return floor($v + 0.5);
    }

    private static function r2(float $v): float
    {
        return self::js($v * 100) / 100;
    }

    /** The server's 100 / odds, two decimals (betgenuine_ppg_last6_points.py implied()). */
    private static function implied($odds): ?float
    {
        if (! is_numeric($odds) || (float) $odds <= 1.0) {
            return null;
        }

        return round(100.0 / (float) $odds + 1e-12, 2);
    }

    private static function implied3(array $o): ?array
    {
        $h = self::implied($o['1'] ?? null);
        $d = self::implied($o['X'] ?? null);
        $a = self::implied($o['2'] ?? null);

        return $h !== null && $d !== null && $a !== null ? [$h, $d, $a] : null;
    }

    private static function implied2(array $o, string $k1, string $k2): ?array
    {
        $a = self::implied($o[$k1] ?? null);
        $b = self::implied($o[$k2] ?? null);

        return $a !== null && $b !== null ? [$a, $b] : null;
    }

    /** @return array{H:float,D:float,A:float}|null */
    private static function fair(array $x): ?array
    {
        $t = $x[0] + $x[1] + $x[2];
        if (! ($t > 0) || $x[0] <= 0 || $x[1] <= 0 || $x[2] <= 0) {
            return null;
        }

        return ['H' => $x[0] / $t, 'D' => $x[1] / $t, 'A' => $x[2] / $t];
    }

    private static function pair(float $a, float $b): ?float
    {
        return $a + $b > 0 ? $a / ($a + $b) : null;
    }

    /** The site's two-way % (rd-prediction-rows twoWay): the first side rounded, the other 100 minus it. */
    private static function twoWay(float $a, float $b): ?array
    {
        if (! ($a + $b > 0)) {
            return null;
        }
        $r = (int) self::js($a / ($a + $b) * 100);

        return [$r, 100 - $r];
    }

    /** Patch 22: p^1.16 rescaled to the same total. */
    private static function sharpen(array $x): array
    {
        $total = $x[0] + $x[1] + $x[2];
        $q = array_map(fn ($v) => ($v / $total) ** self::SHARPEN, $x);
        $s = $q[0] + $q[1] + $q[2];

        return array_map(fn ($v) => self::r2($v / $s * $total), $q);
    }

    /** Patch 32: rescaled to 100. */
    private static function norm(array $x): array
    {
        $total = $x[0] + $x[1] + $x[2];

        return array_map(fn ($v) => self::r2($v / $total * 100), $x);
    }

    private static function poisRow(float $l): array
    {
        $out = [];
        $p = exp(-$l);
        for ($k = 0; $k < 11; $k++) {
            $out[] = $p;
            $p = $p * $l / ($k + 1);
        }

        return $out;
    }

    public static function grid(float $lh, float $la): array
    {
        $a = self::poisRow($lh);
        $b = self::poisRow($la);
        $g = [];
        for ($i = 0; $i < 11; $i++) {
            for ($j = 0; $j < 11; $j++) {
                $g[$i][$j] = $a[$i] * $b[$j];
            }
        }

        return $g;
    }

    /** Patch 23: expected goals whose Over 2.5 chance and home-minus-away win chance match the prices. */
    public static function fit(float $pH, float $pA, float $pO): array
    {
        $lo = 0.05;
        $hi = 8.0;
        $target = min(max($pO, 0.01), 0.99);
        for ($n = 0; $n < 50; $n++) {
            $mu = ($lo + $hi) / 2;
            $f = 1 - exp(-$mu) * (1 + $mu + ($mu * $mu) / 2);
            $f < $target ? $lo = $mu : $hi = $mu;
        }
        $mu = ($lo + $hi) / 2;
        $d = $pH - $pA;
        $lo = 0.02;
        $hi = 0.98;
        for ($n = 0; $n < 50; $n++) {
            $s = ($lo + $hi) / 2;
            $g = self::grid($mu * $s, $mu * (1 - $s));
            $home = 0.0;
            $away = 0.0;
            for ($i = 0; $i < 11; $i++) {
                for ($j = 0; $j < 11; $j++) {
                    if ($i > $j) {
                        $home += $g[$i][$j];
                    }
                }
            }
            for ($i = 0; $i < 11; $i++) {
                for ($j = 0; $j < 11; $j++) {
                    if ($i < $j) {
                        $away += $g[$i][$j];
                    }
                }
            }
            $home - $away < $d ? $lo = $s : $hi = $s;
        }
        $s = ($lo + $hi) / 2;

        return [$mu * $s, $mu * (1 - $s)];
    }

    /** Patch 27: the likeliest score with the favourite's result, then the GG/NG side, then the Over/Under side. */
    private static function oddsScore(array $fair, ?float $pO, ?float $pY): array
    {
        $result = $fair['H'] >= $fair['D'] && $fair['H'] >= $fair['A'] ? 'H' : ($fair['D'] >= $fair['A'] ? 'D' : 'A');
        $over = $pO === null ? null : $pO >= 0.5;
        $both = $pY === null ? null : $pY >= 0.5;
        [$lh, $la] = self::fit($fair['H'], $fair['A'], $pO ?? 0.5);
        $g = self::grid($lh, $la);
        $cells = [];
        for ($i = 0; $i < 8; $i++) {
            for ($j = 0; $j < 8; $j++) {
                $cells[] = [$g[$i][$j], $i, $j];
            }
        }
        usort($cells, fn ($a, $b) => [$b[0], $a[1], $a[2]] <=> [$a[0], $b[1], $b[2]]);
        $res = fn ($i, $j) => $i > $j ? 'H' : ($i < $j ? 'A' : 'D');
        foreach ([3, 2, 1] as $level) {
            foreach ($cells as [$p, $i, $j]) {
                if ($res($i, $j) === $result
                    && ($level < 2 || $both === null || ($i > 0 && $j > 0) === $both)
                    && ($level < 3 || $over === null || ($i + $j > 2.5) === $over)) {
                    return [[$i, $j], self::js($p * 10000) / 100];
                }
            }
        }

        return [[1, 0], 0.0];
    }

    private static function side($v): ?array
    {
        if (! is_array($v) || ! isset($v['n'], $v['gf'], $v['ga']) || $v['n'] < 0 || $v['gf'] < 0 || $v['ga'] < 0) {
            return null;
        }

        return ['n' => (float) $v['n'], 'gf' => (float) $v['gf'], 'ga' => (float) $v['ga']];
    }

    /** Patch 31 rule G; null when it does not hold. */
    private static function ruleG(array $fair, ?array $ft): ?array
    {
        $t = $ft['t'] ?? null;
        if (! is_array($t) || ! is_array($ft['h'] ?? null) || ! is_array($ft['a'] ?? null)) {
            return null;
        }
        foreach (['hp', 'hn', 'ap', 'an'] as $k) {
            if (! is_numeric($t[$k] ?? null)) {
                return null;
            }
        }
        if ($t['hn'] < 5 || $t['an'] < 5 || abs($t['hp'] - $t['ap']) > 3) {
            return null;
        }
        if (max($fair['H'], $fair['A']) - $fair['D'] > 0.10 + 1e-9) {
            return null;
        }
        $hs = self::side($ft['h']['s'] ?? null);
        $as = self::side($ft['a']['s'] ?? null);
        if (! $hs || ! $as || $hs['n'] < 3 || $as['n'] < 3) {
            return null;
        }
        $lh = ($hs['gf'] / $hs['n'] + $as['ga'] / $as['n']) / 2;
        $la = ($as['gf'] / $as['n'] + $hs['ga'] / $hs['n']) / 2;
        $pd = 0.0;
        $ph = exp(-$lh);
        $pa = exp(-$la);
        for ($k = 0; $k <= 10; $k++) {
            $pd += $ph * $pa;
            $ph = $ph * $lh / ($k + 1);
            $pa = $pa * $la / ($k + 1);
        }
        if ($pd < self::RULE_G_DRAW - 1e-9) {
            return null;
        }

        return ['side' => $fair['H'] >= $fair['A'] ? 'H' : 'A', 'pd' => $pd];
    }

    /** Patch 41: a cup's tournament window becomes each team's last 6 there (from game 4). */
    public static function ps41Ft(?array $ft): ?array
    {
        if (! is_array($ft) || ($ft['k'] ?? null) !== 'cup' || ! is_array($ft['h'] ?? null) || ! is_array($ft['a'] ?? null)) {
            return $ft;
        }
        $ho = self::side($ft['h']['o'] ?? null);
        $ao = self::side($ft['a']['o'] ?? null);
        $hc = self::side($ft['h']['c'] ?? null);
        $ac = self::side($ft['a']['c'] ?? null);
        if (! $ho || ! $ao || ! $hc || ! $ac || $hc['n'] < 3 || $ac['n'] < 3 || $ho['n'] < 3 || $ao['n'] < 3) {
            return $ft;
        }
        $ft['h']['c'] = $ft['h']['o'];
        $ft['a']['c'] = $ft['a']['o'];

        return $ft;
    }

    /** Patch 35 windows: cups their tournament games (3+ each); leagues season home / away (3+ each), else the last 6 (3+ each). */
    public static function averages(?array $ft): ?array
    {
        if (! is_array($ft) || ! is_array($ft['h'] ?? null) || ! is_array($ft['a'] ?? null)) {
            return null;
        }
        $from = fn ($h, $a, $src) => [
            'src' => $src,
            'h' => ($h['gf'] / $h['n'] + $a['ga'] / $a['n']) / 2,
            'a' => ($a['gf'] / $a['n'] + $h['ga'] / $h['n']) / 2,
            'n' => [(int) $h['n'], (int) $a['n']],
        ];
        if (($ft['k'] ?? null) === 'cup') {
            $hc = self::side($ft['h']['c'] ?? null);
            $ac = self::side($ft['a']['c'] ?? null);

            return $hc && $ac && $hc['n'] >= 3 && $ac['n'] >= 3 ? $from($hc, $ac, 'cup') : null;
        }
        $hs = self::side($ft['h']['s'] ?? null);
        $as = self::side($ft['a']['s'] ?? null);
        if ($hs && $as && $hs['n'] >= 3 && $as['n'] >= 3) {
            return $from($hs, $as, 'season');
        }
        $ho = self::side($ft['h']['o'] ?? null);
        $ao = self::side($ft['a']['o'] ?? null);
        if ($ho && $ao && $ho['n'] >= 3 && $ao['n'] >= 3) {
            return $from($ho, $ao, 'last6');
        }

        return null;
    }

    private static function round30(float $v): int
    {
        return (int) floor($v + 0.5 + 1e-9);
    }

    /** Patch 38: X only within 0.15 with the goals shared evenly, else the higher average; and the side Double Chance leans to. */
    public static function ps38Result(float $h, float $a, ?array $fair): array
    {
        $level = self::round30($h + $a) % 2 === 0;
        $fav = $fair ? ($fair['H'] >= $fair['A'] ? 'H' : 'A') : 'H';
        $side = $h > $a + 1e-9 ? 'H' : ($a > $h + 1e-9 ? 'A' : $fav);
        $draw = $level && abs($h - $a) <= self::DRAW_GAP_38 + 1e-9;

        return ['result' => $draw ? 'D' : $side, 'side' => $side, 'level' => $level];
    }

    /** Patch 35: the score from the two averages keeping the tipped result. */
    public static function make(float $h, float $a, string $result): array
    {
        $sum = $h + $a;
        $total = self::round30($sum);
        if ($result === 'D') {
            $g = $total % 2 === 0 ? intdiv($total, 2) : self::round30($sum / 2);

            return [$g, $g];
        }
        $total = max($total, 1);
        $mine = $result === 'H' ? $h : $a;
        $share = $sum > 0 ? ($total * $mine) / $sum : $total / 2;
        $k = intdiv($total, 2) + 1;
        for ($c = $k + 1; $c <= $total; $c++) {
            if (abs($c - $share) < abs($k - $share) - 1e-12) {
                $k = $c;
            }
        }

        return $result === 'H' ? [$k, $total - $k] : [$total - $k, $k];
    }

    /** Patch 39: a straight win in place of Double Chance on "All". */
    public static function straight39(string $result, int $margin, ?float $homeOdds): bool
    {
        if ($margin >= 3) {
            return true;
        }

        return $result === 'H' && $margin === 2 && $homeOdds !== null && $homeOdds < self::HOME_ODDS_39 - 1e-9;
    }
}
