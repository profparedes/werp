<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Eps;

/**
 * @property Eps $resource
 */
final class EpsResource extends DomainResource
{
    protected function fields(): array
    {
        return [
            'rqps_id' => $this->rqps_id,
            'code' => $this->code,
            'revision' => $this->revision,
            'process' => $this->enumValue($this->process),
            'description' => $this->description,
            'essential_parameters' => $this->essential_parameters,
            'status' => $this->enumValue($this->status),
            'notes' => $this->notes,
        ];
    }
}
