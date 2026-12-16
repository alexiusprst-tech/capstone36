<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('purchase_transactions') && Schema::hasColumn('purchase_transactions', 'warehouse_request_id')) {
            // Null out any dangling legacy warehouse_request_id references before indexing/constraining.
            if (Schema::hasTable('warehouse_requests')) {
                DB::table('purchase_transactions')
                    ->whereNotNull('warehouse_request_id')
                    ->whereNotIn('warehouse_request_id', DB::table('warehouse_requests')->select('id'))
                    ->update(['warehouse_request_id' => null]);
            }

            Schema::table('purchase_transactions', function (Blueprint $table) {
                $table->index('warehouse_request_id', 'idx_purchase_tx_warehouse_req_id');
            });
        }

        if (Schema::hasTable('purchase_payments') && Schema::hasColumn('purchase_payments', 'supplier_id')) {
            if (Schema::hasTable('suppliers')) {
                DB::table('purchase_payments')
                    ->whereNotNull('supplier_id')
                    ->whereNotIn('supplier_id', DB::table('suppliers')->select('id'))
                    ->update(['supplier_id' => null]);
            }

            Schema::table('purchase_payments', function (Blueprint $table) {
                $table->index('supplier_id', 'idx_purchase_payments_supplier_id');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('purchase_transactions')) {
            Schema::table('purchase_transactions', function (Blueprint $table) {
                $table->dropIndex('idx_purchase_tx_warehouse_req_id');
            });
        }

        if (Schema::hasTable('purchase_payments')) {
            Schema::table('purchase_payments', function (Blueprint $table) {
                $table->dropIndex('idx_purchase_payments_supplier_id');
            });
        }
    }
};
