<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\AdminAuth;
use App\Models\AdminActivity;
use App\Models\AdminLogin;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/** Sign-in with email and password (as on admin.betgenuine.com). Every attempt is logged with IP and device. */
class AuthController extends Controller
{
    public function showLogin(Request $r)
    {
        AdminAuth::checkIp($r);
        if (Auth::check() && Auth::user()->is_active) {
            return redirect()->route('admin.dashboard');
        }

        return view('admin.auth.login');
    }

    public function login(Request $r)
    {
        AdminAuth::checkIp($r);
        $data = $r->validate(['email' => 'required|email|max:190', 'password' => 'required|string|max:200']);
        $email = strtolower(trim($data['email']));
        $password = trim($data['password']);
        if (! Auth::attempt(['email' => $email, 'password' => $password, 'is_active' => true])) {
            AdminLogin::record(User::firstWhere('email', $email), $email, false, 'wrong password or inactive');

            return back()->withInput()->withErrors(['email' => 'That email and password don\'t match an active admin.']);
        }
        $r->session()->regenerate();
        $user = Auth::user();
        $user->forceFill(['last_login_at' => now(), 'last_login_ip' => $r->ip()])->save();
        AdminLogin::record($user, $user->email, true, 'password');
        AdminActivity::log('admin.login', $user->name.' signed in', ['target' => 'User #'.$user->id, 'ip' => $r->ip()]);

        return redirect()->intended(route('admin.dashboard'));
    }

    public function logout(Request $r)
    {
        if ($u = Auth::user()) {
            AdminActivity::log('admin.logout', $u->name.' signed out', ['target' => 'User #'.$u->id]);
        }
        Auth::logout();
        $r->session()->invalidate();
        $r->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
