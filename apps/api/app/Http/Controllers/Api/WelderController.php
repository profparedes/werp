<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\Welder\StoreWelderRequest;
use App\Http\Requests\Welder\UpdateWelderRequest;
use App\Http\Resources\WelderResource;
use App\Models\Welder;

/**
 * CRUD for the Welders module (`/api/welders`).
 */
final class WelderController extends BaseCrudController
{
    protected function modelClass(): string
    {
        return Welder::class;
    }

    protected function resourceClass(): string
    {
        return WelderResource::class;
    }

    protected function storeRequestClass(): string
    {
        return StoreWelderRequest::class;
    }

    protected function updateRequestClass(): string
    {
        return UpdateWelderRequest::class;
    }

    protected function searchableColumns(): array
    {
        return ['name', 'sinete'];
    }

    protected function filterableColumns(): array
    {
        return [
            'status' => 'status',
        ];
    }

    protected function sortableColumns(): array
    {
        return ['name', 'sinete', 'registration_code', 'status', 'created_at', 'updated_at'];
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
