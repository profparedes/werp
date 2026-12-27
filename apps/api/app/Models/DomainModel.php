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
 * Base for multi-tenant domain table models:
 * UUID, `tenant_id` tied to TenantContext, and `deleted_at` (SoftDeletes).
 *
 * Domain tables must include `deleted_at` (TIMESTAMPTZ) in their migration.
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

    /**
     * Transitional legacy columns remain hidden from audit snapshots until
     * they are removed (WERP-041), keeping audits aligned with the API.
     *
     * @return list<string>
     */
    public function auditExcludedAttributes(): array
    {
        return [];
    }
}
