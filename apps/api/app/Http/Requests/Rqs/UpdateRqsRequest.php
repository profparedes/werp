<?php

declare(strict_types=1);

namespace App\Http\Requests\Rqs;

use App\Enums\RqsStatus;
use App\Enums\WeldingPosition;
use App\Enums\WeldingProcess;
use App\Enums\WeldingStandard;
use App\Http\Requests\CrudFormRequest;
use App\Models\Rqs;
use Carbon\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class UpdateRqsRequest extends CrudFormRequest
{
    protected function modelClass(): string
    {
        return Rqs::class;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'welder_id' => [
                'sometimes',
                'required',
                'uuid',
                $this->tenantExistsRule('welders', 'id'),
            ],
            'code' => [
                'sometimes',
                'required',
                'string',
                'max:80',
                $this->tenantUniqueRule('rqs', 'code', $this->currentRecordId()),
            ],
            'process' => ['sometimes', 'required', Rule::enum(WeldingProcess::class)],
            'standard' => ['sometimes', 'required', Rule::enum(WeldingStandard::class)],
            'position' => ['sometimes', 'nullable', Rule::enum(WeldingPosition::class)],
            'thickness_range' => ['sometimes', 'nullable', 'string', 'max:80'],
            'diameter_range' => ['sometimes', 'nullable', 'string', 'max:80'],
            'issue_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'expiration_date' => ['sometimes', 'required', 'date_format:Y-m-d'],
            'status' => ['sometimes', 'required', Rule::enum(RqsStatus::class)],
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

            $record = Rqs::query()->find($this->currentRecordId());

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
