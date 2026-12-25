<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Exceptions\ConflictException;
use App\Http\Requests\Joint\StoreJointRequest;
use App\Http\Requests\Joint\UpdateJointRequest;
use App\Http\Resources\JointResource;
use App\Models\Inspection;
use App\Models\Joint;
use Illuminate\Database\Eloquent\Model;

/**
 * CRUD for the Joints / Weld Map module (`/api/joints`).
 */
final class JointController extends BaseCrudController
{
    protected function modelClass(): string
    {
        return Joint::class;
    }

    protected function resourceClass(): string
    {
        return JointResource::class;
    }

    protected function storeRequestClass(): string
    {
        return StoreJointRequest::class;
    }

    protected function updateRequestClass(): string
    {
        return UpdateJointRequest::class;
    }

    protected function searchableColumns(): array
    {
        return ['code'];
    }

    protected function filterableColumns(): array
    {
        return [
            'project_id' => 'project_id',
            'welder_id' => 'welder_id',
            'eps_id' => 'eps_id',
            'status' => 'status',
        ];
    }

    protected function sortableColumns(): array
    {
        return [
            'project_id',
            'welder_id',
            'eps_id',
            'code',
            'joint_type',
            'position',
            'weld_date',
            'inspection_date',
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

    /**
     * Joint with active (non-soft-deleted) inspections cannot be deleted.
     */
    protected function beforeDestroy(Model $record): void
    {
        $inspectionsCount = Inspection::query()->where('joint_id', $record->getKey())->count();

        if ($inspectionsCount === 0) {
            return;
        }

        throw new ConflictException(
            'Não é possível excluir a junta porque existem inspeções vinculadas.',
            ['dependents' => ['inspections' => $inspectionsCount]],
        );
    }
}
