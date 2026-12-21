<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Consumable;

/**
 * @property Consumable $resource
 */
final class ConsumableResource extends DomainResource
{
    protected function fields(): array
    {
        return [
            'name' => $this->name,
            'type' => $this->enumValue($this->type),
            'aws_classification' => $this->aws_classification,
            'batch_number' => $this->batch_number,
            'certificate_number' => $this->certificate_number,
            'expiration_date' => $this->dateValue($this->expiration_date),
            'status' => $this->enumValue($this->status),
            'notes' => $this->notes,
        ];
    }
}
