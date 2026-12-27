<?php

declare(strict_types=1);

use App\Support\Database\LegacyWelderBackfill;
use Illuminate\Database\Migrations\Migration;

return new class extends Migration
{
    public function up(): void
    {
        app(LegacyWelderBackfill::class)->run();
    }

    public function down(): void
    {
        // Data backfill is intentionally irreversible: rolling it back would
        // delete migrated links or rewrite records created after this migration.
    }
};
