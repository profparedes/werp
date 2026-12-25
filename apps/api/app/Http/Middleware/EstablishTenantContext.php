<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Auth\SanctumGuard;
use App\Models\User;
use App\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * On PostgreSQL, resolves the Bearer token's tenant before `auth:sanctum`
 * loads the user, because the `users` table is protected by RLS and the guard
 * query runs before the `ResolveTenant` middleware.
 *
 * The token resolved here is shared with the Sanctum guard via a request
 * attribute, avoiding a second query on `personal_access_tokens`.
 */
final class EstablishTenantContext
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            return $next($request);
        }

        $plainToken = $request->bearerToken();

        if (! is_string($plainToken) || $plainToken === '') {
            return $next($request);
        }

        $accessToken = $this->findTokenWithTenant($plainToken);

        if (! $accessToken instanceof PersonalAccessToken || ! $this->isTokenCurrent($accessToken)) {
            return $next($request);
        }

        if ($accessToken->tokenable_type !== (new User)->getMorphClass()) {
            return $next($request);
        }

        $tenantId = $accessToken->getAttribute('resolved_tenant_id');

        if (! is_string($tenantId) || $tenantId === '') {
            return $next($request);
        }

        $request->attributes->set(SanctumGuard::REQUEST_TOKEN_ATTRIBUTE, $accessToken);

        return $this->context->run($tenantId, fn (): Response => $next($request));
    }

    /**
     * Resolves the token and user tenant in a single query.
     */
    private function findTokenWithTenant(string $plainToken): ?PersonalAccessToken
    {
        $query = PersonalAccessToken::query()
            ->select('personal_access_tokens.*')
            ->selectRaw('werp_auth_lookup_tenant_id(tokenable_id) as resolved_tenant_id');

        if (! str_contains($plainToken, '|')) {
            /** @var PersonalAccessToken|null $token */
            $token = $query->where('token', hash('sha256', $plainToken))->first();

            return $token;
        }

        [$id, $tokenHash] = explode('|', $plainToken, 2);

        /** @var PersonalAccessToken|null $token */
        $token = $query->whereKey($id)->first();

        if ($token === null || ! hash_equals((string) $token->getRawOriginal('token'), hash('sha256', $tokenHash))) {
            return null;
        }

        return $token;
    }

    private function isTokenCurrent(PersonalAccessToken $accessToken): bool
    {
        $expiration = config('sanctum.expiration');

        if ($expiration && $accessToken->created_at?->lt(now()->subMinutes((int) $expiration))) {
            return false;
        }

        return ! ($accessToken->expires_at?->isPast() ?? false);
    }
}
