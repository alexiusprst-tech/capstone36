<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('invoice_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('sales_order_id')->constrained('sales_orders')->cascadeOnDelete();
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('invoice_number', 100)->index();
            $table->string('provider', 40)->default('midtrans');
            $table->string('provider_order_id', 120)->unique();
            $table->string('provider_transaction_id', 120)->nullable()->index();
            $table->string('payment_method', 50); // Virtual Account | QRIS
            $table->string('payment_channel', 40); // bca | bni | bri | permata | qris
            $table->unsignedBigInteger('amount');
            $table->string('currency', 10)->default('IDR');
            $table->string('status', 30)->default('pending')->index(); // pending | paid | expired | failed | cancelled
            $table->string('provider_status', 50)->nullable();
            $table->string('va_number', 80)->nullable();
            $table->string('va_bank', 40)->nullable();
            $table->text('qris_url')->nullable();
            $table->text('qris_string')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('confirmation_sent_at')->nullable();
            $table->string('confirmation_recipient', 255)->nullable();
            $table->json('raw_charge_response')->nullable();
            $table->json('raw_status_response')->nullable();
            $table->timestamps();

            $table->index(['sales_order_id', 'status']);
        });

        Schema::create('payment_webhook_events', function (Blueprint $table) {
            $table->id();
            $table->string('provider', 40)->default('midtrans');
            $table->string('event_key', 64)->unique();
            $table->string('provider_order_id', 120)->nullable()->index();
            $table->foreignId('invoice_payment_id')->nullable()->constrained('invoice_payments')->nullOnDelete();
            $table->boolean('signature_valid')->default(false);
            $table->string('decision', 50)->index();
            $table->json('payload')->nullable();
            $table->timestamp('processed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_webhook_events');
        Schema::dropIfExists('invoice_payments');
    }
};
