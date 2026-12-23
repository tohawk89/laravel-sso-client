# Changelog

All notable changes to this package are listed here. Versions follow
[Semantic Versioning](https://semver.org); while below 1.0, minor versions
may contain breaking changes.

## 0.5.0 - Unreleased

### Added
- `GET /sso/handoff?provider=google` asks the SSO server to go straight to that social provider, so the user skips the SSO login page. Needs an SSO server that supports `provider` on `/oauth/authorize`; older servers ignore it and show their login page.

## 0.4.0 - 2026-12-06

### Added
- Token handoff for SPA and mobile clients (`SSO_TOKEN_HANDOFF=true`). Clients that can't use the session cookie open `GET /sso/handoff`, get a one-time code on an allow-listed `redirect_uri`, and swap it at `POST /sso/handoff/token` for an API token (Laravel Sanctum by default, or your own `IssuesApiTokens`). Optional PKCE for mobile apps. `DELETE /sso/handoff/token` signs out.
- `sso.token` middleware for API routes: signs a handoff token out when the user signs out of SSO, by back-channel push or by polling. Each token keeps its own SSO tokens.

### Fixed
- With `SSO_REMEMBER=true`, a user signed back in by the remember-me cookie after their session expired was treated as a local-password login, so global logout no longer reached them. The SSO sign-in is now kept per device (cache + `sso_remember` cookie) and restored. If it can't be found, the user is sent through SSO again, which is silent while their SSO session is alive.

## 0.3.1 - 2026-12-06

### Fixed
- Profile redirect now works from `wire:navigate` links (Livewire, maryUI and Flux menus). Livewire loads those pages with `fetch()`, and the browser blocked the cross-origin redirect, so clicking the link did nothing.

## 0.3.0 - 2026-12-06

### Added
- Profile redirect: when the SSO server turns on "Use the SSO profile page" for this environment, the paths it lists (e.g. `/profile`) redirect to the SSO profile page with a `return_to` link back. Settings come from the server's `GET api/client/config` and are cached (`SSO_SERVER_CONFIG_TTL`, default 600 s). Opt out with `SSO_PROFILE_REDIRECT=false`. Needs an SSO server that has this endpoint.
- `php artisan sso:refresh` fetches the server settings again. `sso:test` now shows them.

### Security
- `link_by_email` only links an existing local user when the SSO server reports the email as verified. An unverified email change on the SSO server is no longer copied over an existing user's email.

## 0.2.0 - 2026-11-21

### Fixed
- `sso:install` no longer looks stuck: the "Run the migration?" question was hidden after an internal `vendor:publish` call and only showed after pressing Enter.
- Published migrations now get a standard timestamped name (`2026_..._add_sso_id_to_users_table.php`).
- Adding the `HasSso` trait works with Windows (CRLF) line endings.

### Changed
- `sso:install` uses Laravel Prompts and asks its questions up front.
- `sso:install` can be re-run to update an existing install: publishes only new migrations, runs only pending ones, keeps `config/sso.php` (`--force` replaces it with a `.bak` backup), and renames the 0.1.0 untimestamped migration without re-running it.
- The `users.sso_id` migration is safe to run twice and uses the configured user model's table.

## 0.1.0 - 2026-11-21

First release.

### Sign-in
- OAuth 2.0 authorization code flow with PKCE (S256) against the companion SSO server, through a Socialite driver (`sso`).
- Replaces the app's `/login` and `/logout` (Breeze, Fortify, Jetstream, Livewire starter kit) while SSO is active. Register, password-reset and local 2FA routes redirect to SSO.
- `SSO_ALLOW_LOCAL_LOGIN=true` keeps the app's own login page; `<x-sso::login-button />` adds a "Sign in with SSO" button.
- Stays inactive, with no routes or middleware, until `SSO_ENABLED=true` and the URL, client ID and secret are all set.

### Users
- Creates a local user on first sign-in, or links an existing one by email. Name and email are synced on every sign-in.
- `SsoUserSynced` event for mapping roles; optional `HasSso` model trait.

### Global logout
- Any local logout tells the SSO server, which signs the user out of every app.
- Back-channel logout endpoint that verifies RS256 logout tokens against the server's JWKS (issuer, audience, event and replay checks).
- Polling mode (`/api/session/check`, with token refresh) for local machines the server can't reach; `auto` mode uses both.

### Tooling
- `php artisan sso:install`: config, `users.sso_id` migration, `.env` keys, User model trait.
- `php artisan sso:test`: checks the server connection and client credentials.
