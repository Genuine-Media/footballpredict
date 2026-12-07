<?php

namespace App\Support;

use App\Models\League;
use App\Models\Season;
use App\Services\FootyStatsImporter;
use App\Services\PageRules;
use Illuminate\Support\Carbon;

/**
 * Made-up fixtures, results and odds in FootyStats' row format, for local
 * development and tests only. Never run on the live site.
 */
class DemoData
{
    public const TEAMS = [
        'ENG' => ['Arsenal', 'Man City', 'Liverpool', 'Chelsea', 'Aston Villa', 'Newcastle', 'Tottenham', 'Man United', 'Brighton', 'Bournemouth', 'Fulham', 'Brentford', 'Crystal Palace', 'Everton', 'Nottingham Forest', 'West Ham', 'Wolves', 'Sunderland', 'Leeds', 'Burnley'],
        'UCL' => ['Real Madrid', 'Bayern Munich', 'PSG', 'Inter', 'Barcelona', 'Arsenal FC', 'Atlético Madrid', 'Juventus', 'Benfica', 'Club Brugge', 'Celtic', 'Galatasaray'],
        'ESP' => ['Real Madrid CF', 'FC Barcelona', 'Atlético', 'Athletic Club', 'Villarreal', 'Real Betis', 'Real Sociedad', 'Sevilla', 'Valencia', 'Getafe', 'Celta Vigo', 'Osasuna', 'Mallorca', 'Alavés'],
        'ITA' => ['Inter Milan', 'Napoli', 'AC Milan', 'Juventus FC', 'Atalanta', 'Roma', 'Lazio', 'Fiorentina', 'Bologna', 'Torino', 'Genoa', 'Udinese', 'Lecce', 'Cagliari'],
        'GER' => ['Bayern', 'Leverkusen', 'Dortmund', 'Leipzig', 'Stuttgart', 'Frankfurt', 'Freiburg', 'Wolfsburg', 'Mainz', 'Augsburg', 'Union Berlin', 'St. Pauli', 'Heidenheim', 'Hoffenheim'],
        'FRA' => ['Paris SG', 'Marseille', 'Monaco', 'Lille', 'Lyon', 'Nice', 'Lens', 'Rennes', 'Strasbourg', 'Nantes', 'Toulouse', 'Brest', 'Auxerre', 'Angers'],
        'NGA' => ['Enyimba', 'Rivers United', 'Remo Stars', 'Shooting Stars', 'Kano Pillars', 'Enugu Rangers', 'Bendel Insurance', 'Plateau United', 'Lobi Stars', 'Abia Warriors', 'Niger Tornadoes', 'Kwara United', 'Katsina United', 'Ikorodu City', 'Nasarawa United', 'Akwa United'],
        'POR' => ['Benfica SL', 'Porto', 'Sporting CP', 'Braga', 'Vitória SC', 'Arouca', 'Famalicão', 'Gil Vicente', 'Casa Pia', 'Estoril'],
        'NED' => ['PSV', 'Ajax', 'Feyenoord', 'AZ', 'Twente', 'Utrecht', 'Heracles', 'Go Ahead Eagles', 'NEC', 'Sparta Rotterdam'],
        'TUR' => ['Galatasaray SK', 'Fenerbahçe', 'Beşiktaş', 'Trabzonspor', 'Başakşehir', 'Kasımpaşa', 'Samsunspor', 'Göztepe', 'Antalyaspor', 'Konyaspor'],
        'KSA' => ['Al Hilal', 'Al Nassr', 'Al Ittihad', 'Al Ahli', 'Al Qadsiah', 'Al Fateh', 'Al Shabab', 'Al Ettifaq', 'Al Taawoun', 'Al Fayha'],
        'BRA' => ['Flamengo', 'Palmeiras', 'Botafogo', 'São Paulo', 'Fluminense', 'Internacional', 'Corinthians', 'Grêmio', 'Atlético Mineiro', 'Cruzeiro'],
        'USA' => ['Inter Miami', 'LAFC', 'Columbus Crew', 'Seattle Sounders', 'LA Galaxy', 'Cincinnati', 'Orlando City', 'Philadelphia Union'],
        'KEN' => ['Gor Mahia', 'AFC Leopards', 'Tusker', 'Kenya Police', 'Bandari', 'Shabana', 'Ulinzi Stars', 'Kariobangi Sharks', 'KCB', 'Nairobi City Stars'],
        'UGA' => ['Vipers SC', 'KCCA FC', 'SC Villa', 'URA FC', 'BUL FC', 'Express FC', 'Maroons FC', 'NEC FC'],
        'GHA' => ['Asante Kotoko', 'Hearts of Oak', 'Medeama', 'Aduana Stars', 'Dreams FC', 'Bechem United', 'Nations FC', 'Samartex', 'Berekum Chelsea', 'Legon Cities'],
    ];

