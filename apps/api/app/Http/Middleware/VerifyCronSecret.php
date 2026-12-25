<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Protects the jobs endpoint (`POST /api/jobs/expiration-alerts`) with the
 * shared secret `CRON_SECRET`, accepted in the `x-cron-secret` header or as a
 * Bearer token. Fails closed: without a configured secret or an exact
 * constant-time match, responds `401` in the standard envelope.
 */
final class VerifyCronSecret
{
    public function handle(Request $request, Closure $next): Response
    {
        $configured = config('expiration_alerts.secret');
        $provided = $this->providedSecret($request);

        if (! is_string($configured) || trim($configured) === '') {
            return $this->unauthorized();
        }

        $configured = trim($configured);

        if ($provided === null || $provided === '' || ! hash_equals($configured, $provided)) {
            return $this->unauthorized();
        }

        return $next($request);
    }

    private function providedSecret(Request $request): ?string
    {
        $header = $request->header('x-cron-secret');

        if (is_string($header) && trim($header) !== '') {
            return trim($header);
        }

        $bearer = $request->bearerToken();

        if (is_string($bearer) && trim($bearer) !== '') {
            return trim($bearer);
        }

        return null;
    }

    private function unauthorized(): Response
    {
        return response()->json([
            'error' => [
                'code' => 'UNAUTHENTICATED',
                'message' => 'Segredo de cron inválido ou ausente.',
            ],
        ], 401);
    }
}
