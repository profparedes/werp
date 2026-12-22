<?php

use App\Http\Controllers\Api\Auth\LoginController;
use App\Http\Controllers\Api\Auth\LogoutController;
use App\Http\Controllers\Api\Auth\MeController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\ConsumableController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\EpsController;
use App\Http\Controllers\Api\EquipmentController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\IeisController;
use App\Http\Controllers\Api\InspectionController;
use App\Http\Controllers\Api\InspectorController;
use App\Http\Controllers\Api\JointController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\RqpsController;
use App\Http\Controllers\Api\RqsController;
use App\Http\Controllers\Api\SettingsModuleController;
use App\Http\Controllers\Api\WelderController;
use App\Http\Middleware\EstablishTenantContext;
use App\Http\Middleware\ResolveTenant;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class)->name('api.health');

Route::prefix('auth')->group(function (): void {
    Route::post('/login', LoginController::class)
        ->middleware('throttle:login')
        ->name('api.auth.login');

    Route::middleware([EstablishTenantContext::class, 'auth:sanctum', ResolveTenant::class])
        ->group(function (): void {
            Route::get('/me', MeController::class)->name('api.auth.me');
            Route::post('/logout', LogoutController::class)->name('api.auth.logout');
        });
});

Route::middleware([EstablishTenantContext::class, 'auth:sanctum', ResolveTenant::class])
    ->group(function (): void {
        Route::get('/catalog', CatalogController::class)->name('api.catalog');
        Route::get('/dashboard/summary', DashboardController::class)
            ->name('api.dashboard.summary');

        Route::apiResource('companies', CompanyController::class)
            ->parameters(['companies' => 'id']);
        Route::apiResource('projects', ProjectController::class)
            ->parameters(['projects' => 'id']);
        Route::apiResource('welders', WelderController::class)
            ->parameters(['welders' => 'id']);
        Route::apiResource('inspectors', InspectorController::class)
            ->parameters(['inspectors' => 'id']);
        Route::apiResource('equipments', EquipmentController::class)
            ->parameters(['equipments' => 'id']);
        Route::apiResource('consumables', ConsumableController::class)
            ->parameters(['consumables' => 'id']);
        Route::apiResource('rqs', RqsController::class)
            ->parameters(['rqs' => 'id']);
        Route::apiResource('rqps', RqpsController::class)
            ->parameters(['rqps' => 'id']);
        Route::apiResource('eps', EpsController::class)
            ->parameters(['eps' => 'id']);
        Route::apiResource('ieis', IeisController::class)
            ->parameters(['ieis' => 'id']);
        Route::apiResource('joints', JointController::class)
            ->parameters(['joints' => 'id']);
        Route::apiResource('inspections', InspectionController::class)
            ->parameters(['inspections' => 'id']);

        Route::prefix('settings')->group(function (): void {
            Route::get('/modules', [SettingsModuleController::class, 'index'])
                ->name('api.settings.modules.index');
            Route::put('/modules', [SettingsModuleController::class, 'batchUpdate'])
                ->name('api.settings.modules.batch-update');
            Route::put('/modules/{moduleKey}', [SettingsModuleController::class, 'update'])
                ->name('api.settings.modules.update');
        });
    });
