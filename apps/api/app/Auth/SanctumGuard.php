<?php

declare(strict_types=1);

namespace App\Auth;

use Illuminate\Http\Request;
use Laravel\Sanctum\Events\TokenAuthenticated;
use Laravel\Sanctum\Guard;
use Laravel\Sanctum\PersonalAccessToken;

/**
 * Sanctum guard that reuses the token already resolved by
 * `EstablishTenantContext`, avoiding a second query on
 * `personal_access_tokens` on each authenticated request.
 */
final class SanctumGuard extends Guard
{
    public const REQUEST_TOKEN_ATTRIBUTE = 'werp.resolved_access_token';

    /**
     * Updates `last_used_at` at most once every 5 minutes to avoid an UPDATE
     * (database round-trip) on every request.
     */
    private const LAST_USED_UPDATE_INTERVAL_MINUTES = 5;

    public function __invoke(Request $request)
    {
        $accessToken = $request->attributes->get(self::REQUEST_TOKEN_ATTRIBUTE);

        if (! $accessToken instanceof PersonalAccessToken) {
            return parent::__invoke($request);
        }

        if (! $this->isValidAccessToken($accessToken) ||
            ! $this->supportsTokens($accessToken->tokenable)) {
            return null;
        }

        $tokenable = $accessToken->tokenable->withAccessToken($accessToken);

        event(new TokenAuthenticated($accessToken));

        if ($this->trackLastUsedAt) {
            $this->updateLastUsedAt($accessToken);
        }

        return $tokenable;
    }

    protected function updateLastUsedAt($accessToken)
    {
        $lastUsedAt = $accessToken->last_used_at;

        if ($lastUsedAt !== null &&
            $lastUsedAt->gt(now()->subMinutes(self::LAST_USED_UPDATE_INTERVAL_MINUTES))) {
            return;
        }

        parent::updateLastUsedAt($accessToken);
    }
}
