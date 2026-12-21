<?php

declare(strict_types=1);

namespace App\Http\Requests\Ieis;

use App\Enums\DocumentStatus;
use App\Http\Requests\CrudFormRequest;
use App\Models\Ieis;
use Illuminate\Validation\Rule;

final class StoreIeisRequest extends CrudFormRequest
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
                'required',
                'uuid',
                $this->tenantExistsRule('eps', 'id'),
            ],
            'project_id' => [
                'required',
                'uuid',
                $this->tenantExistsRule('projects', 'id'),
            ],
            'code' => [
                'required',
                'string',
                'max:80',
                $this->tenantUniqueRule('ieis', 'code'),
            ],
            'revision' => ['required', 'string', 'max:30'],
            'description' => ['nullable', 'string'],
            'status' => ['sometimes', 'required', Rule::enum(DocumentStatus::class)],
            'notes' => ['nullable', 'string'],
        ];
    }
}
