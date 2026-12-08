<?php

namespace Tests\Feature;

use App\Models\BlogPost;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Season;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SitemapTest extends TestCase
{
    use RefreshDatabase;

    public function test_match_pages_come_a_month_at_a_time_one_per_address(): void
    {
        $league = League::create(['code' => 'ENG', 'name' => 'Premier League', 'country' => 'England', 'country_slug' => 'england', 'league_slug' => 'premier-league', 'is_active' => true]);
        $season = Season::create(['league_id' => $league->id, 'footystats_id' => 1, 'label' => '2026/2027', 'is_current' => true]);
        [$a, $b, $c] = collect(['Arsenal', 'Chelsea', 'Wolves'])->map(fn ($n, $i) => Team::create(['footystats_id' => $i + 1, 'name' => $n, 'slug' => strtolower($n)]))->all();
        $n = 0;
        $game = function (Team $h, Team $w, $at, string $status = 'finished') use ($league, $season, &$n) {
            return Fixture::create(['footystats_id' => ++$n, 'league_id' => $league->id, 'season_id' => $season->id, 'home_team_id' => $h->id, 'away_team_id' => $w->id,
                'kickoff_at' => $at, 'status' => $status, 'ft_home' => $status === 'finished' ? 1 : null, 'ft_away' => $status === 'finished' ? 0 : null,
                'slug' => "{$h->slug}-vs-{$w->slug}-prediction"]);
        };
        // Arsenal and Chelsea have played six times each in the last 120 days; Wolves once
        for ($i = 1; $i <= 6; $i++) {
            $game($a, $b, now()->subDays($i * 10));
        }
        $game($c, $a, now()->subDays(5));
        $game($b, $a, now()->addDays(2), 'scheduled');

        $index = $this->getJson('/api/v1/sitemap')->assertOk()->json();
        $this->assertContains(now()->addDays(2)->format('Y-m'), $index['months']);
        $this->assertArrayNotHasKey('matches', $index);

        $all = collect($index['months'])->flatMap(fn ($m) => $this->getJson('/api/v1/sitemap-matches?month='.$m)->assertOk()->json('matches'))->pluck('path');
        // arsenal-vs-chelsea once (its latest game), chelsea-vs-arsenal, and nothing with Wolves (too few games)
        $this->assertSame(1, $all->filter(fn ($p) => $p === '/england/premier-league/arsenal-vs-chelsea-prediction')->count());
        $this->assertContains('/england/premier-league/chelsea-vs-arsenal-prediction', $all);
        $this->assertFalse($all->contains(fn ($p) => str_contains($p, 'wolves')));

        $this->getJson('/api/v1/sitemap-matches?month=nope')->assertNotFound();
        $this->getJson('/api/v1/sitemap-matches?month=2001-01')->assertOk()->assertJsonCount(0, 'matches');
    }

    public function test_published_blog_posts_are_listed(): void
    {
        BlogPost::create(['title' => 'How to read 1X2', 'slug' => 'how-to-read-1x2', 'body' => 'Text', 'category' => 'guides', 'status' => 'published', 'published_at' => now()->subDay()]);
        BlogPost::create(['title' => 'Draft', 'slug' => 'draft', 'body' => 'Text', 'category' => 'guides', 'status' => 'draft']);
        $this->getJson('/api/v1/sitemap')->assertOk()->assertJsonCount(1, 'posts')->assertJsonPath('posts.0.path', '/blog/how-to-read-1x2');
    }
}
