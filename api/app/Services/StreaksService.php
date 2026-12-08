<?php

namespace App\Services;

use App\Models\Fixture;
use App\Models\League;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * The Statistics page (design: Stats) and the Trends page (design: Trends):
 * every team's current league runs, counted back from its latest league game
 * this season, overall and at home or away, with its next match and our tip.
 */
class StreaksService
{
    /** Trend lists on the Statistics page: [label, test on one game, pill kind]. */
    public const CATS = ['wins', 'unbeaten', 'losing', 'winless', 'over', 'btts', 'clean', 'fts'];

    /**
     * team-season key => games oldest first, each packed into one int (home × 1,000,000 + for × 1,000 + against),
     * so a whole season of 160+ leagues stays a few MB instead of hundreds.
     *
     * @var array<string, int[]>
     */
    private array $games = [];

    /** @var array<string, array{0: int, 1: int}> team-season key => [team id, league id] */
    private array $who = [];

    /** @var array<int, string> team id => name */
    private array $names = [];

    /** @var array<int, League> active leagues by id */
    private array $leagues = [];

    private ?Collection $upcoming = null;

    /** @var array<int, array<string, array<string, float>>> fixture id => market => selection => odds */
    private array $prices = [];

    /** @var array<int, array<string, array{selection: string, odds: ?float}>> fixture id => MAIN / BTTS tip */
    private array $tips = [];

    /** @var array<int, Fixture>|null team id => its next fixture */
    private ?array $nextIdx = null;

    public function __construct(private PageRules $rules) {}

    /** Every team's league games this season (active leagues), oldest first, read row by row. */
    private function load(): void
    {
        if ($this->games) {
            return;
        }
        $rows = DB::table('fixtures as f')
            ->join('seasons as s', 's.id', '=', 'f.season_id')
            ->join('leagues as l', 'l.id', '=', 'f.league_id')
            ->where('s.is_current', true)->where('l.is_active', true)
            ->where('f.status', 'finished')->whereNotNull('f.ft_home')->whereNotNull('f.ft_away')
            ->orderBy('f.kickoff_at')
            ->select(['f.league_id', 'f.season_id', 'f.home_team_id', 'f.away_team_id', 'f.ft_home', 'f.ft_away'])
            ->cursor();
        $teamIds = [];
        foreach ($rows as $r) {
            foreach ([1, 0] as $home) {
                $team = (int) ($home ? $r->home_team_id : $r->away_team_id);
                $for = (int) ($home ? $r->ft_home : $r->ft_away);
                $against = (int) ($home ? $r->ft_away : $r->ft_home);
                $key = $team.'-'.$r->season_id;
                $this->games[$key][] = $home * 1000000 + $for * 1000 + $against;
                $this->who[$key] ??= [$team, (int) $r->league_id];
                $teamIds[$team] = true;
            }
        }
        $this->leagues = League::where('is_active', true)->get()->keyBy('id')->all();
        foreach (array_chunk(array_keys($teamIds), 1000) as $ids) {
            $this->names += DB::table('teams')->whereIn('id', $ids)->pluck('name', 'id')->all();
        }
    }

    /** One team's games as rows: home, for, against, res (W/D/L). */
    private static function unpack(array $packed): array
    {
        return array_map(static function (int $x): array {
            $for = intdiv($x % 1000000, 1000);
            $against = $x % 1000;

            return ['home' => $x >= 1000000, 'for' => $for, 'against' => $against, 'res' => $for > $against ? 'W' : ($for === $against ? 'D' : 'L')];
        }, $packed);
    }

    /** A team's games overall, at home and away. */
    private static function scoped(array $games): array
    {
        return ['all' => $games, 'home' => array_values(array_filter($games, fn ($g) => $g['home'])), 'away' => array_values(array_filter($games, fn ($g) => ! $g['home']))];
    }

    /** The team and league behind a team-season key, or null when either has gone. */
    private function owner(string $key): ?array
    {
        [$team, $league] = $this->who[$key] ?? [0, 0];

        return isset($this->names[$team], $this->leagues[$league]) ? [$team, $this->names[$team], $this->leagues[$league]] : null;
    }

