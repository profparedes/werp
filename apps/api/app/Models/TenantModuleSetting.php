<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\TextArray;
use App\Models\Concerns\BelongsToTenant;
use Database\Factories\TenantModuleSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['tenant_id', 'module_key', 'is_enabled', 'hidden_columns'])]
class TenantModuleSetting extends Model
{
    /** @use HasFactory<TenantModuleSettingFactory> */
    use BelongsToTenant, HasFactory;

    public const CREATED_AT = null;

    public $incrementing = false;

    protected $primaryKey = 'tenant_id';

    protected $keyType = 'string';

    /**
     * @return BelongsTo<Tenant, $this>
     */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_enabled' => 'boolean',
            'hidden_columns' => TextArray::class,
            'updated_at' => 'datetime',
        ];
    }

    /**
     * A tabela tem PK composta (tenant_id, module_key); o Eloquent não suporta PK composta nativa,
     * então as queries de update/delete/refresh incluem ambas as colunas.
     *
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    protected function setKeysForSaveQuery($query)
    {
        return $query
            ->where('tenant_id', '=', $this->getAttribute('tenant_id'))
            ->where('module_key', '=', $this->getAttribute('module_key'));
    }

    /**
     * @param  Builder<static>  $query
     * @return Builder<static>
     */
    protected function setKeysForSelectQuery($query)
    {
        return $query
            ->where('tenant_id', '=', $this->getAttribute('tenant_id'))
            ->where('module_key', '=', $this->getAttribute('module_key'));
    }
}
