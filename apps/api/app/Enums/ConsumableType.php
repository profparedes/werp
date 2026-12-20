<?php

declare(strict_types=1);

namespace App\Enums;

enum ConsumableType: string
{
    case Electrode = 'electrode';
    case Wire = 'wire';
    case Gas = 'gas';
    case Other = 'other';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
