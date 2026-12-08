<?php

namespace App\Services;

use App\Models\Fixture;
use App\Models\Season;
use App\Models\TeamStat;
use Illuminate\Support\Collection;

/**
 * Everything the match page shows below the tips (design: MatchV2): each
 * side's last results with their odds, season figures, goals at these venues,
 * 12 meetings, the league table in its views, match trends and the preview.
 */
class MatchPageService
{
    public const H2H_LIMIT = 12;

    public const RESULTS_LIMIT = 40;

    public function build(Fixture $f): array
    {
        $season = $f->season;
        $seasonGames = $season ? Fixture::where('season_id', $season->id)->where('status', 'finished')
            ->where('kickoff_at', '<', $f->kickoff_at)->orderBy('kickoff_at')->get() : collect();
        $tables = $this->tables($seasonGames);
        $home = $this->figures($seasonGames, $f->home_team_id);
        $away = $this->figures($seasonGames, $f->away_team_id);
        $h2h = $this->h2h($f);

        return [
            'round' => $f->matchday,
            'venue' => $f->stadium,
            'season' => $season ? self::short($season->label) : null,
            'competition' => $f->league->name.($season ? ' '.self::short($season->label) : ''),
            'results' => ['home' => $this->results($f, $f->home_team_id), 'away' => $this->results($f, $f->away_team_id)],
            'season_stats' => ['home' => $home['all'], 'away' => $away['all']],
            'venues' => ['home' => $home['home'], 'away' => $away['away']],
            'h2h' => $h2h,
            'tables' => $tables,
            'trends' => $this->trends($f, $home, $away, $h2h),
            'preview' => $this->preview($f, $tables['all'], $home, $away),
        ];
    }

    /** "2026/2027" → "2026/27"; "2026" stays. */
    public static function short(?string $label): ?string
    {
        if (! $label) {
            return null;
        }

        return preg_match('/^(\d{4})\/\d{2}(\d{2})$/', $label, $m) ? $m[1].'/'.$m[2] : $label;
    }

    /** The side's last finished games in every competition we hold, newest first, with the 1X2 odds. */
    private function results(Fixture $f, int $teamId): array
    {
        return Fixture::with(['home', 'away', 'league', 'season', 'odds' => fn ($q) => $q->where('market', '1X2')])
            ->where('status', 'finished')->where('kickoff_at', '<', $f->kickoff_at)
            ->where(fn ($q) => $q->where('home_team_id', $teamId)->orWhere('away_team_id', $teamId))
            ->latest('kickoff_at')->limit(self::RESULTS_LIMIT)->get()
            ->map(function (Fixture $g) use ($f, $teamId) {
                $odds = $g->odds->pluck('odds', 'selection');

                return [
                    'date' => $g->kickoff_at->toIso8601ZuluString(),
                    'path' => $g->path(),
                    'competition' => $g->league->name,
                    'same' => $g->season_id === $f->season_id,
                    'home' => $g->home->name, 'away' => $g->away->name,
                    'hs' => $g->ft_home, 'as' => $g->ft_away,
                    'side' => $g->home_team_id === $teamId ? 'H' : 'A',
                    'result' => PredictionService::resultFor($g, $teamId),
                    'odds' => isset($odds['1'], $odds['X'], $odds['2']) ? [(float) $odds['1'], (float) $odds['X'], (float) $odds['2']] : null,
                ];
            })->all();
    }

    /** Season figures for one side: all games, at home, away. */
    private function figures(Collection $games, int $teamId): array
    {
        $line = function (Collection $list) use ($teamId) {
            $n = $list->count();
            $gf = $ga = $pts = $btts = $over = $cs = $scored = $lost = 0;
            foreach ($list as $g) {
                $home = $g->home_team_id === $teamId;
                [$for, $against] = $home ? [$g->ft_home, $g->ft_away] : [$g->ft_away, $g->ft_home];
                $gf += $for;
                $ga += $against;
                $pts += $for > $against ? 3 : ($for === $against ? 1 : 0);
                $btts += $for > 0 && $against > 0 ? 1 : 0;
                $over += $for + $against > 2 ? 1 : 0;
                $cs += $against === 0 ? 1 : 0;
                $scored += $for > 0 ? 1 : 0;
                $lost += $for < $against ? 1 : 0;
            }

            return [
                'n' => $n,
                'ppg' => $n ? round($pts / $n, 2) : 0, 'gf' => $n ? round($gf / $n, 2) : 0, 'ga' => $n ? round($ga / $n, 2) : 0,
                'btts' => $n ? (int) round($btts / $n * 100) : 0, 'over' => $n ? (int) round($over / $n * 100) : 0, 'cs' => $n ? (int) round($cs / $n * 100) : 0,
                'over_n' => $over, 'scored_n' => $scored, 'lost_n' => $lost, 'points' => $pts,
            ];
        };
        $mine = $games->filter(fn ($g) => $g->home_team_id === $teamId || $g->away_team_id === $teamId);

        return [
            'all' => $line($mine),
            'home' => $line($mine->where('home_team_id', $teamId)),
            'away' => $line($mine->where('away_team_id', $teamId)),
        ];
    }

