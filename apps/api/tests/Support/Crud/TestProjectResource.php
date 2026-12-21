<?php

declare(strict_types=1);

namespace Tests\Support\Crud;

use App\Http\Resources\DomainResource;
use App\Models\Project;

/**
 * @property Project $resource
 */
final class TestProjectResource extends DomainResource
{
    protected function fields(): array
    {
        return [
            'company_id' => $this->company_id,
            'code' => $this->code,
            'name' => $this->name,
            'status' => $this->enumValue($this->status),
            'start_date' => $this->dateValue($this->start_date),
            'end_date' => $this->dateValue($this->end_date),
            'description' => $this->description,
            'notes' => $this->notes,
        ];
    }
}
