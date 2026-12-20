<?php

declare(strict_types=1);

namespace App\Http\Resources;

use App\Support\Catalog\ModuleDefinition;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Módulo do catálogo oficial combinado com o estado efetivo do tenant.
 *
 * @property ModuleDefinition $resource
 */
final class ModuleSettingResource extends JsonResource
{
    /**
     * @param  list<string>  $hiddenColumns
     */
    public function __construct(
        ModuleDefinition $module,
        private readonly bool $isEnabled,
        private readonly array $hiddenColumns,
    ) {
        parent::__construct($module);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $data = $this->resource->toArray();
        $data['is_enabled'] = $this->isEnabled;
        $data['hidden_columns'] = array_values($this->hiddenColumns);

        return $data;
    }
}
