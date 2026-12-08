<?php

namespace App\Console\Commands;

use App\Models\JobRun;
use App\Services\LiveScoreService;
use App\Services\ResultsService;
use App\Services\WebCache;
use Illuminate\Console\Command;

class Live extends Command
{
    protected $signature = 'fp:live';

    protected $description = 'In-play scores from API-Football; matches that end are graded straight away';

    public function handle(LiveScoreService $live, ResultsService $results): int
    {
        $n = $live->run();
        if ($n) {
            $this->info("{$n} live fixtures updated");
        }
        if ($live->ended) {
            // the final whistle: grade those matches' tips and slips now, not at the next FootyStats import
            $s = JobRun::track('settle', fn () => $results->settle());
            $this->info("{$live->ended} matches ended: settled {$s['predictions']} predictions, {$s['slips']} slips");
            WebCache::flush('settle');
        }

        return self::SUCCESS;
    }
}
