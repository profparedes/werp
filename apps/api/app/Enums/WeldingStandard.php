<?php

declare(strict_types=1);

namespace App\Enums;

enum WeldingStandard: string
{
    case AsmeIx = 'asme_ix';
    case AwsD11 = 'aws_d1_1';
    case Api1104 = 'api_1104';
    case Iso9606 = 'iso_9606';
    case Other = 'other';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
