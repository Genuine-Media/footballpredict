<?php

namespace Tests\Unit;

use App\Engine\BetGenuineSiteModel as M;
use PHPUnit\Framework\TestCase;

/** BetGenuine's site model (bg-pick-rules.ts, release bg-ps41) ported to PHP. */
class BetGenuineSiteModelTest extends TestCase
{
    public function test_matches_betgenuines_own_code_on_reference_matches(): void
    {
        $data = json_decode(file_get_contents(__DIR__.'/../Fixtures/bg-site-model-cases.json'), true);
        $model = new M;
        foreach ($data['cases'] as $i => $c) {
            $r = $model->predict($c['odds'], $c['ft']);
            $this->assertNotNull($r, "case {$i}");
            $this->assertSame($c['source'], $r['source'], "case {$i} source");
            $this->assertSame([$c['expect']['main'][0], round($c['expect']['main'][1], 2)], [$r['main'][0], round($r['main'][1], 2)], "case {$i} All tip");
            $this->assertSame([$c['expect']['dc'][0], round($c['expect']['dc'][1], 2)], [$r['dc'][0], round($r['dc'][1], 2)], "case {$i} double chance");
            $this->assertSame([$c['expect']['cs'][0], round($c['expect']['cs'][1], 2)], [$r['cs'][0], round($r['cs'][1], 2)], "case {$i} correct score");
            $this->assertEqualsWithDelta($c['expect']['x'], $r['probs']['1x2'], 0.001, "case {$i} 1X2 %");
        }
    }

    private function ft(array $hs, array $as, string $k = 'league'): array
    {
        $z = ['n' => 0, 'gf' => 0, 'ga' => 0];
        $side = fn ($s) => ['v' => $z, 'a' => $z, 's' => $s, 'o' => $z, 'c' => $z];

        return ['h' => $side($hs), 'a' => $side($as), 't' => ['hp' => 20, 'hn' => 10, 'ap' => 12, 'an' => 10], 'k' => $k];
    }

    public function test_the_owners_rules_by_hand(): void
    {
        $m = new M;
        // checked against BetGenuine's own code (same answers)
        $odds = ['1X2' => ['1' => 1.30, 'X' => 5.0, '2' => 9.0], 'DC' => ['1X' => 1.05, '12' => 1.15, 'X2' => 3.2],
            'OU25' => ['O' => 1.7, 'U' => 2.1], 'BTTS' => ['GG' => 1.85, 'NG' => 1.9]];

        // averages 2.0 - 0.75 (home: (2.4 + 1.6) / 2, away: (0.6 + 0.9) / 2): 2.75 → 3 goals, home ahead 2-1 → 1X2 "1",
        // a one-goal win → Double Chance the likelier of 1X and 12; "All" the straight 1 (price favourite 65%+)
        $r = $m->predict($odds, $this->ft(['n' => 5, 'gf' => 12, 'ga' => 3], ['n' => 5, 'gf' => 3, 'ga' => 8]));
        $this->assertSame(['season', '1', '2-1', 'O', 'GG', '1', 76.02, '1X'], [$r['source'], $r['code'], $r['cs'][0], $r['ou25'][0], $r['btts'][0], $r['main'][0], $r['main'][1], $r['dc'][0]]);
        $this->assertSame(100.0, round(array_sum($r['probs']['1x2']), 1));

        // averages within 0.15 and an even number of goals: a draw, "All" never X (X + the favourite)
        $r = $m->predict($odds, $this->ft(['n' => 4, 'gf' => 4, 'ga' => 4], ['n' => 4, 'gf' => 4, 'ga' => 4]));
        $this->assertSame(['X', '1-1', '1X'], [$r['code'], $r['cs'][0], $r['main'][0]]);

        // the away side's higher average wins against the price favourite (with its own, lower chance);
        // a 3-goal win is a straight tip on "All"
        $r = $m->predict($odds, $this->ft(['n' => 4, 'gf' => 0, 'ga' => 12], ['n' => 4, 'gf' => 12, 'ga' => 0]));
        $this->assertSame(['2', '0-3', '2', 8.05, 'X2'], [$r['code'], $r['cs'][0], $r['main'][0], $r['main'][1], $r['dc'][0]]);

        // too few games: the bookmaker's favourite and the score from its prices
        $r = $m->predict($odds, $this->ft(['n' => 2, 'gf' => 2, 'ga' => 2], ['n' => 2, 'gf' => 2, 'ga' => 2]));
        $this->assertSame(['odds', '1'], [$r['source'], $r['code']]);

        // no 1X2 prices: nothing (the server engine's own tips stay)
        $this->assertNull($m->predict(['OU25' => ['O' => 1.8, 'U' => 2.0]], null));
    }

    public function test_rating_follows_the_tips_price(): void
    {
        $this->assertSame([3, 3, 2, 2, 1, null], [M::rating(1.2), M::rating(1.5), M::rating(1.51), M::rating(2.2), M::rating(2.21), M::rating(null)]);
    }
}
