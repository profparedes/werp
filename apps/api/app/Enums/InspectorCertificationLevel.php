<?php

declare(strict_types=1);

namespace App\Enums;

enum InspectorCertificationLevel: string
{
    case Level1 = 'level_1';
    case Level2 = 'level_2';
    case Level3 = 'level_3';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
