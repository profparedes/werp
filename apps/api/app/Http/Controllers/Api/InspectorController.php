<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\AppliesDateRangeFilters;
use App\Http\Requests\Inspector\StoreInspectorRequest;
use App\Http\Requests\Inspector\UpdateInspectorRequest;
use App\Http\Resources\InspectorResource;
use App\Models\Inspector;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * CRUD for the Inspectors module (`/api/inspectors`).
 */
final class InspectorController extends BaseCrudController
{
    use AppliesDateRangeFilters;

    protected function modelClass(): string
    {
        return Inspector::class;
    }

    protected function resourceClass(): string
    {
        return InspectorResource::class;
    }

    protected function storeRequestClass(): string
    {
        return StoreInspectorRequest::class;
    }

    protected function updateRequestClass(): string
    {
        return UpdateInspectorRequest::class;
    }

    protected function searchableColumns(): array
    {
        return ['name', 'registration_code'];
    }

    protected function filterableColumns(): array
    {
        return [
            'status' => 'status',
            'certification_level' => 'certification_level',
            'modality' => 'modality',
        ];
    }

    protected function sortableColumns(): array
    {
        return [
            'name',
            'certification_level',
            'modality',
            'registration_code',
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
