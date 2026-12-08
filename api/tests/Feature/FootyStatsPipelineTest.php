<?php

namespace Tests\Feature;

use App\Models\Fixture;
use App\Models\League;
use App\Models\LeagueStat;
use App\Models\Prediction;
use App\Models\Season;
use App\Models\Team;
use App\Services\PageRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * FootyStats (faked) → import → engine → settle → JSON for the site.
 */
class FootyStatsPipelineTest extends TestCase
{
    use RefreshDatabase;

    private int $id = 1;

    private function row(string $h, int $hid, string $a, int $aid, int $kick, ?array $score = null, array $odds = [1.50, 4.00, 6.50]): array
    {
        return [
            'id' => $this->id++, 'homeID' => $hid, 'awayID' => $aid, 'home_name' => $h, 'away_name' => $a,
            'competition_id' => 1625, 'game_week' => 10, 'date_unix' => $kick,
            'status' => $score ? 'complete' : 'incomplete',
            'homeGoalCount' => $score[0] ?? 0, 'awayGoalCount' => $score[1] ?? 0,
            'odds_ft_1' => $odds[0], 'odds_ft_x' => $odds[1], 'odds_ft_2' => $odds[2],
            'odds_ft_over25' => 1.80, 'odds_ft_under25' => 2.00, 'odds_btts_yes' => 1.90, 'odds_btts_no' => 1.85,
            'odds_doublechance_1x' => 1.12, 'odds_doublechance_12' => 1.25, 'odds_doublechance_x2' => 2.40,
        ];
    }

    private function fake(array $matches): void
    {
        Http::fake([
            'api.football-data-api.com/league-list*' => Http::response(['success' => true, 'data' => [
                ['name' => 'England Premier League', 'league_name' => 'Premier League', 'country' => 'England', 'season' => [['id' => 1200, 'year' => 20242025], ['id' => 1625, 'year' => 20252026]]],
            ]]),
            'api.football-data-api.com/league-matches*' => Http::response(['success' => true, 'pager' => ['current_page' => 1, 'max_page' => 1], 'data' => $matches]),
            'api.football-data-api.com/todays-matches*' => Http::response(['success' => true, 'pager' => ['current_page' => 1, 'max_page' => 1], 'data' => []]),
        ]);
    }

    public function test_import_predict_and_serve(): void
    {
        config(['footballpredict.footystats.key' => 'test-key']);
        $now = now()->timestamp;
        $day = 86400;
        $rows = [];
        // Arsenal win six, Wolves lose six (against two other sides), most recent first doesn't matter
        for ($i = 1; $i <= 6; $i++) {
            $rows[] = $this->row('Arsenal', 1, 'Brighton', 3, $now - $i * 7 * $day, [2, 0]);
            $rows[] = $this->row('Fulham', 4, 'Wolves', 2, $now - $i * 7 * $day + 3600, [3, 1]);
        }
        $tomorrow = PageRules::today()->addDay()->setTime(16, 0)->utc()->timestamp;
        $rows[] = $this->row('Arsenal', 1, 'Wolves', 2, $tomorrow, null, [1.30, 5.50, 9.00]);
        $this->fake($rows);

        $this->artisan('fp:sync-leagues')->assertSuccessful();
        $this->artisan('fp:import', ['--full' => true, '--league' => 'ENG'])->assertSuccessful();
        Http::assertSent(fn ($r) => str_contains($r->url(), 'league-matches') && $r['season_id'] == 1625 && $r['key'] === 'test-key');
        $this->assertSame(13, Fixture::count());

        $this->artisan('fp:predict')->assertSuccessful();
        $next = Fixture::where('status', 'scheduled')->firstOrFail();
        $main = Prediction::where('fixture_id', $next->id)->where('market', 'MAIN')->firstOrFail();
        $this->assertSame('1', $main->selection);         // gap 3.00
        $this->assertSame(4, $main->rating);              // Very High
        $this->assertSame('3-0', $main->predicted_score);
        $this->assertSame(1.3, $main->odds);
        $this->assertSame('BG-PPG-SCIENTIFIC-V1', $main->model_version);

        // the site sees odds and chance, never the rating
        $res = $this->getJson('/api/v1/matches?page=tomorrow')->assertOk();
        $tip = $res->json('days.0.groups.0.matches.0.tips.MAIN');
        $this->assertSame(['market' => 'MAIN', 'selection' => '1', 'odds' => 1.3, 'chance' => 77, 'result' => null, 'checked_by' => null, 'note' => null], $tip);
        $this->assertStringNotContainsString('rating', $res->getContent());

        $this->getJson('/api/v1/pages/sure-six-straight-win?date=tomorrow')->assertOk()->assertJsonPath('picks.0.selection', '1');

        $page = $this->getJson('/api/v1/match?path='.urlencode($next->fresh()->path()))->assertOk();
        $page->assertJsonPath('match.home.name', 'Arsenal')->assertJsonPath('form.home.0.result', 'W')->assertJsonPath('indexable', true);
        $this->assertSame('/england/premier-league/arsenal-vs-wolves-prediction', $next->path());

        // full time arrives from FootyStats → settle
        $next->update(['status' => 'finished', 'ft_home' => 2, 'ft_away' => 0]);
        $this->artisan('fp:settle', ['--no-import' => true])->assertSuccessful();
        $this->assertSame('won', $main->fresh()->result);
        $this->assertSame('lost', Prediction::where('fixture_id', $next->id)->where('market', 'CS')->value('result'));
    }

