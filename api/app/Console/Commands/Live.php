<?php

namespace App\Console\Commands;

use App\Models\JobRun;
use App\Services\FootyStatsImporter;
use App\Services\LiveScoreService;
use App\Services\ResultsService;
use App\Services\WebCache;
use Illuminate\Console\Command;

class Live extends Command
{
    protected $signature = 'fp:live';

    protected $description = 'In-play scores from API-Football; matches that end are graded straight away';

    public function handle(LiveScoreService $live, FootyStatsImporter $footystats, ResultsService $results): int
    {
        $n = $live->run();
        if ($n) {
            $this->info("{$n} live fixtures updated");
        }
        // past full time with no result from the live feed: ask FootyStats for those matches directly
        $late = config('footballpredict.footystats.key') ? $footystats->checkOverdue() : 0;
        $ended = $live->ended + $late;
        if ($ended) {
            // grade those matches' tips and slips now, not at the next 15-minute import
            $s = JobRun::track('settle', fn () => $results->settle());
            $this->info("{$ended} matches ended: settled {$s['predictions']} predictions, {$s['slips']} slips");
            WebCache::flush('settle');
        }

        return self::SUCCESS;
    }
}
