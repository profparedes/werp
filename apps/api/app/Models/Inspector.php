<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\InspectionType;
use App\Enums\InspectorCertificationLevel;
use App\Enums\InspectorStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;

#[Fillable([
    'tenant_id',
    'name',
    'certification_level',
    'modality',
    'registration_code',
    'expiration_date',
    'status',
    'notes',
])]
class Inspector extends DomainModel
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'certification_level' => InspectorCertificationLevel::class,
            'modality' => InspectionType::class,
            'expiration_date' => 'date:Y-m-d',
            'status' => InspectorStatus::class,
        ];
    }
}
