<?php

declare(strict_types=1);

namespace App\Support\Catalog;

/**
 * Column types accepted by the catalog contract.
 */
enum ModuleColumnType: string
{
    case Text = 'text';
    case Textarea = 'textarea';
    case Date = 'date';
    case Number = 'number';
    case Select = 'select';
    case Boolean = 'boolean';
    case Reference = 'reference';
}
