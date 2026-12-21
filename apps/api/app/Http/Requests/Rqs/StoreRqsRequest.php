<?php

declare(strict_types=1);

namespace App\Http\Requests\Rqs;

use App\Enums\RqsStatus;
use App\Enums\WeldingPosition;
use App\Enums\WeldingProcess;
use App\Enums\WeldingStandard;
use App\Http\Requests\CrudFormRequest;
use App\Models\Rqs;
use Illuminate\Validation\Rule;

final class StoreRqsRequest extends CrudFormRequest
{
    protected function modelClass(): string
    {
        return Rqs::class;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'welder_id' => [
                'required',
                'uuid',
                $this->tenantExistsRule('welders', 'id'),
            ],
            'code' => [
                'required',
                'string',
                'max:80',
                $this->tenantUniqueRule('rqs', 'code'),
            ],
            'process' => ['required', Rule::enum(WeldingProcess::class)],
            'standard' => ['required', Rule::enum(WeldingStandard::class)],
            'position' => ['nullable', Rule::enum(WeldingPosition::class)],
            'thickness_range' => ['nullable', 'string', 'max:80'],
            'diameter_range' => ['nullable', 'string', 'max:80'],
            'issue_date' => ['required', 'date_format:Y-m-d'],
            'expiration_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:issue_date'],
            'status' => ['sometimes', 'required', Rule::enum(RqsStatus::class)],
            'notes' => ['nullable', 'string'],
        ];
    }
}