    /** Last 12 meetings in any competition, newest first, with half-time goals and odds. */
    private function h2h(Fixture $f): array
    {
        return Fixture::with(['home', 'away', 'league', 'season', 'odds' => fn ($q) => $q->where('market', '1X2')])
            ->where('status', 'finished')->where('id', '!=', $f->id)
            ->where(fn ($q) => $q->where(fn ($a) => $a->where('home_team_id', $f->home_team_id)->where('away_team_id', $f->away_team_id))
                ->orWhere(fn ($a) => $a->where('home_team_id', $f->away_team_id)->where('away_team_id', $f->home_team_id)))
            ->latest('kickoff_at')->limit(self::H2H_LIMIT)->get()
            ->map(function (Fixture $g) {
                $odds = $g->odds->pluck('odds', 'selection');

                return [
                    'date' => $g->kickoff_at->toIso8601ZuluString(),
                    'path' => $g->path(),
                    'competition' => $g->league->name.($g->season ? ' '.self::short($g->season->label) : ''),
                    'home_id' => $g->home_team_id, 'home' => $g->home->name, 'away' => $g->away->name,
                    'hs' => $g->ft_home, 'as' => $g->ft_away, 'hths' => $g->ht_home, 'htas' => $g->ht_away,
                    'odds' => isset($odds['1'], $odds['X'], $odds['2']) ? [(float) $odds['1'], (float) $odds['X'], (float) $odds['2']] : null,
                ];
            })->all();
    }

    /** League table from this season's results: overall, home and away, each with form and over/under figures. */
    private function tables(Collection $games): array
    {
        $out = [];
        foreach (['all', 'home', 'away'] as $scope) {
            $rows = [];
            foreach ($games as $g) {
                foreach ([[$g->home_team_id, $g->ft_home, $g->ft_away, 'home'], [$g->away_team_id, $g->ft_away, $g->ft_home, 'away']] as [$team, $for, $against, $venue]) {
                    if ($scope !== 'all' && $scope !== $venue) {
                        continue;
                    }
                    $r = &$rows[$team];
                    $r ??= ['team_id' => $team, 'P' => 0, 'W' => 0, 'D' => 0, 'L' => 0, 'GF' => 0, 'GA' => 0, 'Pts' => 0, 'O' => 0, 'seq' => [], 'ou' => []];
                    $res = $for > $against ? 'W' : ($for === $against ? 'D' : 'L');
                    $r['P']++;
                    $r[$res]++;
                    $r['GF'] += $for;
                    $r['GA'] += $against;
                    $r['Pts'] += $res === 'W' ? 3 : ($res === 'D' ? 1 : 0);
                    $r['O'] += $for + $against > 2 ? 1 : 0;
                    $r['seq'][] = $res;
                    $r['ou'][] = $for + $against > 2 ? '+' : '-';
                    unset($r);
                }
            }
            $teams = \App\Models\Team::whereIn('id', array_keys($rows))->get()->keyBy('id');
            $list = [];
            foreach ($rows as $r) {
                $last6 = array_slice($r['seq'], -6);
                $fw = count(array_keys($last6, 'W'));
                $fd = count(array_keys($last6, 'D'));
                $list[] = [
                    'team' => $teams[$r['team_id']]->summary(),
                    'P' => $r['P'], 'W' => $r['W'], 'D' => $r['D'], 'L' => $r['L'], 'GF' => $r['GF'], 'GA' => $r['GA'], 'GD' => $r['GF'] - $r['GA'], 'Pts' => $r['Pts'],
                    'form' => implode('', array_slice($r['seq'], -5)),
                    'fW' => $fw, 'fD' => $fd, 'fL' => count($last6) - $fw - $fd, 'fPts' => $fw * 3 + $fd,
                    'O' => $r['O'], 'ou' => implode('', array_slice($r['ou'], -5)),
                ];
            }
            usort($list, fn ($a, $b) => [$b['Pts'], $b['GD'], $b['GF']] <=> [$a['Pts'], $a['GD'], $a['GF']]);
            $out[$scope] = $list;
        }

        return $out;
    }

