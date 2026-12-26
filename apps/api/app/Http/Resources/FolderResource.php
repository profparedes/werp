<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\Folder;

/**
 * @property Folder $resource
 */
final class FolderResource extends DomainResource
{
    protected function fields(): array
    {
        return [
            'parent_id' => $this->parent_id !== null ? (string) $this->parent_id : null,
            'name' => $this->name,
            'module_key' => $this->module_key,
        ];
    }
}
