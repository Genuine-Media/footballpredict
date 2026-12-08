<?php

namespace App\Services;

use App\Models\Fixture;
use App\Models\League;
use App\Models\Odd;
use App\Models\Season;
use App\Models\Team;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Turns FootyStats rows into leagues/seasons, teams, fixtures and odds.
 */
class FootyStatsImporter
{
    /** FootyStats odds fields → our market and selection. */
    public const ODDS_MAP = [
        'odds_ft_1' => ['1X2', '1'], 'odds_ft_x' => ['1X2', 'X'], 'odds_ft_2' => ['1X2', '2'],
        'odds_doublechance_1x' => ['DC', '1X'], 'odds_doublechance_12' => ['DC', '12'], 'odds_doublechance_x2' => ['DC', 'X2'],
        'odds_ft_over25' => ['OU25', 'O'], 'odds_ft_under25' => ['OU25', 'U'],
        'odds_ft_over15' => ['OU15', 'O'], 'odds_ft_under15' => ['OU15', 'U'],
        'odds_btts_yes' => ['BTTS', 'GG'], 'odds_btts_no' => ['BTTS', 'NG'],
        'odds_corners_over_95' => ['CRN95', 'O'], 'odds_corners_under_95' => ['CRN95', 'U'],
    ];

    private array $teamNames = [];

    public function __construct(private FootyStatsClient $api) {}

    /**
     * Match our configured leagues to the leagues chosen in the FootyStats
     * account and record their seasons. Returns a report line per league.
     */
    public function syncLeagues(): array
    {
        $this->seedLeagues();
        $remote = $this->api->leagueList();
        $report = [];
        $matched = [];

        foreach (League::whereIn('code', array_column(config('footballpredict.leagues'), 'code'))->orderBy('sort_order')->get() as $league) {
            $names = array_map([self::class, 'norm'], config('footballpredict.leagues.'.$this->configIndex($league->code).'.footystats', []));
            $hit = null;
            foreach ($remote as $r) {
                $candidates = [self::norm($r['name'] ?? ''), self::norm(($r['country'] ?? '').' '.($r['league_name'] ?? ''))];
                if (array_intersect($candidates, $names)) {
                    $hit = $r;
                    break;
                }
            }
            if (! $hit) {
                $report[] = "{$league->code}: not found in your FootyStats leagues".($league->footystats_season_id ? " (keeping season {$league->footystats_season_id})" : '');

                continue;
            }
            $current = $this->recordSeasons($league, $hit['season'] ?? []);
            $league->update(['footystats_name' => $hit['name'] ?? null]);
            $matched[] = $hit['name'] ?? '';
            $report[] = "{$league->code}: {$hit['name']} → season ".($current?->footystats_id ?? '?').' ('.($current?->label ?? '?').')';
        }

        // Every other league chosen in the FootyStats account gets tips too.
        $added = 0;
        $others = collect($remote)->reject(fn ($r) => in_array($r['name'] ?? '', $matched, true) || empty($r['name']))
            ->sortBy(fn ($r) => [self::norm($r['country'] ?? ''), self::norm($r['name'])])->values();
        foreach ($others as $i => $r) {
            $league = League::firstWhere('footystats_name', $r['name']);
            if (! $league) {
                $league = $this->createLeague($r, 100 + $i);
                $added++;
            }
            $current = $this->recordSeasons($league, $r['season'] ?? []);
            $report[] = "{$league->code}: {$r['name']} → season ".($current?->footystats_id ?? '?').' ('.($current?->label ?? '?').')'.($league->wasRecentlyCreated ? ' · new' : '');
        }
        if ($added) {
            $report[] = "Added {$added} more ".($added === 1 ? 'league' : 'leagues').' from your FootyStats account (tips on, not on the homepage first).';
        }

        return $report;
    }

