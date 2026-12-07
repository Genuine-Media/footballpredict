<?php

namespace App\Console\Commands;

use App\Models\JobRun;
use App\Models\League;
use App\Models\Season;
use App\Services\FootyStatsImporter;
use App\Services\PageRules;
use Illuminate\Console\Command;

class Import extends Command
{
    protected $signature = 'fp:import
        {--full : Import whole current seasons (results and fixtures), not just the next days}
        {--backfill=0 : Also import this many previous seasons per league (for head-to-head)}
        {--league= : Only this league code}';

    protected $description = 'Import fixtures, odds and results from FootyStats';

    public function handle(FootyStatsImporter $importer): int
    {
        $leagues = League::where('is_active', true)->when($this->option('league'), fn ($q, $c) => $q->where('code', strtoupper($c)))->get();

        if ($this->option('full') || $this->option('backfill')) {
            $back = (int) $this->option('backfill');
            JobRun::track('import-full', function () use ($leagues, $importer, $back) {
                $total = 0;
                foreach ($leagues as $league) {
                    $seasons = Season::where('league_id', $league->id)->orderByDesc('year')->limit(1 + $back)->get();
                    if ($seasons->isEmpty()) {
                        $this->warn("{$league->code}: no season yet, run fp:sync-leagues");
                    }
                    foreach ($seasons as $season) {
                        $n = $importer->importSeason($season);
                        $total += $n;
                        $this->line("{$league->code} {$season->label}: {$n} matches");
                    }
                }

                return "{$total} matches";
            });
        }

        // The 2-hourly refresh: yesterday (late results) to three days ahead.
        $today = PageRules::today();
        $dates = collect(range(-1, (int) config('footballpredict.footystats.days_ahead', 3)))
            ->map(fn ($i) => $today->copy()->addDays($i)->toDateString())->all();
        $n = JobRun::track('import', fn () => $importer->importDates($dates).' matches');
        $this->info("Imported {$n} for ".implode(', ', $dates));

        return self::SUCCESS;
    }
}
