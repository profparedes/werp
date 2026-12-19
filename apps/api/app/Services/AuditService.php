<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\AuditAction;
use App\Models\AuditLog;
use Illuminate\Support\Facades\Auth;
use LogicException;

/**
 * Gravação explícita de eventos em `audit_log` usando o tenant e o usuário atuais.
 *
 * Use sempre dentro de um contexto de tenant (`TenantContext::set()` em request
 * autenticada ou `TenantContext::run()` em jobs/seeders).
 */
final class AuditService
{
    public function __construct(private readonly TenantContext $tenantContext) {}

    /**
     * @param  array<string, mixed>|null  $diff
     */
    public function record(
        string $entityType,
        ?string $entityId,
        AuditAction|string $action,
        ?array $diff = null,
    ): AuditLog {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null) {
            throw new LogicException(
                'TenantContext não definido; use TenantContext::set() ou TenantContext::run() antes de registrar auditoria.'
            );
        }

        $actionValue = $action instanceof AuditAction ? $action : AuditAction::from($action);
        $userId = Auth::id();

        return AuditLog::create([
            'tenant_id' => $tenantId,
            'user_id' => $userId !== null ? (string) $userId : null,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'action' => $actionValue,
            'diff' => $diff,
        ]);
    }
}
