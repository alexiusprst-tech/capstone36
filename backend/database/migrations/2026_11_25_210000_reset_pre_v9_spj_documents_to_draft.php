<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('spj_documents')) {
            return;
        }

        DB::table('spj_documents')
            ->where('status', 'FINAL')
            ->update([
                'status' => 'DRAFT',
                'file_path' => null,
                'updated_at' => now(),
            ]);
    }

    public function down(): void
    {
        // Idempotent cache invalidation; documents regenerate deterministically on demand.
    }
};
