<?php

use App\Http\Controllers\Api\Auth\LoginController;
use App\Http\Controllers\Api\Auth\LogoutController;
use App\Http\Controllers\Api\Auth\MeController;
use App\Http\Controllers\Api\CatalogController;
use App\Http\Controllers\Api\CompanyController;
use App\Http\Controllers\Api\ConsumableController;
use App\Http\Controllers\Api\DashboardController;
use App\Http\Controllers\Api\DataBookController;
use App\Http\Controllers\Api\EpsController;
use App\Http\Controllers\Api\EquipmentController;
use App\Http\Controllers\Api\FileController;
use App\Http\Controllers\Api\FileLinkController;
use App\Http\Controllers\Api\FolderController;
use App\Http\Controllers\Api\HealthController;
use App\Http\Controllers\Api\IeisController;
use App\Http\Controllers\Api\InspectionController;
use App\Http\Controllers\Api\InspectorController;
use App\Http\Controllers\Api\JobController;
use App\Http\Controllers\Api\JointController;
use App\Http\Controllers\Api\OperationalController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\RqpsController;
use App\Http\Controllers\Api\RqsController;
use App\Http\Controllers\Api\SettingsModuleController;
use App\Http\Controllers\Api\TimelineController;
use App\Http\Middleware\EstablishTenantContext;
use App\Http\Middleware\ResolveTenant;
use App\Http\Middleware\VerifyCronSecret;
use Illuminate\Support\Facades\Route;

Route::get('/health', HealthController::class)->name('api.health');

Route::post('/jobs/expiration-alerts', JobController::class)
    ->middleware(VerifyCronSecret::class)
    ->name('api.jobs.expiration-alerts');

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
        Route::get('/timeline', TimelineController::class)->name('api.timeline');

        Route::prefix('folders')->group(function (): void {
            Route::get('/', [FolderController::class, 'index'])->name('api.folders.index');
            Route::post('/ensure-module', [FolderController::class, 'ensureModule'])
                ->name('api.folders.ensure-module');
            Route::post('/', [FolderController::class, 'store'])->name('api.folders.store');
            Route::patch('/{id}', [FolderController::class, 'update'])->name('api.folders.update');
            Route::delete('/{id}', [FolderController::class, 'destroy'])->name('api.folders.destroy');
        });

        Route::post('/files/upload-url', [FileController::class, 'uploadUrl'])
            ->name('api.files.upload-url');
        Route::get('/files', [FileController::class, 'index'])->name('api.files.index');
        Route::post('/files', [FileController::class, 'store'])->name('api.files.store');
        Route::patch('/files/{id}', [FileController::class, 'update'])->name('api.files.update');
        Route::get('/files/{id}/url', [FileController::class, 'url'])->name('api.files.url');
        Route::delete('/files/{id}', [FileController::class, 'destroy'])->name('api.files.destroy');
        Route::get('/files/{id}/links', [FileLinkController::class, 'fileLinks'])
            ->name('api.files.links.index');

        Route::get('/file-links', [FileLinkController::class, 'index'])->name('api.file-links.index');
        Route::post('/file-links', [FileLinkController::class, 'store'])->name('api.file-links.store');
        Route::delete('/file-links', [FileLinkController::class, 'destroyByQuery'])
            ->name('api.file-links.destroy-by-query');
        Route::delete('/file-links/{id}', [FileLinkController::class, 'destroy'])
            ->name('api.file-links.destroy');

        Route::apiResource('companies', CompanyController::class)
            ->parameters(['companies' => 'id']);
        Route::apiResource('projects', ProjectController::class)
            ->parameters(['projects' => 'id']);
        Route::get('/projects/{id}/data-book', [DataBookController::class, 'export'])
            ->name('api.projects.data-book');
        Route::apiResource('operational', OperationalController::class)
            ->parameters(['operational' => 'id']);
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
