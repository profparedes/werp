<?php

declare(strict_types=1);

namespace App\Http\Requests\Inspection;

use App\Enums\InspectionResult;
use App\Enums\InspectionType;
use App\Http\Requests\CrudFormRequest;
use App\Models\Inspection;
use Illuminate\Validation\Rule;

final class UpdateInspectionRequest extends CrudFormRequest
{
    protected function modelClass(): string
    {
        return Inspection::class;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'joint_id' => [
                'sometimes',
                'required',
                'uuid',
                $this->tenantExistsRule('joints', 'id'),
            ],
            'inspector_id' => [
                'sometimes',
                'required',
                'uuid',
                $this->tenantExistsRule('inspectors', 'id'),
            ],
            'type' => ['sometimes', 'required', Rule::enum(InspectionType::class)],
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:80',
                $this->tenantUniqueRule('inspections', 'code', $this->currentRecordId()),
            ],
            'inspection_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'result' => ['sometimes', 'required', Rule::enum(InspectionResult::class)],
            'notes' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
