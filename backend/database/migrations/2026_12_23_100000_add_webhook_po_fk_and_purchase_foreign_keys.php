<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('payment_webhook_events') && ! Schema::hasColumn('payment_webhook_events', 'purchase_payment_id')) {
            Schema::table('payment_webhook_events', function (Blueprint $table) {
                $table->foreignId('purchase_payment_id')
                    ->nullable()
                    ->after('invoice_payment_id')
                    ->constrained('purchase_payments')
                    ->nullOnDelete();
            });
        }

        if (Schema::hasTable('purchase_transactions') && Schema::hasTable('warehouse_requests') && Schema::hasColumn('purchase_transactions', 'warehouse_request_id')) {
            DB::table('purchase_transactions')
                ->whereNotNull('warehouse_request_id')
                ->whereNotIn('warehouse_request_id', DB::table('warehouse_requests')->select('id'))
                ->update(['warehouse_request_id' => null]);

            if (! $this->hasForeignKey('purchase_transactions', 'warehouse_request_id')) {
                Schema::table('purchase_transactions', function (Blueprint $table) {
                    $table->foreign('warehouse_request_id', 'fk_purchase_tx_warehouse_req')
                        ->references('id')
                        ->on('warehouse_requests')
                        ->nullOnDelete();
                });
            }
        }

        if (Schema::hasTable('purchase_payments') && Schema::hasTable('suppliers') && Schema::hasColumn('purchase_payments', 'supplier_id')) {
            DB::table('purchase_payments')
                ->whereNotNull('supplier_id')
                ->whereNotIn('supplier_id', DB::table('suppliers')->select('id'))
                ->update(['supplier_id' => null]);

            if (! $this->hasForeignKey('purchase_payments', 'supplier_id')) {
                Schema::table('purchase_payments', function (Blueprint $table) {
                    $table->foreign('supplier_id', 'fk_purchase_payments_supplier')
                        ->references('id')
                        ->on('suppliers')
                        ->nullOnDelete();
                });
            }
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('purchase_payments') && $this->hasForeignKey('purchase_payments', 'supplier_id')) {
            Schema::table('purchase_payments', function (Blueprint $table) {
                $table->dropForeign('fk_purchase_payments_supplier');
            });
        }

        if (Schema::hasTable('purchase_transactions') && $this->hasForeignKey('purchase_transactions', 'warehouse_request_id')) {
            Schema::table('purchase_transactions', function (Blueprint $table) {
                $table->dropForeign('fk_purchase_tx_warehouse_req');
            });
        }

        if (Schema::hasTable('payment_webhook_events') && Schema::hasColumn('payment_webhook_events', 'purchase_payment_id')) {
            Schema::table('payment_webhook_events', function (Blueprint $table) {
                $table->dropConstrainedForeignId('purchase_payment_id');
            });
        }
    }

    private function hasForeignKey(string $table, string $column): bool
    {
        foreach (Schema::getForeignKeys($table) as $fk) {
            if (in_array($column, $fk['columns'] ?? [], true)) {
                return true;
            }
        }

        return false;
    }
};
