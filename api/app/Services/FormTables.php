<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * BetGenuine's form tables (its /api/bg/form-tables, BG_FORM_TABLES_V3), the
 * numbers behind the site model's goal averages and draw rule. For each
 * fixture, from finished matches that kicked off before it:
 *   h.v / a.v  the home team's last 10 HOME games / the away team's last 10 AWAY games (any competition)
 *   h.a / a.a  each team's last 10 games anywhere
 *   h.s / a.s  the home team's HOME games / the away team's AWAY games in this competition and season
 *   h.o / a.o  each team's last 6 games in this competition and season, home and away together
 *   h.c / a.c  all of them
 *   t          league points and games of both teams in this competition and season (null without a season)
 *   k          "cup" or "league" (by the competition's name)
 * each side as {n, gf, ga}.
 */
class FormTables
{
    public const WINDOW = 10;

    public const LAST = 6;

    // BetGenuine's cup names (FormTablesController::CUP_NAME)
    public const CUP_NAME = '/(\bcup\b|\bcopa\b|\bcoupe\b|pokal|\bcoppa\b|\bta[cç]a\b|\bbeker\b|\bkupa|\bpuchar\b|\bcupa\b|\btrophy\b|\bshield\b'
        .'|super ?cup|supercopa|champions league|europa league|conference league|libertadores|sudamericana|nations league'
        .'|\buefa\b|\bconmebol\b|\bconcacaf\b|\bafc\b|\bcaf\b|world cup|\beuro\b)/iu';

    /**
     * @param  iterable  $fixtures  objects or arrays with id, kickoff_at, league_id, season_id, home_team_id, away_team_id
     * @return array<int, array> fixture id => form tables
     */
    public function forFixtures(iterable $fixtures): array
    {
        $targets = [];
        foreach ($fixtures as $f) {
            $f = (array) (is_object($f) && method_exists($f, 'getAttributes') ? $f->getAttributes() : $f);
            $targets[] = [
                'id' => (int) $f['id'], 'kickoff_at' => (string) $f['kickoff_at'], 'league_id' => $f['league_id'],
                'season_id' => $f['season_id'] ?? null, 'home_team_id' => (int) $f['home_team_id'], 'away_team_id' => (int) $f['away_team_id'],
            ];
        }
        if ($targets === []) {
            return [];
        }
        $history = $this->history($targets);
        $base = self::compute($targets, $history);
        $extra = self::computeExtra($targets, $history, $this->kinds($targets));
        $out = [];
        foreach ($targets as $t) {
            $id = $t['id'];
            $d = $base[$id];
            foreach (['h', 'a'] as $side) {
                $d[$side]['o'] = $extra[$id][$side]['o'];
                $d[$side]['c'] = $extra[$id][$side]['c'];
            }
            $d['k'] = $extra[$id]['k'];
            $out[$id] = $d;
        }

        return $out;
    }

    public static function kindOf(?string ...$names): string
    {
        foreach ($names as $n) {
            if ($n !== null && $n !== '' && preg_match(self::CUP_NAME, $n)) {
                return 'cup';
            }
        }

        return 'league';
    }

    private function kinds(array $targets): array
    {
        $ids = array_values(array_unique(array_map(fn ($t) => $t['league_id'], $targets)));

        return DB::table('leagues')->whereIn('id', $ids)->get(['id', 'name', 'long_name', 'country', 'footystats_name'])
            ->mapWithKeys(fn ($l) => [(string) $l->id => self::kindOf($l->footystats_name, $l->name, $l->long_name, $l->country.' '.$l->name)])
            ->all();
    }

    /** Finished matches of every team involved, newest first, from 400 days before the earliest fixture. */
    private function history(array $targets): array
    {
        $teams = [];
        $first = null;
        $last = null;
        foreach ($targets as $t) {
            $teams[$t['home_team_id']] = true;
            $teams[$t['away_team_id']] = true;
            $first = $first === null || $t['kickoff_at'] < $first ? $t['kickoff_at'] : $first;
            $last = $last === null || $t['kickoff_at'] > $last ? $t['kickoff_at'] : $last;
        }
        $teams = array_keys($teams);
        $from = gmdate('Y-m-d H:i:s', strtotime($first.' UTC') - 400 * 86400);

        return DB::table('fixtures')
            ->where(fn ($q) => $q->whereIn('home_team_id', $teams)->orWhereIn('away_team_id', $teams))
            ->where('kickoff_at', '>=', $from)
            ->where('kickoff_at', '<', $last)
            ->where('status', 'finished')
            ->whereNotNull('ft_home')->whereNotNull('ft_away')
            ->orderByDesc('kickoff_at')->orderByDesc('id')
            ->get(['id', 'kickoff_at', 'league_id', 'season_id', 'home_team_id', 'away_team_id', 'ft_home', 'ft_away'])
            ->map(fn ($r) => (array) $r)
            ->all();
    }

    private static function byTeam(array $history): array
    {
        $by = [];
        foreach ($history as $m) {
            $by[(int) $m['home_team_id']][] = $m;
            if ((int) $m['away_team_id'] !== (int) $m['home_team_id']) {
                $by[(int) $m['away_team_id']][] = $m;
            }
        }

        return $by;
    }

    /** h.v / h.a / h.s, a.v / a.a / a.s and t (BetGenuine's compute()). */
    public static function compute(array $targets, array $history): array
    {
        $byTeam = self::byTeam($history);
        $out = [];
        foreach ($targets as $t) {
            $kick = (string) $t['kickoff_at'];
            $lid = $t['league_id'];
            $sid = $t['season_id'];
            $sides = [];
            $table = ['hp' => 0, 'hn' => 0, 'ap' => 0, 'an' => 0];
            foreach (['h' => [(int) $t['home_team_id'], 'home'], 'a' => [(int) $t['away_team_id'], 'away']] as $key => [$team, $venue]) {
                $v = ['n' => 0, 'gf' => 0, 'ga' => 0];
                $all = ['n' => 0, 'gf' => 0, 'ga' => 0];
                $season = ['n' => 0, 'gf' => 0, 'ga' => 0];
                foreach ($byTeam[$team] ?? [] as $m) {
                    if ((string) $m['kickoff_at'] >= $kick || (int) $m['id'] === (int) $t['id']) {
                        continue;
                    }
                    $atHome = (int) $m['home_team_id'] === $team;
                    $for = (int) ($atHome ? $m['ft_home'] : $m['ft_away']);
                    $against = (int) ($atHome ? $m['ft_away'] : $m['ft_home']);
                    if ($all['n'] < self::WINDOW) {
                        $all['n']++;
                        $all['gf'] += $for;
                        $all['ga'] += $against;
                    }
                    if ($v['n'] < self::WINDOW && ($venue === 'home') === $atHome) {
                        $v['n']++;
                        $v['gf'] += $for;
                        $v['ga'] += $against;
                    }
                    if ($sid !== null && $m['season_id'] !== null && (string) $m['season_id'] === (string) $sid
                        && (string) $m['league_id'] === (string) $lid) {
                        $table[$key.'n']++;
                        $table[$key.'p'] += $for > $against ? 3 : ($for === $against ? 1 : 0);
                        if (($venue === 'home') === $atHome) {
                            $season['n']++;
                            $season['gf'] += $for;
                            $season['ga'] += $against;
                        }
                    }
                }
                $sides[$key] = ['v' => $v, 'a' => $all, 's' => $season];
            }
            $out[(int) $t['id']] = ['h' => $sides['h'], 'a' => $sides['a'], 't' => $sid === null ? null : $table];
        }

        return $out;
    }

    /** h.o / h.c, a.o / a.c and k (BetGenuine's computeExtra()). */
    public static function computeExtra(array $targets, array $history, array $kinds): array
    {
        $byTeam = self::byTeam($history);
        $out = [];
        foreach ($targets as $t) {
            $kick = (string) $t['kickoff_at'];
            $lid = $t['league_id'];
            $sid = $t['season_id'];
            $row = ['k' => $kinds[(string) $lid] ?? 'league'];
            foreach (['h' => (int) $t['home_team_id'], 'a' => (int) $t['away_team_id']] as $key => $team) {
                $last = ['n' => 0, 'gf' => 0, 'ga' => 0];
                $all = ['n' => 0, 'gf' => 0, 'ga' => 0];
                if ($sid !== null) {
                    foreach ($byTeam[$team] ?? [] as $m) {
                        if ((string) $m['kickoff_at'] >= $kick || (int) $m['id'] === (int) $t['id']) {
                            continue;
                        }
                        if ($m['season_id'] === null || (string) $m['season_id'] !== (string) $sid || (string) $m['league_id'] !== (string) $lid) {
                            continue;
                        }
                        $atHome = (int) $m['home_team_id'] === $team;
                        $for = (int) ($atHome ? $m['ft_home'] : $m['ft_away']);
                        $against = (int) ($atHome ? $m['ft_away'] : $m['ft_home']);
                        $all['n']++;
                        $all['gf'] += $for;
                        $all['ga'] += $against;
                        if ($last['n'] < self::LAST) {
                            $last['n']++;
                            $last['gf'] += $for;
                            $last['ga'] += $against;
                        }
                    }
                }
                $row[$key] = ['o' => $last, 'c' => $all];
            }
            $out[(int) $t['id']] = $row;
        }

        return $out;
    }
}
