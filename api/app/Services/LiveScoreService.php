<?php

namespace App\Services;

use App\Models\Fixture;
use App\Models\Team;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * In-play scores from API-Football, for display only. Grading always waits
 * for the FootyStats full-time result, as on BetGenuine.
 */
class LiveScoreService
{
    private const IN_PLAY = ['1H', 'HT', '2H', 'ET', 'BT', 'P', 'SUSP', 'INT', 'LIVE'];

    private const ENDED = ['FT', 'AET', 'PEN'];

    /** Fixtures that could be in play now. */
    public function candidates(): Collection
    {
        return Fixture::with(['home', 'away'])
            ->whereIn('status', ['scheduled', 'live'])
            ->whereBetween('kickoff_at', [now()->subMinutes(170), now()->addMinutes(5)])
            ->get();
    }

    public function run(): int
    {
        $ours = $this->candidates();
        if ($ours->isEmpty() || ! config('footballpredict.api_football.key')) {
            return 0;
        }
        $res = Http::baseUrl(config('footballpredict.api_football.base_url'))
            ->withHeaders(['x-apisports-key' => config('footballpredict.api_football.key')])
            ->timeout(20)->get('/fixtures', ['live' => 'all']);
        $live = collect($res->json('response') ?? []);

        $updated = 0;
        $seen = [];
        foreach ($live as $row) {
            $fixture = $this->match($row, $ours);
            if (! $fixture) {
                continue;
            }
            $seen[] = $fixture->id;
            $this->apply($fixture, $row);
            $updated++;
        }

        // Games we showed as live that left the live list: ask for their final state once.
        foreach ($ours->where('status', 'live')->whereNotIn('id', $seen) as $fixture) {
            if (! $fixture->api_football_id || in_array($fixture->live_status, self::ENDED, true)) {
                continue;
            }
            $one = Http::baseUrl(config('footballpredict.api_football.base_url'))
                ->withHeaders(['x-apisports-key' => config('footballpredict.api_football.key')])
                ->timeout(20)->get('/fixtures', ['id' => $fixture->api_football_id])->json('response.0');
            if ($one) {
                $this->apply($fixture, $one);
                $updated++;
            }
        }

        return $updated;
    }

    public function apply(Fixture $fixture, array $row): void
    {
        $short = $row['fixture']['status']['short'] ?? null;
        $elapsed = $row['fixture']['status']['elapsed'] ?? null;
        $extra = $row['fixture']['status']['extra'] ?? null;
        $minute = match (true) {
            $short === 'HT' => 'HT',
            in_array($short, self::ENDED, true) => 'FT',
            $elapsed !== null => $elapsed.($extra ? '+'.$extra : '')."'",
            default => null,
        };
        $fixture->update([
            'api_football_id' => $row['fixture']['id'] ?? $fixture->api_football_id,
            'status' => in_array($short, ['PST', 'CANC', 'ABD'], true) ? $fixture->status : 'live',
            'live_home' => $row['goals']['home'] ?? null,
            'live_away' => $row['goals']['away'] ?? null,
            'live_minute' => $minute,
            'live_status' => $short,
            'live_updated_at' => now(),
        ]);
    }

    /** Our fixture for an API-Football row: by stored id, else kick-off within 20 minutes and both team names alike. */
    public function match(array $row, Collection $ours): ?Fixture
    {
        $id = $row['fixture']['id'] ?? null;
        if ($id && ($f = $ours->firstWhere('api_football_id', $id))) {
            return $f;
        }
        $kick = isset($row['fixture']['timestamp']) ? Carbon::createFromTimestampUTC($row['fixture']['timestamp']) : null;
        $h = $row['teams']['home']['name'] ?? '';
        $a = $row['teams']['away']['name'] ?? '';
        foreach ($ours as $f) {
            if ($kick && abs($f->kickoff_at->diffInMinutes($kick, true)) > 20) {
                continue;
            }
            if (self::same($f->home->name, $h) && self::same($f->away->name, $a)) {
                Team::whereKey($f->home_team_id)->whereNull('api_football_id')->update(['api_football_id' => $row['teams']['home']['id'] ?? null]);
                Team::whereKey($f->away_team_id)->whereNull('api_football_id')->update(['api_football_id' => $row['teams']['away']['id'] ?? null]);

                return $f;
            }
        }

        return null;
    }

    public static function same(string $x, string $y): bool
    {
        $n = fn ($s) => collect(preg_split('/[\s\-\.]+/', Str::lower(Str::ascii($s))))
            ->reject(fn ($w) => in_array($w, ['fc', 'sc', 'afc', 'cf', 'ac', 'as', 'fk', 'sk', 'cd', 'ud', 'club', 'de', 'the', ''], true))
            ->values();
        $a = $n($x);
        $b = $n($y);
        if ($a->implode(' ') === $b->implode(' ')) {
            return true;
        }
        $common = $a->intersect($b)->count();
        if ($common > 0 && $common >= min($a->count(), $b->count())) {
            return true;
        }
        similar_text($a->implode(' '), $b->implode(' '), $pct);

        return $pct >= 80;
    }
}
