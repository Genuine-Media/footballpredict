<?php

namespace Tests\Feature;

use App\Models\Fixture;
use App\Models\League;
use App\Models\Odd;
use App\Models\Prediction;
use App\Models\SeoPage;
use App\Models\Team;
use App\Models\User;
use App\Services\LiveScoreService;
use App\Services\PageRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Homepage top picks, All Competitions, the homepage footer article in the admin. */
class HomeBoardTest extends TestCase
{
    use RefreshDatabase;

    private int $n = 0;

    private function league(string $code, string $country, bool $featured, bool $active = true): League
    {
        return League::create(['code' => $code, 'name' => $code.' League', 'country' => $country, 'country_slug' => strtolower($country), 'league_slug' => strtolower($code).'-league',
            'is_active' => $active, 'is_featured' => $featured]);
    }

    /** A match at 18:00 Lagos on $date with a main tip at $odds (and other tips at $other). */
    private function match(League $l, string $date, float $odds, string $sel = '1', ?float $other = null): Fixture
    {
        $i = ++$this->n;
        $h = Team::create(['footystats_id' => $i * 2, 'name' => "Home {$i}", 'slug' => "home-{$i}"]);
        $a = Team::create(['footystats_id' => $i * 2 + 1, 'name' => "Away {$i}", 'slug' => "away-{$i}"]);
        $f = Fixture::create(['footystats_id' => 1000 + $i, 'league_id' => $l->id, 'home_team_id' => $h->id, 'away_team_id' => $a->id,
            'kickoff_at' => \Illuminate\Support\Carbon::parse($date.' 18:00', PageRules::tz())->utc(), 'status' => 'scheduled', 'slug' => "home-{$i}-vs-away-{$i}-prediction"]);
        Odd::create(['fixture_id' => $f->id, 'market' => '1X2', 'selection' => '1', 'odds' => $odds]);
        Prediction::create(['fixture_id' => $f->id, 'market' => 'MAIN', 'selection' => $sel, 'odds' => $odds, 'rating' => 3, 'model_version' => 'T']);
        if ($other) {
            Prediction::create(['fixture_id' => $f->id, 'market' => 'OU25', 'selection' => 'O', 'odds' => $other, 'rating' => 3, 'model_version' => 'T']);
        }

        return $f;
    }

    private function homeTips(string $date): array
    {
        return collect($this->getJson('/api/v1/home?date='.$date)->assertOk()->json('groups'))
            ->flatMap(fn ($g) => $g['matches'])->map(fn ($m) => [$m['pick']['market'], $m['pick']['odds']])->all();
    }

    public function test_homepage_lists_ten_tips_midweek_and_fifteen_at_weekends_at_odds_1_15_to_1_65(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-09 09:00', PageRules::tz())); // a Wednesday
        $l = $this->league('ENG', 'England', true);
        foreach (['2026-12-09', '2026-12-12'] as $date) {
            foreach ([1.10, 1.14, 1.70, 2.40] as $o) {
                $this->match($l, $date, $o); // outside the range
            }
            for ($k = 0; $k < 20; $k++) {
                $this->match($l, $date, round(1.15 + $k * 0.02, 2));
            }
            // main tip too short, but over 2.5 at 1.20 is in range
            $this->match($l, $date, 1.05, '1', 1.20);
        }

        $wed = $this->homeTips('2026-12-09');
        $this->assertCount(10, $wed);
        $odds = array_column($wed, 1);
        $this->assertTrue(min($odds) >= 1.15 && max($odds) <= 1.65);
        // highest chance first: the shortest prices make the list
        $this->assertEqualsCanonicalizing([1.15, 1.17, 1.19, 1.2, 1.21, 1.23, 1.25, 1.27, 1.29, 1.31], $odds);
        $this->assertContains(['OU25', 1.2], $wed);

        $sat = $this->homeTips('2026-12-12');
        $this->assertCount(15, $sat);
        $this->assertTrue(max(array_column($sat, 1)) <= 1.65);
        $this->assertSame([10, 15, 15], [PageRules::homeCount('2026-12-10'), PageRules::homeCount('2026-12-11'), PageRules::homeCount('2026-12-13')]);
    }

    public function test_competitions_lists_every_active_league_by_country(): void
    {
        $this->travelTo(\Illuminate\Support\Carbon::parse('2026-12-09 09:00', PageRules::tz()));
        $eng = $this->league('ENG', 'England', true);
        $esp2 = $this->league('ES2', 'Spain', false);
        $this->league('OFF', 'Malta', false, false);
        $this->match($esp2, '2026-12-10', 1.5);

        $r = $this->getJson('/api/v1/competitions')->assertOk();
        $this->assertSame(['ENG', 'ES2'], collect($r->json('leagues'))->pluck('code')->all());
        $r->assertJsonPath('leagues.1.count', 1)->assertJsonPath('leagues.1.path', $esp2->path())->assertJsonPath('leagues.0.featured', true);
    }

    public function test_homepage_seo_page_opens_with_the_footer_article_filled_in(): void
    {
        config(['footballpredict.site_url' => 'https://footballpredict.test']);
        Http::fake(['footballpredict.test/api/seo-defaults*' => Http::response([
            'path' => '/', 'title' => 'Football Predictions Today', 'description' => 'Free tips.', 'h1' => 'Football Predictions', 'intro' => 'Daily tips.',
            'body' => "## Football predictions for {date}\n\nOur long homepage article.", 'tokens' => ['date' => 'Wednesday 9 December 2026'],
        ])]);
        $editor = User::create(['name' => 'Ed', 'email' => 'ed@footballpredict.com', 'password' => 'correct-horse-battery', 'role' => 'super_admin', 'is_active' => true]);

        $this->actingAs($editor)->get('/admin/seo/page?path=/')->assertOk()
            ->assertSee('Page article (bottom of the page)')
            ->assertSee("{date}\n\nOur long homepage article.</textarea>", false);

        // a saved article shows instead of the site's own
        SeoPage::create(['path' => '/', 'body' => 'Our own words.', 'updated_by' => 'Ed']);
        $this->actingAs($editor)->get('/admin/seo/page?path=/')->assertSee('>Our own words.</textarea>', false);

        // and the homepage manager links to it
        $this->actingAs($editor)->get('/admin/homepage')->assertOk()->assertSee('Edit homepage SEO &amp; footer article', false);
    }

    public function test_under_19_is_the_same_side_as_u19_and_never_the_first_team(): void
    {
        $this->assertTrue(LiveScoreService::same('SK Slovan Bratislava Under 19', 'Slovan Bratislava U19'));
        $this->assertTrue(LiveScoreService::same('Liverpool U-19', 'Liverpool Under 19'));
        $this->assertFalse(LiveScoreService::same('Liverpool Under 19', 'Liverpool'));
        $this->assertFalse(LiveScoreService::loose('FC Porto Under 19', 'Porto'));
    }
}
