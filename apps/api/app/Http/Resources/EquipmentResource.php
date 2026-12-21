<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Equipment;

/**
 * @property Equipment $resource
 */
final class EquipmentResource extends DomainResource
{
    protected function fields(): array
    {
        return [
            'name' => $this->name,
            'type' => $this->enumValue($this->type),
            'serial_number' => $this->serial_number,
            'manufacturer' => $this->manufacturer,
            'model' => $this->model,
            'last_calibration_date' => $this->dateValue($this->last_calibration_date),
            'calibration_expiration_date' => $this->dateValue($this->calibration_expiration_date),
            'status' => $this->enumValue($this->status),
            'notes' => $this->notes,
        ];
    }
}
