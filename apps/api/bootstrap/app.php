<?php

use App\Exceptions\ApiErrorRenderer;
use App\Http\Middleware\EstablishTenantContext;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->prependToPriorityList(
            before: AuthenticatesRequests::class,
            prepend: EstablishTenantContext::class,
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        ApiErrorRenderer::register($exceptions);
    })->create();
