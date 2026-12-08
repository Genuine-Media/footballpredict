<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivity;
use App\Models\AdminLogin;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/** My Profile: your name and password, and your own sign-ins. */
class ProfileController extends Controller
{
    public function show(Request $r)
    {
        $u = $r->user();

        return view('admin.profile', [
            'lastActivity' => AdminActivity::where('user_id', $u->id)->latest('created_at')->value('created_at'),
            'logins' => AdminLogin::where('email', $u->email)->latest('created_at')->limit(10)->get(),
        ]);
    }

    public function update(Request $r)
    {
        $d = $r->validate(['name' => 'required|string|max:80']);
        $r->user()->update(['name' => trim($d['name'])]);
        AdminActivity::log('profile.update', $r->user()->name.' updated their profile', ['target' => 'User #'.$r->user()->id]);

        return back()->with('toast', 'Profile saved.');
    }

    public function password(Request $r)
    {
        $d = $r->validate(['current' => 'required|string', 'password' => 'required|string|min:10|max:200|confirmed'], [
            'password.min' => 'Use at least 10 characters.', 'password.confirmed' => 'The two new passwords don\'t match.',
        ]);
        if (! Hash::check(trim($d['current']), $r->user()->password)) {
            return back()->with('error', 'Your current password is wrong.');
        }
        $r->user()->update(['password' => trim($d['password'])]);
        AdminActivity::log('profile.password', $r->user()->name.' changed their password', ['target' => 'User #'.$r->user()->id]);

        return back()->with('toast', 'Password changed.');
    }
}
