<?php

declare(strict_types=1);

namespace App\Http\Requests\Folder;

use App\Http\Requests\CrudFormRequest;
use App\Models\Folder;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class UpdateFolderRequest extends CrudFormRequest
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
            'name' => ['sometimes', 'required', 'string', 'max:150'],
            'parent_id' => [
                'sometimes',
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

            $record = Folder::query()->find($this->currentRecordId());

            if (! $record instanceof Folder) {
                return;
            }

            $parentId = $this->exists('parent_id')
                ? $this->input('parent_id')
                : $record->parent_id;
            $parentId = $parentId === null || $parentId === '' ? null : (string) $parentId;
            $name = $this->exists('name') ? (string) $this->input('name') : (string) $record->name;

            if ($parentId !== null) {
                if ($parentId === $record->id) {
                    $validator->errors()->add('parent_id', 'A pasta não pode ser movida para dentro de si mesma.');

                    return;
                }

                $cursor = Folder::query()->find($parentId);
                $visited = [];

                while ($cursor instanceof Folder) {
                    if ($cursor->id === $record->id) {
                        $validator->errors()->add(
                            'parent_id',
                            'A pasta não pode ser movida para dentro de uma subpasta sua.',
                        );

                        return;
                    }

                    if ($cursor->parent_id === null || isset($visited[$cursor->parent_id])) {
                        break;
                    }

                    $visited[$cursor->parent_id] = true;
                    $cursor = Folder::query()->find($cursor->parent_id);
                }
            }

            $duplicate = Folder::query()
                ->where('name', $name)
                ->where('id', '!=', $record->id);

            if ($parentId === null) {
                $duplicate->whereNull('parent_id');
            } else {
                $duplicate->where('parent_id', $parentId);
            }

            if ($duplicate->exists()) {
                $validator->errors()->add('name', 'Já existe uma pasta com este nome neste local.');
            }
        });
    }
}
