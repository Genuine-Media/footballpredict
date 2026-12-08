<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Sidebar badges: results waiting in Grading, early-season matches waiting for a tip.
        \Illuminate\Support\Facades\View::composer('admin.layout', function ($view) {
            $view->with('decide', app(\App\Services\GradingQueue::class)->needsDecisionCount());
            $view->with('pending12', \App\Http\Controllers\Admin\GameOneTwoController::query()->count());
        });

        // Booking code converter: each visitor (the site passes their address on) and the caller as a whole.
        \Illuminate\Support\Facades\RateLimiter::for('convert', function (\Illuminate\Http\Request $r) {
            $visitor = trim(explode(',', (string) $r->header('X-Forwarded-For'))[0]);

            return [
                \Illuminate\Cache\RateLimiting\Limit::perMinute(10)->by('convert:'.$r->ip().'|'.$visitor),
                \Illuminate\Cache\RateLimiting\Limit::perMinute(200)->by('convert-all:'.$r->ip()),
            ];
        });
        // Member sign-in and sign-up: each visitor, and the caller as a whole.
        \Illuminate\Support\Facades\RateLimiter::for('member', function (\Illuminate\Http\Request $r) {
            $visitor = trim(explode(',', (string) $r->header('X-Forwarded-For'))[0]);

            return [
                \Illuminate\Cache\RateLimiting\Limit::perMinute(30)->by('member:'.$r->ip().'|'.$visitor),
                \Illuminate\Cache\RateLimiting\Limit::perMinute(600)->by('member-all:'.$r->ip()),
            ];
        });
    }
}
