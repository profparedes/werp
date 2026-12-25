<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\User;

/**
 * Policy for links between files and module records: authenticated read and
 * write/removal for admin/engineer/inspector (viewer read-only).
 */
final class FileLinkPolicy extends CrudPolicy
{
    public function deleteAny(User $user): bool
    {
        return $this->canWrite($user);
    }
}
