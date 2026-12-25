<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Holds the current tenant for a request/job and syncs it to PostgreSQL
 * (`app.current_tenant_id`) for RLS policies.
 */
final class TenantContext
{
    private ?string $tenantId = null;

    public function set(string $tenantId): void
    {
        $tenantId = trim($tenantId);

        if ($tenantId === '') {
            throw new InvalidArgumentException('O id do tenant não pode ser vazio.');
        }

        $this->tenantId = $tenantId;
        $this->applyToDatabase();
    }

    public function id(): ?string
    {
        return $this->tenantId;
    }

    public function clear(): void
    {
        $this->tenantId = null;
        $this->applyToDatabase();
    }

    /**
     * Runs the callback inside a transaction with the given tenant applied
     * locally (`set_config(..., true)`) and restores the previous context
     * afterward.
     *
     * @template T
     *
     * @param  callable(TenantContext): T  $callback
     * @return T
     */
    public function run(string $tenantId, callable $callback): mixed
    {
        $previous = $this->tenantId;

        return DB::transaction(function () use ($tenantId, $callback, $previous): mixed {
            $this->set($tenantId);

            try {
                return $callback($this);
            } finally {
                if ($previous !== null) {
                    $this->set($previous);
                } else {
                    $this->tenantId = null;

                    // In PostgreSQL, `set_config(..., true)` is transaction-local
                    // and expires on commit/rollback of the outermost level. It
                    // only needs explicit clearing when an outer transaction is
                    // still active (e.g. `run()` nested inside another transaction).
                    if (DB::transactionLevel() > 1) {
                        $this->applyToDatabase();
                    }
                }
            }
        });
    }

    private function applyToDatabase(): void
    {
        if (! $this->isPostgres()) {
            return;
        }

        DB::statement("select set_config('app.current_tenant_id', ?, true)", [$this->tenantId ?? '']);
    }

    private function isPostgres(): bool
    {
        return DB::connection()->getDriverName() === 'pgsql';
    }
}
