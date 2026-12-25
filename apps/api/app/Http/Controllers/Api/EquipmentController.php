<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Api\Concerns\AppliesDateRangeFilters;
use App\Http\Requests\Equipment\StoreEquipmentRequest;
use App\Http\Requests\Equipment\UpdateEquipmentRequest;
use App\Http\Resources\EquipmentResource;
use App\Models\Equipment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * CRUD for the Equipment module (`/api/equipments`).
 */
final class EquipmentController extends BaseCrudController
{
    use AppliesDateRangeFilters;

    protected function modelClass(): string
    {
        return Equipment::class;
    }

    protected function resourceClass(): string
    {
        return EquipmentResource::class;
    }

    protected function storeRequestClass(): string
    {
        return StoreEquipmentRequest::class;
    }

    protected function updateRequestClass(): string
    {
        return UpdateEquipmentRequest::class;
    }

    protected function searchableColumns(): array
    {
        return ['name', 'serial_number', 'manufacturer', 'model'];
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
            'serial_number',
            'manufacturer',
            'model',
            'last_calibration_date',
            'calibration_expiration_date',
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

        $this->applyDateRangeFilter(
            $query,
            $request,
            'calibration_expiration_from',
            'calibration_expiration_to',
            'calibration_expiration_date',
        );
    }
}
