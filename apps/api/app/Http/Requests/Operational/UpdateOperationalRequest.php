<?php

declare(strict_types=1);

namespace App\Http\Requests\Operational;

use App\Enums\OperationalStatus;
use App\Http\Requests\CrudFormRequest;
use App\Models\Operational;
use Illuminate\Validation\Rule;

final class UpdateOperationalRequest extends CrudFormRequest
{
    protected function modelClass(): string
    {
        return Operational::class;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'function' => ['sometimes', 'required', 'string', 'max:100'],
            'registration_code' => ['sometimes', 'nullable', 'string', 'max:50'],
            'status' => ['sometimes', 'required', Rule::enum(OperationalStatus::class)],
            'notes' => ['sometimes', 'nullable', 'string'],
        ];
    }
}
