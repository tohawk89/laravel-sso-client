# Laravel SSO Client

[![Tests](https://github.com/tohawk89/laravel-sso-client/actions/workflows/tests.yml/badge.svg)](https://github.com/tohawk89/laravel-sso-client/actions/workflows/tests.yml)

Plug-and-play Single Sign-On for Laravel 12/13 apps. You install it, add three values to `.env`, and your app signs users in through your central SSO server:

- `/login` is sent to the SSO server (OAuth 2.0 authorization code + PKCE).
- The callback route, user sync and local session are handled for you.
- **Global logout**: signing out in any app signs the user out of every app.
- It works for **online and local** apps at the same time (back-channel push or polling).
- Your existing Breeze / Fortify / Livewire starter-kit login is replaced only while SSO is switched on.

> **Status:** early release (0.x). It is tested on PHP 8.3 to 8.5 and Laravel 12 and 13, but the API may still change before 1.0. See [CHANGELOG.md](CHANGELOG.md).

## Requirements

- PHP 8.3+, Laravel 12 or 13
- A users table with an `email` column (the default)
- An SSO server built on the companion `sso-server` app

## Install

```bash
composer require tohawk89/laravel-sso-client
php artisan sso:install
```

`sso:install`:

1. publishes `config/sso.php`
2. adds and runs a migration for a nullable unique `users.sso_id` column
3. adds the `SSO_*` keys to `.env` and `.env.example`
4. adds the optional `HasSso` trait to `App\Models\User`
5. prints the **callback URL** and **back-channel logout URL** to register on the SSO server

### Updating

After `composer update`, run `php artisan sso:install` again. It only adds what is new:
new migrations are published and run, missing `.env` keys are added, and your
`config/sso.php` is kept (it tells you if the latest version has new options; use
`--force` to replace it, a backup is saved as `config/sso.php.bak`). Existing data
is never touched: the migrations skip changes that are already in the database.

Apps installed with 0.1.0 have an untimestamped `add_sso_id_to_users_table.php`
migration; re-running `sso:install` renames it to a standard timestamped name and
updates the `migrations` table so it is not run again.

## Configure

In the SSO admin, go to **Sites → your site → Add environment**. Use one environment per place the app runs (Production, Staging, Local). Each environment gets its own client ID and secret. Paste the block it shows into `.env`:

```dotenv
SSO_ENABLED=true
SSO_URL=https://sso.example.com
SSO_CLIENT_ID=9f1c...
SSO_CLIENT_SECRET=...
SSO_LOGOUT_MODE=auto
```

Check the setup with:

```bash
php artisan sso:test
```

### Safe to install before it's configured

Until `SSO_ENABLED=true` **and** `SSO_URL`, `SSO_CLIENT_ID` and `SSO_CLIENT_SECRET` are all set, the package registers no routes and no middleware. Your normal Laravel login keeps working unchanged. If it's enabled but a value is missing, a warning is logged and the app keeps the normal login.

## Options

| Env | Default | What it does |
|---|---|---|
| `SSO_ALLOW_LOCAL_LOGIN` | `false` | `false`: `/login` goes to SSO, and register, password-reset and local 2FA routes redirect to SSO. `true`: your own login page stays; add `<x-sso::login-button />` to it. |
| `SSO_AUTO_CREATE_USERS` | `true` | Create a local user the first time someone signs in. |
| `SSO_LINK_BY_EMAIL` | `true` | Link an existing local user with the same email, if the SSO server reports that email as verified. |
| `SSO_REDIRECT_AFTER_LOGIN` | `/dashboard` | Where users land after signing in (or the page they originally asked for). |
| `SSO_REDIRECT_AFTER_LOGOUT` | `/` | Where users land after signing out. |
| `SSO_LOGOUT_MODE` | `auto` | `auto` = accept back-channel pushes and poll as a safety net. `backchannel` = pushes only. `poll` = polling only (for local machines the server can't reach). |
| `SSO_SESSION_CHECK_INTERVAL` | `60` | Seconds between session checks in `auto` and `poll` modes. |
| `SSO_FAIL_OPEN` | `true` | Keep users signed in if the SSO server is briefly unreachable. |
| `SSO_REDIRECT_URI` | (APP host)`/sso/callback` | Full callback URL override, for apps behind a proxy. |
| `SSO_REMEMBER` | `false` | Use Laravel's "remember me" cookie for SSO sign-ins. The SSO sign-in is kept per device for as long as the cookie, so global logout still works after the session expires. |
| `SSO_PROFILE_REDIRECT` | `true` | Follow the SSO server's "use the SSO profile page" setting. Set `false` to keep your own profile page regardless. |
| `SSO_SERVER_CONFIG_TTL` | `600` | Seconds to cache this app's settings from the SSO server. |

Attribute mapping (`sync_attributes`), the user model and blocked route names are in `config/sso.php`.

## Routes added (only while SSO is active)

| Method | URI | Name |
|---|---|---|
| GET | `/sso/login` | `sso.login` |
| GET | `/sso/callback` | `sso.callback` |
| GET, POST | `/login` | `login` (SSO-only mode) |
| POST | `/logout` | `logout` |
| POST | `/sso/backchannel-logout` | `sso.backchannel` (no CSRF; verified with an RS256 JWT) |
| GET | `/sso/handoff` | `sso.handoff` (only with `SSO_TOKEN_HANDOFF=true`) |
| POST | `/sso/handoff/token` | `sso.handoff.token` (no CSRF) |
| DELETE | `/sso/handoff/token` | `sso.handoff.revoke` |

The package registers its routes after your app's own routes, so the existing `login` and `logout` routes are replaced.

## Profile page on the SSO server

On the SSO server, edit an environment and turn on **Use the SSO profile page**, then list the paths in your app that should open it (default `profile`; `*` works as a wildcard, e.g. `account/*`). Browser `GET` requests to those paths then redirect to the SSO profile, which shows a **Back to {your app}** button. This works even if your app has no `/profile` route.

- The app fetches the setting with its client ID and secret, and caches it for `SSO_SERVER_CONFIG_TTL` seconds. Run `php artisan sso:refresh` to pick up a change straight away.
- If the SSO server can't be reached, nothing is redirected.
- Redirects only ever go to the host in `SSO_URL`.

## How logout works

- **The user signs out in this app.** Any `Auth::logout()` (the package's `/logout`, a starter-kit Livewire action or your own code) tells the SSO server through `POST /api/logout`. The server revokes every token for that user. The package's `/logout` also clears the SSO browser session.
- **The user signs out somewhere else.**
  - *Back-channel*: the server POSTs a signed logout token to `/sso/backchannel-logout`. The package verifies it against the server's JWKS and signs the user out on their next request. This works with any session driver.
  - *Poll*: every `SSO_SESSION_CHECK_INTERVAL` seconds the middleware calls `GET /api/session/check`. A revoked token (401) signs the user out here.

Local machines (`http://app.test`) can't receive pushes from an online server, so use `SSO_LOGOUT_MODE=poll` there. The SSO admin picks this automatically for local URLs.

## Token handoff for SPA and mobile clients

Some clients can't use this app's session cookie: a SPA served from another domain (e.g. GitHub Pages), or a Capacitor or native mobile app. The token handoff lets them sign in with SSO and call your API with a bearer token instead.

1. The client opens `GET /sso/handoff?redirect_uri=…&state=…` in the browser.
2. The user signs in with SSO as usual. If they're already signed in to SSO, this happens without a prompt.
3. The client gets a one-time code on its `redirect_uri`: `https://game.example.com/#code=…&state=…`. The code is valid for 60 seconds and works once.
4. The client POSTs the code to `/sso/handoff/token` and gets an API token back.
5. The client calls your API with `Authorization: Bearer <token>`.

No web session is started for a handoff. Each token gets its own SSO tokens, so the package can check the SSO sign-in behind it the same way it checks a web session.

### Set up

The default token issuer uses [Laravel Sanctum](https://laravel.com/docs/sanctum). Install it and add `Laravel\Sanctum\HasApiTokens` to your User model, then set:

```env
SSO_TOKEN_HANDOFF=true
# Exact URIs the code may be sent to. An entry ending in * matches by prefix.
SSO_TOKEN_HANDOFF_REDIRECTS=https://game.example.com/,http://localhost:5173/*,com.example.game://auth
```

Protect your API routes with `sso.token` after the auth middleware. A user who signs out of SSO anywhere then loses API access too:

```php
Route::middleware(['auth:sanctum', 'sso.token'])->group(function () {
    Route::get('/api/save', [SaveController::class, 'show']);
});
```

Allow the client's origin to call `/sso/handoff/token` and your API in `config/cors.php`:

```php
'paths' => ['api/*', 'sso/handoff/*'],
'allowed_origins' => ['https://game.example.com', 'http://localhost:5173'],
```

### Client example

```js
// Sign in
const state = crypto.randomUUID();
sessionStorage.setItem('sso_state', state);
location.href = `${API}/sso/handoff?` + new URLSearchParams({ redirect_uri: location.origin + '/', state });

// Back on redirect_uri
const params = new URLSearchParams(location.hash.slice(1));
if (params.get('code') && params.get('state') === sessionStorage.getItem('sso_state')) {
    history.replaceState(null, '', location.pathname);
    const res = await fetch(`${API}/sso/handoff/token`, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
        body: JSON.stringify({ code: params.get('code') }),
    });
    const { access_token, user } = await res.json();
    localStorage.setItem('token', access_token);
}

// Sign out (also signs out of SSO everywhere)
await fetch(`${API}/sso/handoff/token`, { method: 'DELETE', headers: { Authorization: `Bearer ${token}` } });
```

**Straight to Google:** add `provider: 'google'` to the query in step 1 for a "Continue with Google" button that skips the SSO login page. If the SSO server doesn't offer that provider, the user gets the normal login page.

If sign-in fails, the client gets `error` and `error_description` on its `redirect_uri` instead of a code (`access_denied`, `invalid_request` or `server_error`). A `redirect_uri` that isn't allowed gets a plain 400 page and is never redirected to.

**Mobile apps:** another app can register the same custom URL scheme, so use PKCE. Send `code_challenge` (S256) on step 1 and `code_verifier` with the code on step 4. Set `SSO_TOKEN_HANDOFF_REQUIRE_PKCE=true` to require it from every client.

### How handoff tokens are signed out

- **The client signs out** with `DELETE /sso/handoff/token`. The token is revoked and the SSO server is told, like a web logout. Set `token_handoff.global_logout` to `false` to only revoke the token.
- **Back-channel logout** revokes all of the user's handoff tokens straight away.
- **Poll**: `sso.token` asks the SSO server every `SSO_SESSION_CHECK_INTERVAL` seconds whether the sign-in behind the token is still alive. If it has ended, the token is revoked and the request gets a 401.
- Each token's SSO sign-in is kept in your cache. If it's gone (for example after `php artisan cache:clear`), the token is revoked on its next request, because it can no longer be checked.

| Env | Default | What it does |
|---|---|---|
| `SSO_TOKEN_HANDOFF` | `false` | Turn the token handoff on. |
| `SSO_TOKEN_HANDOFF_REDIRECTS` | (none) | Comma-separated URIs the code may be sent to. |
| `SSO_TOKEN_HANDOFF_REQUIRE_PKCE` | `false` | Require a PKCE `code_challenge` from every client. |
| `SSO_TOKEN_HANDOFF_EXPIRES` | (none) | Minutes until a token expires. Empty = until it's revoked or the user signs out of SSO. |

The path, code lifetime, `fragment`/`query` response mode, guard, token name and abilities are under `token_handoff` in `config/sso.php`.

To issue tokens with something other than Sanctum, bind your own `Tohawk89\SsoClient\Contracts\IssuesApiTokens` implementation in a service provider.

## Hooks

```php
use Tohawk89\SsoClient\Events\SsoUserSynced;
use Tohawk89\SsoClient\Events\SsoUserLoggedOut;

Event::listen(function (SsoUserSynced $e) {
    // $e->user, $e->ssoUser->getRaw(), $e->wasCreated
    if ($e->wasCreated) {
        $e->user->assignRole('staff');
    }
});
```

## Testing

```bash
composer test
```

## License

MIT
