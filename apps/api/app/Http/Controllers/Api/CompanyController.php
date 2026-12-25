<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\Company\StoreCompanyRequest;
use App\Http\Requests\Company\UpdateCompanyRequest;
use App\Http\Resources\CompanyResource;
use App\Models\Company;

/**
 * CRUD for the Companies module (`/api/companies`).
 */
final class CompanyController extends BaseCrudController
{
    protected function modelClass(): string
    {
        return Company::class;
    }

    protected function resourceClass(): string
    {
        return CompanyResource::class;
    }

    protected function storeRequestClass(): string
    {
        return StoreCompanyRequest::class;
    }

    protected function updateRequestClass(): string
    {
        return UpdateCompanyRequest::class;
    }

    protected function searchableColumns(): array
    {
        return ['name', 'document'];
    }

    protected function filterableColumns(): array
    {
        return [
            'type' => 'type',
        ];
    }

    protected function sortableColumns(): array
    {
        return ['name', 'type', 'document', 'created_at', 'updated_at'];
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
