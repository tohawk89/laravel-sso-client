<?php

namespace Tohawk89\SsoClient\Http\Controllers;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Tohawk89\SsoClient\Contracts\IssuesApiTokens;
use Tohawk89\SsoClient\TokenHandoff\HandoffCode;
use Tohawk89\SsoClient\TokenHandoff\TokenHandoff;
use Tohawk89\SsoClient\TokenHandoff\TokenSsoState;

/**
 * POST /sso/handoff/token {code, code_verifier?} – swap a one-time code for an API token.
 */
class HandoffExchangeController
{
    public function __invoke(Request $request, IssuesApiTokens $tokens): JsonResponse
    {
        $payload = HandoffCode::pull((string) $request->input('code', ''));

        if (! $payload) {
            return $this->error('The code is invalid, expired or already used.');
        }

        $challenge = $payload['code_challenge'] ?? null;

        if ($challenge && ! hash_equals($challenge, TokenHandoff::pkceChallenge((string) $request->input('code_verifier', '')))) {
            return $this->error('code_verifier does not match the code_challenge.');
        }

        /** @var class-string<Model&Authenticatable> $model */
        $model = config('sso.user_model');
        $user = $model::query()->find($payload['user_id']);

        if (! $user) {
            return $this->error('The user no longer exists.');
        }

        $issued = $tokens->issue($user);

        TokenSsoState::put($issued->id, array_merge($payload['sso'], [
            'token_expires_at' => $issued->expiresAt?->getTimestamp(),
        ]));

        return response()->json([
            'token_type' => 'Bearer',
            'access_token' => $issued->plainTextToken,
            'expires_at' => $issued->expiresAt?->format(DATE_ATOM),
            'user' => [
                'id' => $user->getAuthIdentifier(),
                'name' => $user->getAttribute('name'),
                'email' => $user->getAttribute('email'),
            ],
        ])->header('Cache-Control', 'no-store');
    }

    private function error(string $description): JsonResponse
    {
        return response()->json(['error' => 'invalid_grant', 'error_description' => $description], 400)
            ->header('Cache-Control', 'no-store');
    }
}
