<?php

use App\Exceptions\ApiErrorRenderer;
use App\Http\Middleware\EstablishTenantContext;
use App\Http\Middleware\SetLocale;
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
        // API-only: never redirect guests to a nonexistent web login route.
        // This lets the auth middleware throw AuthenticationException and
        // ApiErrorRenderer respond with JSON 401 even without an Accept header.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->is('api/*') ? null : route('login'));

        // Resolve `Accept-Language` (pt_BR/en) before routing/validation so even
        // unmatched routes and 405/404/500 errors use the requested locale.
        $middleware->prepend(SetLocale::class);

        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: EstablishTenantContext::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        ApiErrorRenderer::register($exceptions);

        // Capture unhandled exceptions in Sentry when a DSN is configured
        // (without a DSN the SDK is inactive and nothing is sent).
        Integration::handles($exceptions);
    })->create();
