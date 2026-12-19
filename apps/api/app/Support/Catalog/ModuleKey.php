<?php

declare(strict_types=1);

namespace App\Support\Catalog;

/**
 * Chaves oficiais dos 12 módulos de soldagem do WERP.
 *
 * A ordem dos cases é a ordem exibida no catálogo e na sidebar.
 */
enum ModuleKey: string
{
    case Companies = 'companies';
    case Projects = 'projects';
    case Welders = 'welders';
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
