<?php

namespace App\Console\Commands;

use App\Models\League;
use App\Services\FootyStatsClient;
use App\Services\FootyStatsImporter;
use App\Services\WebCache;
use Illuminate\Console\Command;
use Throwable;

class LeagueLogos extends Command
{
    protected $signature = 'fp:league-logos {--all : Fetch again for leagues that already have a logo}';

    protected $description = 'Save each active league\'s logo from FootyStats (shown in place of the text badge)';

    public function handle(FootyStatsClient $client): int
    {
        $leagues = League::where('is_active', true)->whereNotNull('footystats_season_id')
            ->when(! $this->option('all'), fn ($q) => $q->whereNull('image'))
            ->orderBy('sort_order')->get();
        $saved = 0;
        $missing = [];
        foreach ($leagues as $league) {
            try {
                $image = $client->leagueSeason((int) $league->footystats_season_id)['image'] ?? null;
            } catch (Throwable $e) {
                $this->warn("{$league->code}: ".$e->getMessage());

                continue;
            }
            if (is_string($image) && trim($image) !== '') {
                $league->update(['image' => FootyStatsImporter::image(trim($image))]);
                $saved++;
            } else {
                $missing[] = $league->code;
            }
        }
        if ($saved) {
            WebCache::flush('logos');
        }
        $this->info("Logos saved for {$saved} of {$leagues->count()} leagues".($missing ? '; no logo at FootyStats for '.implode(', ', $missing) : ''));

        return self::SUCCESS;
    }
}
