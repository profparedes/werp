<?php

declare(strict_types=1);

namespace Tests\Support\Crud;

use App\Http\Controllers\Api\BaseCrudController;
use App\Models\Project;

class TestProjectController extends BaseCrudController
{
    protected function modelClass(): string
    {
        return Project::class;
    }

    protected function resourceClass(): string
    {
        return TestProjectResource::class;
    }

    protected function storeRequestClass(): string
    {
        return TestStoreProjectRequest::class;
    }

    protected function updateRequestClass(): string
    {
        return TestUpdateProjectRequest::class;
    }

    protected function searchableColumns(): array
    {
        return ['code', 'name', 'description'];
    }

    protected function filterableColumns(): array
    {
        return [
            'status' => 'status',
            'company_id' => 'company_id',
        ];
    }

    protected function sortableColumns(): array
    {
        return ['code', 'name', 'status', 'start_date', 'end_date', 'created_at', 'updated_at'];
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
