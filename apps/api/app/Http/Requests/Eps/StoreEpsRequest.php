<?php

declare(strict_types=1);

namespace App\Http\Requests\Eps;

use App\Enums\DocumentStatus;
use App\Enums\WeldingProcess;
use App\Http\Requests\CrudFormRequest;
use App\Models\Eps;
use Illuminate\Validation\Rule;

final class StoreEpsRequest extends CrudFormRequest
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
                'required',
                'uuid',
                $this->tenantExistsRule('rqps', 'id'),
            ],
            'code' => [
                'required',
                'string',
                'max:80',
                $this->tenantUniqueRule('eps', 'code'),
            ],
            'revision' => ['required', 'string', 'max:30'],
            'process' => ['required', Rule::enum(WeldingProcess::class)],
            'description' => ['nullable', 'string'],
            'essential_parameters' => ['nullable', 'string'],
            'status' => ['sometimes', 'required', Rule::enum(DocumentStatus::class)],
            'notes' => ['nullable', 'string'],
        ];
    }
}
