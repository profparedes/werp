<?php

declare(strict_types=1);

namespace App\Http\Requests\Consumable;

use App\Enums\ConsumableStatus;
use App\Enums\ConsumableType;
use App\Http\Requests\CrudFormRequest;
use App\Models\Consumable;
use Illuminate\Validation\Rule;

final class UpdateConsumableRequest extends CrudFormRequest
{
    protected function modelClass(): string
    {
        return Consumable::class;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'type' => ['sometimes', 'required', Rule::enum(ConsumableType::class)],
            'aws_classification' => ['sometimes', 'nullable', 'string', 'max:80'],
            'batch_number' => ['sometimes', 'nullable', 'string', 'max:80'],
            'certificate_number' => ['sometimes', 'nullable', 'string', 'max:80'],
            'expiration_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'status' => ['sometimes', 'required', Rule::enum(ConsumableStatus::class)],
            'notes' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
