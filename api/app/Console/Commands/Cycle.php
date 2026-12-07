<?php

namespace App\Console\Commands;

use App\Models\JobRun;
use App\Models\Setting;
use Illuminate\Console\Command;

class Cycle extends Command
{
    protected $signature = 'fp:cycle {--force : Run even if the last refresh was recent}';

    protected $description = 'Import from FootyStats, then run the engine (every 1, 2 or 4 hours, set in admin Settings)';

    public function handle(): int
    {
        $hours = max(1, (int) Setting::get('refresh_hours', 2));
        // the settle job also imports today's results; only a full cycle counts here
        $lastCycle = JobRun::lastOk('predict');
        if (! $this->option('force') && $lastCycle && $lastCycle->gt(now()->subHours($hours)->addMinutes(5))) {
            $this->line("Skipped: last refresh {$lastCycle->diffForHumans()}, refreshing every {$hours} h.");

            return self::SUCCESS;
        }
        $this->call('fp:import');
        $this->call('fp:predict');

        return self::SUCCESS;
    }
}
