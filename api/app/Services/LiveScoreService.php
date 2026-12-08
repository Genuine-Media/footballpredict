<?php

namespace App\Services;

use App\Models\Fixture;
use App\Models\Team;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * In-play scores from API-Football, and the final score at the whistle: a match
 * that ends (FT, AET or penalties) is marked finished with its 90-minute score and
 * graded straight away, as on BetGenuine. FootyStats' result confirms it later
 * (FootyStatsImporter); if the two differ, Grading asks for a decision.
 *
 * Each run (every 30 seconds):
 *  1. a match the live feed already shows as ended but that isn't finished yet is finished now;
 *  2. in-play scores from API-Football's live list; a match that has left the list gets its final state;
 *  3. matches past full time that the live list never matched are looked up in API-Football's list of
 *     the day's finished matches (every 3 minutes while there are any).
 */
class LiveScoreService
{
    /** Matches that ended in the last run(), to grade now. */
    public int $ended = 0;

    private const IN_PLAY = ['1H', 'HT', '2H', 'ET', 'BT', 'P', 'SUSP', 'INT', 'LIVE'];

    private const ENDED = ['FT', 'AET', 'PEN'];

    /** Words that make a team a different side from the first team (youth, women, reserves). */
    private const SIDES = ['u15', 'u16', 'u17', 'u18', 'u19', 'u20', 'u21', 'u22', 'u23', 'w', 'women', 'woman', 'fem', 'ii', 'b', 'reserves', 'reserve', 'youth', 'academy'];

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
        $updated = $this->finishEnded();
        if (! config('footballpredict.api_football.key')) {
            return $updated;
        }
        $ours = $this->candidates();
        if ($ours->isNotEmpty()) {
            $updated += $this->inPlay($ours);
        }

