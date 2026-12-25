<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\StorageQuotaExceededException;
use App\Models\Tenant;

/**
 * Tenant storage quota rules based on `storage_used_bytes` and
 * `storage_limit_bytes`.
 *
 * Upload checks run before issuing the signed URL and again on confirmation,
 * always inside a transaction with a tenant row lock (`lockForUpdate`) to
 * serialize concurrent uploads/deletions. The counter never becomes negative.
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
     * Validates `storage_used_bytes + requestedBytes <= storage_limit_bytes`.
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
