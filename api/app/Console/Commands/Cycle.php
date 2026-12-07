<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class Cycle extends Command
{
    protected $signature = 'fp:cycle';

    protected $description = 'The 2-hourly cycle: import from FootyStats, then run the engine';

    public function handle(): int
    {
        $this->call('fp:import');
        $this->call('fp:predict');

        return self::SUCCESS;
    }
}
