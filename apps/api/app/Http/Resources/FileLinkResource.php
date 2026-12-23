<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Models\FileLink;
use App\Support\Files\FileLinkEntityResolver;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @property FileLink $resource
 */
final class FileLinkResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $resolver = app(FileLinkEntityResolver::class);
        $entityType = (string) $this->entity_type;
        $entityId = (string) $this->entity_id;

        return [
            'id' => (string) $this->id,
            'tenant_id' => (string) $this->tenant_id,
            'file_id' => (string) $this->file_id,
            'entity_type' => $entityType,
            'module_label' => $resolver->moduleLabel($entityType),
            'module_singular_label' => $resolver->moduleSingularLabel($entityType),
            'entity_id' => $entityId,
            'entity_label' => $resolver->entityLabel($entityType, $entityId),
            'created_at' => $this->created_at?->toIso8601String(),
            'file' => $this->whenLoaded(
                'file',
                fn () => $this->file !== null ? FileResource::make($this->file) : null,
            ),
        ];
    }
}
