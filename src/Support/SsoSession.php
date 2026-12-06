<?php

namespace Tohawk89\SsoClient\Support;

use Illuminate\Contracts\Session\Session;
use Laravel\Socialite\Two\User as SocialiteUser;
use Tohawk89\SsoClient\Sso;

/**
 * What the package keeps in the Laravel session for an SSO sign-in.
 */
class SsoSession
{
    public function __construct(private Session $session) {}

    public function start(SocialiteUser $user): void
    {
        $this->session->put(Sso::SESSION, [
            'sub' => (string) $user->getId(),
            'access_token' => $user->token,
            'refresh_token' => $user->refreshToken,
            'expires_at' => $user->expiresIn ? time() + (int) $user->expiresIn : null,
            'logged_in_at' => microtime(true),
            'checked_at' => time(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return (array) $this->session->get(Sso::SESSION, []);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function fill(array $data): void
    {
        $this->session->put(Sso::SESSION, $data);
    }

    public function active(): bool
    {
        return filled($this->get('sub'));
    }

    public function get(string $key, mixed $default = null): mixed
    {
        return $this->session->get(Sso::SESSION.'.'.$key, $default);
    }

    public function put(string $key, mixed $value): void
    {
        $this->session->put(Sso::SESSION.'.'.$key, $value);
    }

    public function updateTokens(string $access, ?string $refresh, ?int $expiresIn): void
    {
        $this->put('access_token', $access);
        if ($refresh) {
            $this->put('refresh_token', $refresh);
        }
        $this->put('expires_at', $expiresIn ? time() + $expiresIn : null);
    }

    public function tokenExpiresSoon(int $leeway = 60): bool
    {
        $expiresAt = $this->get('expires_at');

        return $expiresAt !== null && $expiresAt - $leeway <= time();
    }

    public function forget(): void
    {
        $this->session->forget(Sso::SESSION);
    }
}
