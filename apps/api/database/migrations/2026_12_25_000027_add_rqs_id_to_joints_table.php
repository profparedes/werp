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
        if (DB::getDriverName() === 'sqlite') {
            DB::statement(
                'ALTER TABLE "joints" ADD COLUMN "rqs_id" varchar REFERENCES "rqs"("id") ON DELETE RESTRICT'
            );
            DB::statement('CREATE INDEX "joints_rqs_id_index" ON "joints" ("rqs_id")');

            return;
        }

        Schema::table('joints', function (Blueprint $table): void {
            $table->uuid('rqs_id')->nullable();
            $table->index('rqs_id');
        });

        Schema::table('joints', function (Blueprint $table): void {
            $table->foreign('rqs_id')->references('id')->on('rqs')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        if (DB::getDriverName() === 'sqlite') {
            DB::statement('DROP INDEX IF EXISTS "joints_rqs_id_index"');
            DB::statement('ALTER TABLE "joints" DROP COLUMN "rqs_id"');

            return;
        }

        Schema::table('joints', function (Blueprint $table): void {
            $table->dropForeign(['rqs_id']);
        });

        Schema::table('joints', function (Blueprint $table): void {
            $table->dropIndex(['rqs_id']);
            $table->dropColumn('rqs_id');
        });
    }
};
