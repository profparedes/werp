<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\AuditAction;
use App\Exceptions\ConflictException;
use App\Http\Requests\File\CreateUploadUrlRequest;
use App\Http\Requests\File\StoreFileRequest;
use App\Http\Requests\File\UpdateFileRequest;
use App\Http\Resources\FileLinkResource;
use App\Http\Resources\FileResource;
use App\Models\FileLink;
use App\Models\StoredFile;
use App\Services\AuditService;
use App\Services\StorageQuotaService;
use App\Services\StorageService;
use App\Services\TenantContext;
use App\Support\Files\StorageKey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Arquivos da Central de Arquivos (`/api/files`).
 *
 * Fluxo de upload: `POST /api/files/upload-url` valida a cota do tenant, gera
 * `file_id`/`storage_key` e a URL assinada; após o PUT direto no Storage,
 * `POST /api/files` confirma os metadados, valida objeto/tamanho e a cota sob
 * lock do tenant, cria a linha e incrementa `storage_used_bytes`. A exclusão é
 * bloqueada (`409`) quando há vínculos ativos; sem vínculos faz soft delete,
 * debita a cota e remove o objeto do Storage (falha na remoção é logada sem
 * desfazer o soft delete).
 */
final class FileController extends BaseCrudController
{
    public function __construct(
        AuditService $auditService,
        TenantContext $tenantContext,
        private readonly StorageService $storageService,
        private readonly StorageQuotaService $quotaService,
    ) {
        parent::__construct($auditService, $tenantContext);
    }

    protected function modelClass(): string
    {
        return StoredFile::class;
    }

    protected function resourceClass(): string
    {
        return FileResource::class;
    }

    protected function storeRequestClass(): string
    {
        return StoreFileRequest::class;
    }

    protected function updateRequestClass(): string
    {
        return UpdateFileRequest::class;
    }

    protected function searchableColumns(): array
    {
        return ['name'];
    }

    protected function sortableColumns(): array
    {
        return ['name', 'size_bytes', 'created_at', 'updated_at'];
    }

    protected function defaultSortColumn(): string
    {
        return 'created_at';
    }

    protected function defaultSortDirection(): string
    {
        return 'desc';
    }

    protected function applyFilters(Builder $query, Request $request): void
    {
        $folderId = $request->query('folder_id');

        if (is_string($folderId)) {
            $folderId = trim($folderId);

            if ($folderId !== '') {
                $normalized = strtolower($folderId);

                if ($normalized === 'root' || $normalized === 'null') {
                    $query->whereNull('folder_id');
                } elseif (Str::isUuid($folderId)) {
                    $query->where('folder_id', $normalized);
                } else {
                    $query->whereRaw('1 = 0');
                }
            }
        }

        $mimeType = $request->query('mime_type');

        if (is_string($mimeType)) {
            $normalizedMime = strtolower(trim(explode(';', $mimeType, 2)[0]));

            if ($normalizedMime !== '') {
                $query->where('mime_type', $normalizedMime);
            }
        }
    }

    /**
     * Valida a cota e gera `file_id`, `storage_key` e URL assinada de upload
     * direto (`PUT`). A cota é revalidada na confirmação sob lock do tenant.
     */
    public function uploadUrl(Request $request): JsonResponse
    {
        $tenantId = $this->tenantIdOrFail();
        Gate::authorize('create', StoredFile::class);

        /** @var array{name: string, mime_type: string, size_bytes: int|string} $data */
        $data = app(CreateUploadUrlRequest::class)->validated();
        $mimeType = (string) $data['mime_type'];
        $sizeBytes = (int) $data['size_bytes'];

        $this->quotaService->assertCanStore(
            $this->quotaService->tenant($tenantId),
            $sizeBytes,
        );

        $fileId = strtolower((string) Str::uuid());
        $storageKey = StorageKey::generateWithId($tenantId, $fileId, $mimeType);
        $upload = $this->storageService->createUploadUrl($storageKey, $mimeType, $sizeBytes);

        return response()->json([
            'data' => [
                'file_id' => $fileId,
                'storage_key' => $storageKey,
                'name' => (string) $data['name'],
                'mime_type' => $mimeType,
                'size_bytes' => $sizeBytes,
                'url' => $upload['url'],
                'method' => $upload['method'],
                'headers' => $upload['headers'],
                'expires_in' => $upload['expires_in'],
                'expires_at' => $upload['expires_at'],
                'max_size_bytes' => $upload['max_size_bytes'],
            ],
        ]);
    }

