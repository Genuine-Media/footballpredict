<?php

namespace App\Console\Commands;

use App\Models\JobRun;
use App\Services\PredictionService;
use App\Services\WebCache;
use Illuminate\Console\Command;

class Predict extends Command
{
    protected $signature = 'fp:predict {--days= : Days ahead (default 3)}';

    protected $description = 'Run the BetGenuine engine for fixtures not yet started and not locked';

    public function handle(PredictionService $service): int
    {
        $r = JobRun::track('predict', fn () => $service->run($this->option('days') ? (int) $this->option('days') : null));
        $this->info("Predicted {$r['predicted']} fixtures, skipped {$r['skipped']} (fewer than 2 games, game week 1–2, or no data)");
        WebCache::flush('predict');

        return self::SUCCESS;
    }
}
