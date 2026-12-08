<?php

namespace Tests\Feature;

use App\Models\AdminActivity;
use App\Models\AdminLogin;
use App\Models\BookingCode;
use App\Models\Fixture;
use App\Models\HomepagePick;
use App\Models\League;
use App\Models\MatchAnalysis;
use App\Models\Odd;
use App\Models\Prediction;
use App\Models\SeoPage;
use App\Models\Setting;
use App\Models\Slip;
use App\Models\SlipLeg;
use App\Models\Team;
use App\Models\User;
use App\Services\PageRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role = 'super_admin'): User
    {
        return User::create(['name' => 'Ade Admin', 'email' => "ade.{$role}@footballpredict.com", 'password' => 'correct-horse-battery', 'role' => $role, 'is_active' => true]);
    }

    private function fixture(array $extra = []): Fixture
    {
        $league = League::firstOrCreate(['code' => 'ENG'], ['name' => 'Premier League', 'country' => 'England', 'country_slug' => 'england', 'league_slug' => 'premier-league', 'is_active' => true, 'is_featured' => true]);
        $h = Team::firstOrCreate(['footystats_id' => 1], ['name' => 'Arsenal', 'slug' => 'arsenal']);
        $a = Team::firstOrCreate(['footystats_id' => 2], ['name' => 'Wolves', 'slug' => 'wolves']);
        $f = Fixture::create($extra + ['footystats_id' => random_int(1000, 99999), 'league_id' => $league->id, 'home_team_id' => $h->id, 'away_team_id' => $a->id,
            'kickoff_at' => PageRules::today()->setTime(23, 0)->utc()->max(now()->addHour()), 'status' => 'scheduled', 'slug' => 'arsenal-vs-wolves-prediction']);
        foreach ([['1X2', '1', 1.45], ['1X2', 'X', 4.5], ['1X2', '2', 7.0], ['OU25', 'O', 1.7], ['OU25', 'U', 2.1], ['BTTS', 'GG', 1.9], ['BTTS', 'NG', 1.85]] as [$m, $s, $o]) {
            Odd::create(['fixture_id' => $f->id, 'market' => $m, 'selection' => $s, 'odds' => $o]);
        }

        return $f;
    }

    public function test_sign_in_is_email_and_password_and_is_logged(): void
    {
        $u = $this->admin();
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/login')->assertOk()->assertSee('Admin Login');

        $this->post('/admin/login', ['email' => $u->email, 'password' => 'wrong-password'])->assertSessionHasErrors('email');
        $this->assertGuest();

        // a pasted password with a stray space still works
        $this->post('/admin/login', ['email' => strtoupper($u->email), 'password' => 'correct-horse-battery '])->assertRedirect('/admin');
        $this->assertAuthenticatedAs($u);
        $this->get('/admin')->assertOk()->assertSee('Admin Overview');
        $this->assertSame([false, true], AdminLogin::orderBy('id')->pluck('success')->map(fn ($v) => (bool) $v)->all());
        $this->assertTrue(AdminActivity::where('action', 'admin.login')->exists());
        $this->assertNotNull($u->fresh()->last_login_at);
    }

    public function test_turned_off_admin_cannot_sign_in(): void
    {
        $u = $this->admin();
        $u->update(['is_active' => false]);
        $this->post('/admin/login', ['email' => $u->email, 'password' => 'correct-horse-battery'])->assertSessionHasErrors('email');
        $this->actingAs($u)->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_every_module_renders_for_a_super_admin(): void
    {
        $u = $this->admin();
        $f = $this->fixture(['matchday' => 1]);
        Prediction::create(['fixture_id' => $f->id, 'market' => 'FAV', 'selection' => '1', 'odds' => 1.45, 'model_version' => 'BG-PPG-SCIENTIFIC-V1']);
        foreach (['/admin', '/admin/homepage', '/admin/predictions', '/admin/predictions?group=league&sort=rating', '/admin/predictions/game-1-2', '/admin/predictions/tips-dashboard',
            '/admin/predictions/tips-dashboard?tab=weekly', '/admin/predictions/tips-dashboard?tab=strength&market=btts', "/admin/predictions/{$f->id}", '/admin/slips', '/admin/grading',
            '/admin/seo', '/admin/seo/page?path=/today-predictions', '/admin/contact-links', '/admin/leagues', '/admin/settings', '/admin/profile', '/admin/admin-management', '/admin/audit-logs'] as $url) {
            $this->actingAs($u)->get($url)->assertOk();
        }
        $this->actingAs($u)->get('/admin/predictions/game-1-2')->assertSee('Arsenal')->assertSee('Game 1');
    }

    public function test_roles_limit_what_admins_can_do(): void
    {
        $support = $this->admin('support');
        $this->actingAs($support)->get('/admin')->assertOk()->assertDontSee('Prediction Control Centre');
        $this->actingAs($support)->get('/admin/predictions')->assertForbidden();
        $this->actingAs($support)->get('/admin/settings')->assertForbidden();
        $this->actingAs($support)->get('/admin/profile')->assertOk();

        $analyst = $this->admin('analyst');
        $this->actingAs($analyst)->get('/admin/homepage')->assertOk();
        $this->actingAs($analyst)->get('/admin/admin-management')->assertForbidden();
        $this->actingAs($analyst)->get('/admin/audit-logs')->assertForbidden();
        $this->actingAs($analyst)->get('/admin/seo')->assertForbidden();
        $slip = Slip::create(['type' => 'odds2', 'date' => now()->toDateString(), 'total_odds' => 2.0, 'implied_prob' => 50]);
        $this->actingAs($analyst)->post("/admin/slips/{$slip->id}/codes", ['codes' => ['sportybet' => 'ABC12345']])->assertForbidden();

        $this->actingAs($this->admin('editor'))->get('/admin/seo')->assertOk();
    }

    public function test_booking_codes_are_validated_saved_and_logged(): void
    {
        $editor = $this->admin('editor');
        $f = $this->fixture();
        $p = Prediction::create(['fixture_id' => $f->id, 'market' => 'MAIN', 'selection' => '1', 'odds' => 1.4, 'model_version' => 'BG-PPG-SCIENTIFIC-V1']);
        $slip = Slip::create(['type' => 'odds2', 'date' => PageRules::today()->toDateString(), 'total_odds' => 1.96, 'implied_prob' => 51]);
        SlipLeg::create(['slip_id' => $slip->id, 'prediction_id' => $p->id, 'odds_at_publish' => 1.4]);

        $this->actingAs($editor)->post("/admin/slips/{$slip->id}/codes", ['codes' => ['sportybet' => 'abc']])->assertSessionHasErrors();
        $this->actingAs($editor)->post("/admin/slips/{$slip->id}/codes", ['codes' => ['sportybet' => 'abc12345', 'bet9ja' => '', '1xbet' => 'X1B2C3D4E']])->assertRedirect();
        $this->assertSame(['1xbet' => 'X1B2C3D4E', 'sportybet' => 'ABC12345'], BookingCode::where('slip_id', $slip->id)->orderBy('bookmaker')->pluck('code', 'bookmaker')->all());
        $this->assertTrue(AdminActivity::where('action', 'slips.codes')->exists());
        $this->actingAs($editor)->get("/admin/slips/{$slip->id}")->assertOk()->assertSee('ABC12345');
        $this->getJson('/api/v1/slips')->assertOk()->assertJsonPath('slips.0.codes.sportybet', 'ABC12345');
    }

    public function test_grading_decision_regrades(): void
    {
        $analyst = $this->admin('analyst');
        $f = $this->fixture(['kickoff_at' => now()->subHours(3), 'status' => 'finished', 'ft_home' => 1, 'ft_away' => 0, 'live_home' => 1, 'live_away' => 1, 'live_status' => 'FT']);
        $p = Prediction::create(['fixture_id' => $f->id, 'market' => 'MAIN', 'selection' => 'X', 'odds' => 3.4, 'model_version' => 'BG-PPG-SCIENTIFIC-V1', 'result' => 'lost']);

        $this->actingAs($analyst)->get('/admin/grading')->assertOk()->assertSee('Arsenal v Wolves')->assertSee('API-Football 1-1');
        $this->actingAs($analyst)->post("/admin/grading/{$f->id}", ['choice' => 'apifootball', 'note' => 'Late equaliser missing from the first feed'])->assertRedirect();
        $f->refresh();
        $this->assertSame([1, 1, 'decided'], [$f->ft_home, $f->ft_away, $f->grading_status]);
        $this->assertSame('won', $p->fresh()->result);
    }

    public function test_tips_set_by_hand_are_locked_with_rating(): void
    {
        $analyst = $this->admin('analyst');
        $f = $this->fixture(['matchday' => 1]);
        $this->actingAs($analyst)->post("/admin/predictions/game-1-2/{$f->id}", ['MAIN' => '1', 'rating' => 4, 'BTTS' => 'NG', 'score' => '2-0'])->assertRedirect('/admin/predictions/game-1-2');

        $main = Prediction::where('fixture_id', $f->id)->where('market', 'MAIN')->first();
        $this->assertSame(['1', true, 'Ade Admin', 4, 'MANUAL', 1.45], [$main->selection, $main->is_locked, $main->checked_by, $main->rating, $main->model_version, (float) $main->odds]);
        $this->assertSame('NG', Prediction::where('fixture_id', $f->id)->where('market', 'BTTS')->value('selection'));
        $this->assertSame('2-0', Prediction::where('fixture_id', $f->id)->where('market', 'CS')->value('selection'));
        $this->actingAs($analyst)->get('/admin/predictions/game-1-2')->assertDontSee('Wolves</b>', false);

        app(\App\Services\PredictionService::class)->predictFixture($f->fresh(['odds']));
        $this->assertSame('1', $main->fresh()->selection);

        $this->actingAs($analyst)->post("/admin/predictions/{$f->id}", ['MAIN' => 'X', 'note' => 'Wolves keeper back'])->assertRedirect("/admin/predictions/{$f->id}");
        $this->assertSame(['X', 'Wolves keeper back'], [$main->fresh()->selection, $main->fresh()->note]);
    }

    public function test_homepage_manager_publishes_staff_picks_to_the_site(): void
    {
        // midday in Lagos, so today's 23:00 match is still today's and still ahead whenever the test runs
        $this->travelTo(now()->tz(PageRules::tz())->setTime(12, 0));
        $analyst = $this->admin('analyst');
        $f = $this->fixture();
        $g = $this->fixture();
        $date = PageRules::today()->toDateString();

        $this->actingAs($analyst)->post('/admin/homepage', [
            'date' => $date, 'action' => 'publish',
            'top' => ['fixture' => $f->id, 'market' => 'MAIN', 'selection' => '1', 'rating' => 4],
            'best' => [['fixture' => $g->id, 'market' => 'OU25', 'selection' => 'O', 'rating' => 3]],
            'pick' => [['fixture' => $g->id, 'market' => 'BTTS', 'selection' => 'GG'], ['fixture' => $f->id, 'market' => 'MAIN', 'selection' => '1']],
            'analysis' => ['analyst' => $analyst->id, 'headline' => 'Arsenal to win at home', 'summary' => 'Arsenal have won six in a row.', 'body' => 'Long read.'],
        ])->assertRedirect("/admin/homepage?date={$date}")->assertSessionHas('toast');

        $this->assertSame(4, HomepagePick::count());
        $this->assertSame(['1', 4, 'Ade Admin', true], [Prediction::where('fixture_id', $f->id)->where('market', 'MAIN')->value('selection'),
            (int) Prediction::where('fixture_id', $f->id)->where('market', 'MAIN')->value('rating'),
            Prediction::where('fixture_id', $f->id)->where('market', 'MAIN')->value('checked_by'),
            (bool) Prediction::where('fixture_id', $g->id)->where('market', 'OU25')->value('is_locked')]);
        $this->assertSame('published', MatchAnalysis::firstWhere('fixture_id', $f->id)->status);

        $home = $this->getJson('/api/v1/home')->assertOk();
        $home->assertJsonPath('top_match.analysis.headline', 'Arsenal to win at home');
        $home->assertJsonPath('top_match.pick.selection', '1');
        $home->assertJsonPath('desk_picks.0.pick.market', 'OU25');
        $home->assertJsonPath('desk_picks.0.checked', true);
        $home->assertJsonPath('groups.0.matches.0.pick.market', 'BTTS');

        $path = Fixture::find($f->id)->path();
        $this->getJson('/api/v1/match?path='.urlencode(ltrim($path, '/')))->assertOk()->assertJsonPath('match.analysis.summary', 'Arsenal have won six in a row.');

        // saving again with fewer picks replaces the day's picks
        $this->actingAs($analyst)->post('/admin/homepage', ['date' => $date, 'pick' => [['fixture' => $f->id, 'market' => 'MAIN', 'selection' => '1']]])->assertRedirect();
        $this->assertSame(1, HomepagePick::count());
        $this->assertNull($this->getJson('/api/v1/home')->json('top_match'));
    }

    public function test_seo_overrides_and_contact_links_reach_the_api(): void
    {
        $editor = $this->admin('editor');
        $this->actingAs($editor)->post('/admin/seo/page', ['path' => '/sure-2-odds', 'title' => 'Sure 2 Odds Today', 'description' => 'Two odds daily.', 'h1' => '', 'intro' => 'Our daily double.'])->assertRedirect();
        $this->actingAs($editor)->post('/admin/seo/page', ['path' => '/not-a-page', 'title' => 'x'])->assertNotFound();
        $this->getJson('/api/v1/seo')->assertOk()->assertJsonPath('pages./sure-2-odds.title', 'Sure 2 Odds Today')->assertJsonMissingPath('pages./sure-2-odds.h1');

        $this->actingAs($editor)->post('/admin/seo/page', ['path' => '/sure-2-odds'])->assertRedirect();
        $this->assertTrue(SeoPage::firstWhere('path', '/sure-2-odds')->isEmpty());
        $this->assertSame([], (array) $this->getJson('/api/v1/seo')->json('pages'));

        $this->actingAs($editor)->post('/admin/contact-links', ['whatsapp' => '+234 801 234 5678', 'telegram' => '@footballpredict'])->assertRedirect();
        $this->getJson('/api/v1/meta')->assertJsonPath('contact.whatsapp', 'https://wa.me/2348012345678')->assertJsonPath('contact.telegram', 'https://t.me/footballpredict');
        $this->actingAs($editor)->post('/admin/contact-links', ['telegram' => 'not a link'])->assertSessionHasErrors('telegram');
    }

    public function test_admin_management_creates_resets_and_turns_off(): void
    {
        $boss = $this->admin();
        $this->actingAs($boss)->post('/admin/admin-management', ['name' => 'Kemi', 'email' => 'kemi@gmail.com', 'role' => 'analyst'])->assertSessionHas('error');
        $this->actingAs($boss)->post('/admin/admin-management', ['name' => 'Kemi', 'email' => 'kemi@footballpredict.com', 'role' => 'analyst'])->assertSessionHas('temp');
        $temp = session('temp')['password'];
        $this->assertMatchesRegularExpression('/^[a-z2-9]{4}(-[a-z2-9]{4}){3}$/', $temp);
        $kemi = User::firstWhere('email', 'kemi@footballpredict.com');

        $this->actingAs($boss)->post("/admin/admin-management/{$kemi->id}/role", ['role' => 'editor'])->assertRedirect();
        $this->assertSame('editor', $kemi->fresh()->role);
        $this->actingAs($boss)->post("/admin/admin-management/{$kemi->id}/password")->assertSessionHas('temp');
        $this->actingAs($boss)->post("/admin/admin-management/{$kemi->id}/access")->assertRedirect();
        $this->assertFalse($kemi->fresh()->is_active);
        $this->actingAs($boss)->post("/admin/admin-management/{$boss->id}/access")->assertStatus(422);

        $this->actingAs($boss)->get('/admin/audit-logs?action=admin.created')->assertOk()->assertSee('Created Kemi');
    }

    public function test_profile_password_change(): void
    {
        $u = $this->admin('analyst');
        $this->actingAs($u)->post('/admin/profile/password', ['current' => 'nope', 'password' => 'a-new-long-password', 'password_confirmation' => 'a-new-long-password'])->assertSessionHas('error');
        $this->actingAs($u)->post('/admin/profile/password', ['current' => 'correct-horse-battery', 'password' => 'a-new-long-password', 'password_confirmation' => 'a-new-long-password'])->assertSessionHas('toast');
        $this->assertTrue(\Illuminate\Support\Facades\Hash::check('a-new-long-password', $u->fresh()->password));
    }

    public function test_ip_allowlist_blocks_other_networks(): void
    {
        Setting::put('admin_ip_allowlist', '10.9.9.9');
        $this->get('/admin/login')->assertForbidden();
        Setting::put('admin_ip_allowlist', '');
        $this->get('/admin/login')->assertOk();
    }
}
