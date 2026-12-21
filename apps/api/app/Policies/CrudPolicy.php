<?php

declare(strict_types=1);

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Política base reutilizável para os CRUDs dos módulos.
 *
 * Regra padrão: qualquer perfil autenticado lê (viewAny/view); apenas
 * admin, engineer e inspector escrevem (create/update/delete). Módulos podem
 * sobrescrever `writableRoles()` (ou os próprios métodos da Policy) para regras
 * específicas. Todas as operações também exigem que o registro pertença ao
 * tenant do usuário autenticado.
 */
abstract class CrudPolicy
{
    /**
     * Perfis com permissão de escrita (create/update/delete).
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
