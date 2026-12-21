<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Ieis;

/**
 * @property Ieis $resource
 */
final class IeisResource extends DomainResource
{
    protected function fields(): array
    {
        return [
            'eps_id' => $this->eps_id,
            'project_id' => $this->project_id,
            'code' => $this->code,
            'revision' => $this->revision,
            'description' => $this->description,
            'status' => $this->enumValue($this->status),
            'notes' => $this->notes,
        ];
    }
}
