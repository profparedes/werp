<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\AuditAction;
use App\Exceptions\ConflictException;
use App\Http\Requests\Folder\StoreFolderRequest;
use App\Http\Requests\Folder\UpdateFolderRequest;
use App\Http\Resources\FolderResource;
use App\Models\Folder;
use App\Models\StoredFile;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Pastas da Central de Arquivos (`/api/folders`).
 *
 * `GET /api/folders` retorna uma lista plana (não paginada) de todas as
 * pastas do tenant, ordenada por nome; o front monta a árvore usando
 * `parent_id`. A exclusão é bloqueada (`409`) quando a pasta possui subpastas
 * ou arquivos ativos (não soft-deleted).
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
