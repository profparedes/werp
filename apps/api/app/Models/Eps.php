<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DocumentStatus;
use App\Enums\WeldingProcess;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'tenant_id',
    'rqps_id',
    'code',
    'revision',
    'process',
    'description',
    'essential_parameters',
    'status',
    'notes',
])]
class Eps extends DomainModel
{
    protected $table = 'eps';

    /**
     * @return BelongsTo<Rqps, $this>
     */
    public function rqps(): BelongsTo
    {
        return $this->belongsTo(Rqps::class);
    }

    /**
     * @return HasMany<Ieis, $this>
     */
    public function ieis(): HasMany
    {
        return $this->hasMany(Ieis::class);
    }

    /**
     * @return HasMany<Joint, $this>
     */
    public function joints(): HasMany
    {
        return $this->hasMany(Joint::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'process' => WeldingProcess::class,
            'status' => DocumentStatus::class,
        ];
    }
}
