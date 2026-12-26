<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('folders', function (Blueprint $table): void {
            $table->string('module_key', 50)->nullable();
        });

        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement(
                'CREATE UNIQUE INDEX folders_tenant_module_key_unique ON folders (tenant_id, module_key) WHERE module_key IS NOT NULL'
            );
        } else {
            Schema::table('folders', function (Blueprint $table): void {
                $table->unique(['tenant_id', 'module_key']);
            });
        }
    }

    public function down(): void
    {
        if (in_array(DB::getDriverName(), ['pgsql', 'sqlite'], true)) {
            DB::statement('DROP INDEX IF EXISTS folders_tenant_module_key_unique');
        } else {
            Schema::table('folders', function (Blueprint $table): void {
                $table->dropUnique(['tenant_id', 'module_key']);
            });
        }

        Schema::table('folders', function (Blueprint $table): void {
            $table->dropColumn('module_key');
        });
    }
};
