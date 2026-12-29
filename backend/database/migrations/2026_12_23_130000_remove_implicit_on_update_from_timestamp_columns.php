<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Remove MariaDB/MySQL implicit `DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP`
     * from non-nullable first TIMESTAMP columns so subsequent row updates (e.g. `markArrived`)
     * never overwrite `dispatched_at`, `expires_at`, or `ready_at` with local server clock.
     */
    public function up(): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'], true)) {
            return;
        }

        if (Schema::hasTable('sales_order_shipments') && Schema::hasColumn('sales_order_shipments', 'dispatched_at')) {
            DB::statement('ALTER TABLE `sales_order_shipments` MODIFY `dispatched_at` TIMESTAMP NULL DEFAULT NULL');
        }

        if (Schema::hasTable('invoice_deliveries') && Schema::hasColumn('invoice_deliveries', 'expires_at')) {
            DB::statement('ALTER TABLE `invoice_deliveries` MODIFY `expires_at` TIMESTAMP NULL DEFAULT NULL');
        }

        if (Schema::hasTable('spj_ready_bundles') && Schema::hasColumn('spj_ready_bundles', 'ready_at')) {
            DB::statement('ALTER TABLE `spj_ready_bundles` MODIFY `ready_at` TIMESTAMP NULL DEFAULT NULL');
        }
    }

    public function down(): void
    {
        // Intentionally non-destructive: keeping TIMESTAMP NULL avoids re-introducing ON UPDATE data corruption.
    }
};
