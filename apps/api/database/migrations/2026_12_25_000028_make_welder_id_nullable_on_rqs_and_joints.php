<?php

declare(strict_types=1);

use App\Support\Database\SqliteTableRebuilder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE rqs ALTER COLUMN welder_id DROP NOT NULL');
            DB::statement('ALTER TABLE joints ALTER COLUMN welder_id DROP NOT NULL');

            return;
        }

        if (DB::getDriverName() !== 'sqlite') {
            throw new RuntimeException('Driver não suportado nesta migration: '.DB::getDriverName());
        }

        foreach (['rqs', 'joints'] as $table) {
            SqliteTableRebuilder::rebuild($table, function (string $sql): string {
                $updated = preg_replace('/("welder_id"\s+varchar)\s+not\s+null/i', '$1', $sql, 1, $replacements);

                if ($replacements !== 1) {
                    throw new RuntimeException('Não foi possível tornar welder_id nullable no DDL SQLite.');
                }

                return (string) $updated;
            });
        }

        // Keep inspections after joints in SQLite's schema order so cascading
        // tenant deletion removes child inspections before restricted joints.
        SqliteTableRebuilder::rebuild('inspections', static fn (string $sql): string => $sql);
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE rqs ALTER COLUMN welder_id SET NOT NULL');
            DB::statement('ALTER TABLE joints ALTER COLUMN welder_id SET NOT NULL');

            return;
        }

        if (DB::getDriverName() !== 'sqlite') {
            throw new RuntimeException('Driver não suportado nesta migration: '.DB::getDriverName());
        }

        foreach (['rqs', 'joints'] as $table) {
            SqliteTableRebuilder::rebuild($table, function (string $sql): string {
                $updated = preg_replace(
                    '/("welder_id"\s+varchar)(?!\s+not\s+null)/i',
                    '$1 not null',
                    $sql,
                    1,
                    $replacements
                );

                if ($replacements !== 1) {
                    throw new RuntimeException('Não foi possível restaurar welder_id NOT NULL no DDL SQLite.');
                }

                return (string) $updated;
            });
        }

        SqliteTableRebuilder::rebuild('inspections', static fn (string $sql): string => $sql);
    }
};
