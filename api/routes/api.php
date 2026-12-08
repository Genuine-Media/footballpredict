<?php

use App\Http\Controllers\SiteController;
use Illuminate\Support\Facades\Route;

// Read-only JSON for the Next.js site (footballpredict.com).
Route::prefix('v1')->controller(SiteController::class)->group(function () {
    Route::get('meta', 'meta');
    Route::get('seo', 'seo');
    Route::get('home', 'home');
    Route::get('matches', 'matches');
    Route::get('live', 'live');
    Route::get('pages/{key}', 'page');
    Route::get('slips', 'slipsToday');
    Route::get('slip-pages/{page}', 'slipPage');
    Route::get('slip-view/{key}', 'slipView');
    Route::get('match', 'match');
    Route::get('league', 'league');
    Route::get('league-statistics', 'leagueStatistics');
    Route::get('statistics', 'statistics');
    Route::get('trends', 'trends');
    Route::get('results', 'results');
    Route::get('sitemap', 'sitemap');
    Route::get('search', 'search');
    Route::get('previews', 'previews');
    Route::get('preview', 'preview');
    Route::get('blog', 'blog');
    Route::get('blog-post', 'blogPost');
    Route::post('blog-view', 'blogView')->middleware('throttle:60,1');
    Route::post('convert', 'convert')->middleware('throttle:convert');
});
