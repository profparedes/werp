<?php

declare(strict_types=1);

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;

/**
 * Cast para listas de strings armazenadas como text[] no PostgreSQL e JSON no SQLite.
 *
 * @implements CastsAttributes<list<string>, list<string>|string|null>
 */
final class TextArray implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     * @return list<string>
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): array
    {
        if ($value === null || $value === '') {
            return [];
        }

        if (is_array($value)) {
            return array_values(array_map('strval', $value));
        }

        if (is_string($value) && str_starts_with($value, '{') && str_ends_with($value, '}')) {
            return $this->parsePostgresArray($value);
        }

        $decoded = json_decode((string) $value, true);

        return is_array($decoded) ? array_values(array_map('strval', $decoded)) : [];
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null) {
            return null;
        }

        $values = array_values(array_map('strval', is_array($value) ? $value : [$value]));

        if ($model->getConnection()->getDriverName() === 'pgsql') {
            return $this->toPostgresArray($values);
        }

        return json_encode($values, JSON_THROW_ON_ERROR);
    }

    /**
     * @return list<string>
     */
    private function parsePostgresArray(string $value): array
    {
        $inner = substr($value, 1, -1);

        if ($inner === '') {
            return [];
        }

        $current = '';
        $inQuotes = false;
        $escaped = false;
        $items = [];
        $length = strlen($inner);

        for ($i = 0; $i < $length; $i++) {
            $char = $inner[$i];

            if ($escaped) {
                $current .= $char;
                $escaped = false;
            } elseif ($char === '\\') {
                $escaped = true;
            } elseif ($char === '"') {
                $inQuotes = ! $inQuotes;
            } elseif ($char === ',' && ! $inQuotes) {
                $items[] = $current;
                $current = '';
            } else {
                $current .= $char;
            }
        }

        if ($escaped) {
            $current .= '\\';
        }

        $items[] = $current;

        return array_values($items);
    }

    /**
     * @param  list<string>  $values
     */
    private function toPostgresArray(array $values): string
    {
        $escaped = array_map(
            static fn (string $item): string => '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $item).'"',
            $values,
        );

        return '{'.implode(',', $escaped).'}';
    }
}
