<?php

declare(strict_types=1);

namespace App\Support\Catalog;

/**
 * Resolves catalog labels from the current request locale (`lang/{locale}/catalog.php`).
 *
 * The catalog metadata itself keeps stable keys/values; only human labels are
 * translated. When the Laravel translator is not available (e.g. isolated unit
 * tests constructing `new ModuleCatalog`), it falls back to the default
 * `pt_BR` language file.
 */
final class CatalogLabels
{
    public static function get(string $key): string
    {
        if (function_exists('app')) {
            $app = app();

            if ($app !== null && $app->bound('translator')) {
                $translated = $app->make('translator')->get('catalog.'.$key);

                if (is_string($translated)) {
                    return $translated;
                }
            }
        }

        return self::fallback($key);
    }

    private static function fallback(string $key): string
    {
        /** @var array<string, mixed>|null $catalog */
        static $catalog = null;

        if ($catalog === null) {
            /** @var array<string, mixed> $loaded */
            $loaded = require dirname(__DIR__, 3).'/lang/pt_BR/catalog.php';
            $catalog = $loaded;
        }

        $value = $catalog;

        foreach (explode('.', $key) as $segment) {
            if (! is_array($value) || ! array_key_exists($segment, $value)) {
                return $key;
            }

            $value = $value[$segment];
        }

        return is_string($value) ? $value : $key;
    }
}
