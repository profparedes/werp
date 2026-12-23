<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Mantém o tenant atual da requisição/job e sincroniza o contexto no PostgreSQL
 * (`app.current_tenant_id`) usado pelas policies de RLS.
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
     * Executa o callback dentro de uma transação com o tenant informado aplicado
     * localmente (`set_config(..., true)`) e restaura o contexto anterior ao final.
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

                    // No PostgreSQL o `set_config(..., true)` é local à transação
                    // e expira no commit/rollback do nível mais externo. Só é
                    // necessário limpar explicitamente se ainda houver uma
                    // transação externa (ex.: `run()` aninhado em outra transação).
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
