<?php

declare(strict_types=1);

namespace App\Http\Requests\Operational;

use App\Enums\OperationalStatus;
use App\Http\Requests\CrudFormRequest;
use App\Models\Operational;
use Illuminate\Validation\Rule;

final class StoreOperationalRequest extends CrudFormRequest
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
            'name' => ['required', 'string', 'max:150'],
            'function' => ['required', 'string', 'max:100'],
            'registration_code' => ['nullable', 'string', 'max:50'],
            'status' => ['sometimes', 'required', Rule::enum(OperationalStatus::class)],
            'notes' => ['nullable', 'string'],
        ];
    }
}
