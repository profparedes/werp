<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\PersonalAccessToken;
use Symfony\Component\HttpFoundation\Response;

/**
 * No PostgreSQL resolve o tenant do token Bearer antes do `auth:sanctum`
 * carregar o usuário, pois a tabela `users` está protegida por RLS e a
 * consulta do guard acontece antes do middleware `ResolveTenant`.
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

        $accessToken = PersonalAccessToken::findToken($plainToken);

        if (! $accessToken instanceof PersonalAccessToken || ! $this->isTokenCurrent($accessToken)) {
            return $next($request);
        }

        if ($accessToken->tokenable_type !== (new User)->getMorphClass()) {
            return $next($request);
        }

        $tenantId = DB::selectOne(
            'select werp_auth_lookup_tenant_id(?) as tenant_id',
            [(string) $accessToken->tokenable_id],
        )?->tenant_id;

        if (! is_string($tenantId) || $tenantId === '') {
            return $next($request);
        }

        return $this->context->run($tenantId, fn (): Response => $next($request));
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
