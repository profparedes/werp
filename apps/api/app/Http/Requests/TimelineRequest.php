<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\Services\TimelineService;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class TimelineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'module' => ['sometimes', 'nullable', 'string', Rule::in(TimelineService::SOURCE_MODULES)],
            'bucket' => ['sometimes', 'nullable', 'string', Rule::in(TimelineService::BUCKETS)],
        ];
    }
}
