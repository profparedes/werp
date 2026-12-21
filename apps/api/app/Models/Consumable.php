<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ConsumableStatus;
use App\Enums\ConsumableType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'tenant_id',
    'name',
    'type',
    'aws_classification',
    'batch_number',
    'certificate_number',
    'expiration_date',
    'status',
    'notes',
])]
class Consumable extends DomainModel
{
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
            'type' => ConsumableType::class,
            'expiration_date' => 'date:Y-m-d',
            'status' => ConsumableStatus::class,
        ];
    }
}
