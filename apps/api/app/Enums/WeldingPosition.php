<?php

declare(strict_types=1);

namespace App\Enums;

enum WeldingPosition: string
{
    case G1 = '1g';
    case G2 = '2g';
    case G3 = '3g';
    case G4 = '4g';
    case G5 = '5g';
    case G6 = '6g';
    case G6r = '6gr';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
