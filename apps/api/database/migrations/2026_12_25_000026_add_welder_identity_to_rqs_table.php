<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('rqs', function (Blueprint $table): void {
            $table->string('welder_name', 150)->nullable();
            $table->string('sinete', 30)->nullable();
            $table->index(['tenant_id', 'welder_name'], 'rqs_tenant_welder_name_index');
        });
    }

    public function down(): void
    {
        Schema::table('rqs', function (Blueprint $table): void {
            $table->dropIndex('rqs_tenant_welder_name_index');
            $table->dropColumn(['welder_name', 'sinete']);
        });
    }
};
