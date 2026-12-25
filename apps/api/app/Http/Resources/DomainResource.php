<?php

declare(strict_types=1);

namespace App\Http\Resources;

use BackedEnum;
use Carbon\CarbonInterface;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Base resource for domain items.
 *
 * Serializes `id`, `tenant_id`, fields defined in `fields()`, and ISO-8601
 * timestamps. Use `enumValue()` and `dateValue()` to keep the contract
 * consistent across modules.
 */
abstract class DomainResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => (string) $this->id,
            'tenant_id' => (string) $this->tenant_id,
            ...$this->fields(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }

    /**
     * Module business fields (without id/tenant/timestamps).
     *
     * @return array<string, mixed>
     */
    abstract protected function fields(): array;

    protected function enumValue(BackedEnum|string|null $value): ?string
    {
        if ($value instanceof BackedEnum) {
            return (string) $value->value;
        }

        return $value;
    }

    protected function dateValue(CarbonInterface|string|null $value): ?string
    {
        if ($value instanceof CarbonInterface) {
            return $value->format('Y-m-d');
        }

        return $value;
    }
}
