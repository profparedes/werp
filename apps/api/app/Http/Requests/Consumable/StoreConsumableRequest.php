<?php

declare(strict_types=1);

namespace App\Http\Requests\Consumable;

use App\Enums\ConsumableStatus;
use App\Enums\ConsumableType;
use App\Http\Requests\CrudFormRequest;
use App\Models\Consumable;
use Illuminate\Validation\Rule;

final class StoreConsumableRequest extends CrudFormRequest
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
            'name' => ['required', 'string', 'max:150'],
            'type' => ['required', Rule::enum(ConsumableType::class)],
            'aws_classification' => ['nullable', 'string', 'max:80'],
            'batch_number' => ['nullable', 'string', 'max:80'],
            'certificate_number' => ['nullable', 'string', 'max:80'],
            'expiration_date' => ['nullable', 'date_format:Y-m-d'],
            'status' => ['sometimes', 'required', Rule::enum(ConsumableStatus::class)],
            'notes' => ['nullable', 'string'],
        ];
    }
}
