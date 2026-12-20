<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EquipmentStatus;
use App\Enums\EquipmentType;
use Illuminate\Database\Eloquent\Attributes\Fillable;

#[Fillable([
    'tenant_id',
    'name',
    'type',
    'serial_number',
    'manufacturer',
    'model',
    'last_calibration_date',
    'calibration_expiration_date',
    'status',
    'notes',
])]
class Equipment extends DomainModel
{
    protected $table = 'equipments';

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => EquipmentType::class,
            'last_calibration_date' => 'date:Y-m-d',
            'calibration_expiration_date' => 'date:Y-m-d',
            'status' => EquipmentStatus::class,
        ];
    }
}
