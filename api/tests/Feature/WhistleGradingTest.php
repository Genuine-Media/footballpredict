<?php

namespace Tests\Feature;

use App\Models\Fixture;
use App\Models\League;
use App\Models\Prediction;
use App\Models\Season;
use App\Models\Team;
use App\Services\GradingQueue;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Grading at the final whistle from API-Football, then FootyStats confirming (or correcting) it. */
class WhistleGradingTest extends TestCase
{
    use RefreshDatabase;

    private Fixture $f;

    protected function setUp(): void
    {
        parent::setUp();
        config(['footballpredict.api_football.key' => 'af-key', 'footballpredict.footystats.key' => 'fs-key']);
        $league = League::create(['code' => 'ENG', 'name' => 'Premier League', 'country' => 'England', 'country_slug' => 'england', 'league_slug' => 'premier-league', 'is_active' => true]);
        $season = Season::create(['league_id' => $league->id, 'footystats_id' => 1625, 'label' => '2026/2027', 'is_current' => true]);
        $h = Team::create(['footystats_id' => 1, 'name' => 'Arsenal', 'slug' => 'arsenal']);
        $a = Team::create(['footystats_id' => 2, 'name' => 'Chelsea', 'slug' => 'chelsea']);
        $this->f = Fixture::create(['footystats_id' => 900, 'api_football_id' => 5555, 'league_id' => $league->id, 'season_id' => $season->id,
            'home_team_id' => $h->id, 'away_team_id' => $a->id, 'kickoff_at' => now()->subMinutes(110), 'status' => 'live',
            'live_status' => '2H', 'live_home' => 1, 'live_away' => 0, 'slug' => 'arsenal-vs-chelsea-prediction']);
        foreach ([['MAIN', '1'], ['OU25', 'O'], ['BTTS', 'GG']] as [$m, $sel]) {
            Prediction::create(['fixture_id' => $this->f->id, 'market' => $m, 'selection' => $sel, 'model_version' => 'BG', 'odds' => 1.5]);
        }
    }

    /** API-Football: the match has left the live list and ended 2-1 (half time 1-0). */
    private function whistle(string $short = 'FT', array $goals = [2, 1], array $fulltime = [2, 1]): void
    {
        Http::fake([
            '*fixtures?live=all*' => Http::response(['response' => []]),
            '*fixtures?ids=5555*' => Http::response(['response' => [[
                'fixture' => ['id' => 5555, 'status' => ['short' => $short, 'elapsed' => 90]],
                'goals' => ['home' => $goals[0], 'away' => $goals[1]],
                'score' => ['halftime' => ['home' => 1, 'away' => 0], 'fulltime' => ['home' => $fulltime[0], 'away' => $fulltime[1]]],
                'teams' => ['home' => ['id' => 42, 'name' => 'Arsenal'], 'away' => ['id' => 49, 'name' => 'Chelsea']],
            ]]]),
        ]);
    }

    private function footystats(array $score): void
    {
        Http::fake(['api.football-data-api.com/todays-matches*' => Http::response(['success' => true, 'pager' => ['current_page' => 1, 'max_page' => 1], 'data' => [[
            'id' => 900, 'homeID' => 1, 'awayID' => 2, 'home_name' => 'Arsenal', 'away_name' => 'Chelsea', 'competition_id' => 1625,
            'date_unix' => $this->f->kickoff_at->timestamp, 'status' => 'complete', 'homeGoalCount' => $score[0], 'awayGoalCount' => $score[1],
        ]]])]);
    }

    private function footystatsCalls(): int
    {
        return Http::recorded(fn ($req) => str_contains($req->url(), 'football-data-api.com/match'))->count();
    }

    private function results(): array
    {
        return Prediction::orderBy('market')->pluck('result', 'market')->all();
    }

