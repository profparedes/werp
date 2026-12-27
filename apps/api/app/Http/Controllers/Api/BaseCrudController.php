<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Enums\AuditAction;
use App\Exceptions\ConflictException;
use App\Http\Controllers\Controller;
use App\Models\DomainModel;
use App\Services\AuditService;
use App\Services\TenantContext;
use BackedEnum;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use LogicException;

/**
 * Base CRUD controller for WERP modules.
 *
 * A module only needs to extend this class and declare its model, resource,
 * Form Requests, and allowed search/filters/sort. Index/show/store/update/
 * destroy, tenant isolation/soft delete, authorization, auditing, and the
 * standard envelope are handled here.
 *
 * Response contract:
 * - list: `{ "data": [...], "meta": { "page": int, "pageSize": int, "total": int } }`
 * - item: `{ "data": {...} }` (store returns 201; show/update 200)
 * - destroy: `{ "data": null }` (200, soft delete)
 * - errors: `{ "error": { "code", "message", "details?" } }`
 */
abstract class BaseCrudController extends Controller
{
    public const DEFAULT_PAGE_SIZE = 20;

    public const MAX_PAGE_SIZE = 100;

    public const MAX_IDS_FILTER = 100;

    public function __construct(
        protected readonly AuditService $auditService,
        protected readonly TenantContext $tenantContext,
    ) {}

    /**
     * @return class-string<Model>
     */
    abstract protected function modelClass(): string;

    /**
     * @return class-string<JsonResource>
     */
    abstract protected function resourceClass(): string;

    /**
     * @return class-string<Request>
     */
    abstract protected function storeRequestClass(): string;

    /**
     * @return class-string<Request>
     */
    abstract protected function updateRequestClass(): string;

    /**
     * Columns searched by `?search=...` (case-insensitive LIKE/ILIKE).
     *
     * @return list<string>
     */
    protected function searchableColumns(): array
    {
        return [];
    }

    /**
     * Allowed exact filters: query param => column (or list of columns).
     *
     * @return array<int|string, string>
     */
    protected function filterableColumns(): array
    {
        return [];
    }

    /**
     * Allowlisted columns for `?sort=...`.
     *
     * @return list<string>
     */
    protected function sortableColumns(): array
    {
        return ['created_at', 'updated_at'];
    }

    protected function defaultSortColumn(): string
    {
        return 'created_at';
    }

    protected function defaultSortDirection(): string
    {
        return 'desc';
    }

    protected function defaultPageSize(): int
    {
        return self::DEFAULT_PAGE_SIZE;
    }

    protected function maxPageSize(): int
    {
        return self::MAX_PAGE_SIZE;
    }

    protected function auditEntityType(): string
    {
        $modelClass = $this->modelClass();

        return (new $modelClass)->getTable();
    }

    /**
     * Validates dependents before soft delete (e.g., documents that cannot be
     * deleted while active linked records exist).
     */
    protected function beforeDestroy(Model $record): void {}

    public function index(Request $request): JsonResponse
    {
        $this->ensureTenantContext();
        Gate::authorize('viewAny', $this->modelClass());

        $query = $this->newQuery();
        $this->applyIdsFilter($query, $request);
        $this->applySearch($query, $request);
        $this->applyFilters($query, $request);
        $this->applySorting($query, $request);

        $page = $this->positiveIntQuery($request, 'page', 1);
        $pageSize = $this->positiveIntQuery($request, 'pageSize', $this->defaultPageSize());
        $pageSize = min(max(1, $this->maxPageSize()), max(1, $pageSize));

        $paginator = $query->paginate($pageSize, ['*'], 'page', $page);
        $resourceClass = $this->resourceClass();

        return response()->json([
            'data' => $resourceClass::collection($paginator->getCollection())->resolve($request),
            'meta' => [
                'page' => $paginator->currentPage(),
                'pageSize' => $paginator->perPage(),
                'total' => $paginator->total(),
            ],
        ]);
    }

    public function show(string $id): JsonResponse
    {
        $this->ensureTenantContext();
        $record = $this->findRecord($id);
        Gate::authorize('view', $record);

        return $this->itemResponse($record, request());
    }

