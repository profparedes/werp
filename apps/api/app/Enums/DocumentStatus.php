<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Lifecycle of revisable technical documents (RQPS, EPS, and IEIS).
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
