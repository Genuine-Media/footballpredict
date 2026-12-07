<?php

namespace App\Console\Commands;

use App\Models\League;
use App\Models\JobRun;
use App\Services\FootyStatsImporter;
use Illuminate\Console\Command;

class SyncLeagues extends Command
{
    protected $signature = 'fp:sync-leagues {--set=* : Set a season by hand, CODE:SEASONID (e.g. NGA:12345)}';

    protected $description = 'Match our leagues to the leagues chosen in FootyStats and record their seasons';

    public function handle(FootyStatsImporter $importer): int
    {
        $importer->seedLeagues();
        foreach ($this->option('set') as $set) {
            [$code, $id] = array_pad(explode(':', $set), 2, null);
            $league = League::where('code', strtoupper((string) $code))->first();
            if (! $league || ! ctype_digit((string) $id)) {
                $this->error("Bad --set value {$set}");

                return self::FAILURE;
            }
            $importer->setSeason($league, (int) $id);
            $this->info("{$league->code} season set to {$id}");
        }
        if ($this->option('set')) {
            return self::SUCCESS;
        }
        foreach (JobRun::track('sync-leagues', fn () => $importer->syncLeagues()) as $line) {
            $this->line($line);
        }

        return self::SUCCESS;
    }
}