    /** A league from the FootyStats account that isn't in our config: tips on, not featured. */
    private function createLeague(array $r, int $sort): League
    {
        $country = trim((string) ($r['country'] ?? '')) ?: 'International';
        $name = trim((string) ($r['league_name'] ?? '')) ?: trim(preg_replace('/^'.preg_quote($country, '/').'\s+/i', '', $r['name']));
        $countrySlug = Str::slug($country) ?: 'international';
        $leagueSlug = Str::slug($name) ?: Str::slug($r['name']);
        $base = $leagueSlug;
        for ($n = 2; League::where('country_slug', $countrySlug)->where('league_slug', $leagueSlug)->exists(); $n++) {
            $leagueSlug = $base.'-'.$n;
        }

        return League::create([
            'code' => self::leagueCode($country, $name), 'name' => $name, 'long_name' => $r['name'],
            'country' => $country, 'country_slug' => $countrySlug, 'league_slug' => $leagueSlug,
            'footystats_name' => $r['name'], 'is_active' => true, 'is_featured' => false, 'has_previews' => false, 'sort_order' => $sort,
        ]);
    }

    /** A short unique badge code: two letters of the country and the league's first initial (EGP, ENC…), then digits on a clash. */
    public static function leagueCode(string $country, string $name): string
    {
        $c = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', Str::ascii($country)), 0, 2)) ?: 'XX';
        $words = array_values(array_filter(preg_split('/\s+/', preg_replace('/[^A-Za-z0-9 ]/', ' ', Str::ascii($name)))));
        $initials = strtoupper(implode('', array_map(fn ($w) => $w[0], $words)));
        foreach ([$c.substr($initials, 0, 1), $c.substr($initials, 1, 1), $c.substr($initials, 0, 2)] as $try) {
            if (strlen($try) >= 3 && ! League::where('code', $try)->exists()) {
                return $try;
            }
        }
        for ($n = 2; ; $n++) {
            $try = $c.substr($initials ?: 'L', 0, 1).$n;
            if (! League::where('code', $try)->exists()) {
                return $try;
            }
        }
    }

    /** Set a league's current season by hand (fp:sync-leagues --set=NGA:12345). */
    public function setSeason(League $league, int $seasonId, ?string $label = null): Season
    {
        Season::where('league_id', $league->id)->update(['is_current' => false]);
        $season = Season::updateOrCreate(['footystats_id' => $seasonId], ['league_id' => $league->id, 'label' => $label ?? (string) $seasonId, 'is_current' => true]);
        $league->update(['footystats_season_id' => $seasonId, 'season_label' => $season->label]);

        return $season;
    }

    private function recordSeasons(League $league, array $seasons): ?Season
    {
        $current = null;
        foreach ($seasons as $s) {
            if (! isset($s['id'])) {
                continue;
            }
            $year = (int) ($s['year'] ?? 0);
            $season = Season::updateOrCreate(['footystats_id' => (int) $s['id']], [
                'league_id' => $league->id,
                'year' => $year,
                'label' => self::seasonLabel($year),
            ]);
            if (! $current || $year > $current->year) {
                $current = $season;
            }
        }
        if ($current) {
            Season::where('league_id', $league->id)->where('id', '!=', $current->id)->update(['is_current' => false]);
            $current->update(['is_current' => true]);
            $league->update(['footystats_season_id' => $current->footystats_id, 'season_label' => $current->label]);
        }

        return $current;
    }

    public static function seasonLabel(int $year): string
    {
        $y = (string) $year;

        return strlen($y) === 8 ? substr($y, 0, 4).'/'.substr($y, 4) : $y;
    }

    /** Create or update our league rows from config. */
    public function seedLeagues(): void
    {
        foreach (config('footballpredict.leagues') as $i => $l) {
            League::updateOrCreate(['code' => $l['code']], [
                'name' => $l['name'],
                'long_name' => $l['long_name'] ?? null,
                'country' => $l['country'],
                'country_slug' => $l['country_slug'],
                'league_slug' => $l['league_slug'],
                'page_path' => $l['page'] ?? null,
                'is_featured' => $l['featured'] ?? false,
                'has_previews' => $l['previews'] ?? false,
                'sort_order' => $i,
            ] + (League::where('code', $l['code'])->exists() ? [] : ['is_active' => $l['active'] ?? true]));
        }
    }

