<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('purchase_payments', function (Blueprint $table) {
            $table->boolean('requires_manual_review')->default(false);
        });

        Schema::create('purchase_payment_proofs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('purchase_payment_id')->constrained('purchase_payments')->cascadeOnDelete();
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('file_path');
            $table->string('mime_type', 32);
            $table->char('file_sha256', 64);
            $table->string('status', 16)->default('pending');
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('reason', 500)->nullable();
            $table->timestamps();

            $table->index(['purchase_payment_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('purchase_payment_proofs');
        Schema::table('purchase_payments', fn (Blueprint $table) => $table->dropColumn('requires_manual_review'));
    }
};
