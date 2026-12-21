<?php

declare(strict_types=1);

namespace App\Http\Requests\Inspection;

use App\Enums\InspectionResult;
use App\Enums\InspectionType;
use App\Http\Requests\CrudFormRequest;
use App\Models\Inspection;
use Illuminate\Validation\Rule;

final class StoreInspectionRequest extends CrudFormRequest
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
                'required',
                'uuid',
                $this->tenantExistsRule('joints', 'id'),
            ],
            'inspector_id' => [
                'required',
                'uuid',
                $this->tenantExistsRule('inspectors', 'id'),
            ],
            'type' => ['required', Rule::enum(InspectionType::class)],
            'code' => [
                'required',
                'string',
                'max:80',
                $this->tenantUniqueRule('inspections', 'code'),
            ],
            'inspection_date' => ['required', 'date_format:Y-m-d'],
            'result' => ['required', Rule::enum(InspectionResult::class)],
            'notes' => ['nullable', 'string'],
        ];
    }
}