    private function configIndex(string $code): int
    {
        foreach (config('footballpredict.leagues') as $i => $l) {
            if ($l['code'] === $code) {
                return $i;
            }
        }

        return -1;
    }

    /** Import one whole season (results and upcoming). */
    public function importSeason(Season $season): int
    {
        $rows = $this->api->leagueMatches($season->footystats_id);
        $n = $this->importRows($rows, $season);
        $season->update(['imported_at' => now()]);

        return $n;
    }

    /** Import the chosen leagues' matches on some dates (the 2-hourly refresh). */
    public function importDates(array $dates): int
    {
        $n = 0;
        $seasons = Season::with('league')->get()->keyBy('footystats_id');
        foreach ($dates as $date) {
            $rows = $this->api->matchesOn($date);
            foreach ($rows as $row) {
                $season = $seasons->get((int) ($row['competition_id'] ?? 0));
                if (! $season || ! $season->league->is_active) {
                    continue;
                }
                $n += $this->importRows([$row], $season);
            }
        }

        return $n;
    }

    /**
     * Matches past full time with no result yet (usually ones the live feed couldn't match):
     * ask FootyStats for each one directly, so its result is graded within a minute of
     * FootyStats having it instead of at the next 15-minute import. Each match is asked at most
     * once a minute (once every 10 minutes when more than half an hour late), up to $max a run,
     * to stay well inside FootyStats' hourly limit.
     *
     * @return int matches that now have a result
     */
    public function checkOverdue(int $max = 8): int
    {
        $due = Fixture::with('season')->whereIn('status', ['scheduled', 'live'])
            ->whereBetween('kickoff_at', [now()->subHours(6), now()->subMinutes(105)])
            ->whereHas('league', fn ($q) => $q->where('is_active', true))
            ->orderByRaw('api_football_id is null desc')->orderBy('kickoff_at')
            ->limit(60)->get();
        $finished = 0;
        $asked = 0;
        foreach ($due as $f) {
            if ($asked >= $max || ! $f->season) {
                break;
            }
            $late = $f->kickoff_at->lt(now()->subMinutes(135));
            if (! Cache::add('fp:fs-check:'.$f->id, 1, $late ? 600 : 55)) {
                continue;
            }
            $asked++;
            try {
                $row = $this->api->match((int) $f->footystats_id);
            } catch (\Throwable $e) {
                Log::warning("FootyStats match {$f->footystats_id}: ".$e->getMessage());

                continue;
            }
            if (($row['id'] ?? null) && $this->importRows([$row], $f->season) && $f->fresh()->status === 'finished') {
                $finished++;
            }
        }

        return $finished;
    }

    /** @return int fixtures written */
    public function importRows(array $rows, Season $season): int
    {
        $league = $season->league;
        $missing = collect($rows)->filter(fn ($r) => empty($r['home_name']) || empty($r['away_name']))->isNotEmpty();
        if ($missing && ! isset($this->teamNames[$season->footystats_id])) {
            $this->teamNames[$season->footystats_id] = collect($this->api->leagueTeams($season->footystats_id))
                ->mapWithKeys(fn ($t) => [(int) $t['id'] => $t['english_name'] ?? $t['cleanName'] ?? $t['name'] ?? null])->all();
        }
        $names = $this->teamNames[$season->footystats_id] ?? [];

        $count = 0;
        foreach ($rows as $r) {
            if (empty($r['id']) || empty($r['homeID']) || empty($r['awayID'])) {
                continue;
            }
            $home = $this->team((int) $r['homeID'], $r['home_name'] ?? $names[(int) $r['homeID']] ?? null, $r['home_image'] ?? null);
            $away = $this->team((int) $r['awayID'], $r['away_name'] ?? $names[(int) $r['awayID']] ?? null, $r['away_image'] ?? null);
            $this->fixture($r, $league, $season, $home, $away);
            $count++;
        }

        return $count;
    }

