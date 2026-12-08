<?php

namespace App\Http\Controllers;

use App\Models\League;
use App\Models\Member;
use App\Models\MemberToken;
use App\Services\MemberService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use RuntimeException;

/** Member accounts for footballpredict.com (design: Auth and Account). The site calls these from its own server. */
class MemberController extends Controller
{
    public function __construct(private MemberService $members) {}

    private function fail(string $message, int $status = 422): JsonResponse
    {
        return response()->json(['message' => $message], $status);
    }

    private function ok(array $data = []): JsonResponse
    {
        return response()->json($data + ['ok' => true])->header('Cache-Control', 'no-store');
    }

    private function signedIn(Member $m, Request $r): JsonResponse
    {
        $token = $this->members->issue($m, (string) $r->input('device'), $r->header('X-Forwarded-For') ? trim(explode(',', $r->header('X-Forwarded-For'))[0]) : $r->ip());

        return $this->ok(['token' => $token, 'name' => $m->name, 'initials' => MemberService::initials($m->name)]);
    }

    private function via(Request $r): array
    {
        return $r->validate(['via' => 'required|in:phone,email', 'cc' => 'nullable|in:'.implode(',', array_keys(MemberService::CODES)), 'phone' => 'nullable|string|max:30', 'email' => 'nullable|string|max:190']);
    }

    public function signup(Request $r): JsonResponse
    {
        $in = $this->via($r) + $r->validate(['name' => 'required|string|min:2|max:80', 'password' => 'required|string|min:8|max:200', 'adult' => 'accepted', 'whatsapp' => 'nullable|boolean'],
            ['name.required' => 'Enter your name.', 'name.min' => 'Enter your name.', 'password.min' => 'Use at least 8 characters.', 'adult.accepted' => 'You need to be 18 or older to create an account.']);
        try {
            $target = MemberService::target($in);
            $m = MemberService::find($target);
            if ($m && $m->isVerified()) {
                return $this->fail(($in['via'] === 'phone' ? 'An account already uses this number.' : 'An account already uses this email.').' Sign in instead.');
            }
            $m ??= new Member([$in['via'] === 'phone' ? 'phone' : 'email' => $target]);
            $m->fill(['name' => trim($in['name']), 'password' => $in['password'], 'whatsapp' => (bool) ($in['whatsapp'] ?? false),
                'country' => $in['via'] === 'phone' ? MemberService::CODES[$in['cc'] ?? '234'] : ($m->country ?? 'ng')])->save();
            $this->members->sendCode($target, 'signup');
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage());
        }

