<?php

use App\Exceptions\ConflictException;
use App\Exceptions\StorageQuotaExceededException;
use App\Support\Observability\SentryEventFilter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

/*
| Sentry is enabled only when SENTRY_LARAVEL_DSN (or SENTRY_DSN) is set.
| Keep PII disabled and filter noisy errors and secrets.
*/

return [

    'dsn' => env('SENTRY_LARAVEL_DSN') ?: env('SENTRY_DSN') ?: null,

    'release' => env('SENTRY_RELEASE') ?: null,

    'environment' => env('SENTRY_ENVIRONMENT') ?: null,

    'sample_rate' => env('SENTRY_SAMPLE_RATE') === null ? 1.0 : (float) env('SENTRY_SAMPLE_RATE'),

    'traces_sample_rate' => env('SENTRY_TRACES_SAMPLE_RATE') === null
        ? null
        : (float) env('SENTRY_TRACES_SAMPLE_RATE'),

    'profiles_sample_rate' => env('SENTRY_PROFILES_SAMPLE_RATE') === null
        ? null
        : (float) env('SENTRY_PROFILES_SAMPLE_RATE'),

    // Never send IP, cookies, user/email, or request body by default.
    'send_default_pii' => false,

    // Expected client/auth/validation/business errors are not server failures
    // and should not create Sentry noise.
    'ignore_exceptions' => [
        AuthenticationException::class,
        AuthorizationException::class,
        ValidationException::class,
        ModelNotFoundException::class,
        NotFoundHttpException::class,
        MethodNotAllowedHttpException::class,
        ThrottleRequestsException::class,
        ConflictException::class,
        StorageQuotaExceededException::class,
    ],

    // Strip sensitive headers, parameters, and body before sending.
    'before_send' => [SentryEventFilter::class, 'beforeSend'],

    'breadcrumbs' => [
        'logs' => true,
        'cache' => true,
        'livewire' => false,
        'sql_queries' => true,
        // SQL bindings may contain business data; keep disabled.
        'sql_bindings' => false,
        'queue_info' => true,
        'command_info' => true,
        'http_client_requests' => true,
        'notifications' => true,
    ],

];
