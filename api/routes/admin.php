<?php

use App\Http\Controllers\Admin\AccountController;
use App\Http\Controllers\Admin\ActivityController;
use App\Http\Controllers\Admin\AuthController;
use App\Http\Controllers\Admin\DashboardController;
use App\Http\Controllers\Admin\GradingController;
use App\Http\Controllers\Admin\SettingsController;
use App\Http\Controllers\Admin\SlipsController;
use App\Http\Controllers\Admin\TeamController;
use App\Http\Controllers\Admin\TipsController;
use App\Http\Middleware\AdminAuth;
use App\Http\Middleware\AdminCan;
use Illuminate\Support\Facades\Route;

/*
| admin.footballpredict.com — staff only. Served on ADMIN_DOMAIN (or /admin
| locally), with its own login and its own session cookie.
*/

Route::name('admin.')->group(function () {
    Route::controller(AuthController::class)->middleware('throttle:20,1')->group(function () {
        Route::get('login', 'showLogin')->name('login');
        Route::post('login', 'login');
        Route::get('login/code', 'showCode')->name('code');
        Route::post('login/code', 'verifyCode');
        Route::get('setup', 'showSetup')->name('setup');
        Route::post('setup', 'confirmSetup');
        Route::get('invite/{token}', 'showInvite')->name('invite');
        Route::post('invite/{token}', 'acceptInvite');
        Route::post('logout', 'logout')->name('logout');
    });

    Route::middleware(AdminAuth::class)->group(function () {
        Route::get('/', DashboardController::class)->name('dashboard');

        Route::middleware(AdminCan::class.':tips')->group(function () {
            Route::get('tips', [TipsController::class, 'index'])->name('tips');
            Route::get('tips/{fixture}', [TipsController::class, 'edit'])->name('tips.edit');
            Route::post('tips/{fixture}', [TipsController::class, 'update']);

            Route::get('slips', [SlipsController::class, 'index'])->name('slips');
            Route::get('slips/{slip}', [SlipsController::class, 'show'])->name('slips.show');
            Route::post('slips/{slip}/rebuild', [SlipsController::class, 'rebuild'])->name('slips.rebuild');
            Route::post('slips-build', [SlipsController::class, 'build'])->name('slips.build');

            Route::get('grading', [GradingController::class, 'index'])->name('grading');
            Route::get('grading/{fixture}', [GradingController::class, 'show'])->name('grading.show');
            Route::post('grading/{fixture}', [GradingController::class, 'decide']);
        });
        Route::post('slips/{slip}/codes', [SlipsController::class, 'codes'])->middleware(AdminCan::class.':codes')->name('slips.codes');

        Route::middleware(AdminCan::class.':team')->controller(TeamController::class)->group(function () {
            Route::get('team', 'index')->name('team');
            Route::post('team/invite', 'invite')->name('team.invite');
            Route::post('team/{user}/role', 'role')->name('team.role');
            Route::post('team/{user}/active', 'toggle')->name('team.toggle');
            Route::post('team/{user}/reset-two-step', 'resetTwoStep')->name('team.reset');
        });

        Route::middleware(AdminCan::class.':settings')->controller(SettingsController::class)->group(function () {
            Route::get('settings', 'index')->name('settings');
            Route::post('settings/rules', 'rules')->name('settings.rules');
            Route::post('settings/leagues', 'leagues')->name('settings.leagues');
            Route::post('settings/feeds/{feed}', 'check')->name('settings.check');
            Route::post('settings/security', 'security')->name('settings.security');
        });

        Route::get('activity', ActivityController::class)->name('activity');
        Route::get('account', [AccountController::class, 'show'])->name('account');
        Route::post('account/password', [AccountController::class, 'password'])->name('account.password');
        Route::post('account/backup-codes', [AccountController::class, 'backupCodes'])->name('account.codes');
        Route::post('account/forget-browsers', [AccountController::class, 'forgetBrowsers'])->name('account.browsers');
    });
});
