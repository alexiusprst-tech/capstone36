<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('invoice_payments', function (Blueprint $table) {
            if (! Schema::hasColumn('invoice_payments', 'confirmation_status')) {
                $table->string('confirmation_status', 24)->nullable()->after('verified_at');
            }
            if (! Schema::hasColumn('invoice_payments', 'confirmation_claimed_at')) {
                $table->timestamp('confirmation_claimed_at')->nullable()->after('confirmation_status');
            }
            if (! Schema::hasColumn('invoice_payments', 'confirmation_failed_at')) {
                $table->timestamp('confirmation_failed_at')->nullable()->after('confirmation_sent_at');
            }
            if (! Schema::hasColumn('invoice_payments', 'confirmation_error')) {
                $table->string('confirmation_error', 500)->nullable()->after('confirmation_recipient');
            }
        });

        DB::table('invoice_payments')
            ->whereNotNull('confirmation_sent_at')
            ->whereNull('confirmation_status')
            ->update(['confirmation_status' => 'sent']);
    }

    public function down(): void
    {
        Schema::table('invoice_payments', function (Blueprint $table) {
            $drop = array_values(array_filter(
                ['confirmation_status', 'confirmation_claimed_at', 'confirmation_failed_at', 'confirmation_error'],
                fn (string $col) => Schema::hasColumn('invoice_payments', $col),
            ));
            if ($drop !== []) {
                $table->dropColumn($drop);
            }
        });
    }
};
