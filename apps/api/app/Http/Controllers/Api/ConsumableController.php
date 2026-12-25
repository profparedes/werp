<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\AppliesDateRangeFilters;
use App\Http\Requests\Consumable\StoreConsumableRequest;
use App\Http\Requests\Consumable\UpdateConsumableRequest;
use App\Http\Resources\ConsumableResource;
use App\Models\Consumable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * CRUD for the Consumables module (`/api/consumables`).
 */
final class ConsumableController extends BaseCrudController
{
    use AppliesDateRangeFilters;

    protected function modelClass(): string
    {
        return Consumable::class;
    }

    protected function resourceClass(): string
    {
        return ConsumableResource::class;
    }

    protected function storeRequestClass(): string
    {
        return StoreConsumableRequest::class;
    }

    protected function updateRequestClass(): string
    {
        return UpdateConsumableRequest::class;
    }

    protected function searchableColumns(): array
    {
        return ['name', 'aws_classification', 'batch_number', 'certificate_number'];
    }

    protected function filterableColumns(): array
    {
        return [
            'status' => 'status',
            'type' => 'type',
        ];
    }

    protected function sortableColumns(): array
    {
        return [
            'name',
            'type',
            'aws_classification',
            'batch_number',
            'certificate_number',
            'expiration_date',
            'status',
            'created_at',
            'updated_at',
        ];
    }

    protected function defaultSortColumn(): string
    {
        return 'name';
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
}
