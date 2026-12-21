<?php

declare(strict_types=1);

namespace App\Http\Requests\Equipment;

use App\Enums\EquipmentStatus;
use App\Enums\EquipmentType;
use App\Http\Requests\CrudFormRequest;
use App\Models\Equipment;
use Illuminate\Validation\Rule;

final class StoreEquipmentRequest extends CrudFormRequest
{
    protected function modelClass(): string
    {
        return Equipment::class;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::enum(EquipmentType::class)],
            'serial_number' => [
                'required',
                'string',
                'max:80',
                $this->tenantUniqueRule('equipments', 'serial_number'),
            ],
            'manufacturer' => ['nullable', 'string', 'max:150'],
            'model' => ['nullable', 'string', 'max:150'],
            'last_calibration_date' => ['nullable', 'date_format:Y-m-d'],
            'calibration_expiration_date' => [
                'nullable',
                'date_format:Y-m-d',
                ...($this->filled('last_calibration_date') ? ['after_or_equal:last_calibration_date'] : []),
            ],
            'status' => ['sometimes', 'required', Rule::enum(EquipmentStatus::class)],
            'notes' => ['nullable', 'string'],
        ];
    }
}
