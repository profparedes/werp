<?php

declare(strict_types=1);

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Rebuilds a SQLite table from its original DDL so additive migrations can
 * alter columns while preserving CHECK constraints, foreign keys, and indexes.
 */
final class SqliteTableRebuilder
{
    /**
     * @param  callable(string): string  $transform
     */
    public static function rebuild(string $table, callable $transform): void
    {
        $tableRow = DB::selectOne(
            "select sql from sqlite_master where type = 'table' and name = ?",
            [$table]
        );

        if ($tableRow === null || ! is_string($tableRow->sql) || $tableRow->sql === '') {
            throw new RuntimeException("Tabela SQLite não encontrada para reconstrução: {$table}.");
        }

        $indexSqls = array_map(
            static fn (object $row): string => (string) $row->sql,
            array_filter(
                DB::select(
                    "select sql from sqlite_master where type = 'index' and tbl_name = ? and sql is not null order by name",
                    [$table]
                ),
                static fn (object $row): bool => is_string($row->sql) && $row->sql !== ''
            )
        );

        $newSql = $transform((string) $tableRow->sql);
        $temporaryTable = '__werp_rebuild_'.$table;

        $temporarySql = preg_replace(
            '/^CREATE TABLE\s+["`\[]?'.preg_quote($table, '/').'["`\]]?/i',
            'CREATE TABLE "'.$temporaryTable.'"',
            $newSql,
            1,
            $replacements
        );

        if ($replacements !== 1) {
            throw new RuntimeException("Não foi possível reescrever o DDL da tabela SQLite {$table}.");
        }

        $sourceColumns = array_map(
            static fn (object $column): string => (string) $column->name,
            DB::select('pragma table_info("'.$table.'")')
        );

        $foreignKeysEnabled = (int) (DB::selectOne('PRAGMA foreign_keys')->foreign_keys ?? 0) === 1;

        DB::statement('PRAGMA foreign_keys = OFF');

        try {
            DB::statement('DROP TABLE IF EXISTS "'.$temporaryTable.'"');
            DB::statement((string) $temporarySql);

            $targetColumns = array_values(array_filter(
                array_map(
                    static fn (object $column): string => (string) $column->name,
                    DB::select('pragma table_info("'.$temporaryTable.'")')
                ),
                static fn (string $column): bool => in_array($column, $sourceColumns, true)
            ));

            $quotedColumns = implode(', ', array_map(
                static fn (string $column): string => '"'.str_replace('"', '""', $column).'"',
                $targetColumns
            ));

            DB::statement(
                'INSERT INTO "'.$temporaryTable.'" ('.$quotedColumns.') SELECT '.$quotedColumns.' FROM "'.$table.'"'
            );
            DB::statement('DROP TABLE "'.$table.'"');
            DB::statement('ALTER TABLE "'.$temporaryTable.'" RENAME TO "'.$table.'"');

            foreach ($indexSqls as $indexSql) {
                DB::statement($indexSql);
            }
        } finally {
            if ($foreignKeysEnabled) {
                DB::statement('PRAGMA foreign_keys = ON');
            }
        }
    }
}
