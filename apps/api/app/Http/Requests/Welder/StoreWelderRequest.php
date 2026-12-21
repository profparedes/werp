<?php

declare(strict_types=1);

namespace App\Http\Requests\Welder;

use App\Enums\WelderStatus;
use App\Http\Requests\CrudFormRequest;
use App\Models\Welder;
use Illuminate\Validation\Rule;

final class StoreWelderRequest extends CrudFormRequest
{
    protected function modelClass(): string
    {
        return Welder::class;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'sinete' => ['required', 'string', 'max:30', $this->tenantUniqueRule('welders', 'sinete')],
            'registration_code' => ['nullable', 'string', 'max:50'],
            'status' => ['sometimes', 'required', Rule::enum(WelderStatus::class)],
            'notes' => ['nullable', 'string'],
        ];
    }
}