    private int $seed = 7;

    private int $nextId = 900000;

    private function rand(): float
    {
        // small deterministic generator so the demo looks the same on every run
        $this->seed = ($this->seed * 1103515245 + 12345) % 2147483648;

        return $this->seed / 2147483648;
    }

    private function poisson(float $mean): int
    {
        $l = exp(-$mean);
        $k = 0;
        $p = 1.0;
        do {
            $k++;
            $p *= $this->rand();
        } while ($p > $l);

        return $k - 1;
    }

    public function seed(FootyStatsImporter $importer): array
    {
        $importer->seedLeagues();
        $today = PageRules::today();
        $out = [];
        foreach (League::where('is_active', true)->orderBy('sort_order')->get() as $i => $league) {
            $teams = self::TEAMS[$league->code] ?? null;
            if (! $teams) {
                continue;
            }
            $prev = Season::updateOrCreate(['footystats_id' => 80000 + $i], ['league_id' => $league->id, 'label' => '2024/2025', 'year' => 20242025, 'is_current' => false]);
            $cur = Season::updateOrCreate(['footystats_id' => 90000 + $i], ['league_id' => $league->id, 'label' => '2025/2026', 'year' => 20252026, 'is_current' => true]);
            $league->update(['footystats_season_id' => $cur->footystats_id, 'season_label' => $cur->label]);

            $ids = [];
            foreach ($teams as $t => $name) {
                $ids[$name] = 5000 + $i * 100 + $t;
            }
            $strength = [];
            foreach ($teams as $t => $name) {
                $strength[$name] = 1.0 - $t / (count($teams) * 1.3) + ($this->rand() - 0.5) * 0.25;
            }

            $importer->importRows($this->season($teams, $ids, $strength, $today->copy()->subDays(330), 18, $prev, true), $prev);
            $rows = $this->season($teams, $ids, $strength, $today->copy()->subDays(7 * 14 + 3), 16, $cur, false, $i);
            $out[$league->code] = $importer->importRows($rows, $cur);
        }

        return $out;
    }

    /** Round-robin rounds: past rounds finished, later ones spread over the coming days. */
    private function season(array $teams, array $ids, array $strength, Carbon $start, int $rounds, Season $season, bool $allPast, int $leagueIndex = 0): array
    {
        $n = count($teams);
        $list = $teams;
        if ($n % 2) {
            $list[] = null;
            $n++;
        }
        $rows = [];
        $now = now();
        $today = PageRules::today();
        for ($r = 0; $r < $rounds; $r++) {
            // the last two rounds are upcoming: today+0..6, staggered by league
            $upcomingRound = ! $allPast && $r >= $rounds - 2;
            for ($m = 0; $m < $n / 2; $m++) {
                $h = $list[$m];
                $a = $list[$n - 1 - $m];
                if ($h === null || $a === null) {
                    continue;
                }
                if ($r % 2) {
                    [$h, $a] = [$a, $h];
                }
                $hour = [13, 15, 16, 18, 20][($m + $leagueIndex) % 5];
                if ($allPast) {
                    $kick = $start->copy()->addDays($r * 7 + ($m % 2))->setTime(15, 0)->utc();
                } elseif ($upcomingRound) {
                    $dayOffset = ($r - ($rounds - 2)) * 3 + (($m + $leagueIndex) % 3);
                    $kick = $today->copy()->addDays($dayOffset)->setTime($hour, ($m % 2) * 30)->utc();
                } else {
                    // past rounds a week apart, the latest one spread over the last three days
                    $daysAgo = ($rounds - 3 - $r) * 7 + 1 + (($m + $leagueIndex) % 3);
                    $kick = $today->copy()->subDays($daysAgo)->setTime($hour, ($m % 2) * 30)->utc();
                }
                $rows[] = $this->row($h, $a, $ids, $strength, $kick, $r + 1, $season, $kick->lt($now->copy()->subHours(2)));
            }
            // rotate (circle method), first team fixed
            $fixed = array_shift($list);
            $last = array_pop($list);
            array_unshift($list, $last);
            array_unshift($list, $fixed);
        }

        return $rows;
    }

