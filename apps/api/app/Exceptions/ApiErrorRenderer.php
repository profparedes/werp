<?php

declare(strict_types=1);

namespace App\Exceptions;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

final class ApiErrorRenderer
{
    public static function register(Exceptions $exceptions): void
    {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => self::isApiRequest($request) || $request->expectsJson(),
        );

        $exceptions->render(fn (ValidationException $e, Request $request) => self::isApiRequest($request)
            ? self::error(
                'VALIDATION_ERROR',
                'Os dados informados são inválidos.',
                422,
                $e->errors(),
            )
            : null);

        $exceptions->render(fn (AuthenticationException $e, Request $request) => self::isApiRequest($request)
            ? self::error('UNAUTHENTICATED', 'Não autenticado.', 401)
            : null);

        $exceptions->render(fn (AuthorizationException $e, Request $request) => self::isApiRequest($request)
            ? self::error('FORBIDDEN', 'Acesso negado.', 403)
            : null);

        $exceptions->render(fn (ModelNotFoundException $e, Request $request) => self::isApiRequest($request)
            ? self::error('NOT_FOUND', 'Recurso não encontrado.', 404)
            : null);

        $exceptions->render(fn (ConflictException $e, Request $request) => self::isApiRequest($request)
            ? self::error('CONFLICT', $e->getMessage(), 409, $e->details())
            : null);

        $exceptions->render(fn (StorageQuotaExceededException $e, Request $request) => self::isApiRequest($request)
            ? self::error(StorageQuotaExceededException::ERROR_CODE, $e->getMessage(), 413, $e->details())
            : null);

        $exceptions->render(fn (HttpExceptionInterface $e, Request $request) => self::isApiRequest($request)
            ? self::fromHttpException($e)
            : null);

        $exceptions->render(fn (Throwable $e, Request $request) => self::isApiRequest($request)
            ? self::fromThrowable($e)
            : null);
    }

    private static function isApiRequest(Request $request): bool
    {
        return $request->is('api', 'api/*');
    }

    private static function fromHttpException(HttpExceptionInterface $e): JsonResponse
    {
        $status = $e->getStatusCode();

        [$code, $message] = match ($status) {
            400 => ['BAD_REQUEST', 'Requisição inválida.'],
            401 => ['UNAUTHENTICATED', 'Não autenticado.'],
            403 => ['FORBIDDEN', 'Acesso negado.'],
            404 => ['NOT_FOUND', 'Recurso não encontrado.'],
            405 => ['METHOD_NOT_ALLOWED', 'Método HTTP não permitido para esta rota.'],
            409 => ['CONFLICT', 'Conflito com o estado atual do recurso.'],
            422 => ['VALIDATION_ERROR', 'Os dados informados são inválidos.'],
            429 => ['TOO_MANY_REQUESTS', 'Muitas requisições. Tente novamente mais tarde.'],
            default => ['HTTP_ERROR', 'Erro ao processar a requisição.'],
        };

        return self::error($code, $message, $status);
    }

    private static function fromThrowable(Throwable $e): JsonResponse
    {
        $details = config('app.debug')
            ? ['exception' => $e::class, 'message' => $e->getMessage()]
            : null;

        return self::error(
            'INTERNAL_ERROR',
            'Erro interno do servidor.',
            500,
            $details,
        );
    }

    /**
     * @param  array<string, mixed>|null  $details
     */
    private static function error(
        string $code,
        string $message,
        int $status,
        ?array $details = null,
    ): JsonResponse {
        $error = [
            'code' => $code,
            'message' => $message,
        ];

        if ($details !== null) {
            $error['details'] = $details;
        }

        return response()->json(['error' => $error], $status);
    }
}
