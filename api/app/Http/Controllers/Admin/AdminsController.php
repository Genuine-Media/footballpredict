<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivity;
use App\Models\AdminLogin;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/** Admin Management Centre: create administrators, set access levels, reset passwords and sign people out. */
class AdminsController extends Controller
{
    public function index()
    {
        $admins = User::orderByDesc('is_active')->orderByRaw("role = 'super_admin' desc")->orderBy('name')->get();
        $last = AdminActivity::whereIn('user_id', $admins->pluck('id'))->selectRaw('user_id, max(created_at) as at')->groupBy('user_id')->pluck('at', 'user_id');

        return view('admin.admins', [
            'admins' => $admins, 'lastActivity' => $last,
            'logins' => AdminLogin::latest('created_at')->limit(15)->get(),
        ]);
    }

    public function create(Request $r)
    {
        $d = $r->validate([
            'name' => 'required|string|max:80',
            'email' => 'required|email|max:190',
            'role' => 'required|in:'.implode(',', array_keys(User::ROLES)),
        ]);
        $email = strtolower(trim($d['email']));
        if (! User::isWorkEmail($email)) {
            return back()->withInput()->with('error', 'Use an @'.config('footballpredict.admin_email_domain').' email.');
        }
        if (User::where('email', $email)->exists()) {
            return back()->withInput()->with('error', 'There is already an account with that email.');
        }
        $password = User::readablePassword();
        $u = User::create(['name' => trim($d['name']), 'email' => $email, 'password' => $password, 'role' => $d['role'], 'is_active' => true]);
        AdminActivity::log('admin.created', "Created {$u->name} <{$email}> as ".$u->roleName(), ['target' => 'User #'.$u->id]);

        return back()->with('toast', "{$u->name} can sign in now.")->with('temp', ['name' => $u->name, 'email' => $email, 'password' => $password]);
    }

    public function role(Request $r, User $user)
    {
        $d = $r->validate(['role' => 'required|in:'.implode(',', array_keys(User::ROLES))]);
        abort_if($user->id === $r->user()->id && $d['role'] !== 'super_admin', 422, 'You can\'t remove your own super admin access.');
        $user->update(['role' => $d['role']]);
        AdminActivity::log('admin.role', "{$user->name} is now ".User::ROLES[$d['role']], ['target' => 'User #'.$user->id]);

        return back()->with('toast', "{$user->name} is now ".User::ROLES[$d['role']].'.');
    }

    public function toggle(Request $r, User $user)
    {
        abort_if($user->id === $r->user()->id, 422, 'You can\'t turn off your own account.');
        $user->update(['is_active' => ! $user->is_active]);
        if (! $user->is_active) {
            $this->endSessions($user);
        }
        AdminActivity::log('admin.access', $user->name.($user->is_active ? ' can sign in again' : ' can no longer sign in'), ['target' => 'User #'.$user->id]);

        return back()->with('toast', $user->is_active ? "{$user->name} can sign in again." : "{$user->name} can no longer sign in and was signed out.");
    }

    public function resetPassword(Request $r, User $user)
    {
        $password = User::readablePassword();
        $user->update(['password' => $password]);
        $this->endSessions($user);
        AdminActivity::log('admin.password_reset', "Reset the password of {$user->name}", ['target' => 'User #'.$user->id]);

        return back()->with('toast', "New temporary password for {$user->name}. They were signed out everywhere.")
            ->with('temp', ['name' => $user->name, 'email' => $user->email, 'password' => $password]);
    }

    public function sessions(Request $r, User $user)
    {
        $n = $this->endSessions($user);
        AdminActivity::log('admin.sessions_revoked', "Signed {$user->name} out everywhere", ['target' => 'User #'.$user->id]);

        return back()->with('toast', "{$user->name} was signed out".($n ? " of {$n} ".($n === 1 ? 'session' : 'sessions') : '').'.');
    }

    private function endSessions(User $user): int
    {
        if (config('session.driver') !== 'database') {
            return 0;
        }

        return DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
    }
}
