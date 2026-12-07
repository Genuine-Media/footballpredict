<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivity;
use App\Models\AdminTrustedDevice;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

class AccountController extends Controller
{
    public function show(Request $r)
    {
        return view('admin.account', ['devices' => AdminTrustedDevice::where('user_id', $r->user()->id)->where('expires_at', '>', now())->latest()->get()]);
    }

    public function password(Request $r)
    {
        $d = $r->validate(['current' => 'required|string', 'password' => 'required|string|min:10|max:200|confirmed']);
        if (! Hash::check($d['current'], $r->user()->password)) {
            return back()->with('error', 'Your current password is wrong.');
        }
        $r->user()->update(['password' => $d['password']]);
        AdminActivity::log('account.password', $r->user()->name.' changed their password');

        return back()->with('toast', 'Password changed.');
    }

    public function backupCodes(Request $r)
    {
        $codes = $r->user()->newBackupCodes();
        AdminActivity::log('account.backup_codes', $r->user()->name.' made new backup codes');

        return view('admin.auth.backup-codes', ['codes' => $codes, 'first' => false]);
    }

    public function forgetBrowsers(Request $r)
    {
        AdminTrustedDevice::where('user_id', $r->user()->id)->delete();

        return back()->with('toast', 'Every browser will ask for a code at the next sign-in.');
    }
}