    private function row(string $h, string $a, array $ids, array $strength, Carbon $kick, int $week, Season $season, bool $played): array
    {
        $diff = $strength[$h] - $strength[$a];
        $muH = max(0.35, 1.45 + 1.1 * $diff);
        $muA = max(0.25, 1.10 - 1.0 * $diff);
        [$p1, $px, $p2, $o25, $btts] = self::probabilities($muH, $muA);
        $m = 1.06;
        $odd = fn ($p) => round(max(1.02, 1 / ($p * $m)), 2);
        $hg = $played ? $this->poisson($muH) : 0;
        $ag = $played ? $this->poisson($muA) : 0;

        return [
            'id' => $this->nextId++,
            'homeID' => $ids[$h], 'awayID' => $ids[$a], 'home_name' => $h, 'away_name' => $a,
            'season' => $season->label, 'competition_id' => $season->footystats_id, 'game_week' => $week,
            'date_unix' => $kick->timestamp, 'status' => $played ? 'complete' : 'incomplete',
            'homeGoalCount' => $hg, 'awayGoalCount' => $ag,
            'ht_goals_team_a' => $played ? intdiv($hg, 2) : -1, 'ht_goals_team_b' => $played ? intdiv($ag, 2) : -1,
            'team_a_corners' => $played ? 3 + $this->poisson(2.5 + $diff) : -1, 'team_b_corners' => $played ? 2 + $this->poisson(2.2 - $diff) : -1,
            'stadium_name' => $h.' Stadium',
            'odds_ft_1' => $odd($p1), 'odds_ft_x' => $odd($px), 'odds_ft_2' => $odd($p2),
            'odds_doublechance_1x' => $odd($p1 + $px), 'odds_doublechance_12' => $odd($p1 + $p2), 'odds_doublechance_x2' => $odd($px + $p2),
            'odds_ft_over25' => $odd($o25), 'odds_ft_under25' => $odd(1 - $o25),
            'odds_btts_yes' => $odd($btts), 'odds_btts_no' => $odd(1 - $btts),
        ];
    }

    /** 1, X, 2, Over 2.5 and GG chances from two Poisson means. */
    public static function probabilities(float $muH, float $muA): array
    {
        $pf = function (float $mu, int $k) {
            $f = 1;
            for ($i = 2; $i <= $k; $i++) {
                $f *= $i;
            }

            return exp(-$mu) * $mu ** $k / $f;
        };
        $p1 = $px = $p2 = $over = 0.0;
        for ($i = 0; $i <= 10; $i++) {
            for ($j = 0; $j <= 10; $j++) {
                $p = $pf($muH, $i) * $pf($muA, $j);
                if ($i > $j) {
                    $p1 += $p;
                } elseif ($i === $j) {
                    $px += $p;
                } else {
                    $p2 += $p;
                }
                if ($i + $j >= 3) {
                    $over += $p;
                }
            }
        }
        $btts = (1 - exp(-$muH)) * (1 - exp(-$muA));

        return [$p1, $px, $p2, $over, $btts];
    }
}
