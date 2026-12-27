<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Exceptions\ConflictException;
use App\Http\Controllers\Api\Concerns\AppliesDateRangeFilters;
use App\Http\Requests\Rqs\StoreRqsRequest;
use App\Http\Requests\Rqs\UpdateRqsRequest;
use App\Http\Resources\RqsResource;
use App\Models\Joint;
use App\Models\Rqs;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * CRUD for the RQS module (`/api/rqs`).
 */
final class RqsController extends BaseCrudController
{
    use AppliesDateRangeFilters;

    protected function modelClass(): string
    {
        return Rqs::class;
    }

    protected function resourceClass(): string
    {
        return RqsResource::class;
    }

    protected function storeRequestClass(): string
    {
        return StoreRqsRequest::class;
    }

    protected function updateRequestClass(): string
    {
        return UpdateRqsRequest::class;
    }

    protected function searchableColumns(): array
    {
        return ['code', 'welder_name', 'sinete'];
    }

    protected function filterableColumns(): array
    {
        return [
            'status' => 'status',
            'process' => 'process',
            'standard' => 'standard',
            'position' => 'position',
        ];
    }

    protected function sortableColumns(): array
    {
        return [
            'welder_name',
            'sinete',
            'code',
            'process',
            'standard',
            'position',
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
     * RQS with active (non-soft-deleted) joints cannot be deleted.
     */
    protected function beforeDestroy(Model $record): void
    {
        $jointsCount = Joint::query()->where('rqs_id', $record->getKey())->count();

        if ($jointsCount === 0) {
            return;
        }

        throw new ConflictException(
            'Não é possível excluir a RQS porque existem juntas vinculadas.',
            ['dependents' => ['joints' => $jointsCount]],
        );
    }
}
