<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Inspector;

/**
 * @property Inspector $resource
 */
final class InspectorResource extends DomainResource
{
    protected function fields(): array
    {
        return [
            'name' => $this->name,
            'certification_level' => $this->enumValue($this->certification_level),
            'modality' => $this->enumValue($this->modality),
            'registration_code' => $this->registration_code,
            'expiration_date' => $this->dateValue($this->expiration_date),
            'status' => $this->enumValue($this->status),
            'notes' => $this->notes,
        ];
    }
}
