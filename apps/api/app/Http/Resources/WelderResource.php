<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Welder;

/**
 * @property Welder $resource
 */
final class WelderResource extends DomainResource
{
    protected function fields(): array
    {
        return [
            'name' => $this->name,
            'sinete' => $this->sinete,
            'registration_code' => $this->registration_code,
            'status' => $this->enumValue($this->status),
            'notes' => $this->notes,
        ];
    }
}
