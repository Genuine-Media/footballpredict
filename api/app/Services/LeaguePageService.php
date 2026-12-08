<?php

namespace App\Services;

use App\Models\Fixture;
use App\Models\League;
use App\Models\Prediction;
use App\Models\Season;
use App\Http\Presenters\FixturePresenter as P;
use Carbon\CarbonImmutable;

/**
 * The league page's Table, Results and Stats tabs (design: League): the table
 * in its views with qualification zones, recent results by day, the season in
 * numbers, leaders, trends and our record in the league.
 */
class LeaguePageService
{
    /** Qualification and relegation places per league: [from, to, label, colour]. */
    public const ZONES = [
        'ENG' => [[1, 4, 'Champions League', '#1D4ED8'], [5, 5, 'Europa League', '#EA580C'], [6, 6, 'Conference League', '#16A34A'], [18, 20, 'Relegation', '#B42318']],
        'ESP' => [[1, 4, 'Champions League', '#1D4ED8'], [5, 5, 'Europa League', '#EA580C'], [6, 6, 'Conference League', '#16A34A'], [18, 20, 'Relegation', '#B42318']],
        'ITA' => [[1, 4, 'Champions League', '#1D4ED8'], [5, 5, 'Europa League', '#EA580C'], [6, 6, 'Conference League', '#16A34A'], [18, 20, 'Relegation', '#B42318']],
        'GER' => [[1, 4, 'Champions League', '#1D4ED8'], [5, 5, 'Europa League', '#EA580C'], [6, 6, 'Conference League', '#16A34A'], [17, 18, 'Relegation', '#B42318']],
        'FRA' => [[1, 3, 'Champions League', '#1D4ED8'], [4, 4, 'Europa League', '#EA580C'], [5, 5, 'Conference League', '#16A34A'], [16, 18, 'Relegation', '#B42318']],
        'NGA' => [[1, 2, 'CAF Champions League', '#1D4ED8'], [3, 3, 'CAF Confederation Cup', '#EA580C'], [17, 20, 'Relegation', '#B42318']],
    ];

    public function __construct(private MatchPageService $match) {}

    public function build(League $league, ?Season $season): array
    {
        $games = $season ? Fixture::where('season_id', $season->id)->where('status', 'finished')->orderBy('kickoff_at')->get() : collect();
        $tables = $this->match->tables($games);
        $n = $games->count();
        $split = [0, 0, 0];
        $over = $btts = $goals = 0;
        foreach ($games as $g) {
            $split[$g->ft_home > $g->ft_away ? 0 : ($g->ft_home === $g->ft_away ? 1 : 2)]++;
            $over += $g->ft_home + $g->ft_away > 2 ? 1 : 0;
            $btts += $g->ft_home > 0 && $g->ft_away > 0 ? 1 : 0;
            $goals += $g->ft_home + $g->ft_away;
        }
        $pct = fn (int $k) => $n ? (int) round($k / $n * 100) : 0;
        $all = $tables['all'];
        $top5 = function (callable $sort, callable $val) use ($all) {
            $rows = $all;
            usort($rows, $sort);

            return array_map(fn ($r) => ['team' => $r['team'], 'value' => $val($r)], array_slice($rows, 0, 5));
        };
        $played = $all ? max(array_column($all, 'P')) : 0;

        return [
            'season' => MatchPageService::short($season?->label),
            'played' => $played,
            'tables' => $tables,
            'zones' => self::ZONES[$league->code] ?? [],
            'results' => $this->results($league),
            'tiles' => $n ? [
                ['v' => number_format($goals / $n, 2), 'label' => 'Goals per game'],
                ['v' => $pct($over).'%', 'label' => 'Over 2.5 goals'],
                ['v' => $pct($btts).'%', 'label' => 'Both teams scored'],
                ['v' => $pct($split[0]).'%', 'label' => 'Home wins'],
            ] : [],
            'split' => $n ? array_map($pct, $split) : null,
            'leaders' => $all ? [
                ['title' => 'Most goals scored', 'rows' => $top5(fn ($a, $b) => $b['GF'] <=> $a['GF'], fn ($r) => (string) $r['GF'])],
                ['title' => 'Fewest goals conceded', 'rows' => $top5(fn ($a, $b) => $a['GA'] <=> $b['GA'], fn ($r) => (string) $r['GA'])],
                ['title' => 'Most games over 2.5', 'rows' => $top5(fn ($a, $b) => $b['O'] <=> $a['O'], fn ($r) => $r['O'].'/'.$r['P'])],
                ['title' => 'Best form, last 5', 'rows' => $top5(fn ($a, $b) => [$this->last5($b)['pts'], $b['GF']] <=> [$this->last5($a)['pts'], $a['GF']], fn ($r) => $this->last5($r)['pts'].' pts')],
            ] : [],
            'trends' => $this->trends($all),
            'record' => $this->record($league),
        ];
    }