    private function team(int $id, ?string $name, ?string $image): Team
    {
        $team = Team::firstWhere('footystats_id', $id);
        $name = $name ? trim($name) : null;
        if (! $team) {
            $name ??= 'Team '.$id;

            return Team::create([
                'footystats_id' => $id,
                'name' => $name,
                'slug' => Str::slug($name),
                'short_code' => self::shortCode($name),
                'image' => $image ? self::image($image) : null,
            ]);
        }
        if ($name && str_starts_with($team->name, 'Team ')) {
            $team->update(['name' => $name, 'slug' => Str::slug($name), 'short_code' => self::shortCode($name)]);
        }
        if ($image && ! $team->image) {
            $team->update(['image' => self::image($image)]);
        }

        return $team;
    }

    /** A FootyStats image path as a full address on their image server. */
    public static function image(string $path): string
    {
        if (str_starts_with($path, 'http')) {
            return $path;
        }
        $path = ltrim($path, '/');

        // "teams/x.png", "img/teams/x.png" and "/img/teams/x.png" all mean the same file
        return 'https://cdn.footystats.org/img/'.(str_starts_with($path, 'img/') ? substr($path, 4) : $path);
    }

    /**
     * The game week, as BetGenuine reads it: FootyStats' corrected week (revised_game_week) when it has one,
     * else game_week; none when neither is above 0. (Champions League ties can come as game_week 1 with a
     * revised week of 6, and game weeks 1–2 are set by hand.)
     */
    public static function gameWeek(array $r): ?int
    {
        foreach (['revised_game_week', 'game_week'] as $k) {
            if (isset($r[$k]) && is_numeric($r[$k]) && (int) $r[$k] > 0) {
                return (int) $r[$k];
            }
        }

        return null;
    }

    private function fixture(array $r, League $league, Season $season, Team $home, Team $away): Fixture
    {
        $fixture = Fixture::firstWhere('footystats_id', (int) $r['id']);
        $kickoff = Carbon::createFromTimestampUTC((int) $r['date_unix']);
        $status = self::status($r['status'] ?? 'incomplete');
        $finished = $status === 'finished';

        $data = [
            'league_id' => $league->id,
            'season_id' => $season->id,
            'home_team_id' => $home->id,
            'away_team_id' => $away->id,
            'kickoff_at' => $kickoff,
            'matchday' => self::gameWeek($r),
            'ft_home' => $finished ? (int) $r['homeGoalCount'] : null,
            'ft_away' => $finished ? (int) $r['awayGoalCount'] : null,
            'ht_home' => $finished && isset($r['ht_goals_team_a']) && $r['ht_goals_team_a'] >= 0 ? (int) $r['ht_goals_team_a'] : null,
            'ht_away' => $finished && isset($r['ht_goals_team_b']) && $r['ht_goals_team_b'] >= 0 ? (int) $r['ht_goals_team_b'] : null,
            'corners_home' => isset($r['team_a_corners']) && $r['team_a_corners'] >= 0 ? (int) $r['team_a_corners'] : null,
            'corners_away' => isset($r['team_b_corners']) && $r['team_b_corners'] >= 0 ? (int) $r['team_b_corners'] : null,
            'xg_home' => isset($r['team_a_xg']) && $r['team_a_xg'] > 0 ? (float) $r['team_a_xg'] : null,
            'xg_away' => isset($r['team_b_xg']) && $r['team_b_xg'] > 0 ? (float) $r['team_b_xg'] : null,
            'stadium' => $r['stadium_name'] ?? null,
        ];

        // FootyStats has no in-play state; keep "live" from API-Football until the result arrives.
        $data['status'] = ($fixture && $fixture->status === 'live' && ! $finished && $status === 'scheduled') ? 'live' : $status;

        // Graded at the whistle from API-Football ("live") and FootyStats has no result yet: keep it.
        $fromLive = $fixture && $fixture->status === 'finished' && $fixture->result_source === 'live';
        if ($fromLive && ! $finished) {
            unset($data['status'], $data['ft_home'], $data['ft_away'], $data['ht_home'], $data['ht_away']);
        }
        if ($finished) {
            $data['result_source'] = 'footystats';
        }
        // FootyStats' result differs from the one graded at the whistle: grade again from FootyStats
        // (the next settle does it) and Grading shows both scores for a decision.
        $regrade = $fromLive && $finished && ((int) $fixture->ft_home !== $data['ft_home'] || (int) $fixture->ft_away !== $data['ft_away']);

        // A result an admin decided in Grading is never overwritten by a later import.
        if ($fixture && $fixture->grading_status === 'decided') {
            unset($data['status'], $data['ft_home'], $data['ft_away'], $data['result_source']);
            $regrade = false;
        }

        if (! $fixture) {
            $data['footystats_id'] = (int) $r['id'];
            $data['slug'] = $this->slugFor($league, $season, $home, $away, $kickoff, (int) $r['id']);
            $fixture = Fixture::create($data);
        } else {
            $fixture->update($data);
        }
        if ($regrade) {
            app(ResultsService::class)->unsettle($fixture);
        }

        // Pre-match odds until kick-off; a result imported for the first time keeps its closing odds.
        if (! $finished || ! $fixture->odds()->exists()) {
            $this->odds($fixture, $r);
        }

        return $fixture;
    }

