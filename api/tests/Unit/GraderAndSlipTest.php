<?php

namespace Tests\Unit;

use App\Engine\Grader;
use App\Engine\SlipBuilder;
use PHPUnit\Framework\TestCase;

class GraderAndSlipTest extends TestCase
{
    public function test_markets(): void
    {
        $this->assertSame('won', Grader::grade('MAIN', '1', 2, 1));
        $this->assertSame('lost', Grader::grade('MAIN', '1', 1, 1));
        $this->assertSame('won', Grader::grade('MAIN', 'X2', 1, 1));
        $this->assertSame('won', Grader::grade('DC', '12', 0, 3));
        $this->assertSame('lost', Grader::grade('DC', '12', 2, 2));
        $this->assertSame('won', Grader::grade('OU25', 'O', 2, 1));
        $this->assertSame('lost', Grader::grade('OU25', 'U', 2, 1));
        $this->assertSame('won', Grader::grade('BTTS', 'NG', 0, 0));
        $this->assertSame('won', Grader::grade('BTTS', 'GG', 1, 2));
        $this->assertSame('won', Grader::grade('CS', '2-1', 2, 1));
        $this->assertSame('lost', Grader::grade('CS', '2-1', 1, 2));
        $this->assertSame('won', Grader::grade('FAV', '2', 0, 1));
    }

    public function test_slip_result(): void
    {
        $this->assertSame('won', Grader::slip(['won', 'void', 'won']));
        $this->assertSame('lost', Grader::slip(['won', 'lost', null]));
        $this->assertNull(Grader::slip(['won', null]));
        $this->assertSame('void', Grader::slip(['void']));
    }

    private function p(int $id, float $odds, int $rating = 3, float $gap = 1.5, ?int $fixture = null): array
    {
        return ['id' => $id, 'fixture_id' => $fixture ?? $id, 'rating' => $rating, 'gap' => $gap, 'odds' => $odds, 'kickoff' => 1000 + $id];
    }

    public function test_builder_adds_in_order_and_skips_overshoots(): void
    {
        $pool = [$this->p(1, 1.40), $this->p(2, 1.80), $this->p(3, 1.45), $this->p(4, 1.30)];
        $legs = SlipBuilder::build($pool, ['min' => 1.90, 'max' => 2.20, 'legs' => [2, 3]]);
        // 1.40 → (1.40×1.80 = 2.52 too high, skip) → ×1.45 = 2.03 in range
        $this->assertSame([1, 3], array_column($legs, 'id'));
        $this->assertSame(2.03, SlipBuilder::totalOdds($legs));
    }

    public function test_builder_one_leg_per_fixture_and_none_when_impossible(): void
    {
        $pool = [$this->p(1, 1.40, 3, 1.5, 9), $this->p(2, 1.45, 3, 1.5, 9)];
        $this->assertNull(SlipBuilder::build($pool, ['min' => 1.90, 'max' => 2.20, 'legs' => [2, 3]]));
    }

    public function test_builder_tries_further_down_the_list(): void
    {
        // 1.80 alone is short and nothing fits with it; starting at the next pick works
        $pool = [$this->p(1, 1.80), $this->p(2, 1.45), $this->p(3, 1.40)];
        $legs = SlipBuilder::build($pool, ['min' => 1.90, 'max' => 2.20, 'legs' => [2, 3]]);
        $this->assertSame([2, 3], array_column($legs, 'id'));
    }

    public function test_sort_pool(): void
    {
        $sorted = SlipBuilder::sortPool([$this->p(1, 1.5, 3, 1.5), $this->p(2, 1.5, 4, 0.2), $this->p(3, 1.5, 3, 1.9)]);
        $this->assertSame([2, 3, 1], array_column($sorted, 'id'));
    }
}
