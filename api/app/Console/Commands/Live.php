<?php

namespace App\Console\Commands;

use App\Services\LiveScoreService;
use App\Services\WebCache;
use Illuminate\Console\Command;

class Live extends Command
{
    protected $signature = 'fp:live';

    protected $description = 'In-play scores from API-Football (display only)';

    public function handle(LiveScoreService $live): int
    {
        $n = $live->run();
        if ($n) {
            $this->info("{$n} live fixtures updated");
        }

        return self::SUCCESS;
    }
}
