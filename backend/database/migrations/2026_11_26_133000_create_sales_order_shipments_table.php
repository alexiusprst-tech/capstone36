<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sales_order_shipments', function (Blueprint $table) {
            $table->id();
            $table->string('shipment_number', 50)->unique();
            $table->foreignId('sales_order_id')->unique()->constrained('sales_orders')->restrictOnDelete();
            $table->foreignId('spj_ready_bundle_id')->nullable()->constrained('spj_ready_bundles')->nullOnDelete();
            $table->unsignedInteger('spj_bundle_version')->nullable();
            $table->string('status', 30)->default('Dikirim');
            $table->string('courier_name', 120);
            $table->string('tracking_number', 120);
            $table->string('tracking_url', 500)->nullable();
            $table->string('driver_name', 120)->nullable();
            $table->string('vehicle_plate', 40)->nullable();
            $table->text('destination_address');
            $table->json('items_snapshot');
            $table->text('notes')->nullable();
            $table->foreignId('dispatched_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('dispatched_at');
            $table->timestamp('received_at')->nullable();
            $table->string('received_by_name', 150)->nullable();
            $table->text('receipt_notes')->nullable();
            $table->timestamps();

            $table->index(['status', 'dispatched_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sales_order_shipments');
    }
};
