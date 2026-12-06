<?php

use Illuminate\Support\Facades\Route;
use Tohawk89\SsoClient\Http\Controllers\BackchannelLogoutController;
use Tohawk89\SsoClient\Http\Controllers\CallbackController;
use Tohawk89\SsoClient\Http\Controllers\HandoffController;
use Tohawk89\SsoClient\Http\Controllers\HandoffExchangeController;
use Tohawk89\SsoClient\Http\Controllers\HandoffRevokeController;
use Tohawk89\SsoClient\Http\Controllers\LoginController;
use Tohawk89\SsoClient\Http\Controllers\LogoutController;
use Tohawk89\SsoClient\Sso;
use Tohawk89\SsoClient\TokenHandoff\TokenHandoff;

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

// Token handoff for SPA and mobile clients.
if (TokenHandoff::enabled()) {
    $handoffPath = trim(config('sso.token_handoff.path', 'sso/handoff'), '/');

    Route::get($handoffPath, HandoffController::class)
        ->middleware(config('sso.middleware', ['web']))
        ->name('sso.handoff');

    // Called with fetch() from the client: no session, no CSRF.
    Route::post($handoffPath.'/token', HandoffExchangeController::class)
        ->middleware('throttle:30,1')
        ->name('sso.handoff.token');

    Route::delete($handoffPath.'/token', HandoffRevokeController::class)
        ->middleware(['auth:'.config('sso.token_handoff.guard', 'sanctum'), 'throttle:60,1'])
        ->name('sso.handoff.revoke');
}
