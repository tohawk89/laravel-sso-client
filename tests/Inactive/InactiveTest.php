<?php

use Illuminate\Support\Facades\Route;

it('leaves the normal Laravel login alone until SSO is fully configured', function () {
    expect(Route::has('sso.callback'))->toBeFalse();
    expect(Route::has('sso.backchannel'))->toBeFalse();

    $this->get('/login')->assertOk()->assertSee('local login form');
    $this->get('/register')->assertOk();
});

it('reports what is missing', function () {
    $this->artisan('sso:test')->expectsOutputToContain('SSO_CLIENT_SECRET')->assertFailed();
});
