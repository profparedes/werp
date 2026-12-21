<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Concerns;

use DateTimeImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Filtros de intervalo de datas (`Y-m-d`) para listagens de módulos com
 * validade/calibração. Valores ausentes, vazios ou inválidos são ignorados.
 */
trait AppliesDateRangeFilters
{
    protected function applyDateRangeFilter(
        Builder $query,
        Request $request,
        string $fromParam,
        string $toParam,
        string $column,
    ): void {
        $from = $this->parseDateFilterValue($request->query($fromParam));
        $to = $this->parseDateFilterValue($request->query($toParam));

        if ($from !== null) {
            $query->whereDate($column, '>=', $from);
        }

        if ($to !== null) {
            $query->whereDate($column, '<=', $to);
        }
    }

    private function parseDateFilterValue(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $value = trim($value);

        if ($value === '') {
            return null;
        }

        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value);

        if ($date === false || $date->format('Y-m-d') !== $value) {
            return null;
        }

        return $value;
    }
}
