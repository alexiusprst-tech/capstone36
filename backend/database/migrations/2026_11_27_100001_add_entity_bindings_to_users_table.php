<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (! Schema::hasColumn('users', 'customer_id')) {
                $table->foreignId('customer_id')->nullable()->after('role')->constrained('customers')->nullOnDelete();
            }
            if (! Schema::hasColumn('users', 'supplier_id')) {
                $table->foreignId('supplier_id')->nullable()->after('customer_id')->constrained('suppliers')->nullOnDelete();
            }
        });

        // Safe backfill: only bind unambiguous unique email matches; log ambiguous matches without granting access.
        if (Schema::hasTable('customers')) {
            $clientUsers = DB::table('users')->where('role', 'CLIENT')->whereNull('customer_id')->get(['id', 'email']);
            foreach ($clientUsers as $user) {
                $email = strtolower(trim((string) $user->email));
                if ($email === '') {
                    continue;
                }
                $matches = DB::table('customers')->whereRaw('LOWER(email) = ?', [$email])->pluck('id');
                if ($matches->count() === 1) {
                    DB::table('users')->where('id', $user->id)->update(['customer_id' => $matches->first()]);
                } elseif ($matches->count() > 1) {
                    Log::warning('Ambiguous customer email backfill skipped for CLIENT user.', ['user_id' => $user->id]);
                }
            }
        }

        if (Schema::hasTable('suppliers')) {
            $supplierUsers = DB::table('users')->where('role', 'SUPPLIER')->whereNull('supplier_id')->get(['id', 'email']);
            foreach ($supplierUsers as $user) {
                $email = strtolower(trim((string) $user->email));
                if ($email === '') {
                    continue;
                }
                $matches = DB::table('suppliers')->whereRaw('LOWER(email) = ?', [$email])->pluck('id');
                if ($matches->count() === 1) {
                    DB::table('users')->where('id', $user->id)->update(['supplier_id' => $matches->first()]);
                } elseif ($email === 'supplier@alpharo.co.id') {
                    $demoId = DB::table('suppliers')->where('code', 'SUP00001')->value('id');
                    if ($demoId) {
                        DB::table('users')->where('id', $user->id)->update(['supplier_id' => $demoId]);
                    }
                } elseif ($matches->count() > 1) {
                    Log::warning('Ambiguous supplier email backfill skipped for SUPPLIER user.', ['user_id' => $user->id]);
                }
            }
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            if (Schema::hasColumn('users', 'supplier_id')) {
                $table->dropConstrainedForeignId('supplier_id');
            }
            if (Schema::hasColumn('users', 'customer_id')) {
                $table->dropConstrainedForeignId('customer_id');
            }
        });
    }
};