        return $this->ok(['sent_to' => MemberService::masked($target)]);
    }

    public function verify(Request $r): JsonResponse
    {
        $in = $this->via($r) + $r->validate(['code' => 'required|digits:6', 'purpose' => 'required|in:signup,reset'], ['code.*' => 'Enter the 6 digits from the message.']);
        try {
            $target = MemberService::target($in);
            $m = MemberService::find($target);
            if (! $m) {
                throw new RuntimeException('That code is not right. Check the message and try again.');
            }
            // a reset code is checked here and used up when the new password is saved
            $this->members->checkCode($target, $in['purpose'], $in['code'], $in['purpose'] === 'signup');
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
        if ($in['purpose'] === 'reset') {
            return $this->ok();
        }
        $m->forceFill([$in['via'] === 'phone' ? 'phone_verified_at' : 'email_verified_at' => now()])->save();

        return $this->signedIn($m, $r);
    }

    public function resend(Request $r): JsonResponse
    {
        $in = $this->via($r) + $r->validate(['purpose' => 'required|in:signup,reset']);
        try {
            $target = MemberService::target($in);
            if (MemberService::find($target)) {
                $this->members->sendCode($target, $in['purpose']);
            }
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage());
        }

        return $this->ok();
    }

    public function signin(Request $r): JsonResponse
    {
        $in = $this->via($r) + $r->validate(['password' => 'required|string|max:200'], ['password.required' => 'Enter your password.']);
        try {
            $target = MemberService::target($in);
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
        $m = MemberService::find($target);
        if (! $m || ! Hash::check($in['password'], $m->password)) {
            return $this->fail('That '.($in['via'] === 'phone' ? 'phone number' : 'email').' and password don’t match an account.');
        }
        if (! $m->isVerified()) {
            try {
                $this->members->sendCode($target, 'signup');
            } catch (RuntimeException $e) {
                return $this->fail($e->getMessage());
            }

            return $this->ok(['verify' => true, 'sent_to' => MemberService::masked($target)]);
        }

        return $this->signedIn($m, $r);
    }

    public function forgot(Request $r): JsonResponse
    {
        $in = $this->via($r);
        try {
            $target = MemberService::target($in);
            // the same answer whether or not there is an account, so no one can test numbers
            if (MemberService::find($target)) {
                $this->members->sendCode($target, 'reset');
            }
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage());
        }

        return $this->ok(['sent_to' => MemberService::masked($target)]);
    }

    public function reset(Request $r): JsonResponse
    {
        $in = $this->via($r) + $r->validate(['code' => 'required|digits:6', 'password' => 'required|string|min:8|max:200'], ['password.min' => 'Use at least 8 characters.']);
        try {
            $target = MemberService::target($in);
            $m = MemberService::find($target) ?? throw new RuntimeException('That code has expired. Ask for a new one.');
            $this->members->checkCode($target, 'reset', $in['code']);
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
        $m->forceFill(['password' => $in['password'], $in['via'] === 'phone' ? 'phone_verified_at' : 'email_verified_at' => now()])->save();
        $m->tokens()->delete();

        return $this->ok();
    }

    // ---------- signed in ----------

    private function current(Request $r): MemberToken
    {
        $t = MemberService::fromToken($r->bearerToken());
        abort_unless($t && $t->member, 401, 'Please sign in again.');

        return $t;
    }

    public function me(Request $r): JsonResponse
    {
        $t = $this->current($r);

        return $this->ok($this->members->me($t->member, $t) + ['leagues' => League::where('is_active', true)->orderBy('sort_order')->get(['code', 'name'])->toArray()]);
    }

    public function profile(Request $r): JsonResponse
    {
        $m = $this->current($r)->member;
        $d = $r->validate(['name' => 'required|string|min:2|max:80', 'email' => ['nullable', 'email', 'max:190', Rule::unique('members', 'email')->ignore($m->id)], 'country' => 'required|in:ng,gh,ke,ug,other'],
            ['email.unique' => 'Another account already uses this email.']);
        $email = isset($d['email']) && $d['email'] !== '' ? mb_strtolower($d['email']) : null;
        if (! $email && ! $m->phone) {
            return $this->fail('Your email is how you sign in, so it can’t be empty.');
        }
        $m->fill(['name' => $d['name'], 'country' => $d['country']]);
        if ($email !== $m->email) {
            $m->email = $email;
            $m->email_verified_at = null;
        }
        $m->save();

        return $this->ok(['name' => $m->name, 'initials' => MemberService::initials($m->name)]);
    }

    /** A new phone number: without a code, a code goes to the new number; with it, the number is saved. */
    public function phone(Request $r): JsonResponse
    {
        $m = $this->current($r)->member;
        $in = ['via' => 'phone'] + $r->validate(['cc' => 'required|in:'.implode(',', array_keys(MemberService::CODES)), 'phone' => 'required|string|max:30', 'code' => 'nullable|digits:6'],
            ['phone.required' => 'Enter your new phone number.', 'code.*' => 'Enter the 6 digits from the message.']);
        try {
            $target = MemberService::target($in);
            if ($target === $m->phone && $m->phone_verified_at) {
                throw new RuntimeException('That is already your number.');
            }
            $other = Member::where('phone', $target)->where('id', '!=', $m->id)->first();
            if ($other && $other->isVerified()) {
                throw new RuntimeException('Another account already uses this number.');
            }
            if (empty($in['code'])) {
                $this->members->sendCode($target, 'phone');

                return $this->ok(['sent_to' => MemberService::masked($target)]);
            }
            $this->members->checkCode($target, 'phone', $in['code']);
        } catch (RuntimeException $e) {
            return $this->fail($e->getMessage());
        }
        $other?->delete(); // a sign-up with this number that was never verified
        $m->forceFill(['phone' => $target, 'phone_verified_at' => now()])->save();

        return $this->ok(['phone' => $m->maskedPhone()]);
    }

    public function prefs(Request $r): JsonResponse
    {
        $m = $this->current($r)->member;
        $d = $r->validate(['leagues' => 'nullable|array|max:40', 'leagues.*' => 'string|max:8', 'alerts' => 'nullable|array', 'alerts.*' => 'boolean',
            'odds' => 'nullable|in:dec,frac,us', 'pause_days' => 'nullable|integer|in:0,1,7,30']);
        $prefs = $m->prefs ?? [];
        if (array_key_exists('leagues', $d)) {
            $prefs['leagues'] = array_values(array_intersect($d['leagues'] ?? [], League::pluck('code')->all()));
        }
        if (isset($d['alerts'])) {
            $prefs['alerts'] = array_intersect_key($d['alerts'], array_flip(['wa', 'tg', 'ko', 'mail']));
            $m->whatsapp = (bool) ($prefs['alerts']['wa'] ?? false);
        }
        if (isset($d['odds'])) {
            $prefs['odds'] = $d['odds'];
        }
        if (isset($d['pause_days'])) {
            $prefs['pause_until'] = $d['pause_days'] ? now()->addDays($d['pause_days'])->toIso8601ZuluString() : null;
        }
        $m->prefs = $prefs;
        $m->save();

        return $this->ok(['pause_until' => $prefs['pause_until'] ?? null]);
    }

    public function password(Request $r): JsonResponse
    {
        $t = $this->current($r);
        $d = $r->validate(['current' => 'required|string', 'password' => 'required|string|min:8|max:200'], ['password.min' => 'Use at least 8 characters.', 'current.required' => 'Enter your current password.']);
        if (! Hash::check($d['current'], $t->member->password)) {
            return $this->fail('Your current password is not right.');
        }
        $t->member->forceFill(['password' => $d['password']])->save();
        $t->member->tokens()->where('id', '!=', $t->id)->delete();

        return $this->ok();
    }

    public function twoStep(Request $r): JsonResponse
    {
        $m = $this->current($r)->member;
        $m->forceFill(['two_step' => $r->boolean('on')])->save();

        return $this->ok();
    }

    public function signoutDevice(Request $r, int $id): JsonResponse
    {
        $t = $this->current($r);
        $t->member->tokens()->where('id', $id)->delete();

        return $this->ok();
    }

    public function signout(Request $r): JsonResponse
    {
        $this->current($r)->delete();

        return $this->ok();
    }

    public function saved(Request $r): JsonResponse
    {
        $m = $this->current($r)->member;
        $d = $r->validate(['fixture_id' => 'required|integer|exists:fixtures,id', 'on' => 'required|boolean']);
        if ($d['on']) {
            DB::table('member_saved')->insertOrIgnore(['member_id' => $m->id, 'fixture_id' => $d['fixture_id'], 'created_at' => now()]);
        } else {
            DB::table('member_saved')->where('member_id', $m->id)->where('fixture_id', $d['fixture_id'])->delete();
        }

        return $this->ok();
    }

    public function destroy(Request $r): JsonResponse
    {
        $t = $this->current($r);
        $d = $r->validate(['password' => 'required|string'], ['password.required' => 'Enter your password to delete your account.']);
        if (! Hash::check($d['password'], $t->member->password)) {
            return $this->fail('That password is not right.');
        }
        $t->member->delete();

        return $this->ok();
    }
}
