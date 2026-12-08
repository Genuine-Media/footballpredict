<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AdminAuth;
use App\Models\AdminActivity;
use App\Models\AdminInvite;
use App\Models\AdminLogin;
use App\Models\AdminTrustedDevice;
use App\Models\User;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Sign-in: work email + password, then a 6-digit code from an authenticator
 * app (required for every admin), or a backup code. "Trust this browser"
 * skips the code for 30 days. Every attempt is logged with IP and device.
 */
class AuthController extends Controller
{
    private const TRUST_COOKIE = 'fp_admin_trust';

    public function showLogin(Request $r)
    {
        AdminAuth::checkIp($r);
        if (Auth::check() && $r->session()->get('admin_two_step')) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.auth.login');
    }

    public function login(Request $r)
    {
        AdminAuth::checkIp($r);
        $data = $r->validate(['email' => 'required|string|max:190', 'password' => 'required|string|max:200']);
        $email = strtolower(trim($data['email']));
        if (! User::isWorkEmail($email)) {
            return back()->withInput()->withErrors(['email' => 'Use your @'.config('footballpredict.admin_email_domain').' work email.']);
        }
        if (! Auth::attempt(['email' => $email, 'password' => $data['password'], 'is_active' => true])) {
            AdminLogin::record(User::firstWhere('email', $email), $email, false, 'wrong password or inactive');

            return back()->withInput()->withErrors(['email' => 'That email and password don\'t match an active admin.']);
        }
        $r->session()->regenerate();
        $user = Auth::user();
        if (! $user->hasTwoStep()) {
            return redirect()->route('admin.setup');
        }
        if ($this->trusted($r, $user)) {
            return $this->finish($r, $user, 'trusted browser');
        }

        return redirect()->route('admin.code');
    }

    public function showCode(Request $r)
    {
        $user = Auth::user();
        if (! $user) {
            return redirect()->route('admin.login');
        }
        if (! $user->hasTwoStep()) {
            return redirect()->route('admin.setup');
        }

        return view('admin.auth.code', ['email' => $user->email, 'backup' => $r->boolean('backup')]);
    }

    public function verifyCode(Request $r)
    {
        $user = Auth::user();
        if (! $user || ! $user->hasTwoStep()) {
            return redirect()->route('admin.login');
        }
        $code = trim((string) $r->input('code'));
        $ok = $r->boolean('backup') ? $user->useBackupCode($code) : Totp::verify($user->totp_secret, $code);
        if (! $ok) {
            AdminLogin::record($user, $user->email, false, $r->boolean('backup') ? 'wrong backup code' : 'wrong code');

            return back()->withErrors(['code' => $r->boolean('backup') ? 'That backup code isn\'t valid or was already used.' : 'That code didn\'t match. Enter the 6 digits shown in your authenticator app now.']);
        }
        if ($r->boolean('trust')) {
            $token = Str::random(48);
            AdminTrustedDevice::create([
                'user_id' => $user->id, 'token_hash' => hash('sha256', $token),
                'user_agent' => mb_substr((string) $r->userAgent(), 0, 255), 'expires_at' => now()->addDays(30),
            ]);
            Cookie::queue(Cookie::make(self::TRUST_COOKIE, $token, 60 * 24 * 30, null, null, $r->isSecure(), true, false, 'lax'));
        }

        return $this->finish($r, $user, $r->boolean('backup') ? 'backup code' : 'authenticator code');
    }

    private function trusted(Request $r, User $user): bool
    {
        $token = $r->cookie(self::TRUST_COOKIE);
        if (! $token) {
            return false;
        }
        $device = AdminTrustedDevice::where('user_id', $user->id)->where('token_hash', hash('sha256', $token))->where('expires_at', '>', now())->first();
        $device?->update(['last_used_at' => now()]);

        return (bool) $device;
    }

    private function finish(Request $r, User $user, string $how)
    {
        $r->session()->put('admin_two_step', true);
        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $r->ip()])->save();
        AdminLogin::record($user, $user->email, true, $how);

        return redirect()->intended(route('admin.dashboard'));
    }

    /** First sign-in: link an authenticator app. */
    public function showSetup(Request $r)
    {
        $user = Auth::user();
        if (! $user) {
            return redirect()->route('admin.login');
        }
        if ($user->hasTwoStep()) {
            return redirect()->route('admin.dashboard');
        }
        $secret = $r->session()->get('admin_totp_setup') ?: Totp::newSecret();
        $r->session()->put('admin_totp_setup', $secret);

        return view('admin.auth.setup', ['secret' => $secret, 'uri' => Totp::uri($secret, $user->email), 'user' => $user]);
    }

    public function confirmSetup(Request $r)
    {
        $user = Auth::user();
        $secret = $r->session()->get('admin_totp_setup');
        if (! $user || ! $secret) {
            return redirect()->route('admin.login');
        }
        if (! Totp::verify($secret, (string) $r->input('code'))) {
            return back()->withErrors(['code' => 'That code didn\'t match. Check the time on your phone is set automatically, then try the newest code.']);
        }
        $user->forceFill(['totp_secret' => $secret, 'totp_confirmed_at' => now()])->save();
        $r->session()->forget('admin_totp_setup');
        $codes = $user->newBackupCodes();
        $r->session()->put('admin_two_step', true);
        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $r->ip()])->save();
        AdminLogin::record($user, $user->email, true, 'two-step set up');
        AdminActivity::log('two_step.setup', $user->name.' set up two-step sign-in');

        return view('admin.auth.backup-codes', ['codes' => $codes, 'first' => true]);
    }

    public function showInvite(string $token)
    {
        $invite = AdminInvite::where('token_hash', hash('sha256', $token))->first();

        return view('admin.auth.invite', ['invite' => $invite && $invite->isOpen() ? $invite : null, 'token' => $token]);
    }

    public function acceptInvite(Request $r, string $token)
    {
        $invite = AdminInvite::where('token_hash', hash('sha256', $token))->first();
        abort_unless($invite && $invite->isOpen(), 410, 'This invite has expired or was already used. Ask a super admin for a new one.');
        $data = $r->validate(['name' => 'required|string|max:80', 'password' => 'required|string|min:10|max:200|confirmed']);
        $user = User::firstOrNew(['email' => $invite->email]);
        $user->fill(['name' => $data['name'], 'password' => $data['password'], 'role' => $invite->role, 'is_active' => true])->save();
        $invite->update(['accepted_at' => now()]);
        Auth::login($user);
        $r->session()->regenerate();
        AdminActivity::log('team.joined', $user->name.' accepted an invite as '.$user->roleName());

        return redirect()->route('admin.setup');
    }

    public function logout(Request $r)
    {
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
