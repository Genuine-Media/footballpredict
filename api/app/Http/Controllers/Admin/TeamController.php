<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivity;
use App\Models\AdminInvite;
use App\Models\AdminLogin;
use App\Models\AdminTrustedDevice;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class TeamController extends Controller
{
    public function index()
    {
        return view('admin.team', [
            'admins' => User::orderByDesc('is_active')->orderBy('name')->get(),
            'invites' => AdminInvite::whereNull('accepted_at')->where('expires_at', '>', now())->latest()->get(),
            'logins' => AdminLogin::with('user')->latest('created_at')->limit(25)->get(),
        ]);
    }

    public function invite(Request $r)
    {
        $d = $r->validate(['email' => 'required|email|max:190', 'role' => 'required|in:'.implode(',', array_keys(User::ROLES))]);
        $email = strtolower(trim($d['email']));
        if (! User::isWorkEmail($email)) {
            return back()->withInput()->with('error', 'Use an @'.config('footballpredict.admin_email_domain').' email.');
        }
        if (User::where('email', $email)->where('is_active', true)->exists()) {
            return back()->with('error', 'That person is already an admin.');
        }
        $token = Str::random(40);
        AdminInvite::create(['email' => $email, 'role' => $d['role'], 'token_hash' => hash('sha256', $token), 'invited_by' => $r->user()->id, 'expires_at' => now()->addHours(48)]);
        AdminActivity::log('team.invite', "Invited {$email} as ".User::ROLES[$d['role']]);

        return back()->with('invite_link', route('admin.invite', $token))->with('toast', "Invite ready for {$email}. Send them the link below; it works once and expires in 48 hours.");
    }

    public function role(Request $r, User $user)
    {
        $d = $r->validate(['role' => 'required|in:'.implode(',', array_keys(User::ROLES))]);
        abort_if($user->id === $r->user()->id && $d['role'] !== 'super_admin', 422, 'You can\'t remove your own super admin role.');
        $user->update(['role' => $d['role']]);
        AdminActivity::log('team.role', "{$user->name} is now ".User::ROLES[$d['role']]);

        return back()->with('toast', 'Role saved.');
    }

    public function toggle(Request $r, User $user)
    {
        abort_if($user->id === $r->user()->id, 422, 'You can\'t turn off your own account.');
        $user->update(['is_active' => ! $user->is_active]);
        if (! $user->is_active) {
            AdminTrustedDevice::where('user_id', $user->id)->delete();
        }
        AdminActivity::log('team.active', $user->name.($user->is_active ? ' can sign in again' : ' can no longer sign in'));

        return back()->with('toast', $user->is_active ? "{$user->name} can sign in again." : "{$user->name} can no longer sign in.");
    }

    public function resetTwoStep(Request $r, User $user)
    {
        $user->forceFill(['totp_secret' => null, 'totp_confirmed_at' => null, 'backup_codes' => null])->save();
        AdminTrustedDevice::where('user_id', $user->id)->delete();
        AdminActivity::log('team.reset_two_step', "Reset two-step sign-in for {$user->name}");

        return back()->with('toast', "{$user->name} will set up a new authenticator app at their next sign-in.");
    }
}
