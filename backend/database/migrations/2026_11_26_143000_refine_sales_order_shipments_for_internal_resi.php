<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_order_shipments', function (Blueprint $table) {
            if (Schema::hasColumn('sales_order_shipments', 'tracking_url')) {
                $table->dropColumn('tracking_url');
            }
            if (Schema::hasColumn('sales_order_shipments', 'vehicle_plate')) {
                $table->dropColumn('vehicle_plate');
            }
            $table->unique('tracking_number');
        });
    }

    public function down(): void
    {
        Schema::table('sales_order_shipments', function (Blueprint $table) {
            $table->dropUnique(['tracking_number']);
            $table->string('tracking_url', 500)->nullable()->after('tracking_number');
            $table->string('vehicle_plate', 40)->nullable()->after('driver_name');
        });
    }
};
