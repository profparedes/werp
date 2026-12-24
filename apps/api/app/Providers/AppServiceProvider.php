<?php

namespace App\Providers;

use App\Auth\SanctumGuard;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\TenantContext;
use Illuminate\Auth\RequestGuard;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(TenantContext::class, fn (): TenantContext => new TenantContext);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Substitui o guard do Sanctum por uma versão que reaproveita o token
        // já carregado pelo EstablishTenantContext (uma query a menos por request).
        Auth::resolved(function ($auth): void {
            $auth->extend('sanctum', function ($app, string $name, array $config) use ($auth): RequestGuard {
                return tap(new RequestGuard(
                    new SanctumGuard(
                        $auth,
                        config('sanctum.expiration'),
                        $config['provider'] ?? null,
                        (bool) config('sanctum.last_used_at', true),
                    ),
                    $app['request'],
                    $auth->createUserProvider($config['provider'] ?? null),
                ), function (RequestGuard $guard) use ($app): void {
                    $app->refresh('request', $guard, 'setRequest');
                });
            });
        });

        RateLimiter::for('login', function (Request $request): Limit {
            $email = Str::lower(trim((string) $request->input('email')));
            $key = $email !== '' ? $email.'|'.$request->ip() : (string) $request->ip();

            return Limit::perMinute(5)->by($key);
        });

        Gate::define('manage-module-settings', static function (User $user): bool {
            return $user->role === UserRole::Admin;
        });
    }
}
