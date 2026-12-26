<?php

declare(strict_types=1);

namespace App\Http\Requests\Folder;

use App\Http\Requests\CrudFormRequest;
use App\Models\Folder;
use App\Support\Catalog\ModuleKey;
use Illuminate\Validation\Rule;

final class EnsureModuleFolderRequest extends CrudFormRequest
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
        return [
            'module_key' => ['required', 'string', Rule::in(ModuleKey::values())],
        ];
    }
}
