<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Rqps;

/**
 * @property Rqps $resource
 */
final class RqpsResource extends DomainResource
{
    protected function fields(): array
    {
        return [
            'code' => $this->code,
            'title' => $this->title,
            'process' => $this->enumValue($this->process),
            'standard' => $this->enumValue($this->standard),
            'thickness_range' => $this->thickness_range,
            'revision' => $this->revision,
            'issue_date' => $this->dateValue($this->issue_date),
            'expiration_date' => $this->dateValue($this->expiration_date),
            'status' => $this->enumValue($this->status),
            'notes' => $this->notes,
        ];
    }
}
