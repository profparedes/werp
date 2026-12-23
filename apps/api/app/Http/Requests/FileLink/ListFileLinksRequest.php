<?php

declare(strict_types=1);

namespace App\Http\Requests\FileLink;

use App\Support\Catalog\ModuleKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class ListFileLinksRequest extends FormRequest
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
            'entity_type' => ['required', 'string', Rule::in(ModuleKey::values())],
            'entity_id' => ['required', 'uuid'],
        ];
    }
}
