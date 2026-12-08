<?php

namespace App\Console\Commands;

use App\Models\JobRun;
use App\Services\FootyStatsImporter;
use App\Services\PageRules;
use App\Services\ResultsService;
use App\Services\WebCache;
use Illuminate\Console\Command;

class Settle extends Command
{
    protected $signature = 'fp:settle {--no-import : Settle from stored scores only}';

    protected $description = 'Import FootyStats full-time scores for yesterday and today, settle picks and slips, recompute hit rates';

    public function handle(FootyStatsImporter $importer, ResultsService $results): int
    {
        if (! $this->option('no-import')) {
            $today = PageRules::today();
            JobRun::track('import', fn () => $importer->importDates([$today->copy()->subDay()->toDateString(), $today->toDateString()]).' matches');
        }
        $n = JobRun::track('settle', fn () => $results->settle());
        $this->info("Settled {$n['predictions']} predictions, {$n['void']} void, {$n['slips']} slips");
        if ($n['predictions'] || $n['slips'] || $n['void']) {
            WebCache::flush('settle');
        }

        return self::SUCCESS;
    }
}
