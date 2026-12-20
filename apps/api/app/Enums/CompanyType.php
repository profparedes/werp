<?php

declare(strict_types=1);

namespace App\Enums;

enum CompanyType: string
{
    case Customer = 'customer';
    case Supplier = 'supplier';
    case Partner = 'partner';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
