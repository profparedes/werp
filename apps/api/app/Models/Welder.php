<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\WelderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'tenant_id',
    'name',
    'sinete',
    'registration_code',
    'status',
    'notes',
])]
class Welder extends DomainModel
{
    /**
     * @return HasMany<Rqs, $this>
     */
    public function rqs(): HasMany
    {
        return $this->hasMany(Rqs::class);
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
            'status' => WelderStatus::class,
        ];
    }
}
