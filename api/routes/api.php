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
    Route::get('competitions', 'competitions');
    Route::get('trends', 'trends');
    Route::get('results', 'results');
    Route::get('sitemap', 'sitemap');
    Route::get('sitemap-matches', 'sitemapMatches');
    Route::get('search', 'search');
    Route::get('previews', 'previews');
    Route::get('preview', 'preview');
    Route::get('blog', 'blog');
    Route::get('blog-post', 'blogPost');
    Route::post('blog-view', 'blogView')->middleware('throttle:60,1');
    Route::post('convert', 'convert')->middleware('throttle:convert');
});

// Member accounts (design: Auth and Account), called by the site's server.
Route::prefix('v1/member')->controller(\App\Http\Controllers\MemberController::class)->middleware('throttle:member')->group(function () {
    Route::post('signup', 'signup');
    Route::post('verify', 'verify');
    Route::post('resend', 'resend');
    Route::post('signin', 'signin');
    Route::post('forgot', 'forgot');
    Route::post('reset', 'reset');
    Route::get('me', 'me');
    Route::post('profile', 'profile');
    Route::post('phone', 'phone');
    Route::post('prefs', 'prefs');
    Route::post('password', 'password');
    Route::post('two-step', 'twoStep');
    Route::post('devices/{id}/signout', 'signoutDevice')->whereNumber('id');
    Route::post('signout', 'signout');
    Route::post('saved', 'saved');
    Route::post('delete', 'destroy');
});
