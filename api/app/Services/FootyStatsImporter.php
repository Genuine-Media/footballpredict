<?php

namespace App\Services;

use App\Models\Fixture;
use App\Models\League;
use App\Models\Odd;
use App\Models\Season;
use App\Models\Team;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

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

        foreach (League::orderBy('sort_order')->get() as $league) {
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
            $report[] = "{$league->code}: {$hit['name']} → season ".($current?->footystats_id ?? '?').' ('.($current?->label ?? '?').')';
        }

        return $report;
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

    private static function image(string $path): string
    {
        return str_starts_with($path, 'http') ? $path : 'https://cdn.footystats.org/img/'.ltrim($path, '/');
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
            'matchday' => isset($r['game_week']) && (int) $r['game_week'] > 0 ? (int) $r['game_week'] : null,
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

        // A result an admin decided in Grading is never overwritten by a later import.
        if ($fixture && $fixture->grading_status === 'decided') {
            unset($data['status'], $data['ft_home'], $data['ft_away']);
        }

        if (! $fixture) {
            $data['footystats_id'] = (int) $r['id'];
            $data['slug'] = $this->slugFor($league, $season, $home, $away, $kickoff, (int) $r['id']);
            $fixture = Fixture::create($data);
        } else {
            $fixture->update($data);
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
