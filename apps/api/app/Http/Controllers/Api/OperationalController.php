<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\Operational\StoreOperationalRequest;
use App\Http\Requests\Operational\UpdateOperationalRequest;
use App\Http\Resources\OperationalResource;
use App\Models\Operational;

/**
 * CRUD for the Operational module (`/api/operational`).
 */
final class OperationalController extends BaseCrudController
{
    protected function modelClass(): string
    {
        return Operational::class;
    }

    protected function resourceClass(): string
    {
        return OperationalResource::class;
    }

    protected function storeRequestClass(): string
    {
        return StoreOperationalRequest::class;
    }

    protected function updateRequestClass(): string
    {
        return UpdateOperationalRequest::class;
    }

    protected function searchableColumns(): array
    {
        return ['name', 'function', 'registration_code'];
    }

    protected function filterableColumns(): array
    {
        return [
            'status' => 'status',
        ];
    }

    protected function sortableColumns(): array
    {
        return ['name', 'function', 'registration_code', 'status', 'created_at', 'updated_at'];
    }

    protected function defaultSortColumn(): string
    {
        return 'name';
    }

    protected function defaultSortDirection(): string
    {
        return 'asc';
    }
}
