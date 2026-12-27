<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Rqs;

/**
 * @property Rqs $resource
 */
final class RqsResource extends DomainResource
{
    protected function fields(): array
    {
        return [
            'welder_name' => $this->welder_name,
            'sinete' => $this->sinete,
            'code' => $this->code,
            'process' => $this->enumValue($this->process),
            'standard' => $this->enumValue($this->standard),
            'position' => $this->enumValue($this->position),
            'thickness_range' => $this->thickness_range,
            'diameter_range' => $this->diameter_range,
            'issue_date' => $this->dateValue($this->issue_date),
            'expiration_date' => $this->dateValue($this->expiration_date),
            'status' => $this->enumValue($this->status),
            'notes' => $this->notes,
        ];
    }
}
