<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\Ieis\StoreIeisRequest;
use App\Http\Requests\Ieis\UpdateIeisRequest;
use App\Http\Resources\IeisResource;
use App\Models\Ieis;

/**
 * CRUD for the IEIS module (`/api/ieis`).
 */
final class IeisController extends BaseCrudController
{
    protected function modelClass(): string
    {
        return Ieis::class;
    }

    protected function resourceClass(): string
    {
        return IeisResource::class;
    }

    protected function storeRequestClass(): string
    {
        return StoreIeisRequest::class;
    }

    protected function updateRequestClass(): string
    {
        return UpdateIeisRequest::class;
    }

    protected function searchableColumns(): array
    {
        return ['code', 'description'];
    }

    protected function filterableColumns(): array
    {
        return [
            'eps_id' => 'eps_id',
            'project_id' => 'project_id',
            'status' => 'status',
        ];
    }

    protected function sortableColumns(): array
    {
        return [
            'eps_id',
            'project_id',
            'code',
            'revision',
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
}
