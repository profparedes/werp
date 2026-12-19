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
        if (DB::getDriverName() === 'pgsql') {
            DB::statement(<<<'SQL'
                CREATE TABLE tenant_module_settings (
                    tenant_id UUID NOT NULL REFERENCES tenants(id) ON DELETE CASCADE,
                    module_key VARCHAR(50) NOT NULL,
                    is_enabled BOOLEAN NOT NULL DEFAULT TRUE,
                    hidden_columns TEXT[] NOT NULL DEFAULT '{}',
                    updated_at TIMESTAMPTZ NOT NULL DEFAULT now(),
                    PRIMARY KEY (tenant_id, module_key)
                )
            SQL);

            return;
        }

        Schema::create('tenant_module_settings', function (Blueprint $table): void {
            $table->uuid('tenant_id');
            $table->string('module_key', 50);
            $table->boolean('is_enabled')->default(true);
            $table->json('hidden_columns')->default('[]');
            $table->timestampTz('updated_at')->nullable()->useCurrent();
            $table->primary(['tenant_id', 'module_key']);
            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('tenant_module_settings');
    }
};
