<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Resolve o usuário para login antes de existir `TenantContext`.
 *
 * No PostgreSQL usa a função SECURITY DEFINER `werp_auth_lookup_user` (WERP-004);
 * no SQLite (testes) faz a consulta equivalente ignorando o escopo de tenant.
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
