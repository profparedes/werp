<?php

declare(strict_types=1);

namespace App\Support\Catalog;

/**
 * Official keys for WERP's 12 welding modules.
 *
 * The order of the cases is the order displayed in the catalog and sidebar.
 */
enum ModuleKey: string
{
    case Companies = 'companies';
    case Projects = 'projects';
    case Operational = 'operational';
    case Rqs = 'rqs';
    case Inspectors = 'inspectors';
    case Equipments = 'equipments';
    case Consumables = 'consumables';
    case Rqps = 'rqps';
    case Eps = 'eps';
    case Ieis = 'ieis';
    case Joints = 'joints';
    case Inspections = 'inspections';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
