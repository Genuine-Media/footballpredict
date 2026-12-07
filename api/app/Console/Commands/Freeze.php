<?php

namespace App\Console\Commands;

use App\Models\JobRun;
use App\Services\ResultsService;
use Illuminate\Console\Command;

class Freeze extends Command
{
    protected $signature = 'fp:freeze';

    protected $description = 'Lock tips and record page picks for fixtures kicking off within the lock window';

    public function handle(ResultsService $results): int
    {
        $n = JobRun::track('freeze', fn () => $results->freeze());
        $this->info("{$n} page picks recorded");

        return self::SUCCESS;
    }
}
