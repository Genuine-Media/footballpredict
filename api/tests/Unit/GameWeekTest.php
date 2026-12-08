<?php

namespace Tests\Unit;

use App\Services\FootyStatsImporter;
use PHPUnit\Framework\TestCase;

/** The game week as BetGenuine reads it: FootyStats' corrected week first. */
class GameWeekTest extends TestCase
{
    public function test_revised_game_week_wins(): void
    {
        $this->assertSame(6, FootyStatsImporter::gameWeek(['game_week' => 1, 'revised_game_week' => 6])); // Arsenal v Real Madrid, 9 Dec 2026
        $this->assertSame(6, FootyStatsImporter::gameWeek(['game_week' => 6, 'revised_game_week' => -1]));
        $this->assertSame(13, FootyStatsImporter::gameWeek(['game_week' => '13']));
        $this->assertNull(FootyStatsImporter::gameWeek(['game_week' => 0, 'revised_game_week' => -1]));
        $this->assertNull(FootyStatsImporter::gameWeek([]));
    }
}
