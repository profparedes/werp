<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\DocumentStatus;
use App\Enums\WeldingProcess;
use App\Enums\WeldingStandard;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'tenant_id',
    'code',
    'title',
    'process',
    'standard',
    'thickness_range',
    'revision',
    'issue_date',
    'expiration_date',
    'status',
    'notes',
])]
class Rqps extends DomainModel
{
    protected $table = 'rqps';

    /**
     * @return HasMany<Eps, $this>
     */
    public function eps(): HasMany
    {
        return $this->hasMany(Eps::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'process' => WeldingProcess::class,
            'standard' => WeldingStandard::class,
            'issue_date' => 'date:Y-m-d',
            'expiration_date' => 'date:Y-m-d',
            'status' => DocumentStatus::class,
        ];
    }
}
