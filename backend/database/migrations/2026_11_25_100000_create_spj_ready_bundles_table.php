<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('spj_ready_bundles', function (Blueprint $table) {
            $table->id();
            $table->foreignId('spj_project_id')->constrained()->restrictOnDelete();
            $table->foreignId('sales_order_id')->constrained()->restrictOnDelete();
            $table->foreignId('ready_by')->constrained('users')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->char('fingerprint', 64);
            $table->json('manifest');
            $table->timestamp('ready_at');
            $table->unique(['spj_project_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('spj_ready_bundles');
    }
};
