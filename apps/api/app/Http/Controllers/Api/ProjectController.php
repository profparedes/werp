<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Http\Requests\Project\StoreProjectRequest;
use App\Http\Requests\Project\UpdateProjectRequest;
use App\Http\Resources\ProjectResource;
use App\Models\Project;

/**
 * CRUD for the Projects/WO module (`/api/projects`).
 */
final class ProjectController extends BaseCrudController
{
    protected function modelClass(): string
    {
        return Project::class;
    }

    protected function resourceClass(): string
    {
        return ProjectResource::class;
    }

    protected function storeRequestClass(): string
    {
        return StoreProjectRequest::class;
    }

    protected function updateRequestClass(): string
    {
        return UpdateProjectRequest::class;
    }

    protected function searchableColumns(): array
    {
        return ['code', 'name'];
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
