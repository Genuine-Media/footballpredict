<?php

namespace App\Console\Commands;

use App\Models\JobRun;
use App\Services\StatsService;
use Illuminate\Console\Command;

class Stats extends Command
{
    protected $signature = 'fp:stats';

    protected $description = 'Recompute league and team statistics from stored results';

    public function handle(StatsService $stats): int
    {
        $n = JobRun::track('stats', fn () => $stats->run());
        $this->info("Statistics updated for {$n} leagues");

        return self::SUCCESS;
    }
}