    /**
     * {home}-vs-{away}-prediction. The URL is reused for the same pairing next
     * season; a second meeting in the same competition and season (cup ties)
     * gets the date added.
     */
    private function slugFor(League $league, Season $season, Team $home, Team $away, Carbon $kickoff, int $fsId): string
    {
        $base = $home->slug.'-vs-'.$away->slug.'-prediction';
        $clash = Fixture::where('league_id', $league->id)->where('season_id', $season->id)
            ->where('home_team_id', $home->id)->where('away_team_id', $away->id)
            ->where('footystats_id', '!=', $fsId)->where('slug', $base)->exists();

        return $clash ? $base.'-'.$kickoff->copy()->tz(config('footballpredict.site_timezone'))->format('Y-m-d') : $base;
    }

    private function odds(Fixture $fixture, array $r): void
    {
        $now = now();
        foreach (self::ODDS_MAP as $field => [$market, $selection]) {
            $v = isset($r[$field]) ? (float) $r[$field] : 0.0;
            if ($v <= 1.0) {
                continue; // 0 means FootyStats has no price
            }
            $odd = Odd::firstOrNew(['fixture_id' => $fixture->id, 'market' => $market, 'selection' => $selection]);
            if (! $odd->exists) {
                $odd->opening_odds = round($v, 2);
            }
            $odd->odds = round($v, 2);
            $odd->fetched_at = $now;
            $odd->save();
        }
    }

    public static function status(string $s): string
    {
        return match (strtolower($s)) {
            'complete', 'completed', 'finished' => 'finished',
            'canceled', 'cancelled', 'postponed' => 'postponed',
            'suspended', 'abandoned' => 'abandoned',
            default => 'scheduled',
        };
    }

    public static function norm(string $s): string
    {
        return trim(preg_replace('/\s+/', ' ', strtolower(Str::ascii($s))));
    }

    public static function shortCode(string $name): string
    {
        $clean = preg_replace('/\b(FC|SC|AFC|CF|AC|AS|SS|SV|VfB|VfL|TSG|FK|SK|CD|UD|RC|RCD|CA|SE|EC|BV|IF|BK|Club|de|del|la|le|the)\b\.?/i', '', $name);
        $words = array_values(array_filter(preg_split('/[\s\-]+/', Str::ascii(trim($clean)))));
        if (! $words) {
            return strtoupper(substr(Str::ascii($name), 0, 3));
        }
        if (count($words) === 1) {
            return strtoupper(substr($words[0], 0, 3));
        }

        return strtoupper(substr($words[0], 0, 1).substr($words[1], 0, 2));
    }
}
