<?php

declare(strict_types=1);

namespace Tests\Support\Crud;

use App\Http\Requests\CrudFormRequest;
use App\Models\Project;

final class TestLooseProjectRequest extends CrudFormRequest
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
            'code' => ['required', 'string', 'max:80'],
            'name' => ['required', 'string', 'max:150'],
            'company_id' => ['nullable', 'uuid'],
        ];
    }
}
