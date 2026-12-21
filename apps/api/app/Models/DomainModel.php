<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * Base para models de tabelas de domínio multi-tenant:
 * UUID, `tenant_id` vinculado ao TenantContext e `deleted_at` (SoftDeletes).
 *
 * Tabelas de domínio devem incluir `deleted_at` (TIMESTAMPTZ) na migration.
 */
abstract class DomainModel extends Model
{
    use BelongsToTenant, HasFactory, HasUuids, SoftDeletes;

    public $incrementing = false;

    protected $keyType = 'string';

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }
}