    private function last5(array $r): array
    {
        $w = substr_count($r['form'], 'W');
        $d = substr_count($r['form'], 'D');

        return ['w' => $w, 'l' => substr_count($r['form'], 'L'), 'pts' => $w * 3 + $d];
    }

    /** Finished league games of the last seven days, newest day first. */
    private function results(League $league): array
    {
        $today = PageRules::today();
        $list = Fixture::with(['league', 'home', 'away', 'odds', 'predictions'])->where('league_id', $league->id)
            ->where('status', 'finished')->where('kickoff_at', '>=', $today->copy()->subDays(7)->utc())
            ->orderByDesc('kickoff_at')->get();

        return $list->groupBy(fn ($f) => $f->kickoff_at->copy()->tz(PageRules::tz())->toDateString())
            ->map(fn ($day, $date) => ['date' => $date, 'matches' => $day->sortBy('kickoff_at')->map(fn ($f) => P::card($f))->values()->all()])
            ->values()->all();
    }

    private function trends(array $all): array
    {
        if (! $all) {
            return [];
        }
        $words = ['no', 'one', 'two', 'three', 'four', 'five'];
        $best = $all;
        usort($best, fn ($a, $b) => [$this->last5($b)['w'], $this->last5($b)['pts']] <=> [$this->last5($a)['w'], $this->last5($a)['pts']]);
        $worst = $all;
        usort($worst, fn ($a, $b) => [$this->last5($b)['l'], -$this->last5($b)['pts']] <=> [$this->last5($a)['l'], -$this->last5($a)['pts']]);
        $over = $all;
        usort($over, fn ($a, $b) => $b['O'] <=> $a['O']);
        $out = [];
        $b = $best[0];
        if ($this->last5($b)['w'] > 0) {
            $out[] = $b['team']['name'].' have won '.$words[$this->last5($b)['w']].' of their last five league games.';
        }
        $o = $over[0];
        $out[] = 'Over 2.5 goals in '.$o['O'].' of '.$o['team']['name'].'’s '.$o['P'].' league games.';
        $w = $worst[0];
        if ($this->last5($w)['l'] > 0) {
            $out[] = $w['team']['name'].' have lost '.$words[$this->last5($w)['l']].' of their last five league games.';
        }

        return $out;
    }

    /** Share of our tips in this league that won, last 30 days, per market. */
    private function record(League $league): array
    {
        $since = CarbonImmutable::now()->subDays(30);
        $rows = Prediction::query()->whereIn('market', ['MAIN', 'DC', 'OU25', 'BTTS'])->whereIn('result', ['won', 'lost'])
            ->whereHas('fixture', fn ($q) => $q->where('league_id', $league->id)->where('kickoff_at', '>=', $since))
            ->selectRaw('market, sum(case when result = ? then 1 else 0 end) as won, count(*) as n', ['won'])
            ->groupBy('market')->get()->keyBy('market');
        $out = [];
        foreach (['MAIN' => '1X2', 'DC' => 'Double chance', 'OU25' => 'Over/Under 2.5', 'BTTS' => 'Both teams to score'] as $m => $label) {
            $r = $rows[$m] ?? null;
            if ($r && $r->n > 0) {
                $out[] = ['label' => $label, 'pct' => (int) round($r->won / $r->n * 100), 'won' => (int) $r->won, 'settled' => (int) $r->n];
            }
        }

        return $out;
    }
}
