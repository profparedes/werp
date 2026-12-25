<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Exceptions\ConflictException;
use App\Http\Requests\Eps\StoreEpsRequest;
use App\Http\Requests\Eps\UpdateEpsRequest;
use App\Http\Resources\EpsResource;
use App\Models\Eps;
use App\Models\Ieis;
use App\Models\Joint;
use Illuminate\Database\Eloquent\Model;

/**
 * CRUD for the EPS module (`/api/eps`).
 */
final class EpsController extends BaseCrudController
{
    protected function modelClass(): string
    {
        return Eps::class;
    }

    protected function resourceClass(): string
    {
        return EpsResource::class;
    }

    protected function storeRequestClass(): string
    {
        return StoreEpsRequest::class;
    }

    protected function updateRequestClass(): string
    {
        return UpdateEpsRequest::class;
    }

    protected function searchableColumns(): array
    {
        return ['code', 'description'];
    }

    protected function filterableColumns(): array
    {
        return [
            'rqps_id' => 'rqps_id',
            'status' => 'status',
            'process' => 'process',
        ];
    }

    protected function sortableColumns(): array
    {
        return [
            'rqps_id',
            'code',
            'revision',
            'process',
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
     * EPS with active (non-soft-deleted) IEIS or joints cannot be deleted.
     */
    protected function beforeDestroy(Model $record): void
    {
        $ieisCount = Ieis::query()->where('eps_id', $record->getKey())->count();
        $jointsCount = Joint::query()->where('eps_id', $record->getKey())->count();

        if ($ieisCount === 0 && $jointsCount === 0) {
            return;
        }

        $message = match (true) {
            $ieisCount > 0 && $jointsCount > 0 => 'Não é possível excluir a EPS porque existem IEIS e juntas vinculadas.',
            $ieisCount > 0 => 'Não é possível excluir a EPS porque existem IEIS vinculadas.',
            default => 'Não é possível excluir a EPS porque existem juntas vinculadas.',
        };

        $dependents = array_filter([
            'ieis' => $ieisCount,
            'joints' => $jointsCount,
        ], static fn (int $count): bool => $count > 0);

        throw new ConflictException($message, ['dependents' => $dependents]);
    }
}
