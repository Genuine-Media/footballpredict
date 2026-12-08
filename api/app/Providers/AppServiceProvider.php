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
    }
}
