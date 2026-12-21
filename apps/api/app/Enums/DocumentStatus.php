<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Ciclo de vida dos documentos técnicos revisáveis (RQPS, EPS e IEIS).
 */
enum DocumentStatus: string
{
    case Active = 'active';
    case Superseded = 'superseded';
    case Archived = 'archived';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
