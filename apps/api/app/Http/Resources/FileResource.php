<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\StoredFile;

/**
 * @property StoredFile $resource
 */
final class FileResource extends DomainResource
{
    protected function fields(): array
    {
        return [
            'folder_id' => $this->folder_id !== null ? (string) $this->folder_id : null,
            'name' => $this->name,
            'mime_type' => $this->mime_type,
            'size_bytes' => (int) $this->size_bytes,
            'uploaded_by' => $this->uploaded_by !== null ? (string) $this->uploaded_by : null,
        ];
    }
}
