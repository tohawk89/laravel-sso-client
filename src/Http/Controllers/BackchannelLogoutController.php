<?php

namespace Tohawk89\SsoClient\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Tohawk89\SsoClient\Events\SsoUserLoggedOut;
use Tohawk89\SsoClient\Support\LogoutMarker;
use Tohawk89\SsoClient\Support\LogoutTokenVerifier;
use Throwable;

/**
 * POST /sso/backchannel-logout – the SSO server tells us a user signed out.
 */
class BackchannelLogoutController
{
    public function __invoke(Request $request, LogoutTokenVerifier $verifier): JsonResponse
    {
        $token = (string) $request->input('logout_token', '');

        try {
            $claims = $verifier->verify($token);
        } catch (Throwable $e) {
            Log::notice('SSO back-channel logout rejected: '.$e->getMessage());

            return response()->json(['error' => 'invalid_request'], 400);
        }

        LogoutMarker::mark((string) $claims->sub);
        SsoUserLoggedOut::dispatch((string) $claims->sub, 'backchannel');

        return response()->json(['ok' => true])->header('Cache-Control', 'no-store');
    }
}
