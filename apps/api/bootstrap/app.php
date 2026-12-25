<?php

use App\Exceptions\ApiErrorRenderer;
use App\Http\Middleware\EstablishTenantContext;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Sentry\Laravel\Integration;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // API-only: nunca redirecionar convidados para uma rota web de login
        // (inexistente). Assim o middleware auth lança AuthenticationException e
        // o ApiErrorRenderer responde 401 JSON mesmo sem header Accept.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : route('login'));

        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: EstablishTenantContext::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        ApiErrorRenderer::register($exceptions);

        // Captura exceções não tratadas no Sentry quando houver DSN configurado
        // (sem DSN o SDK fica inativo e nada é enviado).
        Integration::handles($exceptions);
    })->create();
