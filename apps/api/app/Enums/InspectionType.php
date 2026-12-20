<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Modalidades de inspeção/END (também usadas como modalidade de certificação
 * do inspetor e, em WERP-017, como tipo de ensaio da inspeção).
 */
enum InspectionType: string
{
    case Evs = 'evs';
    case Lp = 'lp';
    case Pm = 'pm';
    case Us = 'us';
    case Rx = 'rx';
    case Vt = 'vt';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