    public function test_tips_are_graded_at_the_final_whistle_and_footystats_confirms(): void
    {
        $this->whistle();
        $this->artisan('fp:live')->expectsOutputToContain('1 matches ended: settled 3 predictions')->assertSuccessful();

        $f = $this->f->fresh();
        $this->assertSame(['finished', 2, 1, 1, 0, 'live'], [$f->status, $f->ft_home, $f->ft_away, $f->ht_home, $f->ht_away, $f->result_source]);
        $this->assertSame(['BTTS' => 'won', 'MAIN' => 'won', 'OU25' => 'won'], $this->results());

        // a minute later nothing is graded twice
        $this->artisan('fp:live')->doesntExpectOutputToContain('ended')->assertSuccessful();

        // FootyStats agrees: confirmed, grades unchanged
        $this->footystats([2, 1]);
        $this->artisan('fp:settle')->assertSuccessful();
        $this->assertSame('footystats', $this->f->fresh()->result_source);
        $this->assertSame(['BTTS' => 'won', 'MAIN' => 'won', 'OU25' => 'won'], $this->results());
        $this->assertFalse(GradingQueue::disagree($this->f->fresh()));
    }

    public function test_footystats_still_pending_keeps_the_whistle_result(): void
    {
        $this->whistle();
        $this->artisan('fp:live')->assertSuccessful();
        Http::fake(['api.football-data-api.com/todays-matches*' => Http::response(['success' => true, 'pager' => ['current_page' => 1, 'max_page' => 1], 'data' => [[
            'id' => 900, 'homeID' => 1, 'awayID' => 2, 'home_name' => 'Arsenal', 'away_name' => 'Chelsea', 'competition_id' => 1625,
            'date_unix' => $this->f->kickoff_at->timestamp, 'status' => 'incomplete', 'homeGoalCount' => 0, 'awayGoalCount' => 0,
        ]]])]);
        $this->artisan('fp:settle')->assertSuccessful();
        $f = $this->f->fresh();
        $this->assertSame(['finished', 2, 1, 'live'], [$f->status, $f->ft_home, $f->ft_away, $f->result_source]);
        $this->assertSame('won', Prediction::firstWhere('market', 'MAIN')->result);
    }

    public function test_a_different_footystats_score_regrades_and_asks_for_a_decision(): void
    {
        $this->whistle();
        $this->artisan('fp:live')->assertSuccessful();
        $this->footystats([1, 1]);
        $this->artisan('fp:settle')->assertSuccessful();

        $f = $this->f->fresh();
        $this->assertSame([1, 1, 'footystats'], [$f->ft_home, $f->ft_away, $f->result_source]);
        $this->assertSame(['BTTS' => 'won', 'MAIN' => 'lost', 'OU25' => 'lost'], $this->results());
        $this->assertTrue(GradingQueue::disagree($f));
    }

    public function test_a_match_the_live_feed_never_matched_is_asked_of_footystats_once_past_full_time(): void
    {
        $this->f->update(['api_football_id' => null, 'status' => 'scheduled', 'live_status' => null, 'live_home' => null, 'live_away' => null]);
        Http::fake([
            'api.football-data-api.com/match?*' => Http::sequence()
                ->push(['success' => true, 'data' => ['id' => 900, 'homeID' => 1, 'awayID' => 2, 'home_name' => 'Arsenal', 'away_name' => 'Chelsea', 'competition_id' => 1625,
                    'date_unix' => $this->f->kickoff_at->timestamp, 'status' => 'complete', 'homeGoalCount' => 0, 'awayGoalCount' => 2]]),
            '*' => Http::response(['response' => []]),
        ]);
        $this->artisan('fp:live')->expectsOutputToContain('1 matches ended: settled 3 predictions')->assertSuccessful();
        $f = $this->f->fresh();
        $this->assertSame(['finished', 0, 2, 'footystats'], [$f->status, $f->ft_home, $f->ft_away, $f->result_source]);
        $this->assertSame(['BTTS' => 'lost', 'MAIN' => 'lost', 'OU25' => 'lost'], $this->results());
        $this->assertSame(1, $this->footystatsCalls());
    }