    /**
     * Fixtures from today to the end of the fixture window that have not finished, with only
     * the odds and tips these pages show (no correct-score or corner prices).
     */
    private function upcoming(): Collection
    {
        if ($this->upcoming === null) {
            $today = PageRules::today();
            [$from] = PageRules::dayBounds($today);
            [, $to] = PageRules::dayBounds($today->copy()->addDays((int) config('footballpredict.days_ahead', 6)));
            $this->upcoming = Fixture::with(['league', 'home:id,name', 'away:id,name'])
                ->whereHas('league', fn ($q) => $q->where('is_active', true))
                ->where('kickoff_at', '>=', $from)->where('kickoff_at', '<', $to)
                ->whereNotIn('status', ['finished', 'postponed', 'abandoned', 'cancelled'])
                ->orderBy('kickoff_at')->get()
                ->filter(fn (Fixture $f) => $f->home && $f->away && $f->league)->values();
            // prices and tips as plain numbers, not one object per row
            foreach (array_chunk($this->upcoming->pluck('id')->all(), 1000) as $ids) {
                $odds = DB::table('odds')->whereIn('fixture_id', $ids)->whereIn('market', ['1X2', 'DC', 'OU25', 'BTTS'])->get(['fixture_id', 'market', 'selection', 'odds']);
                foreach ($odds as $o) {
                    $this->prices[(int) $o->fixture_id][$o->market][$o->selection] = (float) $o->odds;
                }
                $tips = DB::table('predictions')->whereIn('fixture_id', $ids)->whereIn('market', ['MAIN', 'BTTS'])->get(['fixture_id', 'market', 'selection', 'odds']);
                foreach ($tips as $p) {
                    $this->tips[(int) $p->fixture_id][$p->market] = ['selection' => $p->selection, 'odds' => $p->odds === null ? null : (float) $p->odds];
                }
            }
        }

        return $this->upcoming;
    }

    /** today, tomorrow or later, by the site's day. */
    private static function dayKey(Carbon $kickoff): string
    {
        $d = $kickoff->copy()->tz(PageRules::tz())->startOfDay();
        $today = PageRules::today();

        return $d->equalTo($today) ? 'today' : ($d->equalTo($today->copy()->addDay()) ? 'tomorrow' : 'later');
    }

    /** Count back from the newest game while the test holds. */
    private static function run(array $games, callable $test): int
    {
        $n = 0;
        foreach (array_reverse($games) as $g) {
            if (! $test($g)) {
                break;
            }
            $n++;
        }

        return $n;
    }

    private static function test(string $cat): callable
    {
        return match ($cat) {
            'wins' => fn ($g) => $g['res'] === 'W',
            'unbeaten' => fn ($g) => $g['res'] !== 'L',
            'losing' => fn ($g) => $g['res'] === 'L',
            'winless' => fn ($g) => $g['res'] !== 'W',
            'over' => fn ($g) => $g['for'] + $g['against'] >= 3,
            'btts' => fn ($g) => $g['for'] > 0 && $g['against'] > 0,
            'clean' => fn ($g) => $g['against'] === 0,
            'fts' => fn ($g) => $g['for'] === 0,
        };
    }

    /** The last six games, newest first, as the design's pills: W/D/L, total goals, Y/N, goals conceded or scored. */
    private static function pills(string $cat, array $games): array
    {
        return array_map(fn ($g) => match ($cat) {
            'over' => (string) ($g['for'] + $g['against']),
            'btts' => $g['for'] > 0 && $g['against'] > 0 ? 'Y' : 'N',
            'clean' => (string) $g['against'],
            'fts' => (string) $g['for'],
            default => $g['res'],
        }, array_slice(array_reverse($games), 0, 6));
    }

    /** A team's next match in the fixture window, with the 1X2 odds and our tip. */
    private function next(int $teamId): ?array
    {
        if ($this->nextIdx === null) {
            $this->nextIdx = [];
            foreach ($this->upcoming() as $f) {
                $this->nextIdx[$f->home_team_id] ??= $f;
                $this->nextIdx[$f->away_team_id] ??= $f;
            }
        }
        $f = $this->nextIdx[$teamId] ?? null;
        if (! $f) {
            return null;
        }
        $odds = $this->prices[$f->id]['1X2'] ?? [];
        $main = $this->tips[$f->id]['MAIN'] ?? null;
        $btts = $this->tips[$f->id]['BTTS'] ?? null;

        return [
            'path' => $f->path(),
            'home' => $f->home->name,
            'away' => $f->away->name,
            'at_home' => $f->home_team_id === $teamId,
            'kickoff' => $f->kickoff_at->toIso8601ZuluString(),
            'day' => self::dayKey($f->kickoff_at),
            'odds' => [$odds['1'] ?? null, $odds['X'] ?? null, $odds['2'] ?? null],
            'tip' => $main['selection'] ?? null,
            'tip_odds' => $main['odds'] ?? null,
            'btts' => $btts ? ['tip' => $btts['selection'], 'odds' => $btts['odds']] : null,
        ];
    }