    public function test_game_weeks_one_and_two_are_left_for_the_admin(): void
    {
        config(['footballpredict.footystats.key' => 'test-key']);
        $now = now()->timestamp;
        $rows = [];
        for ($i = 1; $i <= 3; $i++) {
            $rows[] = $this->row('Arsenal', 1, 'Brighton', 3, $now - $i * 86400 * 7, [1, 0]);
            $rows[] = $this->row('Wolves', 2, 'Fulham', 4, $now - $i * 86400 * 7, [1, 1]);
        }
        $early = $this->row('Arsenal', 1, 'Wolves', 2, $now + 86400);
        $early['game_week'] = 2;
        $rows[] = $early;
        $this->fake($rows);
        $this->artisan('fp:sync-leagues');
        $this->artisan('fp:import', ['--full' => true, '--league' => 'ENG']);
        $this->artisan('fp:predict');
        $f = Fixture::where('status', 'scheduled')->first();
        $this->assertNull(Prediction::where('fixture_id', $f->id)->where('market', 'MAIN')->first());
        $this->assertNotNull(Prediction::where('fixture_id', $f->id)->where('market', 'FAV')->first());
    }
    public function test_every_league_chosen_in_footystats_gets_tips(): void
    {
        config(['footballpredict.footystats.key' => 'test-key']);
        Http::fake([
            'api.football-data-api.com/league-list*' => Http::response(['success' => true, 'data' => [
                ['name' => 'England Premier League', 'league_name' => 'Premier League', 'country' => 'England', 'season' => [['id' => 1625, 'year' => 20252026]]],
                ['name' => 'Egypt Egyptian Premier League', 'league_name' => 'Egyptian Premier League', 'country' => 'Egypt', 'season' => [['id' => 7001, 'year' => 20252026]]],
                ['name' => 'England Championship', 'league_name' => 'Championship', 'country' => 'England', 'season' => [['id' => 7002, 'year' => 20252026]]],
                ['name' => 'Jamaica Premier League', 'league_name' => 'Premier League', 'country' => 'Jamaica', 'season' => [['id' => 7003, 'year' => 2026]]],
            ]]),
        ]);
        $importer = app(\App\Services\FootyStatsImporter::class);
        $report = $importer->syncLeagues();
        $this->assertStringContainsString('Added 3 more leagues', implode("\n", $report));

        $egypt = League::firstWhere('footystats_name', 'Egypt Egyptian Premier League');
        $this->assertSame(['Egyptian Premier League', 'egypt', 'egyptian-premier-league', true, false, 7001], [$egypt->name, $egypt->country_slug, $egypt->league_slug, (bool) $egypt->is_active, (bool) $egypt->is_featured, (int) $egypt->footystats_season_id]);
        $this->assertSame('/egypt/egyptian-premier-league/predictions', $egypt->path());
        $codes = League::pluck('code');
        $this->assertSame($codes->count(), $codes->unique()->count());

        // a second sync doesn't add them again
        $importer->syncLeagues();
        $this->assertSame(1, League::where('footystats_name', 'Jamaica Premier League')->count());
    }

    public function test_a_configured_league_takes_over_its_earlier_duplicate(): void
    {
        config(['footballpredict.footystats.key' => 'test-key']);
        Http::fake([
            'api.football-data-api.com/league-list*' => Http::response(['success' => true, 'data' => [
                ['name' => 'Kenya Kenyan Premier League', 'league_name' => 'Kenyan Premier League', 'country' => 'Kenya', 'season' => [['id' => 17940, 'year' => 20262027]]],
            ]]),
        ]);
        $importer = app(\App\Services\FootyStatsImporter::class);

        // before Kenya's exact FootyStats name was in the config, it came in as its own league
        $i = array_search('KEN', array_column(config('footballpredict.leagues'), 'code'), true);
        $names = config("footballpredict.leagues.$i.footystats");
        config(["footballpredict.leagues.$i.footystats" => ['Kenya Premier League']]);
        $importer->syncLeagues();
        $dupe = League::firstWhere('footystats_name', 'Kenya Kenyan Premier League');
        $this->assertSame('KEK', $dupe->code);
        [$h, $a] = [Team::create(['footystats_id' => 1, 'name' => 'Gor Mahia', 'slug' => 'gor-mahia']), Team::create(['footystats_id' => 2, 'name' => 'AFC Leopards', 'slug' => 'afc-leopards'])];
        $season = Season::firstWhere('footystats_id', 17940);
        $fixture = Fixture::create(['footystats_id' => 9001, 'league_id' => $dupe->id, 'season_id' => $season->id, 'home_team_id' => $h->id, 'away_team_id' => $a->id, 'kickoff_at' => now()->addDay(), 'slug' => 'gor-mahia-vs-afc-leopards-prediction']);
        LeagueStat::create(['league_id' => $dupe->id, 'season_id' => $season->id, 'matches' => 10]);

        // with the name in the config, KEN takes everything over and KEK goes
        config(["footballpredict.leagues.$i.footystats" => $names]);
        $report = implode("\n", $importer->syncLeagues());
        $this->assertStringContainsString('KEN: took over KEK', $report);
        $ken = League::firstWhere('code', 'KEN');
        $this->assertNull(League::firstWhere('code', 'KEK'));
        $this->assertSame([$ken->id, $ken->id, $ken->id], [$fixture->fresh()->league_id, $season->fresh()->league_id, LeagueStat::first()->league_id]);
        $this->assertSame(['Kenya Kenyan Premier League', 17940], [$ken->footystats_name, (int) $ken->footystats_season_id]);
        $this->assertSame(1, League::where('footystats_name', 'Kenya Kenyan Premier League')->count());
    }
}
