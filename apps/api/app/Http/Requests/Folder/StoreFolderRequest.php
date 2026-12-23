<?php

declare(strict_types=1);

namespace App\Http\Requests\Folder;

use App\Http\Requests\CrudFormRequest;
use App\Models\Folder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class StoreFolderRequest extends CrudFormRequest
{
    protected function modelClass(): string
    {
        return Folder::class;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        $tenantId = $this->tenantId();

        return [
            'name' => ['required', 'string', 'max:150'],
            'parent_id' => [
                'nullable',
                'uuid',
                Rule::exists('folders', 'id')->where(static fn ($query) => $query->where('tenant_id', $tenantId)),
            ],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->has('name') || $validator->errors()->has('parent_id')) {
                return;
            }

            $parentId = $this->input('parent_id');
            $name = (string) $this->input('name');

            $query = Folder::query()->where('name', $name);

            if ($parentId === null || $parentId === '') {
                $query->whereNull('parent_id');
            } else {
                $query->where('parent_id', (string) $parentId);
            }

            if ($query->exists()) {
                $validator->errors()->add('name', 'Já existe uma pasta com este nome neste local.');
            }
        });
    }
}
