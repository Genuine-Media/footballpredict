<?php

namespace Tests\Feature;

use App\Models\Fixture;
use App\Models\League;
use App\Models\Prediction;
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
        // BetGenuine's site model: goal averages 2.50 - 0.50 (Arsenal's home games, Wolves' away games) → 3 goals, 2-1;
        // Arsenal also the bookmaker's 65%+ favourite → a straight 1; rated High by its price (1.30)
        $this->assertSame('1', $main->selection);
        $this->assertSame(3, $main->rating);
        $this->assertSame('2-1', $main->predicted_score);
        $this->assertSame(1.3, $main->odds);
        $this->assertSame('BG-SITE-PS41', $main->model_version);
        $this->assertSame(1.0, round($main->gap / 3, 2)); // the server engine's PPG gap (3.00) is kept

        // the site sees odds and chance, never the rating
        $res = $this->getJson('/api/v1/matches?page=tomorrow')->assertOk();
        $tip = $res->json('days.0.groups.0.matches.0.tips.MAIN');
        $this->assertSame(['market' => 'MAIN', 'selection' => '1', 'odds' => 1.3, 'chance' => 77, 'result' => null, 'checked_by' => null, 'note' => null], $tip);
        $this->assertStringNotContainsString('rating', $res->getContent());

        $this->getJson('/api/v1/pages/sure-six-straight-win?date=tomorrow')->assertOk()->assertJsonPath('picks.0.selection', '1');

        $page = $this->getJson('/api/v1/match?path='.urlencode($next->fresh()->path()))->assertOk();
        $page->assertJsonPath('match.home.name', 'Arsenal')->assertJsonPath('form.home.0.result', 'W')->assertJsonPath('indexable', true);
        $this->assertSame('/england/premier-league/arsenal-vs-wolves-prediction', $next->path());
        // the design's match page: last results with odds, the table in its views, trends and the preview
        $page->assertJsonPath('page.results.home.0.result', 'W')->assertJsonPath('page.results.home.0.odds.0', 1.5)
            ->assertJsonPath('page.tables.all.0.team.name', 'Fulham')->assertJsonPath('page.tables.all.1.team.name', 'Arsenal')->assertJsonPath('page.tables.all.1.Pts', 18)
            ->assertJsonPath('page.tables.home.0.form', 'WWWWW')->assertJsonPath('page.season_stats.away.ppg', 0)
            ->assertJsonPath('page.competition', 'Premier League 2025/26');
        $this->assertCount(3, $page->json('page.preview'));
        $this->assertStringStartsWith('Arsenal come into this game 2nd, with 18 points from 6 matches (3.00 a game).', $page->json('page.preview.0'));
        $this->assertContains('Wolves have scored in 6 of their 6 league games.', $page->json('page.trends'));

        // the design's league page: table with zones, season in numbers, leaders and trends
        $lg = $this->getJson('/api/v1/league?code=ENG')->assertOk();
        $lg->assertJsonPath('page.tables.all.1.team.name', 'Arsenal')->assertJsonPath('page.zones.0.2', 'Champions League')
            ->assertJsonPath('page.tiles.0.label', 'Goals per game')->assertJsonPath('page.split', [100, 0, 0])
            ->assertJsonPath('page.leaders.0.title', 'Most goals scored')->assertJsonPath('page.leaders.0.rows.0.team.name', 'Fulham');
        $this->assertContains('Fulham have won five of their last five league games.', $lg->json('page.trends'));

        // the design's Statistics page: trend lists with the next match, top trends and league trends
        $st = $this->getJson('/api/v1/statistics')->assertOk();
        $st->assertJsonPath('top.0.title', 'Arsenal have won 6 league games in a row')->assertJsonPath('top.0.opponent', 'Wolves')
            ->assertJsonPath('top.1.title', 'Both teams have scored in Wolves’ last 6 league games')->assertJsonPath('top.1.tip', 'GG') // the site model's 2-1
            ->assertJsonPath('cats.wins.0.all.0', 6)->assertJsonPath('cats.wins.0.away', [0, []])
            ->assertJsonPath('leagues.0.games', 12)->assertJsonPath('leagues.0.home', 100);
        $arsenal = $st->json('teams.'.$st->json('cats.wins.0.team'));
        $this->assertSame([1.3, 5.5, 9], $arsenal['next']['odds']);
        $this->assertSame('tomorrow', $arsenal['next']['day']);

        // the design's Trends page: stand-out trends per match, the pick they point to and our tip
        $tr = $this->getJson('/api/v1/trends')->assertOk();
        $tr->assertJsonPath('matches.0.home', 'Arsenal')->assertJsonPath('matches.0.pick', 'Arsenal to win')->assertJsonPath('matches.0.tip', '1')
            ->assertJsonPath('matches.0.trends.0', ['stat' => '6/6', 'text' => 'Arsenal have won their last 6 league games.', 'type' => 'result', 'tag' => '1X2'])
            ->assertJsonPath('dates.1.key', 'tomorrow');

        // the design's previews: the list, the article written from our data, and the links to it
        $slug = \App\Services\PreviewService::slug($next->fresh());
        $this->getJson('/api/v1/previews')->assertOk()->assertJsonPath('days.1.items.0.summary', 'Our model gives Arsenal a 77% chance to win at home.')
            ->assertJsonPath('days.1.items.0.path', '/match-previews/'.$slug)->assertJsonPath('leagues.0.title', 'England - Premier League');
        $art = $this->getJson('/api/v1/preview?slug='.$slug)->assertOk();
        $art->assertJsonPath('article.title', 'Arsenal vs Wolves prediction: Arsenal to win at 1.30')
            ->assertJsonPath('article.short.0', 'Arsenal are 2nd and Wolves 3rd, eighteen points apart after 6 games.')
            ->assertJsonPath('article.bets.1.name', 'Over 2.5 goals')->assertJsonPath('article.forms.1.games', 'LLLLL');
        $this->getJson('/api/v1/preview?slug=arsenal-vs-wolves-2020-01-01')->assertNotFound();
        $this->getJson('/api/v1/match?path='.urlencode($next->fresh()->path()))->assertJsonPath('page.article', '/match-previews/'.$slug);
        $this->getJson('/api/v1/league?code=ENG')->assertJsonPath('page.previews.0.title', 'Arsenal vs Wolves prediction and tips');
        $this->getJson('/api/v1/home')->assertJsonPath('articles.0.path', '/match-previews/'.$slug);

        // full time arrives from FootyStats → settle
        $next->update(['status' => 'finished', 'ft_home' => 2, 'ft_away' => 0]);
        $this->artisan('fp:settle', ['--no-import' => true])->assertSuccessful();
        $this->assertSame('won', $main->fresh()->result);
        $this->assertSame('lost', Prediction::where('fixture_id', $next->id)->where('market', 'CS')->value('result'));

        // the design's Results page: finished matches with a tip, by day and league; the slips' last seven days
        $day = $next->fresh()->kickoff_at->copy()->tz('Africa/Lagos')->toDateString();
        $res = $this->getJson('/api/v1/results?date='.$day)->assertOk();
        $res->assertJsonPath('feed.0.date', $day)->assertJsonPath('feed.0.groups.0.matches.0.home.name', 'Arsenal')
            ->assertJsonPath('feed.0.groups.0.matches.0.tips.MAIN.result', 'won')->assertJsonPath('slips.0.name', 'Sure 2 Odds');
        $this->assertCount(7, $res->json('feed'));
        $this->assertCount(5, $res->json('slips'));
        // the design's slip page: yesterday, today and tomorrow
        $this->getJson('/api/v1/slip-view/six')->assertOk()->assertJsonPath('type', 'six')->assertJsonStructure(['days' => ['yesterday' => ['legs', 'codes'], 'today', 'tomorrow']]);
        $this->getJson('/api/v1/slip-view/nope')->assertNotFound();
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
}
