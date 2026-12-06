<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Turn SSO on
    |--------------------------------------------------------------------------
    |
    | Nothing changes in your app until this is true AND url, client_id and
    | client_secret are set. Until then your normal Laravel login keeps working.
    |
    */

    'enabled' => (bool) env('SSO_ENABLED', false),

    // Base URL of the SSO server, e.g. https://sso.example.com or http://sso-server.test
    'url' => env('SSO_URL'),

    'client_id' => env('SSO_CLIENT_ID'),

    'client_secret' => env('SSO_CLIENT_SECRET'),

    /*
    |--------------------------------------------------------------------------
    | Login behaviour
    |--------------------------------------------------------------------------
    |
    | allow_local_login = false: /login goes straight to the SSO server, and
    | local password login, registration and password reset are blocked.
    | allow_local_login = true: your own login page stays; use
    | <x-sso::login-button /> to add a "Sign in with SSO" button.
    |
    */

    'allow_local_login' => (bool) env('SSO_ALLOW_LOCAL_LOGIN', false),

    // Route names blocked while SSO-only mode is on (Breeze, Fortify, Jetstream, Livewire starter kit).
    'blocked_routes' => [
        'register', 'register.store',
        'password.request', 'password.email', 'password.reset', 'password.update', 'password.store',
        'two-factor.login', 'two-factor.login.store',
    ],

    'redirect_after_login' => env('SSO_REDIRECT_AFTER_LOGIN', '/dashboard'),

    'redirect_after_logout' => env('SSO_REDIRECT_AFTER_LOGOUT', '/'),

    // Also end the SSO browser session on logout (true single logout).
    'logout_from_sso' => (bool) env('SSO_LOGOUT_FROM_SSO', true),

    'remember' => (bool) env('SSO_REMEMBER', false),

    /*
    |--------------------------------------------------------------------------
    | Profile page
    |--------------------------------------------------------------------------
    |
    | Admins can set, per environment on the SSO server, that this app uses the
    | SSO profile page and which paths (e.g. /profile) should open it. The app
    | fetches those settings and caches them for server_config_ttl seconds
    | (php artisan sso:refresh fetches them again). Set false to ignore them.
    |
    */

    'profile_redirect' => (bool) env('SSO_PROFILE_REDIRECT', true),

    'server_config_ttl' => (int) env('SSO_SERVER_CONFIG_TTL', 600),

    /*
    |--------------------------------------------------------------------------
    | Users
    |--------------------------------------------------------------------------
    */

    'user_model' => env('SSO_USER_MODEL', 'App\Models\User'),

    // Create a local user on first SSO sign-in.
    'auto_create_users' => (bool) env('SSO_AUTO_CREATE_USERS', true),

    // Link an existing local user with the same email to the SSO account
    // (only when the SSO server reports the email as verified).
    'link_by_email' => (bool) env('SSO_LINK_BY_EMAIL', true),

    // Local column => SSO field. Updated on every sign-in.
    'sync_attributes' => [
        'name' => 'name',
        'email' => 'email',
    ],

    'sso_id_column' => 'sso_id',

    /*
    |--------------------------------------------------------------------------
    | Global logout
    |--------------------------------------------------------------------------
    |
    | auto        – accept back-channel pushes from the server AND poll as a safety net
    | backchannel – rely only on pushes (server must reach this app)
    | poll        – only poll (local machines the server can't reach)
    |
    */

    'logout_mode' => env('SSO_LOGOUT_MODE', 'auto'),

    // Seconds between session checks with the SSO server (poll / auto).
    'session_check_interval' => (int) env('SSO_SESSION_CHECK_INTERVAL', 60),

    // If the SSO server can't be reached during a check, keep the user signed in.
    'fail_open' => (bool) env('SSO_FAIL_OPEN', true),

    'http_timeout' => (int) env('SSO_HTTP_TIMEOUT', 5),

    /*
    |--------------------------------------------------------------------------
    | Routes
    |--------------------------------------------------------------------------
    */

    'middleware' => ['web'],

    'callback_path' => 'sso/callback',

    // Full callback URL override, e.g. when behind a proxy. Defaults to APP host + callback_path.
    'redirect_uri' => env('SSO_REDIRECT_URI'),

    'backchannel_path' => 'sso/backchannel-logout',

];