    public function store(Request $request): JsonResponse
    {
        $this->ensureTenantContext();
        $modelClass = $this->modelClass();
        Gate::authorize('create', $modelClass);

        $formRequest = app($this->storeRequestClass());
        $data = $formRequest->validated();

        try {
            $record = DB::transaction(function () use ($modelClass, $data): Model {
                /** @var Model $record */
                $record = new $modelClass;
                $record->fill($data);
                $record->save();
                $record->refresh();

                $this->auditService->record(
                    $this->auditEntityType(),
                    (string) $record->getKey(),
                    AuditAction::Create,
                    [
                        'before' => null,
                        'after' => $this->snapshot($record),
                    ],
                );

                return $record;
            });
        } catch (QueryException $exception) {
            $this->rethrowAsConflict($exception);
        }

        return $this->itemResponse($record, $request, 201);
    }

    public function update(Request $request, string $id): JsonResponse
    {
        $this->ensureTenantContext();
        $record = $this->findRecord($id);
        Gate::authorize('update', $record);

        $formRequest = app($this->updateRequestClass());
        $data = $formRequest->validated();

        $before = $this->snapshot($record);

        try {
            $record = DB::transaction(function () use ($record, $data, $before): Model {
                $record->fill($data);
                $record->save();
                $record->refresh();

                [$diffBefore, $diffAfter] = $this->changedFields($before, $this->snapshot($record));

                $this->auditService->record(
                    $this->auditEntityType(),
                    (string) $record->getKey(),
                    AuditAction::Update,
                    [
                        'before' => $diffBefore,
                        'after' => $diffAfter,
                    ],
                );

                return $record;
            });
        } catch (QueryException $exception) {
            $this->rethrowAsConflict($exception);
        }

        return $this->itemResponse($record, $request);
    }

    public function destroy(string $id): JsonResponse
    {
        $this->ensureTenantContext();
        $record = $this->findRecord($id);
        Gate::authorize('delete', $record);
        $this->beforeDestroy($record);

        $before = $this->snapshot($record);

        try {
            DB::transaction(function () use ($record, $before): void {
                $record->delete();

                $this->auditService->record(
                    $this->auditEntityType(),
                    (string) $record->getKey(),
                    AuditAction::Delete,
                    [
                        'before' => $before,
                        'after' => null,
                    ],
                );
            });
        } catch (QueryException $exception) {
            $this->rethrowAsConflict($exception);
        }

        return response()->json(['data' => null]);
    }

    /**
     * Filters records by a list of IDs (`?ids=uuid1,uuid2` or `?ids[]=...`).
     *
     * Used by the frontend to resolve reference labels in batch without one
     * request per row. Invalid IDs are ignored (avoids PostgreSQL UUID cast
     * errors); {@see self::MAX_IDS_FILTER} caps URL/query size. Tenant isolation
     * and soft delete remain enforced by model global scopes and RLS.
     */
    protected function applyIdsFilter(Builder $query, Request $request): void
    {
        $raw = $request->query('ids');

        if ($raw === null || (is_string($raw) && trim($raw) === '') || $raw === []) {
            return;
        }

        $values = [];

        if (is_string($raw)) {
            $values = explode(',', $raw);
        } elseif (is_array($raw)) {
            foreach ($raw as $item) {
                if (is_scalar($item)) {
                    foreach (explode(',', (string) $item) as $part) {
                        $values[] = $part;
                    }
                }
            }
        }

        $ids = [];

        foreach ($values as $value) {
            $trimmed = trim((string) $value);

            if ($trimmed !== '' && Str::isUuid($trimmed)) {
                $ids[] = $trimmed;
            }
        }

        $ids = array_slice(array_values(array_unique($ids)), 0, self::MAX_IDS_FILTER);

        if ($ids === []) {
            $query->whereRaw('1 = 0');

            return;
        }

        $query->whereIn($query->getModel()->getQualifiedKeyName(), $ids);
    }

    protected function applyFilters(Builder $query, Request $request): void
    {
        foreach ($this->filterableColumns() as $param => $column) {
            if (is_int($param)) {
                $param = $column;
            }

            $value = $request->query($param);

            if (! is_scalar($value)) {
                continue;
            }

            $value = trim((string) $value);

            if ($value === '') {
                continue;
            }

            $query->where($column, $value);
        }
    }

    /**
     * @return Builder<Model>
     */
    private function newQuery(): Builder
    {
        $modelClass = $this->modelClass();

        return $modelClass::query();
    }

    private function findRecord(string $id): Model
    {
        return $this->newQuery()->findOrFail($id);
    }

