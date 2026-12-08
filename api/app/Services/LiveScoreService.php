<?php

namespace App\Services;

use App\Models\Fixture;
use App\Models\Team;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * In-play scores from API-Football, and the final score at the whistle: a match
 * that ends (FT, AET or penalties) is marked finished with its 90-minute score and
 * graded straight away, as on BetGenuine. FootyStats' result confirms it later
 * (FootyStatsImporter); if the two differ, Grading asks for a decision.
 */
class LiveScoreService
{
    /** Matches that ended in the last run(), to grade now. */
    public int $ended = 0;

    private const IN_PLAY = ['1H', 'HT', '2H', 'ET', 'BT', 'P', 'SUSP', 'INT', 'LIVE'];

    private const ENDED = ['FT', 'AET', 'PEN'];

    /** Fixtures that could be in play now, plus any still shown as live from the last six hours (a missed final whistle). */
    public function candidates(): Collection
    {
        return Fixture::with(['home', 'away'])
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->whereIn('status', ['scheduled', 'live'])->whereBetween('kickoff_at', [now()->subMinutes(170), now()->addMinutes(5)]))
                ->orWhere(fn ($w) => $w->where('status', 'live')->whereBetween('kickoff_at', [now()->subHours(6), now()])))
            ->get();
    }

    public function run(): int
    {
        $this->ended = 0;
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

        // Games we showed as live that left the live list (the whistle, usually): ask for their
        // final state, up to 20 in one call.
        $gone = $ours->where('status', 'live')->whereNotIn('id', $seen)
            ->filter(fn (Fixture $f) => $f->api_football_id && ! in_array($f->live_status, self::ENDED, true))
            ->keyBy('api_football_id');
        foreach ($gone->chunk(20) as $chunk) {
            $rows = Http::baseUrl(config('footballpredict.api_football.base_url'))
                ->withHeaders(['x-apisports-key' => config('footballpredict.api_football.key')])
                ->timeout(20)->get('/fixtures', ['ids' => $chunk->keys()->implode('-')])->json('response') ?? [];
            foreach ($rows as $row) {
                if ($fixture = $chunk->get($row['fixture']['id'] ?? null)) {
                    $this->apply($fixture, $row);
                    $updated++;
                }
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
        $data = [
            'api_football_id' => $row['fixture']['id'] ?? $fixture->api_football_id,
            'status' => in_array($short, ['PST', 'CANC', 'ABD'], true) ? $fixture->status : 'live',
            'live_home' => $row['goals']['home'] ?? null,
            'live_away' => $row['goals']['away'] ?? null,
            'live_minute' => $minute,
            'live_status' => $short,
            'live_updated_at' => now(),
        ];
        if (in_array($short, self::ENDED, true)) {
            // bets are settled on the 90-minute score: after extra time or penalties that is score.fulltime
            $home = $row['score']['fulltime']['home'] ?? $row['goals']['home'] ?? null;
            $away = $row['score']['fulltime']['away'] ?? $row['goals']['away'] ?? null;
            $data['live_home'] = $home;
            $data['live_away'] = $away;
            // graded at the whistle, unless an admin decided it or FootyStats already confirmed it
            if ($home !== null && $away !== null && $fixture->grading_status !== 'decided' && $fixture->result_source !== 'footystats') {
                $data += ['ft_home' => (int) $home, 'ft_away' => (int) $away, 'result_source' => 'live'];
                $data['status'] = 'finished';
                $hh = $row['score']['halftime']['home'] ?? null;
                $ha = $row['score']['halftime']['away'] ?? null;
                if ($hh !== null && $ha !== null && $fixture->ht_home === null) {
                    $data += ['ht_home' => (int) $hh, 'ht_away' => (int) $ha];
                }
                $this->ended += $fixture->status !== 'finished' ? 1 : 0;
            }
        }
        $fixture->update($data);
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
