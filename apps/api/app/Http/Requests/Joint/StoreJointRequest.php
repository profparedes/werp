<?php

declare(strict_types=1);

namespace App\Http\Requests\Joint;

use App\Enums\JointStatus;
use App\Enums\JointType;
use App\Enums\WeldingPosition;
use App\Http\Requests\CrudFormRequest;
use App\Models\Joint;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;

final class StoreJointRequest extends CrudFormRequest
{
    protected function modelClass(): string
    {
        return Joint::class;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $projectId = $this->input('project_id');

        return [
            'project_id' => [
                'required',
                'uuid',
                $this->tenantExistsRule('projects', 'id'),
            ],
            'code' => [
                'required',
                'string',
                'max:80',
                $this->uniqueCodePerProject(is_string($projectId) ? $projectId : null),
            ],
            'welder_id' => [
                'required',
                'uuid',
                $this->tenantExistsRule('welders', 'id'),
            ],
            'eps_id' => [
                'required',
                'uuid',
                $this->tenantExistsRule('eps', 'id'),
            ],
            'joint_type' => ['nullable', Rule::enum(JointType::class)],
            'position' => ['nullable', Rule::enum(WeldingPosition::class)],
            'consumable_id' => [
                'nullable',
                'uuid',
                $this->tenantExistsRule('consumables', 'id'),
            ],
            'equipment_id' => [
                'nullable',
                'uuid',
                $this->tenantExistsRule('equipments', 'id'),
            ],
            'weld_date' => ['nullable', 'date_format:Y-m-d'],
            'inspection_date' => [
                'nullable',
                'date_format:Y-m-d',
                ...($this->filled('weld_date') && $this->filled('inspection_date')
                    ? ['after_or_equal:weld_date']
                    : []),
            ],
            'status' => ['sometimes', 'required', Rule::enum(JointStatus::class)],
            'notes' => ['nullable', 'string'],
        ];
    }

    private function uniqueCodePerProject(?string $projectId): Unique
    {
        return Rule::unique('joints', 'code')
            ->where('tenant_id', $this->tenantId())
            ->where('project_id', $projectId !== null && $projectId !== '' ? $projectId : '');
    }
}
