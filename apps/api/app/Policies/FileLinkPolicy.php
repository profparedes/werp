<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * Política dos vínculos de arquivos a registros dos módulos: leitura autenticada
 * e escrita/remoção para admin/engineer/inspector (viewer somente leitura).
 */
final class FileLinkPolicy extends CrudPolicy
{
    public function deleteAny(User $user): bool
    {
        return $this->canWrite($user);
    }
}
