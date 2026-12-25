<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Reusable base policy for module CRUDs.
 *
 * Default rule: any authenticated role reads (viewAny/view); only admin,
 * engineer, and inspector write (create/update/delete). Modules may override
 * `writableRoles()` (or individual policy methods) for specific rules.
 * All operations also require the record to belong to the authenticated
 * user's tenant.
 */
abstract class CrudPolicy
{
    /**
     * Roles allowed to write (create/update/delete).
     *
     * @return list<UserRole>
     */
    protected function writableRoles(): array
    {
        return [UserRole::Admin, UserRole::Engineer, UserRole::Inspector];
    }

    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Model $model): bool
    {
        return $this->sameTenant($user, $model);
    }

    public function create(User $user): bool
    {
        return $this->canWrite($user);
    }

    public function update(User $user, Model $model): bool
    {
        return $this->canWrite($user) && $this->sameTenant($user, $model);
    }

    public function delete(User $user, Model $model): bool
    {
        return $this->canWrite($user) && $this->sameTenant($user, $model);
    }

    protected function canWrite(User $user): bool
    {
        return in_array($user->role, $this->writableRoles(), true);
    }

    protected function sameTenant(User $user, Model $model): bool
    {
        return (string) $model->getAttribute('tenant_id') === (string) $user->tenant_id;
    }
}
