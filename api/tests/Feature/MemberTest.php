<?php

namespace Tests\Feature;

use App\Models\Member;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class MemberTest extends TestCase
{
    use RefreshDatabase;

    /** The code just sent to a target, read back by setting a known one. */
    private function knownCode(string $target, string $purpose): string
    {
        DB::table('member_codes')->where('target', $target)->where('purpose', $purpose)->update(['code_hash' => Hash::make('123456')]);

        return '123456';
    }

    public function test_sign_up_by_email_verify_and_use_the_account(): void
    {
        Mail::fake();
        $email = ['via' => 'email', 'email' => 'Tunde@Example.com'];
        $this->postJson('/api/v1/member/signup', $email + ['name' => 'Tunde Bakare', 'password' => 'short', 'adult' => true])->assertStatus(422)->assertJsonPath('errors.password.0', 'Use at least 8 characters.');
        $this->postJson('/api/v1/member/signup', $email + ['name' => 'Tunde Bakare', 'password' => 'long-enough-1'])->assertJsonPath('errors.adult.0', 'You need to be 18 or older to create an account.');
        $this->postJson('/api/v1/member/signup', $email + ['name' => 'Tunde Bakare', 'password' => 'long-enough-1', 'adult' => true, 'whatsapp' => true])
            ->assertOk()->assertJsonPath('sent_to', 't***@example.com');
        $this->assertDatabaseHas('members', ['email' => 'tunde@example.com', 'whatsapp' => 1]);

        // not verified yet: signing in sends a new code instead
        DB::table('member_codes')->update(['created_at' => now()->subMinutes(5)]);
        $this->postJson('/api/v1/member/signin', $email + ['password' => 'long-enough-1'])->assertOk()->assertJsonPath('verify', true);

        $this->postJson('/api/v1/member/verify', $email + ['code' => '000000', 'purpose' => 'signup'])->assertStatus(422)->assertJsonPath('message', 'That code is not right. Check the message and try again.');
        $code = $this->knownCode('tunde@example.com', 'signup');
        $res = $this->postJson('/api/v1/member/verify', $email + ['code' => $code, 'purpose' => 'signup', 'device' => 'Chrome on Mac'])->assertOk()->assertJsonPath('initials', 'TB');
        $token = $res->json('token');

        $me = $this->withToken($token)->getJson('/api/v1/member/me')->assertOk();
        $me->assertJsonPath('member.name', 'Tunde Bakare')->assertJsonPath('member.plan', 'free')->assertJsonPath('member.email_verified', true)->assertJsonPath('devices.0.current', true);
        $this->withToken($token)->postJson('/api/v1/member/prefs', ['leagues' => ['ENG', 'NOPE'], 'alerts' => ['wa' => false, 'ko' => true], 'odds' => 'frac', 'pause_days' => 7])->assertOk();
        $m = Member::first();
        $this->assertSame([], $m->prefs['leagues']); // no leagues in this test database
        $this->assertSame(['wa' => false, 'ko' => true], $m->prefs['alerts']);
        $this->assertFalse($m->whatsapp);

        // sign in again elsewhere, change the password: other devices are signed out
        $other = $this->postJson('/api/v1/member/signin', $email + ['password' => 'long-enough-1'])->assertOk()->json('token');
        $this->withToken($token)->postJson('/api/v1/member/password', ['current' => 'wrong', 'password' => 'new-password-2'])->assertJsonPath('message', 'Your current password is not right.');
        $this->withToken($token)->postJson('/api/v1/member/password', ['current' => 'long-enough-1', 'password' => 'new-password-2'])->assertOk();
        $this->withToken($other)->getJson('/api/v1/member/me')->assertUnauthorized();
        $this->withToken($token)->postJson('/api/v1/member/signout')->assertOk();
        $this->withToken($token)->getJson('/api/v1/member/me')->assertUnauthorized();
    }

    public function test_forgot_and_reset_a_password_by_phone(): void
    {
        $m = Member::create(['name' => 'Ada Obi', 'phone' => '2348031234567', 'password' => 'old-password-1', 'phone_verified_at' => now()]);
        $phone = ['via' => 'phone', 'cc' => '234', 'phone' => '0803 123 4567'];
        $this->postJson('/api/v1/member/signup', $phone + ['name' => 'Ada', 'password' => 'another-pass-1', 'adult' => true])->assertJsonPath('message', 'An account already uses this number. Sign in instead.');
        $this->postJson('/api/v1/member/forgot', $phone)->assertOk()->assertJsonPath('sent_to', '+234 803 *** 4567');
        $code = $this->knownCode('2348031234567', 'reset');
        $this->postJson('/api/v1/member/verify', $phone + ['code' => $code, 'purpose' => 'reset'])->assertOk()->assertJsonMissingPath('token');
        $this->postJson('/api/v1/member/reset', $phone + ['code' => $code, 'password' => 'new-password-9'])->assertOk();
        $this->postJson('/api/v1/member/signin', $phone + ['password' => 'old-password-1'])->assertStatus(422);
        $this->postJson('/api/v1/member/signin', $phone + ['password' => 'new-password-9'])->assertOk()->assertJsonStructure(['token']);
        // a number we don't hold gets the same answer
        $this->postJson('/api/v1/member/forgot', ['via' => 'phone', 'cc' => '234', 'phone' => '809 999 0000'])->assertOk();
        $this->assertSame(1, $m->tokens()->count());
    }

    public function test_change_the_phone_number_with_a_code(): void
    {
        Member::create(['name' => 'Ada Obi', 'phone' => '2348031234567', 'password' => 'old-password-1', 'phone_verified_at' => now()]);
        $token = $this->postJson('/api/v1/member/signin', ['via' => 'phone', 'cc' => '234', 'phone' => '803 123 4567', 'password' => 'old-password-1'])->json('token');
        $this->withToken($token)->postJson('/api/v1/member/phone', ['cc' => '234', 'phone' => '803 123 4567'])->assertJsonPath('message', 'That is already your number.');
        Member::create(['name' => 'Bola', 'phone' => '2348050000000', 'password' => 'bola-password', 'phone_verified_at' => now()]);
        $this->withToken($token)->postJson('/api/v1/member/phone', ['cc' => '234', 'phone' => '805 000 0000'])->assertJsonPath('message', 'Another account already uses this number.');

        $this->withToken($token)->postJson('/api/v1/member/phone', ['cc' => '254', 'phone' => '0712 345 678'])->assertOk()->assertJsonPath('sent_to', '+254 712 *** 5678');
        $this->withToken($token)->postJson('/api/v1/member/phone', ['cc' => '254', 'phone' => '0712 345 678', 'code' => '000000'])->assertStatus(422);
        $code = $this->knownCode('254712345678', 'phone');
        $this->withToken($token)->postJson('/api/v1/member/phone', ['cc' => '254', 'phone' => '0712 345 678', 'code' => $code])->assertOk()->assertJsonPath('phone', '+254 712 *** 5678');
        $this->assertDatabaseHas('members', ['name' => 'Ada Obi', 'phone' => '254712345678']);
    }
}
