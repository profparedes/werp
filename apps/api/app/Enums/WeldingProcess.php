<?php

declare(strict_types=1);

namespace App\Enums;

enum WeldingProcess: string
{
    case Tig = 'tig';
    case MigMag = 'mig_mag';
    case Er = 'er';
    case Fcaw = 'fcaw';
    case Saw = 'saw';
    case Ofw = 'ofw';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