    /** /statistics: trend lists, the top three trends and league trends this season. */
    public function statsPage(): array
    {
        $this->load();
        // rank every team on its run lengths first; pills only for the 80 each list shows
        $cats = array_fill_keys(self::CATS, []);
        foreach ($this->games as $key => $packed) {
            if (! $this->owner($key)) {
                continue;
            }
            $scoped = self::scoped(self::unpack($packed));
            foreach (self::CATS as $cat) {
                $test = self::test($cat);
                $n = array_map(fn ($list) => self::run($list, $test), $scoped);
                $best = max($n);
                if ($best >= 2) {
                    $cats[$cat][] = [$key, $n['all'], $best];
                }
            }
        }
        foreach ($cats as $cat => $rows) {
            usort($rows, fn ($a, $b) => [$b[1], $b[2]] <=> [$a[1], $a[2]]);
            $cats[$cat] = array_map(function ($r) use ($cat) {
                $out = ['team' => $r[0]];
                foreach (self::scoped(self::unpack($this->games[$r[0]])) as $scope => $list) {
                    $out[$scope] = [self::run($list, self::test($cat)), self::pills($cat, $list)];
                }

                return $out;
            }, array_slice($rows, 0, 80));
        }
        $used = array_unique(array_merge(...array_map(fn ($rows) => array_column($rows, 'team'), array_values($cats))));
        // names, league and next match only for the teams the lists show
        $teams = [];
        foreach ($used as $key) {
            [$teamId, $name, $league] = $this->owner($key);
            $teams[$key] = ['name' => $name, 'code' => $league->code, 'league' => $league->name, 'league_path' => $league->path(), 'next' => $this->next($teamId)];
        }

        return [
            'top' => $this->topTrends($cats, $teams),
            'teams' => $teams,
            'cats' => $cats,
            'leagues' => $this->leagueTrends(),
        ];
    }

    /** "Top trends today": the longest winning, both-teams-score and losing runs among teams with a match coming up. */
    private function topTrends(array $cats, array $teams): array
    {
        $out = [];
        foreach ([['wins', 'Winning streak'], ['btts', 'Both teams score'], ['losing', 'Losing streak']] as [$cat, $kind]) {
            $rows = array_values(array_filter($cats[$cat], fn ($r) => $r['all'][0] >= 3 && ($teams[$r['team']]['next'] ?? null)));
            if (! $rows) {
                continue;
            }
            // longest run first; on a tie, the team that plays soonest
            usort($rows, fn ($a, $b) => [$b['all'][0], $teams[$a['team']]['next']['kickoff']] <=> [$a['all'][0], $teams[$b['team']]['next']['kickoff']]);
            $r = $rows[0];
            $t = $teams[$r['team']];
            $n = $r['all'][0];
            $next = $t['next'];
            $title = match ($cat) {
                'wins' => "{$t['name']} have won {$n} league games in a row",
                'btts' => 'Both teams have scored in '.self::possessive($t['name'])." last {$n} league games",
                'losing' => "{$t['name']} have lost {$n} league games in a row",
            };
            $tip = $cat === 'btts' && $next['btts'] ? $next['btts'] : ['tip' => $next['tip'], 'odds' => $next['tip_odds']];
            $out[] = [
                'kind' => $kind, 'cat' => $cat, 'title' => $title, 'pills' => $r['all'][1],
                'opponent' => $next['at_home'] ? $next['away'] : $next['home'], 'at_home' => $next['at_home'],
                'kickoff' => $next['kickoff'], 'path' => $next['path'], 'tip' => $tip['tip'], 'odds' => $tip['odds'],
            ];
        }

        return $out;
    }

    /** League trends this season: games, goals a game and result/goal shares per league. */
    private function leagueTrends(): array
    {
        // each game is counted once, from the home side
        $sum = [];
        foreach ($this->games as $key => $packed) {
            $league = $this->who[$key][1] ?? null;
            if (! isset($this->leagues[$league])) {
                continue;
            }
            $t = $sum[$league] ?? ['n' => 0, 'goals' => 0, 'over' => 0, 'btts' => 0, 'W' => 0, 'D' => 0, 'L' => 0];
            foreach ($packed as $x) {
                if ($x < 1000000) {
                    continue;
                }
                $for = intdiv($x % 1000000, 1000);
                $against = $x % 1000;
                $t['n']++;
                $t['goals'] += $for + $against;
                $t['over'] += $for + $against >= 3 ? 1 : 0;
                $t['btts'] += $for > 0 && $against > 0 ? 1 : 0;
                $t[$for > $against ? 'W' : ($for === $against ? 'D' : 'L')]++;
            }
            $sum[$league] = $t;
        }
        $rows = [];
        foreach (collect($this->leagues)->sortBy('sort_order') as $l) {
            $t = $sum[$l->id] ?? null;
            if (! $t || ! $t['n']) {
                continue;
            }
            $pct = fn (int $k) => (int) round(100 * $k / $t['n']);
            $rows[] = [
                'code' => $l->code, 'name' => $l->name, 'path' => $l->path(), 'games' => $t['n'],
                'goals' => round($t['goals'] / $t['n'], 2),
                'over' => $pct($t['over']), 'btts' => $pct($t['btts']),
                'home' => $pct($t['W']), 'draw' => $pct($t['D']), 'away' => $pct($t['L']),
            ];
        }

        return $rows;
    }

