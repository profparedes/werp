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
        Schema::create('personal_access_tokens', function (Blueprint $table): void {
            $table->id();
            $table->uuidMorphs('tokenable');
            $table->text('name');
            $table->string('token', 64)->unique();
            $table->text('abilities')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
        });

        if (DB::getDriverName() === 'pgsql') {
            $this->grantRuntimeAccessIfRoleExists();
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('personal_access_tokens');
    }

    private function grantRuntimeAccessIfRoleExists(): void
    {
        $roleExists = DB::selectOne(
            'select 1 from pg_roles where rolname = ?',
            ['werp_app']
        ) !== null;

        if (! $roleExists) {
            return;
        }

        DB::statement(
            'GRANT SELECT, INSERT, UPDATE, DELETE ON TABLE personal_access_tokens TO werp_app'
        );
        DB::statement(
            'GRANT USAGE, SELECT ON SEQUENCE personal_access_tokens_id_seq TO werp_app'
        );
    }
};
