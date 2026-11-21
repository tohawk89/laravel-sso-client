# Changelog

All notable changes to this package are listed here. Versions follow
[Semantic Versioning](https://semver.org); while below 1.0, minor versions
may contain breaking changes.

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
