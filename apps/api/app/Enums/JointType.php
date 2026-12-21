<?php

declare(strict_types=1);

namespace App\Enums;

enum JointType: string
{
    case Butt = 'butt';
    case Fillet = 'fillet';
    case Tee = 'tee';
    case Corner = 'corner';
    case Lap = 'lap';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
