<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\StorageQuotaExceededException;
use App\Models\Tenant;

/**
 * Regras de cota de armazenamento do tenant (`storage_used_bytes` ×
 * `storage_limit_bytes`).
 *
 * A checagem de upload é feita antes de emitir a URL assinada e novamente na
 * confirmação, sempre dentro de transação com lock do tenant (`lockForUpdate`)
 * para serializar uploads/exclusões concorrentes. O contador nunca fica
 * negativo.
 */
final class StorageQuotaService
{
    public function tenant(string $tenantId, bool $lockForUpdate = false): Tenant
    {
        $query = Tenant::query()->whereKey($tenantId);

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        /** @var Tenant $tenant */
        $tenant = $query->firstOrFail();

        return $tenant;
    }

    /**
     * Valida `storage_used_bytes + requestedBytes <= storage_limit_bytes`.
     *
     * @throws StorageQuotaExceededException
     */
    public function assertCanStore(Tenant $tenant, int $requestedBytes): void
    {
        $usedBytes = max(0, (int) $tenant->storage_used_bytes);
        $limitBytes = max(0, (int) $tenant->storage_limit_bytes);
        $requestedBytes = max(0, $requestedBytes);

        if ($usedBytes + $requestedBytes > $limitBytes) {
            throw new StorageQuotaExceededException($usedBytes, $requestedBytes, $limitBytes);
        }
    }

    public function addUsage(Tenant $tenant, int $bytes): void
    {
        $tenant->storage_used_bytes = max(0, (int) $tenant->storage_used_bytes) + max(0, $bytes);
        $tenant->save();
    }

    public function subtractUsage(Tenant $tenant, int $bytes): void
    {
        $tenant->storage_used_bytes = max(
            0,
            max(0, (int) $tenant->storage_used_bytes) - max(0, $bytes),
        );
        $tenant->save();
    }
}
