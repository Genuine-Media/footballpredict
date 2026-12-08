<?php

namespace App\Services;

use App\Models\Fixture;
use App\Models\League;
use App\Models\Team;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * The Statistics page (design: Stats) and the Trends page (design: Trends):
 * every team's current league runs, counted back from its latest league game
 * this season, overall and at home or away, with its next match and our tip.
 */
class StreaksService
{
    /** Trend lists on the Statistics page: [label, test on one game, pill kind]. */
    public const CATS = ['wins', 'unbeaten', 'losing', 'winless', 'over', 'btts', 'clean', 'fts'];

    /** @var array<string, array> team-season key => games oldest first: home, for, against, res */
    private array $games = [];

    /** @var array<string, array{team: Team, league: League}> */
    private array $who = [];

    private ?Collection $upcoming = null;

    public function __construct(private PageRules $rules) {}

    /** Every team's league games this season (active leagues), oldest first. */
    private function load(): void
    {
        if ($this->games) {
            return;
        }
        $fixtures = Fixture::query()
            ->whereHas('season', fn ($q) => $q->where('is_current', true))
            ->whereHas('league', fn ($q) => $q->where('is_active', true))
            ->where('status', 'finished')->whereNotNull('ft_home')->whereNotNull('ft_away')
            ->orderBy('kickoff_at')
            ->get(['id', 'league_id', 'season_id', 'home_team_id', 'away_team_id', 'ft_home', 'ft_away', 'kickoff_at']);
        $leagues = League::whereIn('id', $fixtures->pluck('league_id')->unique())->get()->keyBy('id');
        $teams = Team::whereIn('id', $fixtures->pluck('home_team_id')->merge($fixtures->pluck('away_team_id'))->unique())->get()->keyBy('id');

        foreach ($fixtures as $f) {
            foreach ([true, false] as $home) {
                $team = $home ? $f->home_team_id : $f->away_team_id;
                $for = $home ? $f->ft_home : $f->ft_away;
                $against = $home ? $f->ft_away : $f->ft_home;
                $key = $team.'-'.$f->season_id;
                $this->games[$key][] = ['home' => $home, 'for' => $for, 'against' => $against, 'res' => $for > $against ? 'W' : ($for === $against ? 'D' : 'L')];
                if (! isset($this->who[$key]) && $teams->has($team) && $leagues->has($f->league_id)) {
                    $this->who[$key] = ['team' => $teams[$team], 'league' => $leagues[$f->league_id]];
                }
            }
        }
    }

