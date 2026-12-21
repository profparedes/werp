<?php

declare(strict_types=1);

namespace App\Http\Requests\Rqps;

use App\Enums\DocumentStatus;
use App\Enums\WeldingProcess;
use App\Enums\WeldingStandard;
use App\Http\Requests\CrudFormRequest;
use App\Models\Rqps;
use Illuminate\Validation\Rule;

final class StoreRqpsRequest extends CrudFormRequest
{
    protected function modelClass(): string
    {
        return Rqps::class;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'code' => [
                'required',
                'string',
                'max:80',
                $this->tenantUniqueRule('rqps', 'code'),
            ],
            'title' => ['required', 'string', 'max:150'],
            'process' => ['required', Rule::enum(WeldingProcess::class)],
            'standard' => ['nullable', Rule::enum(WeldingStandard::class)],
            'thickness_range' => ['nullable', 'string', 'max:80'],
            'revision' => ['nullable', 'string', 'max:30'],
            'issue_date' => ['required', 'date_format:Y-m-d'],
            'expiration_date' => [
                'nullable',
                'date_format:Y-m-d',
                ...($this->filled('issue_date') && $this->filled('expiration_date')
                    ? ['after_or_equal:issue_date']
                    : []),
            ],
            'status' => ['sometimes', 'required', Rule::enum(DocumentStatus::class)],
            'notes' => ['nullable', 'string'],
        ];
    }
}
