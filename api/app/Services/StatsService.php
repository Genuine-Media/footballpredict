<?php

namespace App\Services;

use App\Models\Fixture;
use App\Models\League;
use App\Models\LeagueStat;
use App\Models\Season;
use App\Models\TeamStat;
use Illuminate\Support\Collection;

/**
 * League and team statistics for the statistics pages, worked out from the
 * FootyStats results we already store (so every number matches our data).
 */
class StatsService
{
    public function run(): int
    {
        $n = 0;
        foreach (League::where('is_active', true)->get() as $league) {
            $season = $league->currentSeason();
            if ($season) {
                $this->season($league, $season);
                $n++;
            }
        }

        return $n;
    }

    public function season(League $league, Season $season): void
    {
        $games = Fixture::where('season_id', $season->id)->where('status', 'finished')->whereNotNull('ft_home')
            ->orderBy('kickoff_at')->get();

        $this->leagueStats($league, $season, $games);

        $teamIds = Fixture::where('season_id', $season->id)->pluck('home_team_id')
            ->merge(Fixture::where('season_id', $season->id)->pluck('away_team_id'))->unique();
        $table = [];
        foreach ($teamIds as $teamId) {
            $table[$teamId] = self::teamLine($teamId, $games);
        }
        // positions: points, goal difference, goals for, name order
        uasort($table, fn ($a, $b) => [$b['points'], $b['goals_for'] - $b['goals_against'], $b['goals_for']] <=> [$a['points'], $a['goals_for'] - $a['goals_against'], $a['goals_for']]);
        $pos = 1;
        foreach ($table as $teamId => $line) {
            TeamStat::updateOrCreate(['team_id' => $teamId, 'season_id' => $season->id], $line + ['position' => $pos++]);
        }
    }

    private function leagueStats(League $league, Season $season, Collection $games): void
    {
        $n = $games->count();
        $pct = fn (callable $f) => $n ? (int) round(100 * $games->filter($f)->count() / $n) : 0;
        $withCorners = $games->filter(fn ($g) => $g->corners_home !== null && $g->corners_away !== null);

        LeagueStat::updateOrCreate(['league_id' => $league->id, 'season_id' => $season->id], [
            'matches' => $n,
            'goals_avg' => $n ? round($games->sum(fn ($g) => $g->ft_home + $g->ft_away) / $n, 2) : 0,
            'over15_pct' => $pct(fn ($g) => $g->ft_home + $g->ft_away >= 2),
            'over25_pct' => $pct(fn ($g) => $g->ft_home + $g->ft_away >= 3),
            'btts_pct' => $pct(fn ($g) => $g->ft_home > 0 && $g->ft_away > 0),
            'home_win_pct' => $pct(fn ($g) => $g->ft_home > $g->ft_away),
            'draw_pct' => $pct(fn ($g) => $g->ft_home === $g->ft_away),
            'away_win_pct' => $pct(fn ($g) => $g->ft_home < $g->ft_away),
            'corners_avg' => $withCorners->count() ? round($withCorners->avg(fn ($g) => $g->corners_home + $g->corners_away), 1) : null,
        ]);
    }

    /** One team's season line, home/away splits, last-6 form and current streaks. */
    public static function teamLine(int $teamId, Collection $games): array
    {
        $mine = $games->filter(fn ($g) => $g->home_team_id === $teamId || $g->away_team_id === $teamId)->values();
        $rows = $mine->map(function ($g) use ($teamId) {
            $home = $g->home_team_id === $teamId;
            $for = $home ? $g->ft_home : $g->ft_away;
            $against = $home ? $g->ft_away : $g->ft_home;

            return ['home' => $home, 'for' => $for, 'against' => $against, 'res' => $for > $against ? 'W' : ($for === $against ? 'D' : 'L')];
        });

        $split = function (Collection $r) {
            $p = $r->count();
            $pts = $r->sum(fn ($x) => $x['res'] === 'W' ? 3 : ($x['res'] === 'D' ? 1 : 0));

            return [
                'played' => $p, 'won' => $r->where('res', 'W')->count(), 'drawn' => $r->where('res', 'D')->count(),
                'lost' => $r->where('res', 'L')->count(), 'gf' => $r->sum('for'), 'ga' => $r->sum('against'),
                'points' => $pts, 'ppg' => $p ? round($pts / $p, 2) : 0,
                'gf_avg' => $p ? round($r->sum('for') / $p, 2) : 0, 'ga_avg' => $p ? round($r->sum('against') / $p, 2) : 0,
            ];
        };
        $all = $split($rows);
        $p = max(1, $all['played']);
        $last6 = $rows->slice(-6)->values();

        return [
            'played' => $all['played'], 'won' => $all['won'], 'drawn' => $all['drawn'], 'lost' => $all['lost'],
            'goals_for' => $all['gf'], 'goals_against' => $all['ga'], 'points' => $all['points'], 'ppg' => $all['ppg'],
            'ppg_last6' => $last6->count() ? round($last6->sum(fn ($x) => $x['res'] === 'W' ? 3 : ($x['res'] === 'D' ? 1 : 0)) / $last6->count(), 2) : null,
            'form' => $last6->pluck('res')->implode(''),
            'goals_for_avg' => $all['gf_avg'], 'goals_against_avg' => $all['ga_avg'],
            'over25_pct' => (int) round(100 * $rows->filter(fn ($x) => $x['for'] + $x['against'] >= 3)->count() / $p),
            'btts_pct' => (int) round(100 * $rows->filter(fn ($x) => $x['for'] > 0 && $x['against'] > 0)->count() / $p),
            'clean_sheet_pct' => (int) round(100 * $rows->filter(fn ($x) => $x['against'] === 0)->count() / $p),
            'failed_to_score_pct' => (int) round(100 * $rows->filter(fn ($x) => $x['for'] === 0)->count() / $p),
            'home' => $split($rows->where('home', true)->values()),
            'away' => $split($rows->where('home', false)->values()),
            'streaks' => self::streaks($rows),
        ];
    }

    /** Current runs, counted back from the latest game, plus "scored in k of n". */
    public static function streaks(Collection $rows): array
    {
        $rev = $rows->reverse()->values();
        $run = function (callable $test) use ($rev) {
            $n = 0;
            foreach ($rev as $r) {
                if (! $test($r)) {
                    break;
                }
                $n++;
            }

            return $n;
        };

        return [
            'wins' => $run(fn ($r) => $r['res'] === 'W'),
            'unbeaten' => $run(fn ($r) => $r['res'] !== 'L'),
            'losses' => $run(fn ($r) => $r['res'] === 'L'),
            'winless' => $run(fn ($r) => $r['res'] !== 'W'),
            'scored' => $run(fn ($r) => $r['for'] > 0),
            'over25' => $run(fn ($r) => $r['for'] + $r['against'] >= 3),
            'under25' => $run(fn ($r) => $r['for'] + $r['against'] <= 2),
            'btts' => $run(fn ($r) => $r['for'] > 0 && $r['against'] > 0),
            'clean_sheets' => $run(fn ($r) => $r['against'] === 0),
            'no_goals' => $run(fn ($r) => $r['for'] === 0),
            'scored_in' => $rows->filter(fn ($r) => $r['for'] > 0)->count(),
            'played' => $rows->count(),
        ];
    }
}