        return $updated + $this->catchUp();
    }

    /** 1. Shown as ended by the live feed (FT, AET, PEN) but not finished: finish and grade it from that score. */
    private function finishEnded(): int
    {
        $n = 0;
        Fixture::where('status', 'live')->whereIn('live_status', self::ENDED)
            ->whereNotNull('live_home')->whereNotNull('live_away')
            ->where('kickoff_at', '>', now()->subDays(3))->get()
            ->each(function (Fixture $f) use (&$n) {
                $n += $this->finish($f, (int) $f->live_home, (int) $f->live_away) ? 1 : 0;
            });

        return $n;
    }

    /** 2. In-play scores, and the final state of matches that have left the live list. */
    private function inPlay(Collection $ours): int
    {
        $live = collect($this->get(['live' => 'all']));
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
            foreach ($this->get(['ids' => $chunk->keys()->implode('-')]) as $row) {
                if ($fixture = $chunk->get($row['fixture']['id'] ?? null)) {
                    $this->apply($fixture, $row);
                    $updated++;
                }
            }
        }

        return $updated;
    }

    /**
     * 3. Matches past full time that the live list never matched (often a name that differs, like
     * "PSG" for "Paris Saint Germain"): look them up in API-Football's list of the day's finished
     * matches, by kick-off time and team names. Each day's list is fetched at most every 3 minutes.
     */
    private function catchUp(): int
    {
        $due = Fixture::with(['home', 'away'])->whereIn('status', ['scheduled', 'live'])->whereNull('api_football_id')
            ->whereBetween('kickoff_at', [now()->subHours(24), now()->subMinutes(105)])
            ->whereHas('league', fn ($q) => $q->where('is_active', true))->get();
        $n = 0;
        foreach ($due->groupBy(fn (Fixture $f) => $f->kickoff_at->copy()->utc()->toDateString()) as $date => $fixtures) {
            if (! Cache::add('fp:af-finished:'.$date, 1, 180)) {
                continue;
            }
            // by kick-off, in 10-minute steps, so each match only checks the rows around its own kick-off
            $byTime = [];
            foreach ($this->get(['date' => $date, 'status' => 'FT-AET-PEN', 'timezone' => 'UTC']) as $row) {
                if ($ts = $row['fixture']['timestamp'] ?? null) {
                    $byTime[intdiv((int) $ts, 600)][] = $row;
                }
            }
            foreach ($fixtures as $f) {
                $b = intdiv($f->kickoff_at->timestamp, 600);
                $near = array_merge(...array_map(fn ($k) => $byTime[$k] ?? [], range($b - 2, $b + 2)));
                foreach ($near as $row) {
                    if ($this->match($row, collect([$f]))) {
                        $this->apply($f, $row);
                        $n++;
                        break;
                    }
                }
            }
        }

        return $n;
    }

    /** @return array<int, array> API-Football fixture rows */
    private function get(array $query): array
    {
        return Http::baseUrl(config('footballpredict.api_football.base_url'))
            ->withHeaders(['x-apisports-key' => config('footballpredict.api_football.key')])
            ->timeout(30)->get('/fixtures', $query)->json('response') ?? [];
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
        $ended = in_array($short, self::ENDED, true);
        if ($ended) {
            // bets are settled on the 90-minute score: after extra time or penalties that is score.fulltime
            $data['live_home'] = $row['score']['fulltime']['home'] ?? $row['goals']['home'] ?? null;
            $data['live_away'] = $row['score']['fulltime']['away'] ?? $row['goals']['away'] ?? null;
            unset($data['status']); // finish() decides
        }
        $fixture->update($data);
        if ($ended && $data['live_home'] !== null && $data['live_away'] !== null) {
            $this->finish($fixture, (int) $data['live_home'], (int) $data['live_away'],
                $row['score']['halftime']['home'] ?? null, $row['score']['halftime']['away'] ?? null);
        }
    }

    /**
     * Finish a match from the live feed's final score and count it for grading, unless an admin
     * decided it or FootyStats has already confirmed it.
     */
    private function finish(Fixture $fixture, int $home, int $away, ?int $htHome = null, ?int $htAway = null): bool
    {
        if ($fixture->grading_status === 'decided' || $fixture->result_source === 'footystats') {
            if ($fixture->status === 'live') {
                $fixture->update(['status' => 'finished']);
            }

            return false;
        }
        $was = $fixture->status;
        $data = ['status' => 'finished', 'ft_home' => $home, 'ft_away' => $away, 'result_source' => 'live'];
        if ($htHome !== null && $htAway !== null && $fixture->ht_home === null) {
            $data += ['ht_home' => $htHome, 'ht_away' => $htAway];
        }
        $fixture->update($data);
        if ($was !== 'finished') {
            $this->ended++;

            return true;
        }

        return false;
    }

    /**
     * Our fixture for an API-Football row: by stored id; else kick-off within 20 minutes and the
     * teams agree (one clearly, the other at least loosely: "PSG" for "Paris Saint Germain").
     */
    public function match(array $row, Collection $ours): ?Fixture
    {
        $id = $row['fixture']['id'] ?? null;
        if ($id && ($f = $ours->firstWhere('api_football_id', $id))) {
            return $f;
        }
        $kick = isset($row['fixture']['timestamp']) ? Carbon::createFromTimestampUTC($row['fixture']['timestamp']) : null;
        $h = $row['teams']['home']['name'] ?? '';
        $a = $row['teams']['away']['name'] ?? '';
        $hid = $row['teams']['home']['id'] ?? null;
        $aid = $row['teams']['away']['id'] ?? null;
        foreach ($ours as $f) {
            if ($kick && abs($f->kickoff_at->diffInMinutes($kick, true)) > 20) {
                continue;
            }
            $homeSure = ($hid && $f->home->api_football_id === $hid) || self::same($f->home->name, $h);
            $awaySure = ($aid && $f->away->api_football_id === $aid) || self::same($f->away->name, $a);
            if (($homeSure && ($awaySure || self::loose($f->away->name, $a))) || ($awaySure && self::loose($f->home->name, $h))) {
                Team::whereKey($f->home_team_id)->whereNull('api_football_id')->update(['api_football_id' => $hid]);
                Team::whereKey($f->away_team_id)->whereNull('api_football_id')->update(['api_football_id' => $aid]);

                return $f;
            }
        }

        return null;
    }

    /** A team name as words, without "FC", "SC" and the like. */
    private static function words(string $s): Collection
    {
        // "Under 19", "U-19" and "U19" are the same side
        $s = preg_replace('/\bu(?:nder)?[\s\-]?(\d{2})\b/i', 'u$1', $s);

        return collect(preg_split('/[\s\-\.\']+/', Str::lower(Str::ascii($s))))
            ->reject(fn ($w) => in_array($w, ['fc', 'sc', 'afc', 'cf', 'ac', 'as', 'fk', 'sk', 'cd', 'ud', 'club', 'de', 'the', ''], true))
            ->values();
    }

    /** A youth, women's or reserve side is never the first team (and never another age group). */
    private static function sameSide(Collection $a, Collection $b): bool
    {
        return $a->intersect(self::SIDES)->sort()->values()->all() === $b->intersect(self::SIDES)->sort()->values()->all();
    }

    public static function same(string $x, string $y): bool
    {
        $a = self::words($x);
        $b = self::words($y);
        if (! self::sameSide($a, $b)) {
            return false;
        }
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

    /**
     * The other team once one has matched at the same kick-off: initials ("PSG", "QPR"), the same
     * start ("Wolves" and "Wolverhampton Wanderers", "West Brom" and "West Bromwich Albion") or close spelling.
     */
    public static function loose(string $x, string $y): bool
    {
        if (self::same($x, $y)) {
            return true;
        }
        $a = self::words($x);
        $b = self::words($y);
        if (! self::sameSide($a, $b)) {
            return false;
        }
        $a = $a->diff(self::SIDES)->values();
        $b = $b->diff(self::SIDES)->values();
        $ja = $a->implode('');
        $jb = $b->implode('');
        $initials = fn (Collection $w) => $w->map(fn ($t) => $t[0])->implode('');
        if ($a->count() > 1 && $jb === $initials($a) || $b->count() > 1 && $ja === $initials($b)) {
            return true;
        }
        if (strlen($ja) >= 4 && strlen($jb) >= 4 && substr($ja, 0, 4) === substr($jb, 0, 4)) {
            return true;
        }
        similar_text($a->implode(' '), $b->implode(' '), $pct);

        return $pct >= 60;
    }
}
