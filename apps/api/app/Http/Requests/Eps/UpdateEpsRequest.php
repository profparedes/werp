<?php

declare(strict_types=1);

namespace App\Http\Requests\Eps;

use App\Enums\DocumentStatus;
use App\Enums\WeldingProcess;
use App\Http\Requests\CrudFormRequest;
use App\Models\Eps;
use Illuminate\Validation\Rule;

final class UpdateEpsRequest extends CrudFormRequest
{
    protected function modelClass(): string
    {
        return Eps::class;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'rqps_id' => [
                'sometimes',
                'required',
                'uuid',
                $this->tenantExistsRule('rqps', 'id'),
            ],
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:80',
                $this->tenantUniqueRule('eps', 'code', $this->currentRecordId()),
            ],
            'revision' => ['sometimes', 'required', 'string', 'max:30'],
            'process' => ['sometimes', 'required', Rule::enum(WeldingProcess::class)],
            'description' => ['sometimes', 'nullable', 'string'],
            'essential_parameters' => ['sometimes', 'nullable', 'string'],
            'status' => ['sometimes', 'required', Rule::enum(DocumentStatus::class)],
            'notes' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
