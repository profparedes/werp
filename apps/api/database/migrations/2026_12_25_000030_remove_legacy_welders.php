<?php

declare(strict_types=1);

use App\Support\Database\SqliteTableRebuilder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * @var list<string>
     */
    private const OPERATIONAL_HIDEABLE_COLUMNS = ['registration_code', 'status', 'notes'];

    public function up(): void
    {
        $this->migrateModuleSettings();
        $this->clearLegacyFolders();
        $this->removeRemainingLegacyFileLinks();

        $driver = DB::getDriverName();

        if ($driver === 'pgsql') {
            DB::statement('ALTER TABLE rqs DROP CONSTRAINT IF EXISTS rqs_welder_id_foreign');
            DB::statement('DROP INDEX IF EXISTS rqs_welder_id_index');
            DB::statement('ALTER TABLE rqs DROP COLUMN IF EXISTS welder_id');

            DB::statement('ALTER TABLE joints DROP CONSTRAINT IF EXISTS joints_welder_id_foreign');
            DB::statement('DROP INDEX IF EXISTS joints_welder_id_index');
            DB::statement('ALTER TABLE joints DROP COLUMN IF EXISTS welder_id');

            DB::statement('DROP TABLE IF EXISTS welders');

            return;
        }

        if ($driver !== 'sqlite') {
            throw new RuntimeException('Driver não suportado nesta migration: '.$driver);
        }

        DB::statement('DROP INDEX IF EXISTS "rqs_welder_id_index"');
        DB::statement('DROP INDEX IF EXISTS "joints_welder_id_index"');

        foreach (['rqs', 'joints'] as $table) {
            SqliteTableRebuilder::rebuild($table, function (string $sql): string {
                $updated = preg_replace(
                    '/,\s*"welder_id"\s+varchar(?:\s+not\s+null)?/i',
                    '',
                    $sql,
                    1,
                    $columnReplacements
                );

                if ($columnReplacements !== 1) {
                    $updated = preg_replace(
                        '/"welder_id"\s+varchar(?:\s+not\s+null)?\s*,?\s*/i',
                        '',
                        $sql,
                        1,
                        $columnReplacements
                    );
                }

                if ($columnReplacements !== 1) {
                    throw new RuntimeException("Não foi possível remover welder_id no DDL SQLite de {$table}.");
                }

                $updated = preg_replace(
                    '/,\s*foreign\s+key\s*\(\s*"welder_id"\s*\)\s+references\s+"welders"\s*\(\s*"id"\s*\)(?:\s+on\s+delete\s+\w+)?/i',
                    '',
                    (string) $updated,
                    1,
                    $fkReplacements
                );

                if ($fkReplacements !== 1) {
                    throw new RuntimeException("Não foi possível remover a FK de welder_id no DDL SQLite de {$table}.");
                }

                return (string) $updated;
            });
        }

        // Keep inspections after joints in SQLite's schema order so cascading
        // tenant deletion removes child inspections before restricted joints.
        SqliteTableRebuilder::rebuild('inspections', static fn (string $sql): string => $sql);

        Schema::dropIfExists('welders');
    }

    public function down(): void
    {
        // Cleanup is intentionally irreversible: the legacy table/columns and
        // orphan links were removed permanently, and recreating them would lose
        // the original relation between welders and records.
    }

    private function migrateModuleSettings(): void
    {
        $legacyRows = DB::table('tenant_module_settings')
            ->where('module_key', 'welders')
            ->get(['tenant_id', 'is_enabled', 'hidden_columns']);

        foreach ($legacyRows as $legacy) {
            $tenantId = (string) $legacy->tenant_id;

            $operationalExists = DB::table('tenant_module_settings')
                ->where('tenant_id', $tenantId)
                ->where('module_key', 'operational')
                ->exists();

            if ($operationalExists) {
                DB::table('tenant_module_settings')
                    ->where('tenant_id', $tenantId)
                    ->where('module_key', 'welders')
                    ->delete();

                continue;
            }

            $hiddenColumns = array_values(array_intersect(
                $this->parseHiddenColumns($legacy->hidden_columns),
                self::OPERATIONAL_HIDEABLE_COLUMNS,
            ));

            $update = [
                'module_key' => 'operational',
                'hidden_columns' => DB::getDriverName() === 'pgsql'
                    ? $this->toPostgresArrayLiteral($hiddenColumns)
                    : json_encode($hiddenColumns, JSON_THROW_ON_ERROR),
            ];

            DB::table('tenant_module_settings')
                ->where('tenant_id', $tenantId)
                ->where('module_key', 'welders')
                ->update($update);
        }
    }

    private function clearLegacyFolders(): void
    {
        DB::table('folders')
            ->where('module_key', 'welders')
            ->update(['module_key' => null]);
    }

    private function removeRemainingLegacyFileLinks(): void
    {
        DB::table('file_links')
            ->where('entity_type', 'welders')
            ->delete();
    }

    /**
     * @return list<string>
     */
    private function parseHiddenColumns(mixed $value): array
    {
        if (is_array($value)) {
            return array_values(array_filter($value, 'is_string'));
        }

        if (! is_string($value) || trim($value) === '') {
            return [];
        }

        $trimmed = trim($value);

        if (str_starts_with($trimmed, '[')) {
            $decoded = json_decode($trimmed, true);

            return is_array($decoded)
                ? array_values(array_filter($decoded, 'is_string'))
                : [];
        }

        if (str_starts_with($trimmed, '{') && str_ends_with($trimmed, '}')) {
            $inner = substr($trimmed, 1, -1);

            if ($inner === '') {
                return [];
            }

            return array_map(
                static fn (string $item): string => trim($item, "\" \t\n\r\0\x0B"),
                explode(',', $inner)
            );
        }

        return [];
    }

    /**
     * @param  list<string>  $values
     */
    private function toPostgresArrayLiteral(array $values): string
    {
        $escaped = array_map(
            static fn (string $value): string => '"'.str_replace(['\\', '"'], ['\\\\', '\\"'], $value).'"',
            $values
        );

        return '{'.implode(',', $escaped).'}';
    }
};
