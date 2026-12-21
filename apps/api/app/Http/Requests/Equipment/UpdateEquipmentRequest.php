<?php

declare(strict_types=1);

namespace App\Http\Requests\Equipment;

use App\Enums\EquipmentStatus;
use App\Enums\EquipmentType;
use App\Http\Requests\CrudFormRequest;
use App\Models\Equipment;
use Carbon\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class UpdateEquipmentRequest extends CrudFormRequest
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
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'type' => ['sometimes', 'required', Rule::enum(EquipmentType::class)],
            'serial_number' => [
                'sometimes',
                'required',
                'string',
                'max:80',
                $this->tenantUniqueRule('equipments', 'serial_number', $this->currentRecordId()),
            ],
            'manufacturer' => ['sometimes', 'nullable', 'string', 'max:150'],
            'model' => ['sometimes', 'nullable', 'string', 'max:150'],
            'last_calibration_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'calibration_expiration_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'status' => ['sometimes', 'required', Rule::enum(EquipmentStatus::class)],
            'notes' => ['sometimes', 'nullable', 'string'],
        ];
    }

    /**
     * Garante a coerência das datas de calibração mesmo quando apenas uma
     * delas é enviada no update (a outra é comparada com o valor gravado).
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (
                $validator->errors()->has('last_calibration_date')
                || $validator->errors()->has('calibration_expiration_date')
            ) {
                return;
            }

            $record = Equipment::query()->find($this->currentRecordId());

            $last = $this->exists('last_calibration_date')
                ? $this->input('last_calibration_date')
                : $record?->last_calibration_date?->format('Y-m-d');
            $expiration = $this->exists('calibration_expiration_date')
                ? $this->input('calibration_expiration_date')
                : $record?->calibration_expiration_date?->format('Y-m-d');

            if (! is_string($last) || $last === '' || ! is_string($expiration) || $expiration === '') {
                return;
            }

            if (Carbon::parse($expiration)->lt(Carbon::parse($last))) {
                $validator->errors()->add(
                    'calibration_expiration_date',
                    'A validade da calibração deve ser igual ou posterior à data da última calibração.',
                );
            }
        });
    }
}
