<?php

declare(strict_types=1);

namespace App\Http\Requests\File;

use App\Http\Requests\CrudFormRequest;
use App\Models\StoredFile;
use App\Services\StorageService;
use App\Support\Files\StorageKey;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class StoreFileRequest extends CrudFormRequest
{
    protected function modelClass(): string
    {
        return StoredFile::class;
    }

    protected function prepareForValidation(): void
    {
        $merge = [];
        $mimeType = $this->input('mime_type');

        if (is_string($mimeType)) {
            $merge['mime_type'] = strtolower(trim(explode(';', $mimeType, 2)[0]));
        }

        $fileId = $this->input('file_id');

        if (is_string($fileId) && Str::isUuid(trim($fileId))) {
            $merge['file_id'] = strtolower(trim($fileId));
        }

        if ($merge !== []) {
            $this->merge($merge);
        }
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $tenantId = $this->tenantId();
        $maxUploadBytes = app(StorageService::class)->maxUploadBytes();

        return [
            'file_id' => ['required', 'uuid'],
            'storage_key' => ['required', 'string', 'max:500'],
            'name' => ['required', 'string', 'max:255'],
            'folder_id' => [
                'nullable',
                'uuid',
                Rule::exists('folders', 'id')->where(static fn ($query) => $query->where('tenant_id', $tenantId)),
            ],
            'mime_type' => ['required', 'string', Rule::in(StorageKey::allowedMimeTypes())],
            'size_bytes' => ['required', 'integer', 'min:1', 'max:'.$maxUploadBytes],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (
                $validator->errors()->has('storage_key')
                || $validator->errors()->has('file_id')
                || $validator->errors()->has('mime_type')
            ) {
                return;
            }

            $storageKey = (string) $this->input('storage_key');

            if (! StorageKey::isValidKey($storageKey)) {
                $validator->errors()->add(
                    'storage_key',
                    'storage_key inválido: use tenants/{tenant_id}/{uuid}.{ext} com extensão permitida (pdf, png, jpg ou jpeg).',
                );

                return;
            }

            if (strtolower(StorageKey::tenantIdFromKey($storageKey)) !== strtolower($this->tenantId())) {
                $validator->errors()->add('storage_key', 'storage_key não pertence ao tenant atual.');

                return;
            }

            if (StorageKey::fileIdFromKey($storageKey) !== strtolower((string) $this->input('file_id'))) {
                $validator->errors()->add('storage_key', 'storage_key não corresponde ao file_id informado.');

                return;
            }

            if (StorageKey::mimeTypeFromKey($storageKey) !== strtolower((string) $this->input('mime_type'))) {
                $validator->errors()->add('storage_key', 'A extensão do storage_key não corresponde ao mime_type informado.');
            }
        });
    }
}
