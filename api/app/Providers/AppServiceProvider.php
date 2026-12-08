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
        // Grading badge in the admin sidebar.
        \Illuminate\Support\Facades\View::composer('admin.layout', function ($view) {
            $view->with('decide', app(\App\Services\GradingQueue::class)->needsDecisionCount());
        });
    }
}
