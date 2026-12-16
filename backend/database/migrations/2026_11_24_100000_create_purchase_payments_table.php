<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_transactions', function (Blueprint $table) {
            $table->string('supplier_invoice_number', 100)->nullable()->after('invoice_number');
            $table->date('supplier_invoice_date')->nullable()->after('supplier_invoice_number');
            $table->date('supplier_invoice_due_date')->nullable()->after('supplier_invoice_date');
            $table->text('supplier_invoice_notes')->nullable()->after('supplier_invoice_due_date');
            $table->timestamp('supplier_invoice_sent_at')->nullable()->after('supplier_invoice_notes');
            $table->unsignedBigInteger('supplier_invoice_sent_by')->nullable()->after('supplier_invoice_sent_at');
            $table->string('payment_status', 30)->default('UNINVOICED')->after('status');
            $table->timestamp('paid_at')->nullable()->after('payment_status');
            $table->index('payment_status');
        });

        Schema::create('purchase_payments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_transaction_id')->constrained('purchase_transactions')->cascadeOnDelete();
            $table->unsignedBigInteger('supplier_id')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('purchase_code', 80);
            $table->string('supplier_invoice_number', 100);
            $table->string('provider', 32)->default('midtrans');
            $table->string('provider_order_id', 80)->unique();
            $table->string('provider_transaction_id', 100)->nullable()->index();
            $table->string('payment_method', 32); // Virtual Account | QRIS
            $table->string('payment_channel', 32); // bca | bni | bri | permata | qris
            $table->unsignedBigInteger('amount');
            $table->string('currency', 8)->default('IDR');
            $table->string('status', 24)->default('pending'); // pending | paid | expired | failed | cancelled
            $table->string('provider_status', 32)->nullable();
            $table->string('va_number', 64)->nullable();
            $table->string('va_bank', 32)->nullable();
            $table->text('qris_url')->nullable();
            $table->text('qris_string')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('paid_at')->nullable();
            $table->timestamp('verified_at')->nullable();
            $table->json('raw_charge_response')->nullable();
            $table->json('raw_status_response')->nullable();
            $table->timestamps();

            $table->index(['purchase_transaction_id', 'status']);
            $table->index(['purchase_code', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_payments');
        Schema::table('purchase_transactions', function (Blueprint $table) {
            $table->dropIndex(['payment_status']);
            $table->dropColumn([
                'supplier_invoice_number',
                'supplier_invoice_date',
                'supplier_invoice_due_date',
                'supplier_invoice_notes',
                'supplier_invoice_sent_at',
                'supplier_invoice_sent_by',
                'payment_status',
                'paid_at',
            ]);
        });
    }
};
