<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Services\TenantContext;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Isola os models de domínio pelo tenant atual do `TenantContext`:
 * - global scope `tenant` filtra consultas por `tenant_id`;
 * - em criações, preenche `tenant_id` automaticamente quando houver contexto.
 *
 * Escape explícito (apenas jobs/seeders/administração controlada):
 * `Model::withoutGlobalScope('tenant')->...` (preferir `TenantContext::run()`).
 */
trait BelongsToTenant
{
    public static function bootBelongsToTenant(): void
    {
        static::addGlobalScope('tenant', function (Builder $builder): void {
            $tenantId = app(TenantContext::class)->id();

            if ($tenantId !== null) {
                $builder->where($builder->qualifyColumn('tenant_id'), $tenantId);
            }
        });

        static::creating(function (Model $model): void {
            if ($model->getAttribute('tenant_id') !== null) {
                return;
            }

            $tenantId = app(TenantContext::class)->id();

            if ($tenantId !== null) {
                $model->setAttribute('tenant_id', $tenantId);
            }
        });
    }
}
