<?php

declare(strict_types=1);

namespace App\Http\Requests\Ieis;

use App\Enums\DocumentStatus;
use App\Http\Requests\CrudFormRequest;
use App\Models\Ieis;
use Illuminate\Validation\Rule;

final class UpdateIeisRequest extends CrudFormRequest
{
    protected function modelClass(): string
    {
        return Ieis::class;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'eps_id' => [
                'sometimes',
                'required',
                'uuid',
                $this->tenantExistsRule('eps', 'id'),
            ],
            'project_id' => [
                'sometimes',
                'required',
                'uuid',
                $this->tenantExistsRule('projects', 'id'),
            ],
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:80',
                $this->tenantUniqueRule('ieis', 'code', $this->currentRecordId()),
            ],
            'revision' => ['sometimes', 'required', 'string', 'max:30'],
            'description' => ['sometimes', 'nullable', 'string'],
            'status' => ['sometimes', 'required', Rule::enum(DocumentStatus::class)],
            'notes' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
