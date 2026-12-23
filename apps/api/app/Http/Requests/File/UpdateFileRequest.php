<?php

declare(strict_types=1);

namespace App\Http\Requests\File;

use App\Http\Requests\CrudFormRequest;
use App\Models\StoredFile;
use Illuminate\Validation\Rule;

final class UpdateFileRequest extends CrudFormRequest
{
    protected function modelClass(): string
    {
        return StoredFile::class;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $tenantId = $this->tenantId();

        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'folder_id' => [
                'sometimes',
                'nullable',
                'uuid',
                Rule::exists('folders', 'id')->where(static fn ($query) => $query->where('tenant_id', $tenantId)),
            ],
        ];
    }
}
