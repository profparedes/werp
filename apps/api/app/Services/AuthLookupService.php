<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Resolves a user for login before a `TenantContext` exists.
 *
 * On PostgreSQL it uses the SECURITY DEFINER function `werp_auth_lookup_user`;
 * on SQLite (tests) it runs the equivalent query ignoring tenant scope.
 */
final class AuthLookupService
{
    public function findByEmail(string $email): ?object
    {
        if (DB::connection()->getDriverName() === 'pgsql') {
            return DB::selectOne(
                'select * from werp_auth_lookup_user(?)',
                [$email],
            );
        }

        return DB::table('users')
            ->select(['id', 'tenant_id', 'name', 'email', 'password', 'role', 'is_active'])
            ->whereRaw('lower(email) = lower(trim(?))', [$email])
            ->first();
    }
}
