<?php

declare(strict_types=1);

namespace App\Http\Requests\File;

use App\Http\Requests\CrudFormRequest;
use App\Models\StoredFile;
use App\Services\StorageService;
use App\Support\Files\StorageKey;
use Illuminate\Validation\Rule;

final class CreateUploadUrlRequest extends CrudFormRequest
{
    protected function modelClass(): string
    {
        return StoredFile::class;
    }

    protected function prepareForValidation(): void
    {
        $mimeType = $this->input('mime_type');

        if (is_string($mimeType)) {
            $this->merge([
                'mime_type' => strtolower(trim(explode(';', $mimeType, 2)[0])),
            ]);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $maxUploadBytes = app(StorageService::class)->maxUploadBytes();

        return [
            'name' => ['required', 'string', 'max:255'],
            'mime_type' => ['required', 'string', Rule::in(StorageKey::allowedMimeTypes())],
            'size_bytes' => ['required', 'integer', 'min:1', 'max:'.$maxUploadBytes],
        ];
    }
}
