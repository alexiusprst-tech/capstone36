<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->timestamp('warehouse_requested_at')->nullable()->after('submitted_at');
            $table->foreignId('warehouse_requested_by')->nullable()->after('warehouse_requested_at')->constrained('users')->nullOnDelete();
            $table->timestamp('warehouse_approved_at')->nullable()->after('warehouse_requested_by');
            $table->foreignId('warehouse_approved_by')->nullable()->after('warehouse_approved_at')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('sales_orders', function (Blueprint $table) {
            $table->dropConstrainedForeignId('warehouse_approved_by');
            $table->dropColumn('warehouse_approved_at');
            $table->dropConstrainedForeignId('warehouse_requested_by');
            $table->dropColumn('warehouse_requested_at');
        });
    }
};
