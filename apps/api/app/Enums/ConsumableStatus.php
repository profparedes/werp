<?php

declare(strict_types=1);

namespace App\Enums;

enum ConsumableStatus: string
{
    case Available = 'available';
    case Consumed = 'consumed';
    case Expired = 'expired';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
