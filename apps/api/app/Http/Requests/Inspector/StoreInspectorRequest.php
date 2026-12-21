<?php

declare(strict_types=1);

namespace App\Http\Requests\Inspector;

use App\Enums\InspectionType;
use App\Enums\InspectorCertificationLevel;
use App\Enums\InspectorStatus;
use App\Http\Requests\CrudFormRequest;
use App\Models\Inspector;
use Illuminate\Validation\Rule;

final class StoreInspectorRequest extends CrudFormRequest
{
    protected function modelClass(): string
    {
        return Inspector::class;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'certification_level' => ['required', Rule::enum(InspectorCertificationLevel::class)],
            'modality' => ['nullable', Rule::enum(InspectionType::class)],
            'registration_code' => [
                'nullable',
                'string',
                'max:80',
                'regex:/^[A-Za-z0-9.\-\/\s]+$/',
            ],
            'expiration_date' => ['required', 'date_format:Y-m-d'],
            'status' => ['sometimes', 'required', Rule::enum(InspectorStatus::class)],
            'notes' => ['nullable', 'string'],
        ];
    }
}
