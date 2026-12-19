<?php

declare(strict_types=1);

namespace App\Support\Catalog;

use InvalidArgumentException;

/**
 * Definição imutável de um módulo do catálogo oficial.
 */
final readonly class ModuleDefinition
{
    /**
     * @param  list<ModuleColumnDefinition>  $columns
     */
    public function __construct(
        public ModuleKey $key,
        public string $label,
        public string $description,
        public string $icon,
        public array $columns,
    ) {
        if ($this->columns === []) {
            throw new InvalidArgumentException(
                sprintf('O módulo "%s" precisa de ao menos uma coluna.', $this->key->value)
            );
        }

        $keys = $this->columnKeys();

        if (count($keys) !== count(array_unique($keys))) {
            throw new InvalidArgumentException(
                sprintf('O módulo "%s" possui chaves de coluna duplicadas.', $this->key->value)
            );
        }
    }

    public function column(string $key): ?ModuleColumnDefinition
    {
        foreach ($this->columns as $column) {
            if ($column->key === $key) {
                return $column;
            }
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public function columnKeys(): array
    {
        return array_map(
            static fn (ModuleColumnDefinition $column): string => $column->key,
            $this->columns,
        );
    }

    /**
     * @return list<string>
     */
    public function hideableColumnKeys(): array
    {
        return array_values(array_map(
            static fn (ModuleColumnDefinition $column): string => $column->key,
            array_filter(
                $this->columns,
                static fn (ModuleColumnDefinition $column): bool => $column->hideable,
            ),
        ));
    }

    /**
     * @return array{
     *     key: string,
     *     label: string,
     *     description: string,
     *     icon: string,
     *     columns: list<array<string, mixed>>
     * }
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key->value,
            'label' => $this->label,
            'description' => $this->description,
            'icon' => $this->icon,
            'columns' => array_map(
                static fn (ModuleColumnDefinition $column): array => $column->toArray(),
                $this->columns,
            ),
        ];
    }
}
