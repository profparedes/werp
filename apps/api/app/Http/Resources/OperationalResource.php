<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Operational;

/**
 * @property Operational $resource
 */
final class OperationalResource extends DomainResource
{
    protected function fields(): array
    {
        return [
            'name' => $this->name,
            'function' => $this->function,
            'registration_code' => $this->registration_code,
            'status' => $this->enumValue($this->status),
            'notes' => $this->notes,
        ];
    }
}
