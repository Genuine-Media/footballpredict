<?php

namespace Tests\Unit;

use App\Engine\BetGenuinePpgModel as M;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class BetGenuinePpgModelTest extends TestCase
{
    private function run2(array $h, array $a): ?array
    {
        return (new M)->predict($h, $a);
    }

    public function test_needs_two_matches_each(): void
    {
        $this->assertNull($this->run2(['W'], ['W', 'L']));
        $this->assertNotNull($this->run2(['W', 'W'], ['L', 'L']));
    }

    public function test_only_last_six_count(): void
    {
        $out = $this->run2(['W', 'W', 'W', 'W', 'W', 'W', 'L', 'L'], ['L', 'L', 'L', 'L', 'L', 'L']);
        $this->assertSame(3.0, $out['home_ppg']);
        $this->assertSame(0.0, $out['away_ppg']);
    }

    public function test_ppg_rounds_to_two_decimals(): void
    {
        $this->assertSame(117, M::ppgCents(['W', 'W', 'D', 'L', 'L', 'L'])); // 7/6
        $this->assertSame(83, M::ppgCents(['D', 'D', 'D', 'D', 'D', 'L'])); // 5/6
    }

    public static function gaps(): array
    {
        // gap in hundredths, home stronger? → tip, rating
        return [
            [0, true, 'X', 1], [24, true, 'X', 1],
            [25, true, '1X', 1], [49, false, 'X2', 1],
            [50, true, '1', 1], [75, false, '2', 1],
            [76, true, '1', 2], [149, true, '1', 2],
            [150, false, '2', 3], [199, true, '1', 3],
            [200, true, '1', 4], [300, false, '2', 4],
        ];
    }

    #[DataProvider('gaps')]
    public function test_main_tip_by_gap(int $gap, bool $home, string $tip, int $rating): void
    {
        $this->assertSame([$tip, $rating], M::mainTip($gap, $home));
    }

    public function test_home_is_stronger_on_a_tie(): void
    {
        $out = $this->run2(['W', 'D', 'L'], ['D', 'W', 'L']);
        $this->assertSame('home', $out['stronger']);
        $this->assertSame('X', $out['main']['selection']);
    }

    public function test_score_from_ppg_and_stronger_side_ahead(): void
    {
        // home 3.00 → 3 goals, away 0.00 → 0 goals
        $out = $this->run2(array_fill(0, 6, 'W'), array_fill(0, 6, 'L'));
        $this->assertSame('3-0', $out['score']);
        $this->assertSame('O', $out['ou25']['selection']);
        $this->assertSame('NG', $out['btts']['selection']);
        $this->assertSame(['selection' => '1', 'rating' => 4], $out['main']);
        $this->assertSame('1X', $out['dc']['selection']); // gap > 1.00 → stronger side

        // home 1.50 (1 goal) vs away 1.17 (1 goal), gap 0.33: stronger side gets +1 → 2-1
        $out = $this->run2(['W', 'W', 'W', 'L', 'L', 'L'], ['W', 'W', 'D', 'L', 'L', 'L']);
        $this->assertSame(0.33, $out['gap']);
        $this->assertSame('2-1', $out['score']);
        $this->assertSame('1X', $out['main']['selection']);
    }

    public function test_close_gap_pushes_score_towards_a_draw(): void
    {
        // home 1.67 (2 goals) vs away 1.50 (1 goal), gap 0.17 → away +1 → 2-2
        $out = $this->run2(['W', 'W', 'W', 'D', 'L', 'L'], ['W', 'W', 'W', 'L', 'L', 'L']);
        $this->assertSame(0.17, $out['gap']);
        $this->assertSame('2-2', $out['score']);
        $this->assertSame('X', $out['main']['selection']);
        $this->assertSame('GG', $out['btts']['selection']);
    }

    public function test_double_chance_market(): void
    {
        // gap 0.67 → 12
        $out = $this->run2(['W', 'W', 'W', 'W', 'L', 'L'], ['W', 'W', 'D', 'D', 'L', 'L']);
        $this->assertSame(0.67, $out['gap']);
        $this->assertSame('12', $out['dc']['selection']);
        $this->assertSame(1, $out['dc']['rating']);
    }

    public function test_goal_market_ratings(): void
    {
        $this->assertSame(4, M::ggRating(220, 220));
        $this->assertSame(3, M::ggRating(160, 160));
        $this->assertSame(2, M::ggRating(80, 160));
        $this->assertSame(1, M::ggRating(70, 250));

        $this->assertSame(4, M::ngRating(20, 30));
        $this->assertSame(3, M::ngRating(60, 0));
        $this->assertSame(2, M::ngRating(60, 200));
        $this->assertSame(1, M::ngRating(100, 100));

        $this->assertSame(4, M::overRating(200, 200));
        $this->assertSame(3, M::overRating(120, 200));
        $this->assertSame(2, M::overRating(40, 200));
        $this->assertSame(1, M::overRating(100, 100));

        $this->assertSame(4, M::underRating(40, 50 - 1));
        $this->assertSame(3, M::underRating(70, 70));
        $this->assertSame(2, M::underRating(150, 70));
        $this->assertSame(1, M::underRating(200, 100));
    }
}
