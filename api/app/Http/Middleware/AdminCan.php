<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AdminCan
{
    public function handle(Request $request, Closure $next, string $permission): Response
    {
        abort_unless($request->user()?->can_($permission), 403, 'Your role can\'t do this.');

        return $next($request);
    }
}
