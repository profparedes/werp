<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\Inspection\StoreInspectionRequest;
use App\Http\Requests\Inspection\UpdateInspectionRequest;
use App\Http\Resources\InspectionResource;
use App\Models\Inspection;

/**
 * CRUD for the Inspections / NDT module (`/api/inspections`).
 */
final class InspectionController extends BaseCrudController
{
    protected function modelClass(): string
    {
        return Inspection::class;
    }

    protected function resourceClass(): string
    {
        return InspectionResource::class;
    }

    protected function storeRequestClass(): string
    {
        return StoreInspectionRequest::class;
    }

    protected function updateRequestClass(): string
    {
        return UpdateInspectionRequest::class;
    }

    protected function searchableColumns(): array
    {
        return ['code'];
    }

    protected function filterableColumns(): array
    {
        return [
            'joint_id' => 'joint_id',
            'inspector_id' => 'inspector_id',
            'type' => 'type',
            'result' => 'result',
        ];
    }

    protected function sortableColumns(): array
    {
        return [
            'joint_id',
            'inspector_id',
            'type',
            'code',
            'inspection_date',
            'result',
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
}
