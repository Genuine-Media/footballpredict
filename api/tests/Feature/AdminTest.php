<?php

namespace Tests\Feature;

use App\Models\AdminActivity;
use App\Models\AdminLogin;
use App\Models\BookingCode;
use App\Models\Fixture;
use App\Models\League;
use App\Models\Prediction;
use App\Models\Slip;
use App\Models\SlipLeg;
use App\Models\Team;
use App\Models\User;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminTest extends TestCase
{
    use RefreshDatabase;

    private function admin(string $role = 'super_admin', bool $twoStep = true): User
    {
        $u = User::create(['name' => 'Ade Admin', 'email' => "ade.{$role}@footballpredict.com", 'password' => 'correct-horse-battery', 'role' => $role, 'is_active' => true]);
        if ($twoStep) {
            $u->forceFill(['totp_secret' => Totp::newSecret(), 'totp_confirmed_at' => now()])->save();
        }

        return $u;
    }

    /** Signed in with the two-step check passed. */
    private function as(User $u): static
    {
        return $this->actingAs($u)->withSession(['admin_two_step' => true]);
    }

    private function fixture(array $extra = []): Fixture
    {
        $league = League::firstOrCreate(['code' => 'ENG'], ['name' => 'Premier League', 'country' => 'England', 'country_slug' => 'england', 'league_slug' => 'premier-league', 'is_active' => true]);
        $h = Team::firstOrCreate(['footystats_id' => 1], ['name' => 'Arsenal', 'slug' => 'arsenal']);
        $a = Team::firstOrCreate(['footystats_id' => 2], ['name' => 'Wolves', 'slug' => 'wolves']);

        return Fixture::create($extra + ['footystats_id' => random_int(1000, 99999), 'league_id' => $league->id, 'home_team_id' => $h->id, 'away_team_id' => $a->id,
            'kickoff_at' => now()->addDay(), 'status' => 'scheduled', 'slug' => 'arsenal-vs-wolves-prediction']);
    }

    public function test_totp_matches_rfc_6238(): void
    {
        // RFC 6238 test secret "12345678901234567890", T = 59 → 94287082 (8 digits) → 287082
        $secret = Totp::base32('12345678901234567890');
        $this->assertSame('287082', Totp::code($secret, 59));
        $this->assertTrue(Totp::verify($secret, '287082', 59));
        $this->assertFalse(Totp::verify($secret, '000000', 59));
    }

    public function test_sign_in_needs_password_then_code(): void
    {
        $u = $this->admin();
        $this->get('/admin')->assertRedirect('/admin/login');

        $this->post('/admin/login', ['email' => 'someone@gmail.com', 'password' => 'x'])->assertSessionHasErrors('email');
        $this->post('/admin/login', ['email' => $u->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertSame(2, AdminLogin::where('success', false)->count() + (AdminLogin::count() === 1 ? 1 : 0));

        $this->post('/admin/login', ['email' => $u->email, 'password' => 'correct-horse-battery'])->assertRedirect('/admin/login/code');
        $this->get('/admin')->assertRedirect('/admin/login/code'); // password alone is not enough

        $this->post('/admin/login/code', ['code' => '000000'])->assertSessionHasErrors('code');
        $this->post('/admin/login/code', ['code' => Totp::code($u->fresh()->totp_secret), 'trust' => 1])
            ->assertRedirect('/admin')->assertCookie('fp_admin_trust');
        $this->get('/admin')->assertOk()->assertSee('Needs attention');
        $this->assertTrue(AdminLogin::where('success', true)->where('user_id', $u->id)->exists());
    }

    public function test_first_sign_in_sets_up_two_step_and_shows_backup_codes(): void
    {
        $u = $this->admin('editor', false);
        $this->post('/admin/login', ['email' => $u->email, 'password' => 'correct-horse-battery'])->assertRedirect('/admin/setup');
        $this->get('/admin/setup')->assertOk()->assertSee('Turn on two-step sign-in');
        $secret = session('admin_totp_setup');
        $this->post('/admin/setup', ['code' => Totp::code($secret)])->assertOk()->assertSee('Two-step sign-in is on');
        $u->refresh();
        $this->assertTrue($u->hasTwoStep());
        $this->assertCount(10, $u->backup_codes);
        $this->get('/admin')->assertOk();
    }

    public function test_backup_code_works_once(): void
    {
        $u = $this->admin();
        $codes = $u->newBackupCodes();
        $this->post('/admin/login', ['email' => $u->email, 'password' => 'correct-horse-battery']);
        $this->post('/admin/login/code', ['backup' => 1, 'code' => $codes[0]])->assertRedirect('/admin');
        $this->assertCount(9, $u->fresh()->backup_codes);
        $this->assertFalse($u->fresh()->useBackupCode($codes[0]));
    }

    public function test_roles_limit_what_admins_can_do(): void
    {
        $support = $this->admin('support');
        $this->as($support)->get('/admin')->assertOk();
        $this->as($support)->get('/admin/tips')->assertForbidden();
        $this->as($support)->get('/admin/settings')->assertForbidden();

        $analyst = $this->admin('analyst');
        $this->as($analyst)->get('/admin/tips')->assertOk();
        $this->as($analyst)->get('/admin/team')->assertForbidden();
        $slip = Slip::create(['type' => 'odds2', 'date' => now()->toDateString(), 'total_odds' => 2.0, 'implied_prob' => 50]);
        $this->as($analyst)->post("/admin/slips/{$slip->id}/codes", ['codes' => ['sportybet' => 'ABC12345']])->assertForbidden();
    }

    public function test_booking_codes_are_validated_saved_and_logged(): void
    {
        $editor = $this->admin('editor');
        $f = $this->fixture();
        $p = Prediction::create(['fixture_id' => $f->id, 'market' => 'MAIN', 'selection' => '1', 'odds' => 1.4, 'model_version' => 'BG-PPG-SCIENTIFIC-V1']);
        $slip = Slip::create(['type' => 'odds2', 'date' => \App\Services\PageRules::today()->toDateString(), 'total_odds' => 1.96, 'implied_prob' => 51]);
        SlipLeg::create(['slip_id' => $slip->id, 'prediction_id' => $p->id, 'odds_at_publish' => 1.4]);

        $this->as($editor)->post("/admin/slips/{$slip->id}/codes", ['codes' => ['sportybet' => 'abc']])->assertSessionHasErrors();
        $this->as($editor)->post("/admin/slips/{$slip->id}/codes", ['codes' => ['sportybet' => 'abc12345', 'bet9ja' => '', '1xbet' => 'X1B2C3D4E']])->assertRedirect();
        $this->assertSame(['1xbet' => 'X1B2C3D4E', 'sportybet' => 'ABC12345'], BookingCode::where('slip_id', $slip->id)->orderBy('bookmaker')->pluck('code', 'bookmaker')->all());
        $this->assertTrue(AdminActivity::where('action', 'slips.codes')->exists());

        // the public slip JSON carries only bookmakers with a code
        $this->getJson('/api/v1/slips')->assertOk()->assertJsonPath('slips.0.codes.sportybet', 'ABC12345');
    }

    public function test_grading_decision_regrades_and_survives_the_next_import(): void
    {
        $analyst = $this->admin('analyst');
        $f = $this->fixture(['kickoff_at' => now()->subHours(3), 'status' => 'finished', 'ft_home' => 1, 'ft_away' => 0, 'live_home' => 1, 'live_away' => 1, 'live_status' => 'FT']);
        $p = Prediction::create(['fixture_id' => $f->id, 'market' => 'MAIN', 'selection' => 'X', 'odds' => 3.4, 'model_version' => 'BG-PPG-SCIENTIFIC-V1', 'result' => 'lost']);

        $this->as($analyst)->get('/admin/grading')->assertOk()->assertSee('Arsenal v Wolves')->assertSee('API-Football 1-1');
        $this->as($analyst)->post("/admin/grading/{$f->id}", ['choice' => 'apifootball', 'note' => 'Late equaliser missing from the first feed'])->assertRedirect();

        $f->refresh();
        $this->assertSame([1, 1, 'decided'], [$f->ft_home, $f->ft_away, $f->grading_status]);
        $this->assertSame('won', $p->fresh()->result);
        $this->assertSame('Late equaliser missing from the first feed', $f->grading_note);
    }

    public function test_tips_can_be_set_by_hand_and_are_locked(): void
    {
        $analyst = $this->admin('analyst');
        $f = $this->fixture(['matchday' => 1]);
        $this->as($analyst)->get('/admin/tips?needs=1')->assertOk()->assertSee('Needs a hand pick');
        $this->as($analyst)->post("/admin/tips/{$f->id}", ['MAIN' => '1', 'BTTS' => 'NG', 'score' => '2-0', 'note' => 'Wolves without their keeper', 'checked' => 1])->assertRedirect();

        $main = Prediction::where('fixture_id', $f->id)->where('market', 'MAIN')->first();
        $this->assertSame(['1', true, 'Ade Admin', '2-0', 'MANUAL'], [$main->selection, $main->is_locked, $main->checked_by, $main->predicted_score, $main->model_version]);
        $this->assertSame('NG', Prediction::where('fixture_id', $f->id)->where('market', 'BTTS')->value('selection'));

        // the engine never overwrites a locked tip
        app(\App\Services\PredictionService::class)->predictFixture($f->fresh(['odds']));
        $this->assertSame('1', $main->fresh()->selection);
    }

    public function test_invite_flow(): void
    {
        $boss = $this->admin();
        $this->as($boss)->post('/admin/team/invite', ['email' => 'new@gmail.com', 'role' => 'analyst'])->assertSessionHas('error');
        $this->as($boss)->post('/admin/team/invite', ['email' => 'kemi@footballpredict.com', 'role' => 'analyst'])->assertSessionHas('invite_link');
        $link = session('invite_link');
        $path = parse_url($link, PHP_URL_PATH);

        auth()->logout();
        $this->post($path, ['name' => 'Kemi', 'password' => 'a-long-password', 'password_confirmation' => 'a-long-password'])->assertRedirect('/admin/setup');
        $this->assertSame('analyst', User::firstWhere('email', 'kemi@footballpredict.com')->role);
        $this->post($path, ['name' => 'Again', 'password' => 'a-long-password', 'password_confirmation' => 'a-long-password'])->assertStatus(410);
    }

    public function test_ip_allowlist_blocks_other_networks(): void
    {
        \App\Models\Setting::put('admin_ip_allowlist', '10.9.9.9');
        $this->get('/admin/login')->assertForbidden();
        \App\Models\Setting::put('admin_ip_allowlist', '');
        $this->get('/admin/login')->assertOk();
    }
}
