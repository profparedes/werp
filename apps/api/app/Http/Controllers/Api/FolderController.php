<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\AuditAction;
use App\Exceptions\ConflictException;
use App\Http\Requests\Folder\EnsureModuleFolderRequest;
use App\Http\Requests\Folder\StoreFolderRequest;
use App\Http\Requests\Folder\UpdateFolderRequest;
use App\Http\Resources\FolderResource;
use App\Models\Folder;
use App\Models\StoredFile;
use App\Support\Catalog\ModuleCatalog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Folders for the File Center (`/api/folders`).
 *
 * `GET /api/folders` returns a flat (unpaginated) list of all tenant folders
 * sorted by name; the frontend builds the tree using `parent_id`. Deletion is
 * blocked (`409`) when the folder has subfolders or active (non-soft-deleted)
 * files.
 */
final class FolderController extends BaseCrudController
{
    protected function modelClass(): string
    {
        return Folder::class;
    }

    protected function resourceClass(): string
    {
        return FolderResource::class;
    }

    protected function storeRequestClass(): string
    {
        return StoreFolderRequest::class;
    }

    protected function updateRequestClass(): string
    {
        return UpdateFolderRequest::class;
    }

    public function index(Request $request): JsonResponse
    {
        if ($this->tenantContext->id() === null) {
            throw new \LogicException('TenantContext não definido para operação de CRUD.');
        }

        Gate::authorize('viewAny', Folder::class);

        $folders = Folder::query()
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => FolderResource::collection($folders)->resolve($request),
            'meta' => [
                'page' => 1,
                'pageSize' => $folders->count(),
                'total' => $folders->count(),
            ],
        ]);
    }

    public function ensureModule(EnsureModuleFolderRequest $request, ModuleCatalog $catalog): JsonResponse
    {
        $this->ensureTenantContext();
        Gate::authorize('create', Folder::class);

        /** @var array{module_key: string} $data */
        $data = $request->validated();
        $moduleKey = (string) $data['module_key'];
        $folderName = $catalog->get($moduleKey)->filesFolder;

        try {
            [$folder, $created] = DB::transaction(function () use ($moduleKey, $folderName): array {
                /** @var Folder|null $existing */
                $existing = Folder::query()
                    ->where('module_key', $moduleKey)
                    ->lockForUpdate()
                    ->first();

                if ($existing instanceof Folder) {
                    if ($existing->name === $folderName) {
                        return [$existing, false];
                    }

                    $before = $this->snapshot($existing);
                    $existing->fill(['name' => $folderName]);
                    $existing->save();
                    $existing->refresh();

                    $this->auditService->record(
                        'folders',
                        (string) $existing->getKey(),
                        AuditAction::Update,
                        [
                            'before' => ['name' => $before['name'] ?? null],
                            'after' => ['name' => $existing->name],
                        ],
                    );

                    return [$existing, false];
                }

                /** @var Folder $folder */
                $folder = new Folder;
                $folder->fill([
                    'parent_id' => null,
                    'name' => $folderName,
                    'module_key' => $moduleKey,
                ]);
                $folder->save();
                $folder->refresh();

                $this->auditService->record(
                    'folders',
                    (string) $folder->getKey(),
                    AuditAction::Create,
                    [
                        'before' => null,
                        'after' => $this->snapshot($folder),
                    ],
                );

                return [$folder, true];
            });
        } catch (QueryException $exception) {
            // A concurrent request may have created the module folder between
            // the lookup and insert; the partial unique index resolves the race.
            $folder = Folder::query()
                ->where('module_key', $moduleKey)
                ->first();

            if ($folder instanceof Folder) {
                return response()->json([
                    'data' => FolderResource::make($folder)->resolve($request),
                ]);
            }

            $this->rethrowAsConflict($exception);
        }

        return response()->json([
            'data' => FolderResource::make($folder)->resolve($request),
        ], $created ? 201 : 200);
    }

    public function destroy(string $id): JsonResponse
    {
        if ($this->tenantContext->id() === null) {
            throw new \LogicException('TenantContext não definido para operação de CRUD.');
        }

        /** @var Folder $record */
        $record = Folder::query()->findOrFail($id);
        Gate::authorize('delete', $record);

        $childrenCount = Folder::query()
            ->where('parent_id', $record->id)
            ->count();
        $filesCount = StoredFile::query()
            ->where('folder_id', $record->id)
            ->count();

        if ($childrenCount > 0 || $filesCount > 0) {
            throw new ConflictException(
                'Não é possível excluir a pasta enquanto houver subpastas ou arquivos ativos.',
                [
                    'dependents' => [
                        'folders' => $childrenCount,
                        'files' => $filesCount,
                    ],
                ],
            );
        }

        $before = $this->snapshot($record);

        DB::transaction(function () use ($record, $before): void {
            $record->delete();

            $this->auditService->record(
                'folders',
                (string) $record->getKey(),
                AuditAction::Delete,
                [
                    'before' => $before,
                    'after' => null,
                ],
            );
        });

        return response()->json(['data' => null]);
    }

    private function ensureTenantContext(): void
    {
        if ($this->tenantContext->id() === null) {
            throw new \LogicException('TenantContext não definido para operação de CRUD.');
        }
    }

    private function rethrowAsConflict(QueryException $exception): never
    {
        $sqlState = is_array($exception->errorInfo) && isset($exception->errorInfo[0])
            ? (string) $exception->errorInfo[0]
            : (string) $exception->getCode();
        $driverMessage = $exception->getMessage();

        if ($sqlState === '23505' || str_contains($driverMessage, 'UNIQUE constraint failed')) {
            throw new ConflictException('Já existe uma pasta com este nome ou vinculada a este módulo.');
        }

        if (
            str_starts_with($sqlState, '23')
            || str_contains($driverMessage, 'FOREIGN KEY constraint failed')
            || str_contains($driverMessage, 'CHECK constraint failed')
            || str_contains($driverMessage, 'NOT NULL constraint failed')
        ) {
            throw new ConflictException('Operação viola uma restrição de integridade dos dados.');
        }

        throw $exception;
    }

    /**
     * @return array<string, mixed>
     */
    private function snapshot(Model $model): array
    {
        $excluded = ['id', 'tenant_id', 'created_at', 'updated_at', 'deleted_at'];
        $snapshot = [];

        foreach ($model->getAttributes() as $key => $_) {
            if (in_array($key, $excluded, true)) {
                continue;
            }

            $snapshot[$key] = $model->getAttribute($key);
        }

        ksort($snapshot);

        return $snapshot;
    }
}