    /**
     * Confirma os metadados após upload direto no Storage.
     */
    public function store(Request $request): JsonResponse
    {
        $tenantId = $this->tenantIdOrFail();
        Gate::authorize('create', StoredFile::class);

        /** @var array{file_id: string, storage_key: string, name: string, folder_id?: string|null, mime_type: string, size_bytes: int|string} $data */
        $data = app(StoreFileRequest::class)->validated();
        $fileId = strtolower((string) $data['file_id']);
        $storageKey = (string) $data['storage_key'];
        $sizeBytes = (int) $data['size_bytes'];

        $duplicate = StoredFile::withoutGlobalScope('tenant')
            ->withTrashed()
            ->where(function (Builder $query) use ($fileId, $storageKey): void {
                $query->where('id', $fileId)
                    ->orWhere('storage_key', $storageKey);
            })
            ->exists();

        if ($duplicate) {
            throw new ConflictException('Um arquivo com este file_id ou storage_key já existe.');
        }

        $object = $this->storageService->headObject($storageKey);

        if ($object === null) {
            throw ValidationException::withMessages([
                'storage_key' => ['O arquivo não foi encontrado no Storage. Envie o binário antes de confirmar.'],
            ]);
        }

        if ((int) $object['size_bytes'] !== $sizeBytes) {
            throw ValidationException::withMessages([
                'size_bytes' => [
                    sprintf(
                        'O tamanho informado (%d bytes) não corresponde ao arquivo enviado (%d bytes).',
                        $sizeBytes,
                        (int) $object['size_bytes'],
                    ),
                ],
            ]);
        }

        try {
            $file = DB::transaction(function () use ($data, $tenantId, $fileId, $storageKey, $sizeBytes): StoredFile {
                $tenant = $this->quotaService->tenant($tenantId, lockForUpdate: true);

                $this->quotaService->assertCanStore($tenant, $sizeBytes);

                /** @var StoredFile $file */
                $file = new StoredFile;
                $file->id = $fileId;
                $file->fill([
                    'tenant_id' => $tenantId,
                    'folder_id' => $data['folder_id'] ?? null,
                    'name' => (string) $data['name'],
                    'storage_key' => $storageKey,
                    'mime_type' => (string) $data['mime_type'],
                    'size_bytes' => $sizeBytes,
                    'uploaded_by' => Auth::id(),
                ]);
                $file->save();
                $file->refresh();

                $this->quotaService->addUsage($tenant, $sizeBytes);

                $this->auditService->record(
                    'files',
                    (string) $file->getKey(),
                    AuditAction::Create,
                    [
                        'before' => null,
                        'after' => $this->snapshot($file),
                    ],
                );

                return $file;
            });
        } catch (QueryException $exception) {
            $this->rethrowAsConflict($exception);
        }

        return response()->json([
            'data' => FileResource::make($file)->resolve($request),
        ], 201);
    }

    /**
     * URL assinada temporária de visualização/download (padrão 15 min).
     */
    public function url(string $id): JsonResponse
    {
        $this->tenantIdOrFail();

        /** @var StoredFile $file */
        $file = StoredFile::query()->findOrFail($id);
        Gate::authorize('view', $file);

        $signed = $this->storageService->createDownloadUrl($file->storage_key);

        return response()->json([
            'data' => [
                'url' => $signed['url'],
                'expires_in' => $signed['expires_in'],
                'expires_at' => $signed['expires_at'],
                'file' => FileResource::make($file)->resolve(request()),
            ],
        ]);
    }

