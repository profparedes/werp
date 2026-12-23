<?php

declare(strict_types=1);

namespace App\Http\Requests\FileLink;

use App\Support\Catalog\ModuleKey;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DeleteFileLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $aliases = [
            'fileId' => 'file_id',
            'entityType' => 'entity_type',
            'entityId' => 'entity_id',
        ];

        foreach ($aliases as $camel => $snake) {
            if (! $this->exists($snake) && $this->exists($camel)) {
                $this->merge([$snake => $this->query($camel)]);
            }
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'file_id' => ['required', 'uuid'],
            'entity_type' => ['required', 'string', Rule::in(ModuleKey::values())],
            'entity_id' => ['required', 'uuid'],
        ];
    }
}
