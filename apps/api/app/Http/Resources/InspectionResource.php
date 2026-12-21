<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Inspection;

/**
 * @property Inspection $resource
 */
final class InspectionResource extends DomainResource
{
    protected function fields(): array
    {
        return [
            'joint_id' => $this->joint_id,
            'inspector_id' => $this->inspector_id,
            'type' => $this->enumValue($this->type),
            'code' => $this->code,
            'inspection_date' => $this->dateValue($this->inspection_date),
            'result' => $this->enumValue($this->result),
            'notes' => $this->notes,
        ];
    }
}
