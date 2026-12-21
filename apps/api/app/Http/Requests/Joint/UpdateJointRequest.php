<?php

declare(strict_types=1);

namespace App\Http\Requests\Joint;

use App\Enums\JointStatus;
use App\Enums\JointType;
use App\Enums\WeldingPosition;
use App\Http\Requests\CrudFormRequest;
use App\Models\Joint;
use Carbon\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\Validator;

final class UpdateJointRequest extends CrudFormRequest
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
        return [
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
                $this->uniqueCodePerProject($this->effectiveProjectId(), $this->currentRecordId()),
            ],
            'welder_id' => [
                'sometimes',
                'required',
                'uuid',
                $this->tenantExistsRule('welders', 'id'),
            ],
            'eps_id' => [
                'sometimes',
                'required',
                'uuid',
                $this->tenantExistsRule('eps', 'id'),
            ],
            'joint_type' => ['sometimes', 'nullable', Rule::enum(JointType::class)],
            'position' => ['sometimes', 'nullable', Rule::enum(WeldingPosition::class)],
            'consumable_id' => [
                'sometimes',
                'nullable',
                'uuid',
                $this->tenantExistsRule('consumables', 'id'),
            ],
            'equipment_id' => [
                'sometimes',
                'nullable',
                'uuid',
                $this->tenantExistsRule('equipments', 'id'),
            ],
            'weld_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'inspection_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'status' => ['sometimes', 'required', Rule::enum(JointStatus::class)],
            'notes' => ['sometimes', 'nullable', 'string'],
        ];
    }

    /**
     * Garante a coerência entre data de soldagem e de inspeção mesmo quando
     * apenas uma delas é enviada no update (a outra é comparada com o valor
     * gravado no registro).
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('weld_date') || $validator->errors()->has('inspection_date')) {
                return;
            }

            $record = Joint::query()->find($this->currentRecordId());

            $weldDate = $this->exists('weld_date')
                ? $this->input('weld_date')
                : $record?->weld_date?->format('Y-m-d');
            $inspectionDate = $this->exists('inspection_date')
                ? $this->input('inspection_date')
                : $record?->inspection_date?->format('Y-m-d');

            if (
                ! is_string($weldDate) || $weldDate === ''
                || ! is_string($inspectionDate) || $inspectionDate === ''
            ) {
                return;
            }

            if (Carbon::parse($inspectionDate)->lt(Carbon::parse($weldDate))) {
                $validator->errors()->add(
                    'inspection_date',
                    'A data de inspeção deve ser igual ou posterior à data de soldagem.',
                );
            }
        });
    }

    private function effectiveProjectId(): ?string
    {
        if ($this->exists('project_id')) {
            $projectId = $this->input('project_id');

            return is_string($projectId) ? $projectId : null;
        }

        $currentId = $this->currentRecordId();

        if ($currentId === null) {
            return null;
        }

        $projectId = Joint::query()->whereKey($currentId)->value('project_id');

        return is_string($projectId) ? $projectId : null;
    }

    private function uniqueCodePerProject(?string $projectId, ?string $ignoreId): Unique
    {
        $rule = Rule::unique('joints', 'code')
            ->where('tenant_id', $this->tenantId())
            ->where('project_id', $projectId !== null && $projectId !== '' ? $projectId : '');

        if ($ignoreId !== null && $ignoreId !== '') {
            $rule->ignore($ignoreId, 'id');
        }

        return $rule;
    }
}
