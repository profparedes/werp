<?php

declare(strict_types=1);

namespace Tests\Support\Crud;

use App\Enums\UserRole;
use App\Policies\CrudPolicy;

final class TestAdminOnlyProjectPolicy extends CrudPolicy
{
    protected function writableRoles(): array
    {
        return [UserRole::Admin];
    }
}
