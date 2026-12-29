<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_order_shipments', function (Blueprint $table) {
            if (Schema::hasColumn('sales_order_shipments', 'arrival_notes')) {
                $table->dropColumn('arrival_notes');
            }
        });
    }

    public function down(): void
    {
        Schema::table('sales_order_shipments', function (Blueprint $table) {
            if (! Schema::hasColumn('sales_order_shipments', 'arrival_notes')) {
                $table->text('arrival_notes')->nullable()->after('notes');
            }
        });
    }
};
