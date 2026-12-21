<?php

declare(strict_types=1);

namespace App\Http\Requests\Rqps;

use App\Enums\DocumentStatus;
use App\Enums\WeldingProcess;
use App\Enums\WeldingStandard;
use App\Http\Requests\CrudFormRequest;
use App\Models\Rqps;
use Carbon\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class UpdateRqpsRequest extends CrudFormRequest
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
                'sometimes',
                'required',
                'string',
                'max:80',
                $this->tenantUniqueRule('rqps', 'code', $this->currentRecordId()),
            ],
            'title' => ['sometimes', 'required', 'string', 'max:150'],
            'process' => ['sometimes', 'required', Rule::enum(WeldingProcess::class)],
            'standard' => ['sometimes', 'nullable', Rule::enum(WeldingStandard::class)],
            'thickness_range' => ['sometimes', 'nullable', 'string', 'max:80'],
            'revision' => ['sometimes', 'nullable', 'string', 'max:30'],
            'issue_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'expiration_date' => ['sometimes', 'nullable', 'date_format:Y-m-d'],
            'status' => ['sometimes', 'required', Rule::enum(DocumentStatus::class)],
            'notes' => ['sometimes', 'nullable', 'string'],
        ];
    }

    /**
     * Garante a coerência das datas mesmo quando apenas uma delas é enviada
     * no update (a outra é comparada com o valor gravado).
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('issue_date') || $validator->errors()->has('expiration_date')) {
                return;
            }

            $record = Rqps::query()->find($this->currentRecordId());

            $issue = $this->exists('issue_date')
                ? $this->input('issue_date')
                : $record?->issue_date?->format('Y-m-d');
            $expiration = $this->exists('expiration_date')
                ? $this->input('expiration_date')
                : $record?->expiration_date?->format('Y-m-d');

            if (! is_string($issue) || $issue === '' || ! is_string($expiration) || $expiration === '') {
                return;
            }

            if (Carbon::parse($expiration)->lt(Carbon::parse($issue))) {
                $validator->errors()->add(
                    'expiration_date',
                    'A data de validade deve ser igual ou posterior à data de emissão.',
                );
            }
        });
    }
}
