<?php

declare(strict_types=1);

namespace Tests\Support\Crud;

use App\Enums\ProjectStatus;
use App\Http\Requests\CrudFormRequest;
use App\Models\Project;
use Illuminate\Validation\Rule;

final class TestUpdateProjectRequest extends CrudFormRequest
{
    protected function modelClass(): string
    {
        return Project::class;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:80',
                $this->tenantUniqueRule('projects', 'code', $this->currentRecordId()),
            ],
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'status' => ['sometimes', Rule::enum(ProjectStatus::class)],
            'company_id' => ['sometimes', 'nullable', 'uuid', $this->tenantExistsRule('companies', 'id')],
            'start_date' => ['sometimes', 'nullable', 'date'],
            'end_date' => [
                'sometimes',
                'nullable',
                'date',
                ...($this->filled('start_date') ? ['after_or_equal:start_date'] : []),
            ],
            'description' => ['sometimes', 'nullable', 'string'],
            'notes' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
