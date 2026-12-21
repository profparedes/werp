<?php

declare(strict_types=1);

namespace App\Enums;

enum InspectionResult: string
{
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Pending = 'pending';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
