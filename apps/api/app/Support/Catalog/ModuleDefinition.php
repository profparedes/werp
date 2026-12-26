<?php

declare(strict_types=1);

namespace App\Support\Catalog;

use InvalidArgumentException;

/**
 * Immutable definition of an official catalog module.
 */
final readonly class ModuleDefinition
{
    /**
     * @param  list<ModuleColumnDefinition>  $columns
     * @param  list<string>  $sortableColumns
     * @param  list<string>  $filterableColumns
     */
    public function __construct(
        public ModuleKey $key,
        public string $label,
        public string $singularLabel,
        public string $description,
        public string $icon,
        public string $apiEndpoint,
        public string $filesFolder,
        public array $columns,
        public array $sortableColumns = [],
        public array $filterableColumns = [],
    ) {
        if ($this->columns === []) {
            throw new InvalidArgumentException(
                sprintf('O módulo "%s" precisa de ao menos uma coluna.', $this->key->value)
            );
        }

        if (trim($this->filesFolder) === '') {
            throw new InvalidArgumentException(
                sprintf('O módulo "%s" precisa de uma pasta de arquivos.', $this->key->value)
            );
        }

        if (trim($this->singularLabel) === '') {
            throw new InvalidArgumentException(
                sprintf('O módulo "%s" precisa de um rótulo singular.', $this->key->value)
            );
        }

        if (preg_match('/^[a-z0-9-]+$/', $this->apiEndpoint) !== 1) {
            throw new InvalidArgumentException(
                sprintf('O endpoint do módulo "%s" deve conter apenas letras minúsculas, números e hífens.', $this->key->value)
            );
        }

        $keys = $this->columnKeys();

        if (count($keys) !== count(array_unique($keys))) {
            throw new InvalidArgumentException(
                sprintf('O módulo "%s" possui chaves de coluna duplicadas.', $this->key->value)
            );
        }

        foreach ($this->filterableColumns as $columnKey) {
            if (! in_array($columnKey, $keys, true)) {
                throw new InvalidArgumentException(
                    sprintf('O filtro "%s" do módulo "%s" não corresponde a uma coluna do catálogo.', $columnKey, $this->key->value)
                );
            }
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
     *     singular_label: string,
     *     description: string,
     *     icon: string,
     *     api_endpoint: string,
     *     files_folder: string,
     *     sortable_columns: list<string>,
     *     filterable_columns: list<string>,
     *     columns: list<array<string, mixed>>
     * }
     */
    public function toArray(): array
    {
        return [
            'key' => $this->key->value,
            'label' => $this->label,
            'singular_label' => $this->singularLabel,
            'description' => $this->description,
            'icon' => $this->icon,
            'api_endpoint' => $this->apiEndpoint,
            'files_folder' => $this->filesFolder,
            'sortable_columns' => array_values($this->sortableColumns),
            'filterable_columns' => array_values($this->filterableColumns),
            'columns' => array_map(
                static fn (ModuleColumnDefinition $column): array => $column->toArray(),
                $this->columns,
            ),
        ];
    }
}