    public function test_footystats_is_asked_about_a_late_match_at_most_once_a_minute(): void
    {
        $this->f->update(['api_football_id' => null, 'status' => 'scheduled', 'live_status' => null]);
        Http::fake([
            'api.football-data-api.com/match?*' => Http::response(['success' => true, 'data' => ['id' => 900, 'homeID' => 1, 'awayID' => 2, 'home_name' => 'Arsenal', 'away_name' => 'Chelsea',
                'competition_id' => 1625, 'date_unix' => $this->f->kickoff_at->timestamp, 'status' => 'incomplete', 'homeGoalCount' => 0, 'awayGoalCount' => 0]]),
            '*' => Http::response(['response' => []]),
        ]);
        $this->artisan('fp:live')->assertSuccessful();
        $this->artisan('fp:live')->assertSuccessful(); // 30 seconds later
        $this->assertSame(1, $this->footystatsCalls());
        $this->travel(61)->seconds();
        $this->artisan('fp:live')->assertSuccessful();
        $this->assertSame(2, $this->footystatsCalls());
        $this->assertSame('scheduled', $this->f->fresh()->status);
    }

    public function test_a_match_already_shown_as_ended_is_finished_and_graded(): void
    {
        // the live feed saw the whistle before grading at the whistle existed: FT 3-2, still "live"
        $this->f->update(['live_status' => 'FT', 'live_minute' => 'FT', 'live_home' => 3, 'live_away' => 2]);
        Http::fake(['*' => Http::response(['response' => []])]);
        $this->artisan('fp:live')->expectsOutputToContain('1 matches ended: settled 3 predictions')->assertSuccessful();
        $f = $this->f->fresh();
        $this->assertSame(['finished', 3, 2, 'live'], [$f->status, $f->ft_home, $f->ft_away, $f->result_source]);
        $this->assertSame(['BTTS' => 'won', 'MAIN' => 'won', 'OU25' => 'won'], $this->results());
    }

    public function test_a_finished_match_the_live_list_never_matched_is_found_by_name(): void
    {
        // never matched while it was on (API-Football calls them "Arsenal FC" and "Chelsea FC London")
        $this->f->update(['api_football_id' => null, 'status' => 'scheduled', 'live_status' => null, 'live_home' => null, 'live_away' => null]);
        $at = $this->f->kickoff_at->timestamp;
        $row = fn (int $id, string $h, string $a, array $g) => ['fixture' => ['id' => $id, 'timestamp' => $at, 'status' => ['short' => 'FT', 'elapsed' => 90]],
            'teams' => ['home' => ['id' => $id * 10, 'name' => $h], 'away' => ['id' => $id * 10 + 1, 'name' => $a]],
            'goals' => ['home' => $g[0], 'away' => $g[1]], 'score' => ['halftime' => ['home' => 0, 'away' => 0], 'fulltime' => ['home' => $g[0], 'away' => $g[1]]]];
        Http::fake([
            '*fixtures?date=*' => Http::response(['response' => [
                $row(7001, 'Arsenal U19', 'Chelsea U19', [0, 3]), // the youth sides at the same time: not ours
                $row(7002, 'Arsenal FC', 'Chelsea FC London', [2, 1]),
            ]]),
            '*' => Http::response(['response' => []]),
        ]);
        $this->artisan('fp:live')->expectsOutputToContain('1 matches ended')->assertSuccessful();
        $f = $this->f->fresh();
        $this->assertSame(['finished', 2, 1, 7002, 'live'], [$f->status, $f->ft_home, $f->ft_away, $f->api_football_id, $f->result_source]);
        $this->assertSame('won', Prediction::firstWhere('market', 'MAIN')->result);

        // the day's list is asked for at most every 3 minutes
        $this->artisan('fp:live')->assertSuccessful();
        $this->assertSame(1, Http::recorded(fn ($req) => str_contains($req->url(), 'date='))->count());
    }

    public function test_after_extra_time_the_90_minute_score_counts(): void
    {
        $this->whistle('AET', [3, 1], [1, 1]);
        $this->artisan('fp:live')->assertSuccessful();
        $f = $this->f->fresh();
        $this->assertSame([1, 1, 1, 1], [$f->ft_home, $f->ft_away, $f->live_home, $f->live_away]);
        $this->assertSame('lost', Prediction::firstWhere('market', 'MAIN')->result);
    }
}
