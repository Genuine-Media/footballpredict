<?php

namespace App\Console\Commands;

use App\Models\JobRun;
use App\Services\PageRules;
use App\Services\SlipService;
use App\Services\WebCache;
use Illuminate\Console\Command;

class BuildSlips extends Command
{
    protected $signature = 'fp:build-slips {--date= : YYYY-MM-DD (default today, Lagos)} {--rebuild : Rebuild slips whose legs have not kicked off}';

    protected $description = 'Build and freeze the day\'s slips';

    public function handle(SlipService $slips): int
    {
        $date = $this->option('date') ?: PageRules::today()->toDateString();
        $report = JobRun::track('build-slips', fn () => $slips->buildFor($date, (bool) $this->option('rebuild')));
        foreach ($report as $type => $status) {
            $this->line(str_pad($type, 12).$status);
        }
        WebCache::flush('slips');

        return self::SUCCESS;
    }
}