    /**
     * Política de exclusão: bloqueia com `409` enquanto existirem vínculos
     * ativos (retornando a contagem e os vínculos para a UI). Sem vínculos,
     * em transação com lock do tenant, faz soft delete, debita a cota e
     * audita; após o commit remove o objeto do Storage. Se a remoção física
     * falhar, registra log e mantém o soft delete/cota consistentes.
     */
    public function destroy(string $id): JsonResponse
    {
        $this->tenantIdOrFail();

        /** @var StoredFile $record */
        $record = StoredFile::query()->findOrFail($id);
        Gate::authorize('delete', $record);

        try {
            $deleted = DB::transaction(function () use ($record): StoredFile {
                $tenant = $this->quotaService->tenant((string) $record->tenant_id, lockForUpdate: true);

                // Relê o arquivo sob lock dentro da transação: duas exclusões
                // concorrentes não podem debitar a cota duas vezes; a segunda
                // encontra o registro já soft-deleted e responde 404.
                /** @var StoredFile $locked */
                $locked = StoredFile::query()
                    ->whereKey($record->getKey())
                    ->lockForUpdate()
                    ->firstOrFail();

                $before = $this->snapshot($locked);

                $links = FileLink::query()
                    ->where('file_id', $locked->id)
                    ->orderBy('created_at', 'desc')
                    ->orderBy('id', 'desc')
                    ->get();

                if ($links->isNotEmpty()) {
                    throw new ConflictException(
                        'Não é possível excluir o arquivo enquanto houver vínculos ativos. Remova os vínculos na seção "Vinculado a" antes de excluir.',
                        [
                            'dependents' => [
                                'file_links' => $links->count(),
                            ],
                            'links' => FileLinkResource::collection($links)->resolve(request()),
                        ],
                    );
                }

                $locked->delete();

                $this->quotaService->subtractUsage($tenant, (int) $locked->size_bytes);

                $this->auditService->record(
                    'files',
                    (string) $locked->getKey(),
                    AuditAction::Delete,
                    [
                        'before' => $before,
                        'after' => null,
                    ],
                );

                return $locked;
            });
        } catch (QueryException $exception) {
            $this->rethrowAsConflict($exception);
        }

        $this->deleteStorageObject($deleted);

        return response()->json(['data' => null]);
    }

    /**
     * Remove o objeto do bucket após o commit do soft delete. Falhas (retorno
     * falso ou exceção do driver) são apenas logadas: o registro já está
     * soft-deleted e a cota já foi debitada, evitando inconsistência no banco;
     * o objeto remanescente fica como órfão para limpeza futura.
     */
    private function deleteStorageObject(StoredFile $record): void
    {
        try {
            $removed = $this->storageService->deleteObject($record->storage_key);

            if (! $removed) {
                Log::warning('Falha ao remover objeto do Storage após excluir arquivo.', [
                    'file_id' => (string) $record->id,
                    'tenant_id' => (string) $record->tenant_id,
                    'storage_key' => (string) $record->storage_key,
                    'reason' => 'delete_returned_false',
                ]);
            }
        } catch (Throwable $exception) {
            Log::warning('Falha ao remover objeto do Storage após excluir arquivo.', [
                'file_id' => (string) $record->id,
                'tenant_id' => (string) $record->tenant_id,
                'storage_key' => (string) $record->storage_key,
                'reason' => $exception->getMessage(),
            ]);
        }
    }

    private function tenantIdOrFail(): string
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null) {
            throw new \LogicException('TenantContext não definido para operação de CRUD.');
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
            throw new ConflictException('Já existe um arquivo com os valores informados.');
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