    /** "Liverpool’s", "Real Betis’" */
    public static function possessive(string $name): string
    {
        return str_ends_with($name, 's') ? $name.'’' : $name.'’s';
    }

    /** /trends: each upcoming match's stand-out trends, the pick they point to and our tip. */
    public function trendsPage(int $days = 3): array
    {
        $this->load();
        $today = PageRules::today();
        $cards = [];
        foreach ($this->upcoming() as $f) {
            $local = $f->kickoff_at->copy()->tz(PageRules::tz())->startOfDay();
            $offset = (int) $today->diffInDays($local, false);
            if ($offset < 0 || $offset > $days) {
                continue;
            }
            $trends = [];
            foreach (['home' => $f->home, 'away' => $f->away] as $side => $team) {
                $games = self::unpack($this->games[$team->id.'-'.$f->season_id] ?? []);
                foreach ($this->sentences($team->name, $games, $side) as $t) {
                    $trends[] = $t + ['side' => $side];
                }
            }
            if (! $trends) {
                continue;
            }
            usort($trends, fn ($a, $b) => $b['weight'] <=> $a['weight']);
            $trends = array_slice($trends, 0, 3);
            $pick = $this->trendPick($f, $trends);
            $main = $this->tips[$f->id]['MAIN'] ?? null;
            $state = \App\Http\Presenters\FixturePresenter::state($f);
            $cards[] = [
                'day' => $local->toDateString(),
                'kickoff' => $f->kickoff_at->toIso8601ZuluString(),
                'live' => in_array($state, ['live', 'ht'], true) ? ($state === 'ht' ? 'HT' : ($f->live_minute ? $f->live_minute."'" : 'LIVE')) : null,
                'league' => ['code' => $f->league->code, 'name' => $f->league->name],
                'home' => $f->home->name, 'away' => $f->away->name, 'path' => $f->path(),
                'tip' => $main['selection'] ?? null,
                'pick' => $pick['label'] ?? null, 'pick_odds' => $pick['odds'] ?? null,
                'trends' => array_map(fn ($t) => ['stat' => $t['stat'], 'text' => $t['text'], 'type' => $t['type'], 'tag' => $t['tag']], $trends),
            ];
        }
        usort($cards, fn ($a, $b) => strcmp($a['kickoff'], $b['kickoff']));
        $dates = [];
        for ($i = 0; $i <= $days; $i++) {
            $d = $today->copy()->addDays($i);
            $dates[] = ['date' => $d->toDateString(), 'key' => $i === 0 ? 'today' : ($i === 1 ? 'tomorrow' : 'later'),
                'label' => ($i === 0 ? 'Today · ' : ($i === 1 ? 'Tomorrow · ' : '')).$d->format('l j F')];
        }

        return ['dates' => $dates, 'matches' => $cards];
    }

