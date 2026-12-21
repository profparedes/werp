<?php

declare(strict_types=1);

namespace App\Http\Requests\Company;

use App\Enums\CompanyType;
use App\Http\Requests\CrudFormRequest;
use App\Models\Company;
use Illuminate\Validation\Rule;

final class StoreCompanyRequest extends CrudFormRequest
{
    protected function modelClass(): string
    {
        return Company::class;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['sometimes', 'required', Rule::enum(CompanyType::class)],
            'name' => ['required', 'string', 'max:150'],
            'document' => ['nullable', 'string', 'max:30', 'regex:/^[A-Za-z0-9.\-\/\s]+$/'],
            'contact_name' => ['nullable', 'string', 'max:150'],
            'email' => ['nullable', 'email', 'max:150'],
            'phone' => ['nullable', 'string', 'max:40'],
            'address' => ['nullable', 'string'],
            'notes' => ['nullable', 'string'],
        ];
    }
}
