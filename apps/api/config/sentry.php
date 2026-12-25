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
|--------------------------------------------------------------------------
| Sentry (WERP-036)
|--------------------------------------------------------------------------
| A integração só é ativada quando SENTRY_LARAVEL_DSN (ou SENTRY_DSN) está
| preenchido. Sem DSN, o SDK fica inativo e nada é enviado (dev local/testes).
| Mantenha dados pessoais desligados e filtre ruído/segredos.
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

    // Nunca envia IP, cookies, usuário/e-mail ou corpo sensível por padrão.
    'send_default_pii' => false,

    // Erros esperados de cliente/autenticação/validação/negócio não são falhas
    // de servidor e não devem gerar ruído no Sentry.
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

    // Remove headers/parâmetros/corpo sensíveis antes do envio.
    'before_send' => [SentryEventFilter::class, 'beforeSend'],

    'breadcrumbs' => [
        'logs' => true,
        'cache' => true,
        'livewire' => false,
        'sql_queries' => true,
        // Bindings SQL podem conter dados de negócio; mantém desligado.
        'sql_bindings' => false,
        'queue_info' => true,
        'command_info' => true,
        'http_client_requests' => true,
        'notifications' => true,
    ],

];
