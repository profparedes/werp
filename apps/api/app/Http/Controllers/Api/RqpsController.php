<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Exceptions\ConflictException;
use App\Http\Controllers\Api\Concerns\AppliesDateRangeFilters;
use App\Http\Requests\Rqps\StoreRqpsRequest;
use App\Http\Requests\Rqps\UpdateRqpsRequest;
use App\Http\Resources\RqpsResource;
use App\Models\Eps;
use App\Models\Rqps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * CRUD for the RQPS module (`/api/rqps`).
 */
final class RqpsController extends BaseCrudController
{
    use AppliesDateRangeFilters;

    protected function modelClass(): string
    {
        return Rqps::class;
    }

    protected function resourceClass(): string
    {
        return RqpsResource::class;
    }

    protected function storeRequestClass(): string
    {
        return StoreRqpsRequest::class;
    }

    protected function updateRequestClass(): string
    {
        return UpdateRqpsRequest::class;
    }

    protected function searchableColumns(): array
    {
        return ['code', 'title'];
    }

    protected function filterableColumns(): array
    {
        return [
            'status' => 'status',
            'process' => 'process',
            'standard' => 'standard',
        ];
    }

    protected function sortableColumns(): array
    {
        return [
            'code',
            'title',
            'process',
            'standard',
            'revision',
            'issue_date',
            'expiration_date',
            'status',
            'created_at',
            'updated_at',
        ];
    }

    protected function defaultSortColumn(): string
    {
        return 'code';
    }

    protected function defaultSortDirection(): string
    {
        return 'asc';
    }

    protected function applyFilters(Builder $query, Request $request): void
    {
        parent::applyFilters($query, $request);

        $this->applyDateRangeFilter($query, $request, 'expiration_from', 'expiration_to', 'expiration_date');
    }

    /**
     * RQPS with active (non-soft-deleted) EPS cannot be deleted.
     */
    protected function beforeDestroy(Model $record): void
    {
        $dependentCount = Eps::query()->where('rqps_id', $record->getKey())->count();

        if ($dependentCount > 0) {
            throw new ConflictException(
                'Não é possível excluir a RQPS porque existem EPS vinculadas.',
                ['dependents' => ['eps' => $dependentCount]],
            );
        }
    }
}
