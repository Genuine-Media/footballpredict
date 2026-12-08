<?php

use App\Http\Controllers\Admin\AdminsController;
use App\Http\Controllers\Admin\AuditController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\BlogController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\GameOneTwoController;
use App\Http\Controllers\Admin\GradingController;
use App\Http\Controllers\Admin\HomepageController;
use App\Http\Controllers\Admin\PredictionsController;
use App\Http\Controllers\Admin\ProfileController;
use App\Http\Controllers\Admin\SeoController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SlipsController;
use App\Http\Controllers\Admin\TipsBoardController;
use App\Http\Middleware\AdminAuth;
use App\Http\Middleware\AdminCan;
use Illuminate\Support\Facades\Route;

/*
| admin.footballpredict.com — staff only, laid out like admin.betgenuine.com.
| Served on ADMIN_DOMAIN (or /admin locally), with its own login and session cookie.
*/

Route::name('admin.')->group(function () {
    Route::get('login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('login', [AuthController::class, 'login'])->middleware('throttle:10,1');
    Route::post('logout', [AuthController::class, 'logout'])->name('logout');

    Route::middleware(AdminAuth::class)->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');

        // Core
        Route::middleware(AdminCan::class.':tips')->group(function () {
            Route::get('homepage', [HomepageController::class, 'index'])->name('homepage');
            Route::post('homepage', [HomepageController::class, 'save']);

            Route::get('predictions', [PredictionsController::class, 'index'])->name('predictions');
            Route::get('predictions/game-1-2', [GameOneTwoController::class, 'index'])->name('game12');
            Route::post('predictions/game-1-2/{fixture}', [GameOneTwoController::class, 'publish'])->name('game12.publish');
            Route::get('predictions/tips-dashboard', TipsBoardController::class)->name('tipsboard');
            Route::get('predictions/{fixture}', [PredictionsController::class, 'edit'])->whereNumber('fixture')->name('predictions.edit');
            Route::post('predictions/{fixture}', [PredictionsController::class, 'update'])->whereNumber('fixture');

            Route::get('slips', [SlipsController::class, 'index'])->name('slips');
            Route::get('slips/{slip}', [SlipsController::class, 'show'])->name('slips.show');
            Route::post('slips/{slip}/rebuild', [SlipsController::class, 'rebuild'])->name('slips.rebuild');
            Route::post('slips-build', [SlipsController::class, 'build'])->name('slips.build');

            Route::get('grading', [GradingController::class, 'index'])->name('grading');
            Route::get('grading/{fixture}', [GradingController::class, 'show'])->name('grading.show');
            Route::post('grading/{fixture}', [GradingController::class, 'decide']);
        });
        Route::post('slips/{slip}/codes', [SlipsController::class, 'codes'])->middleware(AdminCan::class.':codes')->name('slips.codes');

        // Content
        Route::middleware(AdminCan::class.':content')->group(function () {
            Route::get('seo', [SeoController::class, 'index'])->name('seo');
            Route::get('seo/page', [SeoController::class, 'edit'])->name('seo.edit');
            Route::post('seo/page', [SeoController::class, 'save']);
            Route::get('contact-links', [SettingsController::class, 'contactIndex'])->name('contact');
            Route::post('contact-links', [SettingsController::class, 'contact']);
        });

        Route::middleware(AdminCan::class.':blog')->group(function () {
            Route::get('blog', [BlogController::class, 'index'])->name('blog');
            Route::get('blog/new', [BlogController::class, 'edit'])->name('blog.new');
            Route::post('blog/new', [BlogController::class, 'save']);
            Route::get('blog/{post}', [BlogController::class, 'edit'])->whereNumber('post')->name('blog.edit');
            Route::post('blog/{post}', [BlogController::class, 'save'])->whereNumber('post');
            Route::post('blog/{post}/delete', [BlogController::class, 'destroy'])->whereNumber('post')->name('blog.delete');
        });

        // Setup
        Route::middleware(AdminCan::class.':settings')->controller(SettingsController::class)->group(function () {
            Route::get('leagues', 'leaguesIndex')->name('leagues');
            Route::post('leagues', 'leagues');
            Route::get('settings', 'index')->name('settings');
            Route::post('settings/rules', 'rules')->name('settings.rules');
            Route::post('settings/feeds/{feed}', 'check')->whereIn('feed', ['footystats', 'apifootball'])->name('settings.check');
            Route::post('settings/security', 'security')->name('settings.security');
        });

        // Administration
        Route::get('profile', [ProfileController::class, 'show'])->name('profile');
        Route::post('profile', [ProfileController::class, 'update']);
        Route::post('profile/password', [ProfileController::class, 'password'])->name('profile.password');

        Route::middleware(AdminCan::class.':team')->group(function () {
            Route::get('admin-management', [AdminsController::class, 'index'])->name('admins');
            Route::post('admin-management', [AdminsController::class, 'create']);
            Route::post('admin-management/{user}/role', [AdminsController::class, 'role'])->name('admins.role');
            Route::post('admin-management/{user}/access', [AdminsController::class, 'toggle'])->name('admins.toggle');
            Route::post('admin-management/{user}/password', [AdminsController::class, 'resetPassword'])->name('admins.password');
            Route::post('admin-management/{user}/sessions', [AdminsController::class, 'sessions'])->name('admins.sessions');
            Route::get('audit-logs', AuditController::class)->name('audit');
        });
    });
});
