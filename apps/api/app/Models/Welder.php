<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\WelderStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;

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
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => WelderStatus::class,
        ];
    }
}
