<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use App\Services\TenantContext;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets `TenantContext` from the authenticated user and runs the rest of the
 * request with the tenant applied to the connection (transaction-local `set_config`).
 */
final class ResolveTenant
{
    public function __construct(private readonly TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user instanceof User) {
            return response()->json([
                'error' => [
                    'code' => 'UNAUTHENTICATED',
                    'message' => __('messages.errors.unauthenticated'),
                ],
            ], 401);
        }

        if (! (bool) $user->is_active) {
            return response()->json([
                'error' => [
                    'code' => 'FORBIDDEN',
                    'message' => __('messages.errors.inactive_user'),
                ],
            ], 403);
        }

        $tenantId = (string) $user->tenant_id;
        $currentTenantId = $this->context->id();

        if ($currentTenantId !== null && $currentTenantId !== $tenantId) {
            return response()->json([
                'error' => [
                    'code' => 'FORBIDDEN',
                    'message' => __('messages.errors.forbidden'),
                ],
            ], 403);
        }

        if ($currentTenantId === $tenantId) {
            // EstablishTenantContext already applied the tenant to the current
            // transaction; do not repeat `set_config` (one fewer round-trip per request).
            return $next($request);
        }

        return $this->context->run($tenantId, fn (): Response => $next($request));
    }
}
