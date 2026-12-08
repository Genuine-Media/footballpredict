<?php

namespace App\Services;

use App\Http\Presenters\FixturePresenter as P;
use App\Models\Fixture;
use App\Models\League;
use App\Models\MatchAnalysis;
use Carbon\Carbon;
use Illuminate\Support\Collection;

/**
 * Match previews (design: Previews and Article): one for every match in the
 * leagues marked for previews, written from our data the day before kick-off.
 * A match whose analysis an analyst published in the admin is a desk preview
 * (their headline); the rest are auto previews.
 */
class PreviewService
{
    private const WORDS = ['no', 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine', 'ten', 'eleven', 'twelve', 'thirteen', 'fourteen', 'fifteen', 'sixteen', 'seventeen', 'eighteen', 'nineteen', 'twenty'];

    /** Crest colours when we hold none for a team. */
    private const COLORS = ['#034694', '#C8102E', '#1D4ED8', '#B91C1C', '#15803D', '#A16207', '#0E7490', '#7C3AED', '#BE185D', '#1E3A8A', '#9A3412', '#334155'];

    private const AFRICA = ['Nigeria', 'Kenya', 'Uganda', 'Ghana', 'South Africa', 'Egypt', 'Morocco', 'Tanzania', 'Zambia', 'Algeria', 'Tunisia'];

    public function __construct(private PageRules $rules, private MatchPageService $page) {}

    // ---------- addresses ----------

    /** chelsea-vs-liverpool-2026-12-04 */
    public static function slug(Fixture $f): string
    {
        return preg_replace('/-prediction$/', '', $f->slug).'-'.$f->kickoff_at->copy()->tz(PageRules::tz())->toDateString();
    }

    public static function path(Fixture $f): string
    {
        return '/match-previews/'.self::slug($f);
    }

    public function find(string $slug): ?Fixture
    {
        if (! preg_match('/^([a-z0-9-]+)-(\d{4}-\d{2}-\d{2})$/', $slug, $m)) {
            return null;
        }
        [$from, $to] = PageRules::dayBounds($m[2]);

        return Fixture::with(['league', 'season', 'home', 'away', 'odds', 'predictions'])
            ->where('slug', $m[1].'-prediction')->whereBetween('kickoff_at', [$from, $to->copy()->subSecond()])
            ->whereHas('league', fn ($q) => $q->where('is_active', true)->where('has_previews', true))->first();
    }

    // ---------- small helpers ----------

    private static function word(int $n): string
    {
        return self::WORDS[$n] ?? (string) $n;
    }

    private static function num(int $n): string
    {
        return $n <= 10 ? self::word($n) : (string) $n;
    }

    private static function f2(?float $v): string
    {
        return $v === null ? '–' : number_format($v, 2);
    }

    private static function pct(?float $o): int
    {
        return $o ? (int) round(100 / $o) : 0;
    }

    /** "a 78%" / "an 89%" */
    private static function an(int $n): string
    {
        return (str_starts_with((string) $n, '8') || $n === 11 || $n === 18) ? 'an ' : 'a ';
    }

    private static function odds1x2(Fixture $f): ?array
    {
        $o = $f->odds->where('market', '1X2')->pluck('odds', 'selection');

        return isset($o['1'], $o['X'], $o['2']) ? [(float) $o['1'], (float) $o['X'], (float) $o['2']] : null;
    }

    private static function analysis(Fixture $f): ?MatchAnalysis
    {
        return MatchAnalysis::where('fixture_id', $f->id)->where('status', 'published')->first();
    }

    private static function tipLong(string $tip, string $h, string $a): string
    {
        return ['1' => "{$h} to win", '2' => "{$a} to win", 'X' => 'Draw', '1X' => "{$h} or draw (1X)", 'X2' => "{$a} or draw (X2)", '12' => "{$h} or {$a} (12)"][$tip] ?? $tip;
    }

    /** The one-line summary on the previews list, written from the numbers. */
    public static function summary(Fixture $f): ?string
    {
        $main = $f->predictions->firstWhere('market', 'MAIN');
        $o = self::odds1x2($f);
        if (! $main || ! $o) {
            return null;
        }
        $h = $f->home->name;
        $a = $f->away->name;
        $tip = $main->selection;
        if ($tip === '1' || $tip === '2') {
            $p = self::pct($o[$tip === '1' ? 0 : 2]);

            return 'Our model gives '.($tip === '1' ? $h : $a).' '.self::an($p).$p.'% chance to win'.($tip === '1' ? ' at home.' : ' away.');
        }
        if ($tip === 'X') {
            $p = self::pct($o[1]);

            return 'Little between them: our model makes the draw '.self::an($p).$p.'% chance.';
        }
        $side = $tip === '1X' ? 0 : 2;
        $p = self::pct($o[$side]) + self::pct($o[1]);

        return 'Our model gives '.($side === 0 ? $h : $a).' or the draw '.self::an($p).$p.'% chance, so we take '.$tip.'.';
    }

    // ---------- the list ----------

    /** Leagues we write previews for, in league order. */
    private function leagues(): Collection
    {
        return League::where('is_active', true)->where('has_previews', true)->orderBy('sort_order')->get();
    }

    /** Teams with at least one finished league game this season (a preview needs the table). */
    private function playedTeams(Collection $fixtures): array
    {
        $seasons = $fixtures->pluck('season_id')->filter()->unique()->values();
        if ($seasons->isEmpty()) {
            return [];
        }
        $out = [];
        Fixture::whereIn('season_id', $seasons)->where('status', 'finished')->whereNotNull('ft_home')
            ->select(['home_team_id', 'away_team_id', 'season_id'])->distinct()->get()
            ->each(function ($g) use (&$out) {
                $out[$g->home_team_id.'-'.$g->season_id] = true;
                $out[$g->away_team_id.'-'.$g->season_id] = true;
            });

        return $out;
    }

    private function writable(Fixture $f, array $played): bool
    {
        return $f->predictions->firstWhere('market', 'MAIN') && self::odds1x2($f)
            && isset($played[$f->home_team_id.'-'.$f->season_id], $played[$f->away_team_id.'-'.$f->season_id]);
    }

    /** Matches in the preview leagues on these site days, with the analyst's headline where one was published. */
    private function fixtures(array $dates): Collection
    {
        $ids = $this->leagues()->pluck('id')->all();

        return $this->rules->fixturesOn($dates)->filter(fn (Fixture $f) => in_array($f->league_id, $ids, true) && ! in_array($f->status, ['postponed', 'cancelled'], true))->values();
    }

    /** /match-previews: today's and tomorrow's previews by league, and the leagues we cover. */
    public function list(): array
    {
        $today = PageRules::today();
        $dates = [$today->toDateString(), $today->copy()->addDay()->toDateString()];
        $fixtures = $this->fixtures($dates);
        $played = $this->playedTeams($fixtures);
        $desk = MatchAnalysis::whereIn('fixture_id', $fixtures->pluck('id'))->where('status', 'published')->get()->keyBy('fixture_id');
        $days = [];
        foreach ($dates as $i => $date) {
            [$from, $to] = PageRules::dayBounds($date);
            $items = $fixtures->filter(fn (Fixture $f) => $f->kickoff_at->between($from, $to->copy()->subSecond()))
                ->map(function (Fixture $f) use ($played, $desk) {
                    $main = $f->predictions->firstWhere('market', 'MAIN');
                    $a = $desk->get($f->id);
                    $ok = $this->writable($f, $played);
                    $card = P::card($f);

                    return [
                        'id' => $f->id, 'league' => $card['league'], 'kickoff' => $card['kickoff'], 'state' => $card['state'], 'minute' => $card['minute'], 'score' => $card['score'],
                        'home' => $f->home->name, 'away' => $f->away->name,
                        'tip' => $main?->selection, 'tip_odds' => $main?->odds, 'result' => $main?->result,
                        'desk' => (bool) $a, 'summary' => $a?->headline ?: self::summary($f),
                        'path' => $ok ? self::path($f) : $f->path(),
                    ];
                })->values()->all();
            $days[] = ['key' => $i === 0 ? 'today' : 'tomorrow', 'date' => $date, 'items' => $items];
        }
        $counts = $fixtures->countBy(fn ($f) => $f->league->code);

        return [
            'days' => $days,
            'leagues' => $this->leagues()->map(fn (League $l) => [
                'code' => $l->code, 'name' => $l->name, 'country' => $l->country,
                'title' => $l->country.' - '.self::shortName($l),
                'group' => in_array($l->country, self::AFRICA, true) ? 'africa' : 'top',
                'n' => $counts->get($l->code, 0),
            ])->values()->all(),
        ];
    }

    /** "Kenya Premier League" → "Premier League", "Saudi Pro League" → "Pro League" (after the country). */
    private static function shortName(League $l): string
    {
        $first = strtok($l->country, ' ');

        return str_starts_with($l->name, $first.' ') ? substr($l->name, strlen($first) + 1) : $l->name;
    }

    /** Newest previews for the homepage slider: desk previews first, then the next kick-offs. */
    public function latest(int $n = 4): array
    {
        $today = PageRules::today();
        $fixtures = $this->fixtures([$today->toDateString(), $today->copy()->addDay()->toDateString()])
            ->filter(fn ($f) => P::state($f) === 'up');
        $played = $this->playedTeams($fixtures);
        $desk = MatchAnalysis::whereIn('fixture_id', $fixtures->pluck('id'))->where('status', 'published')->get()->keyBy('fixture_id');

        return $fixtures->filter(fn ($f) => $this->writable($f, $played))
            ->sortBy(fn ($f) => [$desk->has($f->id) ? 0 : 1, $f->kickoff_at->timestamp])->take($n)
            ->map(fn ($f) => ['title' => $this->title($f, $desk->get($f->id)), 'path' => self::path($f)])->values()->all();
    }

    /** A league page's "Match previews" card: the next three. */
    public function forLeague(League $league, int $n = 3): array
    {
        if (! $league->has_previews) {
            return [];
        }
        $today = PageRules::today();
        $dates = [];
        for ($i = 0; $i <= 6; $i++) {
            $dates[] = $today->copy()->addDays($i)->toDateString();
        }
        $fixtures = $this->rules->fixturesOn($dates)->filter(fn ($f) => $f->league_id === $league->id && P::state($f) === 'up');
        $played = $this->playedTeams($fixtures);
        $desk = MatchAnalysis::whereIn('fixture_id', $fixtures->pluck('id'))->where('status', 'published')->get()->keyBy('fixture_id');

        return $fixtures->filter(fn ($f) => $this->writable($f, $played))->sortBy(fn ($f) => $f->kickoff_at->timestamp)->take($n)
            ->map(function ($f) use ($desk, $today) {
                $a = $desk->get($f->id);
                $day = $f->kickoff_at->copy()->tz(PageRules::tz())->startOfDay();

                return [
                    'title' => $a?->headline ?: "{$f->home->name} vs {$f->away->name} prediction and tips",
                    'meta' => ($a ? 'Desk' : 'Auto').' preview · '.($day->equalTo($today) ? 'Today' : $day->format('l')),
                    'path' => self::path($f),
                ];
            })->values()->all();
    }

    /** The match page's "Read our full preview" link, when there is a preview. */
    public function pathFor(Fixture $f): ?string
    {
        if (! $f->league->has_previews || ! $f->league->is_active) {
            return null;
        }

        return $this->writable($f, $this->playedTeams(collect([$f]))) ? self::path($f) : null;
    }

    private function title(Fixture $f, ?MatchAnalysis $a): string
    {
        $main = $f->predictions->firstWhere('market', 'MAIN');

        return $a?->headline ?: "{$f->home->name} vs {$f->away->name} prediction: ".self::tipLong($main->selection, $f->home->name, $f->away->name).' at '.self::f2($main->odds);
    }

    // ---------- the article ----------

    private static function code(\App\Models\Team $t): string
    {
        return strtoupper($t->short_code ?: substr(preg_replace('/[^A-Za-z]/', '', $t->name), 0, 3));
    }

    private static function color(int $id, ?string $avoid = null): string
    {
        $c = self::COLORS[$id % count(self::COLORS)];

        return $c === $avoid ? self::COLORS[($id + 5) % count(self::COLORS)] : $c;
    }

    /**
     * The design's article, written from our data: headline, summary, the
     * short version, form, head to head, goals, our prediction and best bets.
     * Null when we can't write one yet (no tip, no odds or no table).
     */
    public function article(Fixture $f): ?array
    {
        $main = $f->predictions->firstWhere('market', 'MAIN');
        $odds = self::odds1x2($f);
        if (! $main || ! $odds || ! $main->odds) {
            return null;
        }
        $games = $f->season_id ? Fixture::where('season_id', $f->season_id)->where('status', 'finished')->whereNotNull('ft_home')
            ->where('kickoff_at', '<', $f->kickoff_at)->orderBy('kickoff_at')->get() : collect();
        $table = $this->page->tables($games)['all'];
        $at = fn (int $id) => collect($table)->search(fn ($r) => $r['team']['id'] === $id);
        $hi = $at($f->home_team_id);
        $ai = $at($f->away_team_id);
        if ($hi === false || $ai === false) {
            return null;
        }
        $hr = $table[$hi];
        $ar = $table[$ai];
        $hf = $this->page->figures($games, $f->home_team_id);
        $af = $this->page->figures($games, $f->away_team_id);
        $h2hList = $this->page->h2h($f);
        $analysis = self::analysis($f);
        $desk = (bool) $analysis;

        $h = $f->home->name;
        $a = $f->away->name;
        $team = [$h, $a];
        $tip = $main->selection;
        $tipOdds = (float) $main->odds;
        $isDC = strlen($tip) === 2;
        $fav = $odds[0] <= $odds[2] ? 0 : 2;
        $favTeam = $fav === 0 ? $h : $a;
        $other = $fav === 0 ? $a : $h;
        $six = fn ($r) => max(1, $r['fW'] + $r['fD'] + $r['fL']);
        $ppg6 = [round($hr['fPts'] / $six($hr), 2), round($ar['fPts'] / $six($ar), 2)];
        $better = $ppg6[0] >= $ppg6[1] ? 0 : 1;
        $tipLong = self::tipLong($tip, $h, $a);
        $tipTeam = in_array($tip, ['2', 'X2'], true) ? $a : $h;

        // goals pick: the likelier of our Both teams to score and Over/Under 2.5 tips
        $btts = $f->predictions->firstWhere('market', 'BTTS');
        $ou = $f->predictions->firstWhere('market', 'OU25');
        $gp = collect([$btts, $ou])->filter(fn ($p) => $p && $p->odds)->sortBy('odds')->first();
        $goalsTip = $gp?->selection;
        $goalsOdds = $gp?->odds;
        $GOALS = ['GG' => ['Both teams to score', 'both teams to score', 'both-teams-to-score'], 'NG' => ['Not both teams to score', 'NG (not both teams to score)', 'NG'],
            'O' => ['Over 2.5 goals', 'over 2.5 goals', 'over 2.5'], 'U' => ['Under 2.5 goals', 'under 2.5 goals', 'under 2.5']][$goalsTip] ?? null;

        // head to head, from the home side's view
        $n = count($h2hList);
        $hw = $aw = $d = 0;
        foreach ($h2hList as $m) {
            if ($m['hs'] === $m['as']) {
                $d++;
            } elseif (($m['hs'] > $m['as']) === ($m['home_id'] === $f->home_team_id)) {
                $hw++;
            } else {
                $aw++;
            }
        }
        $wins = [$hw, $aw];
        $lead = $wins[0] >= $wins[1] ? 0 : 1;
        $drawShare = $n ? $d / $n : 0;

        // summary under the headline
        if ($tip === '12') {
            $dek = 'A draw looks the least likely result here. Double chance 12 at '.self::f2($tipOdds).' covers either side winning.';
        } elseif ($isDC) {
            $dek = $team[$better].' arrive in better form, but '.($drawShare >= 0.45 ? 'this fixture keeps ending level' : 'this one looks closer than the table suggests')
                .'. Double chance '.$tip.' at '.self::f2($tipOdds).' covers the two likeliest results.';
        } elseif ($tip === 'X') {
            $dek = 'Little separates these two'.($n >= 3 ? ', and '.self::word($d).' of the last '.self::num($n).' meetings were draws' : '').'. Our tip is the draw at '.self::f2($tipOdds).'.';
        } else {
            $mine = $tipTeam === $h ? $hw : $aw;
            $theirs = $tipTeam === $h ? $aw : $hw;
            $leads = $n >= 3 && $mine > max($theirs, $d);
            $dek = $tipTeam.($tipTeam === $team[$better] ? ' arrive in better form' : ' are our model’s favourites').($leads ? ' and have the better record in this fixture' : '')
                .'. Our tip is '.$tipTeam.' to win at '.self::f2($tipOdds).'.';
        }
        $title = $this->title($f, $analysis);

        // the short version
        $pos = [$hi + 1, $ai + 1];
        $pts = [$hr['Pts'], $ar['Pts']];
        $top = $pos[0] < $pos[1] ? 0 : 1;
        $gap = abs($pts[0] - $pts[1]);
        $played = max($hr['P'], $ar['P']);
        $short = [$team[$top].' are '.MatchPageService::ordinal($pos[$top]).' and '.$team[1 - $top].' '.MatchPageService::ordinal($pos[1 - $top]).', '
            .($gap === 0 ? 'level on points' : ($gap === 1 ? 'one point apart' : self::word($gap).' points apart')).' after '.$played.' games.'];
        if ($n >= 3) {
            if ($d > max($wins)) {
                $short[] = ucfirst(self::word($d)).' of the last '.self::num($n).' meetings were draws. '
                    .($wins[0] === $wins[1] ? 'Each side won '.self::word($wins[0]).'.' : $team[$lead].' won '.self::word($wins[$lead]).', '.$team[1 - $lead].' '.self::word($wins[1 - $lead]).'.');
            } else {
                $short[] = $team[$lead].' won '.self::word($wins[$lead]).' of the last '.self::num($n).' meetings; '.$team[1 - $lead].' won '.self::word($wins[1 - $lead]).' and '.self::word($d).' ended level.';
            }
        } elseif ($n > 0) {
            $short[] = "{$h} and {$a} have met ".($n === 1 ? 'once' : 'twice').' in the games we hold: '.self::word($hw).' '.($hw === 1 ? 'win' : 'wins')." for {$h}, ".self::word($d).' '.($d === 1 ? 'draw' : 'draws').' and '.self::word($aw).' '.($aw === 1 ? 'win' : 'wins')." for {$a}.";
        }
        $short[] = $tip === '12' ? 'Our data research and evidence expects a winner here, so our expert picked 12: either side to win.'
            : ($isDC ? 'Our data research and evidence leans '.$favTeam.' to win, but the draw is too likely to ignore, so our expert picked '.$tip.'.'
            : ($tip === 'X' ? 'Our data research and evidence sees little between the sides, so our expert picked the draw.'
                : 'Our data research and evidence leans '.$tipTeam.' to win, and our expert agrees.'));

        // form
        $lastN = self::word(min(6, $hr['P'], $ar['P']));
        $formText = $ppg6[0] === $ppg6[1]
            ? 'Both sides have taken '.self::f2($ppg6[0]).' points a game over their last '.$lastN.' league matches.'
            : $team[$better].' have taken '.self::f2($ppg6[$better]).' points a game over their last '.$lastN.' league matches, '.$team[1 - $better].' '.self::f2($ppg6[1 - $better]).'.';
        $scored = [[$hf['all']['scored_n'], $hf['all']['n']], [$af['all']['scored_n'], $af['all']['n']]];
        $side = null;
        foreach ([0, 1] as $s) {
            [$k, $m] = $scored[$s];
            if ($m >= 6 && $k / $m >= 0.85 && ($side === null || $k / $m > $scored[$side][0] / $scored[$side][1])) {
                $side = $s;
            }
        }
        if ($side !== null) {
            $formText .= ' '.$team[$side].' have '.($side === $better ? 'also ' : '').'scored in '.$scored[$side][0].' of their '.$scored[$side][1].' league games this season'
                .(in_array($goalsTip, ['GG', 'O'], true) ? ', which is why goals at both ends look likely.' : '.');
        }

        // head to head text
        $h2hText = null;
        if ($n) {
            $oldest = Carbon::parse($h2hList[$n - 1]['date'])->tz(PageRules::tz());
            $newest = Carbon::parse($h2hList[0]['date'])->tz(PageRules::tz());
            $when = $newest->diffInMonths(now(), true) >= 11 ? $newest->format('F Y') : $newest->format('F');
            $h2hText = 'The '.self::num($n).' '.($n === 1 ? 'meeting' : 'meetings').' since '.$oldest->format('F Y').' '.($n === 1 ? 'has' : 'have').' produced '.($d === 1 ? 'one draw' : self::word($d).' draws').'. '
                .($wins[0] === $wins[1] ? 'Each side won '.self::word($wins[0]) : $team[$lead].' won '.self::word($wins[$lead]).' and '.$team[1 - $lead].' '.self::word($wins[1 - $lead]))
                .', and the most recent meeting, in '.$when.', finished '.$h2hList[0]['hs'].'-'.$h2hList[0]['as'].'.';
        }

        // goals
        $g = ['hFor' => $hf['home']['gf'], 'hAg' => $hf['home']['ga'], 'aFor' => $af['away']['gf'], 'aAg' => $af['away']['ga']];
        $xg = [round(($g['hFor'] + $g['aAg']) / 2, 2), round(($g['hAg'] + $g['aFor']) / 2, 2)];
        $xgTotal = $xg[0] + $xg[1];
        $venue = $f->stadium ?: null;
        $goalsText = ($venue ? 'At '.$venue.' ' : 'At home ').$h.' score '.self::f2($g['hFor']).' goals a game and concede '.self::f2($g['hAg']).'. Away from home '.$a.' score '.self::f2($g['aFor'])
            .' and concede '.self::f2($g['aAg']).'. Our expected goals come out at '.self::f2($xg[0]).' for '.$h.' and '.self::f2($xg[1]).' for '.$a.', about '.self::word((int) round($xgTotal)).' in total.';

        // our prediction
        $p1 = 'The numbers favour '.$favTeam.', and our data driven model makes them the most likely winners at '.self::f2($odds[$fav]).' odds.';
        $otherLosses = $fav === 0 ? $hw : $aw;
        if ($n >= 3 && $drawShare >= 0.4) {
            $p1 .= ' But this fixture has '.($drawShare > 0.5 ? 'ended level more often than not' : ($drawShare == 0.5 ? 'ended level in half of the last '.self::num($n).' meetings' : 'often ended level'))
                .($otherLosses / $n <= 0.34 ? ', and '.$other.' have lost only '.self::word($otherLosses).' of the last '.self::num($n).' meetings.' : '.');
        }
        $p2 = [['t' => 'So '.($desk ? 'the desk backs ' : 'we back ')], ['t' => $tipLong.' at '.self::f2($tipOdds), 'b' => true]];
        $p2[] = ['t' => $tip === '12' ? ': it wins if either side wins; only a draw loses it.' : ($isDC ? ': it wins if '.($tip === 'X2' ? $a : ($tip === '1X' ? $h : $h.' or '.$a)).' win or if the game is drawn.' : '.')];
        if ($GOALS) {
            $weak = $g['hFor'] <= $g['aFor'] ? 0 : 1;
            $p2[] = ['t' => [
                'GG' => ' With both sides scoring freely, we also like ',
                'NG' => ' '.$team[$weak].' score only '.self::f2($weak === 0 ? $g['hFor'] : $g['aFor']).' goals a game '.($weak === 0 ? 'at home' : 'away').', so we also like ',
                'O' => ' We expect goals, so we also like ', 'U' => ' We expect a tight game, so we also like ',
            ][$goalsTip]];
            $p2[] = ['t' => $GOALS[1].' at '.self::f2($goalsOdds), 'b' => true];
            $p2[] = ['t' => $main->predicted_score ? '. Our score tip is '.$h.' '.$main->predicted_score.' '.$a.'.' : '.'];
        } elseif ($main->predicted_score) {
            $p2[] = ['t' => ' Our score tip is '.$h.' '.$main->predicted_score.' '.$a.'.'];
        }

        // best bets, graded at full time
        $done = $f->status === 'finished' && $f->ft_home !== null;
        $r = $done ? [$f->ft_home, $f->ft_away] : null;
        $outcome = $r ? ($r[0] > $r[1] ? '1' : ($r[0] === $r[1] ? 'X' : '2')) : null;
        $score = $main->predicted_score;
        $cs = $f->predictions->firstWhere('market', 'CS');
        $bets = [[
            'tip' => $tip, 'name' => preg_replace('/ \((1X|X2|12)\)$/', '', $tipLong), 'note' => ($desk ? 'Desk best bet' : 'Best bet').($isDC ? ' · double chance' : ' · 1X2'),
            'odds' => $tipOdds, 'won' => $r ? str_contains($tip, $outcome) : null, 'short' => $tip,
        ]];
        if ($GOALS) {
            $won = $r ? ['GG' => $r[0] > 0 && $r[1] > 0, 'NG' => ! ($r[0] > 0 && $r[1] > 0), 'O' => $r[0] + $r[1] > 2, 'U' => $r[0] + $r[1] < 3][$goalsTip] : null;
            $bets[] = ['tip' => $goalsTip, 'name' => $GOALS[0], 'note' => 'Goal bet', 'odds' => $goalsOdds, 'won' => $won, 'short' => $GOALS[2]];
        }
        if ($isDC || $tip === 'X') {
            $bets[] = ['tip' => $fav === 0 ? '1' : '2', 'name' => $favTeam.' to win', 'note' => 'Model pick · riskier', 'odds' => $odds[$fav],
                'won' => $r ? $outcome === ($fav === 0 ? '1' : '2') : null, 'short' => 'straight '.$favTeam.' win', 'model' => true];
        } elseif ($score) {
            $bets[] = ['tip' => $score, 'name' => 'Correct score '.$score, 'note' => 'Long shot', 'odds' => $cs?->odds,
                'won' => $r ? ($r[0].'-'.$r[1]) === $score : null, 'short' => 'correct score '.$score];
        }

        // the note above the prediction
        if ($done) {
            $wonB = array_values(array_filter($bets, fn ($b) => $b['won']));
            $lostB = array_values(array_filter($bets, fn ($b) => ! $b['won']));
            $join = fn (array $x) => count($x) < 2 ? implode('', $x) : implode(', ', array_slice($x, 0, -1)).' and '.end($x);
            if (! $lostB) {
                $text = count($bets) === 3 ? 'All three of our tips won.' : 'All our tips won.';
            } elseif (! $wonB) {
                $text = 'None of our tips won this time.';
            } else {
                $text = 'Our '.$join(array_map(fn ($b) => $b['short'], $wonB)).(count($wonB) > 1 ? ' tips' : ' tip').' won. '
                    .ucfirst($join(array_map(fn ($b) => 'the '.(($b['model'] ?? false) ? $b['short'] : $b['short'].' tip'), $lostB))).' did not.';
            }
            $banner = ['kind' => 'ft', 'strong' => "Full time: {$h} {$r[0]}-{$r[1]} {$a}.", 'text' => $text];
        } else {
            $where = array_filter([$f->league->name, $f->matchday ? 'Round '.$f->matchday : null, $venue ? 'at '.$venue : null]);
            $banner = ['kind' => in_array(P::state($f), ['live', 'ht'], true) ? 'live' : 'up', 'strong' => null,
                'text' => ($where ? implode(', ', $where).'. ' : '').'We update this preview with team news two hours before kick-off.'];
        }

        $published = $analysis?->published_at ?? $f->kickoff_at->copy()->subDay();
        if ($published->isFuture()) {
            $published = now();
        }
        $readMin = $desk ? 3 : 2;
        $card = P::card($f);
        $hc = self::color($f->home_team_id);

        return [
            'slug' => self::slug($f), 'path' => self::path($f), 'match_path' => $f->path(),
            'league' => ['code' => $f->league->code, 'name' => $f->league->name, 'path' => $f->league->path()],
            'kickoff' => $card['kickoff'], 'state' => $card['state'], 'minute' => $card['minute'], 'score' => $card['score'],
            'auto' => ! $desk, 'title' => $title, 'dek' => $dek,
            'author' => $desk ? 'FootballPredict Desk' : 'FootballPredict Data Desk',
            'byline' => $published->copy()->tz(PageRules::tz())->format('D j F Y, H:i').' · '.$readMin.' min read · '.($done ? 'Updated at full time' : 'Team news update two hours before kick-off'),
            'published' => $published->toIso8601ZuluString(),
            'h' => $h, 'a' => $a, 'h_code' => self::code($f->home), 'a_code' => self::code($f->away),
            'h_color' => $hc, 'a_color' => self::color($f->away_team_id, $hc),
            'banner' => $banner,
            'tip' => $tip, 'tip_long' => $tipLong, 'tip_odds' => $tipOdds, 'odds' => $odds,
            'score_tip' => $score, 'goals_name' => $GOALS[0] ?? null,
            'short' => $short, 'form_text' => $formText,
            'forms' => [['team' => $h, 'games' => $hr['form']], ['team' => $a, 'games' => $ar['form']]],
            'h2h_text' => $h2hText, 'h2h' => $n ? ['hw' => $hw, 'd' => $d, 'aw' => $aw] : null,
            'goals_text' => $goalsText,
            'stats' => [
                [self::f2($g['hFor']), $h.' goals a game at home'], [self::f2($g['hAg']), $h.' conceded a game at home'],
                [self::f2($g['aFor']), $a.' goals a game away'], [self::f2($xgTotal), 'Expected goals in this match'],
            ],
            'pred' => [[['t' => $p1]], $p2],
            'bets' => array_map(fn ($b) => ['tip' => $b['tip'], 'name' => $b['name'], 'note' => $b['note'], 'odds' => $b['odds'], 'res' => $b['won'] === null ? null : ($b['won'] ? 'won' : 'lost')], $bets),
            'about_title' => $desk ? 'About the FootballPredict Desk' : 'How this preview was made',
            'about_text' => $desk ? 'Our analysts check every prediction our model makes before it goes live, and we grade every tip after full time on our'
                : 'This preview was written automatically from our match data, then checked by an analyst before it went live. We grade every tip after full time on our',
        ];
    }
}
