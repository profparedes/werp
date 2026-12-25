<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Inspection/NDT types (also used as inspector certification type and as
 * inspection test type).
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
