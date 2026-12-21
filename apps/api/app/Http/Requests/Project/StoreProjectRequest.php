<?php

declare(strict_types=1);

namespace App\Http\Requests\Project;

use App\Enums\ProjectStatus;
use App\Http\Requests\CrudFormRequest;
use App\Models\Project;
use Illuminate\Validation\Rule;

final class StoreProjectRequest extends CrudFormRequest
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
            'code' => ['required', 'string', 'max:80', $this->tenantUniqueRule('projects', 'code')],
            'name' => ['required', 'string', 'max:150'],
            'status' => ['sometimes', 'required', Rule::enum(ProjectStatus::class)],
            'company_id' => ['nullable', 'uuid', $this->tenantExistsRule('companies', 'id')],
            'start_date' => ['nullable', 'date_format:Y-m-d'],
            'end_date' => [
                'nullable',
                'date_format:Y-m-d',
                ...($this->filled('start_date') ? ['after_or_equal:start_date'] : []),
            ],
            'description' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
