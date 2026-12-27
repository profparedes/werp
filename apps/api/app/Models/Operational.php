<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\OperationalStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;

#[Fillable([
    'tenant_id',
    'name',
    'function',
    'registration_code',
    'status',
    'notes',
])]
class Operational extends DomainModel
{
    protected $table = 'operational';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => OperationalStatus::class,
        ];
    }
}
