<?php

namespace Database\Seeders;

use App\Models\Fixture;
use App\Services\FootyStatsImporter;
use App\Services\PageRules;
use App\Services\PredictionService;
use App\Services\ResultsService;
use App\Services\SlipService;
use App\Services\StatsService;
use App\Support\DemoData;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Local preview data only: php artisan db:seed --class=DemoSeeder
 * Fills the database with made-up fixtures, results and odds, then runs the
 * real engine, slips, freezing and settlement over them.
 */
class DemoSeeder extends Seeder
{
    public function run(FootyStatsImporter $importer, PredictionService $predict, StatsService $stats, SlipService $slips, ResultsService $results): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('DemoSeeder is for local development only.');
        }

        // Teach the engine about the past three days too, so Results and hit rates have data.
        $this->command?->info('Importing demo seasons…');
        (new DemoData)->seed($importer);
        $stats->run();

        $this->command?->info('Running the engine…');
        $predict->run(7);
        // the last three days, as if they had been predicted before kick-off
        $today = PageRules::today();
        [$from] = PageRules::dayBounds($today->copy()->subDays(3));
        Fixture::with('odds')->whereBetween('kickoff_at', [$from, now()])->get()->each(fn ($f) => $predict->predictFixture($f));
        foreach ([3, 2, 1] as $d) {
            $date = $today->copy()->subDays($d)->toDateString();
            $slips->buildFor($date, false, true);
            $results->freezeDate($date);
        }

        // Two matches in play, to show live rows.
        Fixture::where('status', 'scheduled')->where('kickoff_at', '>', now()->subHours(1))->orderBy('kickoff_at')->limit(2)->get()
            ->each(fn ($f, $i) => $f->update(['status' => 'live', 'live_home' => 1, 'live_away' => $i, 'live_minute' => $i ? "67'" : "34'", 'live_status' => $i ? '2H' : '1H', 'kickoff_at' => now()->subMinutes($i ? 70 : 35)]));

        $this->command?->info('Building slips…');
        $slips->buildFor($today->toDateString());
        $results->freeze();
        $results->settle();
    }
}
