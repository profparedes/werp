<?php

declare(strict_types=1);

namespace App\Http\Requests\Project;

use App\Enums\ProjectStatus;
use App\Http\Requests\CrudFormRequest;
use App\Models\Project;
use Carbon\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class UpdateProjectRequest extends CrudFormRequest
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
            'status' => ['sometimes', 'required', Rule::enum(ProjectStatus::class)],
            'company_id' => ['sometimes', 'nullable', 'uuid', $this->tenantExistsRule('companies', 'id')],
            'start_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'end_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'description' => ['sometimes', 'nullable', 'string'],
            'notes' => ['sometimes', 'nullable', 'string'],
        ];
    }

    /**
     * Garante a coerência entre as datas mesmo quando apenas uma delas é
     * enviada no update (a outra é comparada com o valor atual do registro).
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('start_date') || $validator->errors()->has('end_date')) {
                return;
            }

            $record = Project::query()->find($this->currentRecordId());

            $start = $this->exists('start_date')
                ? $this->input('start_date')
                : $record?->start_date?->format('Y-m-d');
            $end = $this->exists('end_date')
                ? $this->input('end_date')
                : $record?->end_date?->format('Y-m-d');

            if (! is_string($start) || $start === '' || ! is_string($end) || $end === '') {
                return;
            }

            if (Carbon::parse($end)->lt(Carbon::parse($start))) {
                $validator->errors()->add(
                    'end_date',
                    'A previsão de término deve ser igual ou posterior à data de início.',
                );
            }
        });
    }
}
