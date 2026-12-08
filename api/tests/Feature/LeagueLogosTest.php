<?php

namespace Tests\Feature;

use App\Models\League;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LeagueLogosTest extends TestCase
{
    use RefreshDatabase;

    private function league(string $code, int $season, ?string $image = null): League
    {
        return League::create(['code' => $code, 'name' => "$code league", 'country' => 'X', 'country_slug' => strtolower($code), 'league_slug' => 'league',
            'footystats_season_id' => $season, 'is_active' => true, 'is_featured' => true, 'image' => $image]);
    }

    public function test_logos_are_saved_and_sent_with_the_site_metadata(): void
    {
        config(['footballpredict.footystats.key' => 'test-key']);
        $this->league('ENG', 1625);
        $this->league('NGA', 7001);
        $this->league('KEN', 7002, 'https://example.com/ken.png');
        Http::fake([
            'api.football-data-api.com/league-season?*season_id=1625*' => Http::response(['success' => true, 'data' => ['name' => 'Premier League', 'image' => '/img/competitions/england-premier-league.png']]),
            'api.football-data-api.com/league-season?*season_id=7001*' => Http::response(['success' => true, 'data' => ['name' => 'NPFL']]),
        ]);

        $this->artisan('fp:league-logos')->expectsOutputToContain('Logos saved for 1 of 2 leagues; no logo at FootyStats for NGA')->assertSuccessful();
        $this->assertSame('https://cdn.footystats.org/img/competitions/england-premier-league.png', League::firstWhere('code', 'ENG')->image);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'season_id=7002')); // already has one

        $this->getJson('/api/v1/meta')->assertOk()
            ->assertJsonPath('logos.ENG', 'competitions/england-premier-league.png')
            ->assertJsonPath('logos.KEN', 'https://example.com/ken.png')
            ->assertJsonMissingPath('logos.NGA');
    }
}
