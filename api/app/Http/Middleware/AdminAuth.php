<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/** Signed in, two-step check passed, account active, and (optionally) an allowed IP. */
class AdminAuth
{
    public function handle(Request $request, Closure $next): Response
    {
        self::checkIp($request);
        $user = Auth::user();
        if (! $user || ! $user->is_active) {
            Auth::logout();

            return redirect()->route('admin.login');
        }
        if (! $user->hasTwoStep()) {
            return redirect()->route('admin.setup');
        }
        if (! $request->session()->get('admin_two_step')) {
            return redirect()->route('admin.code');
        }
        view()->share('me', $user);

        return $next($request);
    }

    public static function checkIp(Request $request): void
    {
        $list = array_filter(array_map('trim', explode(',', (string) Setting::get('admin_ip_allowlist', ''))));
        if ($list && ! in_array($request->ip(), $list, true)) {
            abort(403, 'This network is not on the admin allowlist.');
        }
    }
}