    /** Fixtures from today to the end of the fixture window that have not finished. */
    private function upcoming(): Collection
    {
        if ($this->upcoming === null) {
            $today = PageRules::today();
            $dates = [];
            for ($i = 0; $i <= (int) config('footballpredict.days_ahead', 6); $i++) {
                $dates[] = $today->copy()->addDays($i)->toDateString();
            }
            $this->upcoming = $this->rules->fixturesOn($dates)
                ->filter(fn (Fixture $f) => ! in_array($f->status, ['finished', 'postponed', 'abandoned', 'cancelled'], true))
                ->sortBy(fn (Fixture $f) => $f->kickoff_at->timestamp)->values();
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
        $f = $this->upcoming()->first(fn (Fixture $f) => $f->home_team_id === $teamId || $f->away_team_id === $teamId);
        if (! $f) {
            return null;
        }
        $odds = $f->odds->where('market', '1X2')->keyBy('selection');
        $main = $f->predictions->firstWhere('market', 'MAIN');

        return [
            'path' => $f->path(),
            'home' => $f->home->name,
            'away' => $f->away->name,
            'at_home' => $f->home_team_id === $teamId,
            'kickoff' => $f->kickoff_at->toIso8601ZuluString(),
            'day' => self::dayKey($f->kickoff_at),
            'odds' => [$odds->get('1')?->odds, $odds->get('X')?->odds, $odds->get('2')?->odds],
            'tip' => $main?->selection,
            'tip_odds' => $main?->odds,
            'btts' => ($b = $f->predictions->firstWhere('market', 'BTTS')) ? ['tip' => $b->selection, 'odds' => $b->odds] : null,
        ];
    }

    /** /statistics: trend lists, the top three trends and league trends this season. */
    public function statsPage(): array
    {
        $this->load();
        $teams = [];
        $cats = array_fill_keys(self::CATS, []);
        foreach ($this->games as $key => $games) {
            if (! isset($this->who[$key])) {
                continue;
            }
            $scoped = ['all' => $games, 'home' => array_values(array_filter($games, fn ($g) => $g['home'])), 'away' => array_values(array_filter($games, fn ($g) => ! $g['home']))];
            $hit = false;
            foreach (self::CATS as $cat) {
                $row = [];
                $best = 0;
                foreach ($scoped as $scope => $list) {
                    $n = self::run($list, self::test($cat));
                    $row[$scope] = [$n, self::pills($cat, $list)];
                    $best = max($best, $n);
                }
                if ($best >= 2) {
                    $cats[$cat][] = ['key' => $key, 'best' => $best] + $row;
                    $hit = true;
                }
            }
            if ($hit) {
                ['team' => $team, 'league' => $league] = $this->who[$key];
                $teams[$key] = [
                    'name' => $team->name, 'code' => $league->code, 'league' => $league->name,
                    'league_path' => $league->path(), 'next' => $this->next($team->id),
                ];
            }
        }
        foreach ($cats as $cat => $rows) {
            usort($rows, fn ($a, $b) => [$b['all'][0], $b['best']] <=> [$a['all'][0], $a['best']]);
            $cats[$cat] = array_map(fn ($r) => ['team' => $r['key'], 'all' => $r['all'], 'home' => $r['home'], 'away' => $r['away']], array_slice($rows, 0, 80));
        }
        $used = array_unique(array_merge(...array_map(fn ($rows) => array_column($rows, 'team'), array_values($cats))));

        return [
            'top' => $this->topTrends($cats, $teams),
            'teams' => array_intersect_key($teams, array_flip($used)),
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
        $rows = [];
        $byLeague = [];
        foreach ($this->games as $key => $games) {
            if (isset($this->who[$key])) {
                $byLeague[$this->who[$key]['league']->id][] = $games;
            }
        }
        $leagues = League::where('is_active', true)->orderBy('sort_order')->get();
        foreach ($leagues as $l) {
            $teamGames = $byLeague[$l->id] ?? [];
            // each game appears once from the home side
            $home = array_merge(...array_map(fn ($g) => array_values(array_filter($g, fn ($x) => $x['home'])), $teamGames ?: [[]]));
            $n = count($home);
            if (! $n) {
                continue;
            }
            $pct = fn (callable $t) => (int) round(100 * count(array_filter($home, $t)) / $n);
            $rows[] = [
                'code' => $l->code, 'name' => $l->name, 'path' => $l->path(), 'games' => $n,
                'goals' => round(array_sum(array_map(fn ($g) => $g['for'] + $g['against'], $home)) / $n, 2),
                'over' => $pct(fn ($g) => $g['for'] + $g['against'] >= 3),
                'btts' => $pct(fn ($g) => $g['for'] > 0 && $g['against'] > 0),
                'home' => $pct(fn ($g) => $g['res'] === 'W'),
                'draw' => $pct(fn ($g) => $g['res'] === 'D'),
                'away' => $pct(fn ($g) => $g['res'] === 'L'),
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
                $games = $this->games[$team->id.'-'.$f->season_id] ?? [];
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
            $main = $f->predictions->firstWhere('market', 'MAIN');
            $state = \App\Http\Presenters\FixturePresenter::state($f);
            $cards[] = [
                'day' => $local->toDateString(),
                'kickoff' => $f->kickoff_at->toIso8601ZuluString(),
                'live' => in_array($state, ['live', 'ht'], true) ? ($state === 'ht' ? 'HT' : ($f->live_minute ? $f->live_minute."'" : 'LIVE')) : null,
                'league' => ['code' => $f->league->code, 'name' => $f->league->name],
                'home' => $f->home->name, 'away' => $f->away->name, 'path' => $f->path(),
                'tip' => $main?->selection,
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
        $o = [];
        foreach ($f->odds as $x) {
            $o[$x->market][$x->selection] = $x->odds;
        }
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