    /**
     * One team's stand-out trends before a match, strongest first:
     * [stat k/n, sentence, type (result, goals, btts, cs), tag, weight, what it points to].
     */
    private function sentences(string $t, array $games, string $side): array
    {
        $n = count($games);
        if ($n < 3) {
            return [];
        }
        $out = [];
        $add = function (int $k, int $of, string $text, string $type, string $tag, float $weight, string $points) use (&$out) {
            $out[] = ['stat' => $k.'/'.$of, 'text' => $text, 'type' => $type, 'tag' => $tag, 'weight' => $weight, 'points' => $points];
        };
        $run = fn (string $cat) => self::run($games, self::test($cat));
        $pos = self::possessive($t);

        if (($k = $run('wins')) >= 3) {
            $add($k, $k, "{$t} have won their last {$k} league games.", 'result', '1X2', $k + 1, 'win');
        } elseif (($k = $run('unbeaten')) >= 4) {
            $add($k, $k, "{$t} are unbeaten in their last {$k} league games.", 'result', '1X2', $k * 0.7, 'unbeaten');
        }
        if (($k = $run('losing')) >= 3) {
            $add($k, $k, "{$t} have lost their last {$k} league games.", 'result', '1X2', $k + 0.5, 'lose');
        } elseif (($k = $run('winless')) >= 4) {
            $add($k, $k, "{$t} are without a win in their last {$k} league games.", 'result', '1X2', $k * 0.7, 'winless');
        }
        // record at this match's venue
        $venue = array_values(array_filter($games, fn ($g) => $g['home'] === ($side === 'home')));
        $vn = count($venue);
        $vw = count(array_filter($venue, fn ($g) => $g['res'] === 'W'));
        if ($vn >= 5 && $vw / $vn >= 0.8) {
            $where = $side === 'home' ? 'home' : 'away';
            $add($vw, $vn, "{$t} have won {$vw} of their {$vn} {$where} league games.", 'result', '1X2', $vw * 0.6, 'win');
        }
        if (($k = $run('over')) >= 3) {
            $add($k, $k, "Over 2.5 goals in {$pos} last {$k} league games.", 'goals', 'Over 2.5', $k, 'over');
        } else {
            $o = count(array_filter($games, fn ($g) => $g['for'] + $g['against'] >= 3));
            if ($n >= 6 && $o / $n >= 0.7) {
                $add($o, $n, "Over 2.5 goals in {$o} of {$pos} {$n} league games.", 'goals', 'Over 2.5', $o * 0.4, 'over');
            }
        }
        if (($k = $run('btts')) >= 3) {
            $add($k, $k, "Both teams scored in {$pos} last {$k} league games.", 'btts', 'GG', $k, 'btts');
        } else {
            $last5 = array_slice($games, -5);
            $b = count(array_filter($last5, fn ($g) => $g['for'] > 0 && $g['against'] > 0));
            if (count($last5) === 5 && $b >= 4) {
                $add($b, 5, "Both teams scored in {$b} of {$pos} last 5 league games.", 'btts', 'GG', $b * 0.6, 'btts');
            }
        }
        $s = count(array_filter($games, fn ($g) => $g['for'] > 0));
        if ($n >= 8 && $s >= $n - 1) {
            $add($s, $n, "{$t} have scored in {$s} of their {$n} league games.", 'btts', 'GG', $s * 0.4, 'btts');
        }
        if (($k = $run('clean')) >= 3) {
            $add($k, $k, "{$t} have kept a clean sheet in their last {$k} league games.", 'cs', 'Clean sheet', $k, 'under');
        }
        if (($k = $run('fts')) >= 3) {
            $add($k, $k, "{$t} have failed to score in their last {$k} league games.", 'cs', 'Clean sheet', $k, 'under');
        }

        return $out;
    }

    /**
     * What the trends point to, strongest first; a pick shorter than 1.25 gives
     * way to the next trend's pick.
     */
    private function trendPick(Fixture $f, array $trends): ?array
    {
        $o = $this->prices[$f->id] ?? [];
        $picks = [];
        foreach ($trends as $t) {
            $team = $t['side'] === 'home' ? $f->home->name : $f->away->name;
            $opp = $t['side'] === 'home' ? $f->away->name : $f->home->name;
            $mine = $t['side'] === 'home' ? '1' : '2';
            $theirs = $t['side'] === 'home' ? '2' : '1';
            $picks[] = match ($t['points']) {
                'win' => ['label' => "{$team} to win", 'odds' => $o['1X2'][$mine] ?? null],
                'unbeaten' => ['label' => "{$team} or draw", 'odds' => $o['DC'][$mine === '1' ? '1X' : 'X2'] ?? null],
                'lose', 'winless' => ($o['1X2'][$theirs] ?? 99) < 2.0 && $t['points'] === 'lose'
                    ? ['label' => "{$opp} to win", 'odds' => $o['1X2'][$theirs] ?? null]
                    : ['label' => "{$opp} or draw", 'odds' => $o['DC'][$theirs === '1' ? '1X' : 'X2'] ?? null],
                'over' => ['label' => 'Over 2.5 goals', 'odds' => $o['OU25']['O'] ?? null],
                'under' => ['label' => 'Under 2.5 goals', 'odds' => $o['OU25']['U'] ?? null],
                'btts' => ['label' => 'Both teams to score', 'odds' => $o['BTTS']['GG'] ?? null],
            };
        }

        return collect($picks)->first(fn ($p) => $p['odds'] && $p['odds'] >= 1.25)
            ?? collect($picks)->first(fn ($p) => $p['odds'])
            ?? $picks[0] ?? null;
    }
}
