<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('audit_log', function (Blueprint $table): void {
            $table->bigIncrements('id');
            $table->uuid('tenant_id');
            $table->uuid('user_id')->nullable();
            $table->string('entity_type', 50);
            $table->uuid('entity_id')->nullable();
            if (DB::getDriverName() === 'pgsql') {
                $table->string('action', 20);
            } else {
                $table->enum('action', ['create', 'update', 'delete', 'job']);
            }
            $table->jsonb('diff')->nullable();
            $table->timestampTz('created_at')->useCurrent();

            $table->foreign('tenant_id')->references('id')->on('tenants')->cascadeOnDelete();
            $table->foreign('user_id')->references('id')->on('users')->nullOnDelete();
            $table->index(['tenant_id', 'entity_type', 'entity_id'], 'idx_audit_log_entity');
        });

        if (DB::getDriverName() === 'pgsql') {
            DB::statement(
                "ALTER TABLE audit_log ADD CONSTRAINT audit_log_action_check CHECK (action IN ('create', 'update', 'delete', 'job'))"
            );
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('audit_log');
    }
};
