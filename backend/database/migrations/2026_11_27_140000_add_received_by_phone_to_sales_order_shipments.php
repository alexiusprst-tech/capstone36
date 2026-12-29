<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sales_order_shipments') && ! Schema::hasColumn('sales_order_shipments', 'received_by_phone')) {
            Schema::table('sales_order_shipments', function (Blueprint $table) {
                $table->string('received_by_phone', 40)->nullable()->after('received_by_name');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('sales_order_shipments') && Schema::hasColumn('sales_order_shipments', 'received_by_phone')) {
            Schema::table('sales_order_shipments', function (Blueprint $table) {
                $table->dropColumn('received_by_phone');
            });
        }
    }
};
