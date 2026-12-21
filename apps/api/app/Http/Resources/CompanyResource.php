<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Company;

/**
 * @property Company $resource
 */
final class CompanyResource extends DomainResource
{
    protected function fields(): array
    {
        return [
            'type' => $this->enumValue($this->type),
            'name' => $this->name,
            'document' => $this->document,
            'contact_name' => $this->contact_name,
            'email' => $this->email,
            'phone' => $this->phone,
            'address' => $this->address,
            'notes' => $this->notes,
        ];
    }
}