    /** Four short lines for the "Match trends" box. */
    private function trends(Fixture $f, array $home, array $away, array $h2h): array
    {
        $out = [];
        $h = $f->home->name;
        $a = $f->away->name;
        if ($away['all']['n']) {
            $out[] = "{$a} have scored in {$away['all']['scored_n']} of their {$away['all']['n']} league games.";
            $out[] = "Over 2.5 goals in {$away['all']['over_n']} of {$a}’s {$away['all']['n']} league games.";
        }
        if ($h2h) {
            $draws = count(array_filter($h2h, fn ($m) => $m['hs'] === $m['as']));
            $out[] = "{$draws} of the last ".count($h2h).' meetings ended level.';
        }
        if ($home['home']['n']) {
            $out[] = "{$h} have lost {$home['home']['lost_n']} of their {$home['home']['n']} home league games.";
        }

        return $out;
    }

    /** The three-paragraph match preview (design: "Match preview"). */
    private function preview(Fixture $f, array $table, array $home, array $away): array
    {
        $pos = function (int $teamId) use ($table) {
            $i = collect($table)->search(fn ($r) => $r['team']['id'] === $teamId);

            return $i === false ? 0 : $i + 1;
        };
        $row = fn (int $teamId) => collect($table)->first(fn ($r) => $r['team']['id'] === $teamId);
        $h = $f->home->name;
        $a = $f->away->name;
        $hr = $row($f->home_team_id);
        $ar = $row($f->away_team_id);
        if (! $hr || ! $ar || ! $home['home']['n'] || ! $away['away']['n']) {
            return [];
        }
        $where = $f->stadium ? 'At '.$f->stadium : 'At home';
        $p1 = sprintf('%s come into this game %s, with %d points from %d matches (%.2f a game). %s they score %.2f goals a game and concede %.2f.',
            $h, self::ordinal($pos($f->home_team_id)), $hr['Pts'], $hr['P'], $hr['P'] ? $hr['Pts'] / $hr['P'] : 0, $where, $home['home']['gf'], $home['home']['ga']);
        $p2 = sprintf('%s are %s on %d points. Away from home they score %.2f goals a game and concede %.2f, and they have scored in %d of their %d league games.',
            $a, self::ordinal($pos($f->away_team_id)), $ar['Pts'], $away['away']['gf'], $away['away']['ga'], $away['all']['scored_n'], $away['all']['n']);
        $expH = ($home['home']['gf'] + $away['away']['ga']) / 2;
        $expA = ($home['home']['ga'] + $away['away']['gf']) / 2;
        $total = (int) round($expH + $expA);
        $words = ['no', 'one', 'two', 'three', 'four', 'five', 'six'][$total] ?? (string) $total;
        $edge = abs($expH - $expA) < 0.1 ? 'neither side clearly more likely to score more'
            : ($expH > $expA ? "{$h} slightly more likely to score more" : "{$a} slightly more likely to score more");
        $main = $f->predictions->firstWhere('market', 'MAIN');
        $goals = $f->predictions->firstWhere('market', 'OU25');
        $lean = $main ? match ($main->selection) {
            '1' => "{$h} to win", '2' => "{$a} to win", 'X' => 'a draw', '1X' => "{$h} or a draw", 'X2' => "{$a} or a draw", default => 'either side to win',
        } : null;
        $p3 = "Put together, the numbers point to about {$words} goals, with {$edge}.";
        if ($lean) {
            $p3 .= " That is why we lean {$lean}".($goals ? ', with '.($goals->selection === 'O' ? 'over' : 'under').' 2.5 goals as the goals pick.' : '.');
        }

        return [$p1, $p2, $p3];
    }

    public static function ordinal(int $n): string
    {
        $s = $n % 100;
        if ($s >= 11 && $s <= 13) {
            return $n.'th';
        }

        return $n.(['th', 'st', 'nd', 'rd'][$n % 10] ?? 'th');
    }
}
