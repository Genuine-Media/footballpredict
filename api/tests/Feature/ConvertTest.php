<?php

namespace Tests\Feature;

use App\Models\Fixture;
use App\Models\League;
use App\Models\Team;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ConvertTest extends TestCase
{
    use RefreshDatabase;

    private function body(): array
    {
        // the shape of convertbetcodes.com's GET /conversion_v2 (their documented sample)
        return ['status' => true, 'message' => 'Conversion successful', 'data' => ['errors' => [], 'conversion' => [
            'booking_code' => 'B9KGX', 'destination_code' => 'SP12AB',
            'dump' => [
                'home' => ['bookie' => '1xbet', 'odds' => 3.26, 'no_of_entries' => 2],
                'destination' => ['bookie' => 'sportybet:ng', 'odds' => '1.66', 'no_of_entries' => 1],
                'lists' => [
                    ['sport' => 'soccer', 'is_converted' => true, 'exempt_reason' => null,
                        'home' => ['home_team' => 'Arsenal', 'away_team' => 'Wolves', 'item_date' => '2026-12-09 16:00:00', 'market_name' => 'GG/NG', 'outcome_name' => 'Yes', 'odd_value' => 1.70],
                        'destination' => ['home_team' => 'Arsenal', 'away_team' => 'Wolves', 'item_date' => '2026-12-09 16:00:00', 'market_name' => 'GG/NG', 'outcome_name' => 'Yes', 'odd_value' => '1.66', 'tournament_name' => 'Premier League']],
                    ['sport' => 'soccer', 'is_converted' => false, 'exempt_reason' => '',
                        'home' => ['home_team' => 'Bayern Munich', 'away_team' => 'Heidenheim', 'item_date' => '2026-12-09 19:30:00', 'market_name' => 'Handicap', 'outcome_name' => 'Bayern Munich -2.5', 'odd_value' => 2.10],
                        'destination' => null],
                ],
            ],
        ]]];
    }

    public function test_a_code_is_converted_and_shaped_for_the_page(): void
    {
        config(['footballpredict.convert.key' => 'test-key']);
        Http::fake(['convertbetcodes.com/*' => Http::response($this->body())]);
        $league = League::create(['code' => 'ENG', 'name' => 'Premier League', 'country' => 'England', 'country_slug' => 'england', 'league_slug' => 'premier-league', 'is_active' => true]);
        $h = Team::create(['footystats_id' => 1, 'name' => 'Arsenal', 'slug' => 'arsenal']);
        $a = Team::create(['footystats_id' => 2, 'name' => 'Wolves', 'slug' => 'wolves']);
        Fixture::create(['footystats_id' => 9, 'league_id' => $league->id, 'home_team_id' => $h->id, 'away_team_id' => $a->id, 'kickoff_at' => now()->addDay(), 'status' => 'scheduled', 'slug' => 'arsenal-vs-wolves-prediction']);

        $res = $this->postJson('/api/v1/convert', ['from' => '1xbet', 'to' => 'sportybet', 'code' => 'b9kgx', 'country' => 'ng'])->assertOk();
        $res->assertJsonPath('code', 'SP12AB')->assertJsonPath('from_total', 3.26)->assertJsonPath('to_total', 1.66)
            ->assertJsonPath('legs.0.match', 'Arsenal v Wolves')->assertJsonPath('legs.0.to_odds', 1.66)->assertJsonPath('legs.0.time', '16:00')
            ->assertJsonPath('legs.0.path', '/england/premier-league/arsenal-vs-wolves-prediction')
            ->assertJsonPath('legs.1.converted', false)->assertJsonPath('legs.1.reason', 'Not offered on SportyBet, so it was left out.');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'conversion_v2') && $r['from'] === '1xbet:ng' && $r['to'] === 'sportybet:ng' && $r['booking_code'] === 'B9KGX');
    }

    public function test_bad_requests_and_a_missing_key_get_a_plain_message(): void
    {
        $this->postJson('/api/v1/convert', ['from' => 'bet9ja', 'to' => 'bet9ja', 'code' => 'X1', 'country' => 'ng'])->assertStatus(422)->assertJsonPath('errors.to.0', 'Pick two different bookmakers.');
        $this->postJson('/api/v1/convert', ['from' => 'bet9ja', 'to' => 'sportybet', 'code' => '', 'country' => 'ng'])->assertJsonPath('errors.code.0', 'Enter a booking code to convert.');
        config(['footballpredict.convert.key' => null]);
        $this->postJson('/api/v1/convert', ['from' => 'bet9ja', 'to' => 'sportybet', 'code' => 'ABC123', 'country' => 'ng'])->assertStatus(422)
            ->assertJsonPath('message', 'Converting codes is not switched on yet. Please try again later.');
    }

    public function test_a_failed_conversion_says_so(): void
    {
        config(['footballpredict.convert.key' => 'test-key']);
        Http::fake(['convertbetcodes.com/*' => Http::response(['status' => false, 'message' => 'Invalid booking code', 'data' => ['errors' => ['booking_code']]], 200)]);
        $this->postJson('/api/v1/convert', ['from' => 'bet9ja', 'to' => 'sportybet', 'code' => 'NOPE1', 'country' => 'ng'])->assertStatus(422)
            ->assertJsonPath('message', 'Invalid booking code. Check the code and the bookmaker it came from.');
    }
}
