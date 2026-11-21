<?php

use Illuminate\Support\Facades\Route;
use Tohawk89\SsoClient\Http\Controllers\BackchannelLogoutController;
use Tohawk89\SsoClient\Http\Controllers\CallbackController;
use Tohawk89\SsoClient\Http\Controllers\LoginController;
use Tohawk89\SsoClient\Http\Controllers\LogoutController;
use Tohawk89\SsoClient\Sso;

Route::middleware(config('sso.middleware', ['web']))->group(function () {
    Route::get('sso/login', LoginController::class)->middleware('guest')->name('sso.login');
    Route::get(config('sso.callback_path', 'sso/callback'), CallbackController::class)->name('sso.callback');

    // SSO-only: take over Laravel's standard auth routes.
    if (! Sso::localLoginAllowed()) {
        Route::get('login', LoginController::class)->middleware('guest')->name('login');
        Route::post('login', LoginController::class)->middleware('guest')->name('login.store');
    }

    Route::post('logout', LogoutController::class)->name('logout');
});

// Server-to-server: no session, no CSRF.
Route::post(config('sso.backchannel_path', 'sso/backchannel-logout'), BackchannelLogoutController::class)
    ->middleware('throttle:60,1')
    ->name('sso.backchannel');
