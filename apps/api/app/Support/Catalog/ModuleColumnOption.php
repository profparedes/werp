<?php

declare(strict_types=1);

namespace App\Support\Catalog;

/**
 * Static option for a `select` column.
 */
final readonly class ModuleColumnOption
{
    public function __construct(
        public string $value,
        public string $label,
    ) {}

    /**
     * @return array{value: string, label: string}
     */
    public function toArray(): array
    {
        return [
            'value' => $this->value,
            'label' => $this->label,
        ];
    }
}