    private function ensureTenantContext(): void
    {
        if ($this->tenantContext->id() === null) {
            throw new LogicException('TenantContext não definido para operação de CRUD.');
        }
    }

    private function applySearch(Builder $query, Request $request): void
    {
        $search = $request->query('search');

        if (! is_string($search)) {
            return;
        }

        $search = trim($search);

        if ($search === '') {
            return;
        }

        $columns = array_values(array_filter(
            $this->searchableColumns(),
            static fn (string $column): bool => $column !== '',
        ));

        if ($columns === []) {
            return;
        }

        $term = '%'.$search.'%';

        $query->where(function (Builder $nested) use ($columns, $term): void {
            foreach ($columns as $column) {
                $nested->orWhereLike($column, $term);
            }
        });
    }

    private function applySorting(Builder $query, Request $request): void
    {
        $sortable = array_values($this->sortableColumns());
        $defaultColumn = $this->defaultSortColumn();

        if (! in_array($defaultColumn, $sortable, true)) {
            $defaultColumn = $sortable[0] ?? 'created_at';
        }

        $sort = $request->query('sort');
        $column = is_string($sort) && in_array($sort, $sortable, true) ? $sort : $defaultColumn;

        $defaultDirection = in_array($this->defaultSortDirection(), ['asc', 'desc'], true)
            ? $this->defaultSortDirection()
            : 'desc';
        $rawDirection = $request->query('direction');
        $direction = is_string($rawDirection) ? strtolower(trim($rawDirection)) : $defaultDirection;

        if (! in_array($direction, ['asc', 'desc'], true)) {
            $direction = $defaultDirection;
        }

        $query->orderBy($column, $direction);
    }

    private function positiveIntQuery(Request $request, string $key, int $default): int
    {
        $value = $request->query($key);

        if (! is_scalar($value) || ! is_numeric($value)) {
            return $default;
        }

        $int = (int) $value;

        return $int >= 1 ? $int : $default;
    }

    /**
     * Summary of business attributes (without id/tenant/timestamps) with enums
     * and dates normalized to scalars.
     *
     * @return array<string, mixed>
     */
    private function snapshot(Model $model): array
    {
        $excluded = ['id', 'tenant_id', 'created_at', 'updated_at', 'deleted_at'];

        if ($model instanceof DomainModel) {
            $excluded = [...$excluded, ...$model->auditExcludedAttributes()];
        }

        $snapshot = [];

        foreach ($model->getAttributes() as $key => $_) {
            if (in_array($key, $excluded, true)) {
                continue;
            }

            $value = $model->getAttribute($key);
            $snapshot[$key] = match (true) {
                $value instanceof BackedEnum => $value->value,
                $value instanceof CarbonInterface => $value->format('Y-m-d'),
                default => $value,
            };
        }

        ksort($snapshot);

        return $snapshot;
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function changedFields(array $before, array $after): array
    {
        $changedBefore = [];
        $changedAfter = [];
        $keys = array_unique([...array_keys($before), ...array_keys($after)]);

        foreach ($keys as $key) {
            $old = $before[$key] ?? null;
            $new = $after[$key] ?? null;

            if ($old === $new) {
                continue;
            }

            if (array_key_exists($key, $before)) {
                $changedBefore[$key] = $old;
            }

            if (array_key_exists($key, $after)) {
                $changedAfter[$key] = $new;
            }
        }

        return [$changedBefore, $changedAfter];
    }

    private function itemResponse(Model $record, Request $request, int $status = 200): JsonResponse
    {
        $resourceClass = $this->resourceClass();
        /** @var JsonResource $resource */
        $resource = new $resourceClass($record);

        return response()->json(['data' => $resource->resolve($request)], $status);
    }

    /**
     * Converts database integrity violations (unique/FK/check/not null) into
     * `409 CONFLICT` without exposing SQL details; other errors propagate.
     */
    private function rethrowAsConflict(QueryException $exception): never
    {
        $sqlState = is_array($exception->errorInfo) && isset($exception->errorInfo[0])
            ? (string) $exception->errorInfo[0]
            : (string) $exception->getCode();
        $driverMessage = $exception->getMessage();

        if ($sqlState === '23505' || str_contains($driverMessage, 'UNIQUE constraint failed')) {
            throw new ConflictException('Já existe um registro com os valores informados.');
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
