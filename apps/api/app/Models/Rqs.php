<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\RqsStatus;
use App\Enums\WeldingPosition;
use App\Enums\WeldingProcess;
use App\Enums\WeldingStandard;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'tenant_id',
    'welder_id',
    'welder_name',
    'sinete',
    'code',
    'process',
    'standard',
    'position',
    'thickness_range',
    'diameter_range',
    'issue_date',
    'expiration_date',
    'status',
    'notes',
])]
class Rqs extends DomainModel
{
    protected $table = 'rqs';

    /**
     * @return BelongsTo<Welder, $this>
     */
    public function welder(): BelongsTo
    {
        return $this->belongsTo(Welder::class);
    }

    /**
     * @return HasMany<Joint, $this>
     */
    public function joints(): HasMany
    {
        return $this->hasMany(Joint::class);
    }

    /**
     * @return list<string>
     */
    public function auditExcludedAttributes(): array
    {
        return ['welder_name', 'sinete'];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'process' => WeldingProcess::class,
            'standard' => WeldingStandard::class,
            'position' => WeldingPosition::class,
            'issue_date' => 'date:Y-m-d',
            'expiration_date' => 'date:Y-m-d',
            'status' => RqsStatus::class,
        ];
    }
}
