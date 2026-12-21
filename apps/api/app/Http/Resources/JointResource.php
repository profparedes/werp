<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Joint;

/**
 * @property Joint $resource
 */
final class JointResource extends DomainResource
{
    protected function fields(): array
    {
        return [
            'project_id' => $this->project_id,
            'code' => $this->code,
            'welder_id' => $this->welder_id,
            'eps_id' => $this->eps_id,
            'joint_type' => $this->enumValue($this->joint_type),
            'position' => $this->enumValue($this->position),
            'consumable_id' => $this->consumable_id,
            'equipment_id' => $this->equipment_id,
            'weld_date' => $this->dateValue($this->weld_date),
            'inspection_date' => $this->dateValue($this->inspection_date),
            'status' => $this->enumValue($this->status),
            'notes' => $this->notes,
        ];
    }
}
