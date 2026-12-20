<?php

declare(strict_types=1);

namespace App\Enums;

enum InspectorStatus: string
{
    case Active = 'active';
    case Expired = 'expired';
    case Inactive = 'inactive';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
