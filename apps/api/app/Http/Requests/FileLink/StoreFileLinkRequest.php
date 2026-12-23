<?php

declare(strict_types=1);

namespace App\Http\Requests\FileLink;

use App\Http\Requests\CrudFormRequest;
use App\Models\FileLink;
use App\Support\Catalog\ModuleKey;
use App\Support\Files\FileLinkEntityResolver;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

final class StoreFileLinkRequest extends CrudFormRequest
{
    protected function modelClass(): string
    {
        return FileLink::class;
    }

    /**
     * @return array<string, list<mixed>>
     */
    public function rules(): array
    {
        return [
            'file_id' => ['required', 'uuid', $this->tenantExistsRule('files', 'id')],
            'entity_type' => ['required', 'string', Rule::in(ModuleKey::values())],
            'entity_id' => ['required', 'uuid'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (
                $validator->errors()->has('entity_type')
                || $validator->errors()->has('entity_id')
            ) {
                return;
            }

            $entityType = (string) $this->input('entity_type');
            $entityId = (string) $this->input('entity_id');
            $resolver = app(FileLinkEntityResolver::class);

            if ($resolver->find($entityType, $entityId) === null) {
                $validator->errors()->add(
                    'entity_id',
                    'A entidade informada não existe no módulo ou foi excluída.',
                );
            }
        });
    }
}
