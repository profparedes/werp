<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Project;

/**
 * @property Project $resource
 */
final class ProjectResource extends DomainResource
{
    protected function fields(): array
    {
        return [
            'code' => $this->code,
            'name' => $this->name,
            'status' => $this->enumValue($this->status),
            'company_id' => $this->company_id,
            'start_date' => $this->dateValue($this->start_date),
            'end_date' => $this->dateValue($this->end_date),
            'description' => $this->description,
            'notes' => $this->notes,
        ];
    }
}
