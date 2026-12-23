<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\AuditAction;
use App\Exceptions\ConflictException;
use App\Http\Controllers\Controller;
use App\Http\Requests\FileLink\DeleteFileLinkRequest;
use App\Http\Requests\FileLink\ListFileLinksRequest;
use App\Http\Requests\FileLink\StoreFileLinkRequest;
use App\Http\Resources\FileLinkResource;
use App\Models\FileLink;
use App\Models\StoredFile;
use App\Services\AuditService;
use App\Services\TenantContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

/**
 * Vínculos bidirecionais entre arquivos e registros dos 12 módulos
 * (`/api/file-links` e `GET /api/files/{id}/links`).
 */
final class FileLinkController extends Controller
{
    public function __construct(
        private readonly AuditService $auditService,
        private readonly TenantContext $tenantContext,
    ) {}

    /**
     * Lista vínculos de uma linha de módulo:
     * `GET /api/file-links?entity_type=&entity_id=`.
     */
    public function index(Request $request): JsonResponse
    {
        $this->tenantIdOrFail();
        Gate::authorize('viewAny', FileLink::class);

        /** @var array{entity_type: string, entity_id: string} $data */
        $data = app(ListFileLinksRequest::class)->validated();

        $links = FileLink::query()
            ->with('file')
            ->where('entity_type', $data['entity_type'])
            ->where('entity_id', $data['entity_id'])
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        return response()->json([
            'data' => FileLinkResource::collection($links)->resolve($request),
            'meta' => [
                'total' => $links->count(),
            ],
        ]);
    }

    /**
     * Lista os vínculos de um arquivo com metadados para "Vinculado a":
     * `GET /api/files/{id}/links`.
     */
    public function fileLinks(string $id): JsonResponse
    {
        $this->tenantIdOrFail();

        /** @var StoredFile $file */
        $file = StoredFile::query()->findOrFail($id);
        Gate::authorize('view', $file);
        Gate::authorize('viewAny', FileLink::class);

        $links = FileLink::query()
            ->where('file_id', $file->id)
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc')
            ->get();

        return response()->json([
            'data' => FileLinkResource::collection($links)->resolve(request()),
            'meta' => [
                'total' => $links->count(),
            ],
        ]);
    }

    /**
     * Cria um vínculo arquivo ↔ entidade de módulo.
     */
    public function store(Request $request): JsonResponse
    {
        $this->tenantIdOrFail();
        Gate::authorize('create', FileLink::class);

        /** @var array{file_id: string, entity_type: string, entity_id: string} $data */
        $data = app(StoreFileLinkRequest::class)->validated();
        $fileId = strtolower((string) $data['file_id']);
        $entityType = (string) $data['entity_type'];
        $entityId = strtolower((string) $data['entity_id']);

        $duplicate = FileLink::query()
            ->where('file_id', $fileId)
            ->where('entity_type', $entityType)
            ->where('entity_id', $entityId)
            ->exists();

        if ($duplicate) {
            throw new ConflictException(
                'Arquivo já está vinculado a esta entidade.',
                [
                    'file_id' => $fileId,
                    'entity_type' => $entityType,
                    'entity_id' => $entityId,
                ],
            );
        }

        try {
            $link = DB::transaction(function () use ($fileId, $entityType, $entityId): FileLink {
                /** @var FileLink $link */
                $link = new FileLink;
                $link->fill([
                    'file_id' => $fileId,
                    'entity_type' => $entityType,
                    'entity_id' => $entityId,
                ]);
                $link->save();
                $link->refresh();
                $link->load('file');

                $this->auditService->record(
                    'file_links',
                    (string) $link->getKey(),
                    AuditAction::Create,
                    [
                        'before' => null,
                        'after' => $this->snapshot($link),
                    ],
                );

                return $link;
            });
        } catch (QueryException $exception) {
            $this->rethrowAsConflict($exception);
        }

        return response()->json([
            'data' => FileLinkResource::make($link)->resolve($request),
        ], 201);
    }

    /**
     * Remove um vínculo pelo id (`DELETE /api/file-links/{id}`).
     */
    public function destroy(string $id): JsonResponse
    {
        $this->tenantIdOrFail();

        /** @var FileLink $link */
        $link = FileLink::query()->findOrFail($id);
        Gate::authorize('delete', $link);

        $this->deleteLink($link);

        return response()->json(['data' => null]);
    }

    /**
     * Remove um vínculo por chave composta:
     * `DELETE /api/file-links?fileId=&entityType=&entityId=`
     * (também aceita snake_case `file_id`/`entity_type`/`entity_id`).
     */
    public function destroyByQuery(Request $request): JsonResponse
    {
        $this->tenantIdOrFail();
        Gate::authorize('deleteAny', FileLink::class);

        /** @var array{file_id: string, entity_type: string, entity_id: string} $data */
        $data = app(DeleteFileLinkRequest::class)->validated();

        /** @var FileLink $link */
        $link = FileLink::query()
            ->where('file_id', strtolower((string) $data['file_id']))
            ->where('entity_type', (string) $data['entity_type'])
            ->where('entity_id', strtolower((string) $data['entity_id']))
            ->firstOrFail();

        Gate::authorize('delete', $link);
        $this->deleteLink($link);

        return response()->json(['data' => null]);
    }

    private function deleteLink(FileLink $link): void
    {
        $before = $this->snapshot($link);

        DB::transaction(function () use ($link, $before): void {
            $link->delete();

            $this->auditService->record(
                'file_links',
                (string) $link->getKey(),
                AuditAction::Delete,
                [
                    'before' => $before,
                    'after' => null,
                ],
            );
        });
    }

    private function tenantIdOrFail(): string
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null) {
            throw new \LogicException('TenantContext não definido para operação de vínculos.');
        }

        return $tenantId;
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

    private function rethrowAsConflict(QueryException $exception): never
    {
        $sqlState = is_array($exception->errorInfo) && isset($exception->errorInfo[0])
            ? (string) $exception->errorInfo[0]
            : (string) $exception->getCode();
        $driverMessage = $exception->getMessage();

        if ($sqlState === '23505' || str_contains($driverMessage, 'UNIQUE constraint failed')) {
            throw new ConflictException('Este arquivo já está vinculado a esta entidade.');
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
}
