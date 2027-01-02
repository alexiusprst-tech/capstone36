<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sales_order_shipments')) {
            if (! Schema::hasColumn('sales_order_shipments', 'batch_number')) {
                Schema::table('sales_order_shipments', function (Blueprint $table) {
                    $table->unsignedInteger('batch_number')->default(1)->after('sales_order_id');
                });
            }

            $existingIndexes = collect(Schema::getIndexes('sales_order_shipments'))->pluck('name')->all();

            if (! in_array('sos_sales_order_id_idx', $existingIndexes, true)) {
                Schema::table('sales_order_shipments', function (Blueprint $table) {
                    $table->index('sales_order_id', 'sos_sales_order_id_idx');
                });
            }

            if (in_array('sales_order_shipments_sales_order_id_unique', $existingIndexes, true)) {
                Schema::table('sales_order_shipments', function (Blueprint $table) {
                    $table->dropUnique('sales_order_shipments_sales_order_id_unique');
                });
            }

            $refreshedIndexes = collect(Schema::getIndexes('sales_order_shipments'))->pluck('name')->all();
            if (! in_array('sos_sales_order_batch_unique', $refreshedIndexes, true)) {
                Schema::table('sales_order_shipments', function (Blueprint $table) {
                    $table->unique(['sales_order_id', 'batch_number'], 'sos_sales_order_batch_unique');
                });
            }
        }

        if (Schema::hasTable('spj_projects')) {
            Schema::table('spj_projects', function (Blueprint $table) {
                if (! Schema::hasColumn('spj_projects', 'doc_delivery_status')) {
                    $table->string('doc_delivery_status', 40)->default('BELUM_DISERAHKAN')->after('status');
                }
                if (! Schema::hasColumn('spj_projects', 'doc_received_at')) {
                    $table->timestamp('doc_received_at')->nullable()->after('doc_delivery_status');
                }
                if (! Schema::hasColumn('spj_projects', 'doc_received_by')) {
                    $table->string('doc_received_by', 150)->nullable()->after('doc_received_at');
                }
                if (! Schema::hasColumn('spj_projects', 'doc_verification_notes')) {
                    $table->text('doc_verification_notes')->nullable()->after('doc_received_by');
                }
                if (! Schema::hasColumn('spj_projects', 'spj_verified_at')) {
                    $table->timestamp('spj_verified_at')->nullable()->after('doc_verification_notes');
                }
                if (! Schema::hasColumn('spj_projects', 'spj_verified_by')) {
                    $table->foreignId('spj_verified_by')->nullable()->after('spj_verified_at')->constrained('users')->nullOnDelete();
                }
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('spj_projects')) {
            if (Schema::hasColumn('spj_projects', 'spj_verified_by')) {
                Schema::table('spj_projects', function (Blueprint $table) {
                    $table->dropConstrainedForeignId('spj_verified_by');
                });
            }

            $dropCols = array_values(array_filter(
                ['doc_delivery_status', 'doc_received_at', 'doc_received_by', 'doc_verification_notes', 'spj_verified_at'],
                fn (string $col) => Schema::hasColumn('spj_projects', $col)
            ));
            if ($dropCols !== []) {
                Schema::table('spj_projects', function (Blueprint $table) use ($dropCols) {
                    $table->dropColumn($dropCols);
                });
            }
        }

        if (Schema::hasTable('sales_order_shipments')) {
            $existingIndexes = collect(Schema::getIndexes('sales_order_shipments'))->pluck('name')->all();

            if (in_array('sos_sales_order_batch_unique', $existingIndexes, true)) {
                Schema::table('sales_order_shipments', function (Blueprint $table) {
                    $table->dropUnique('sos_sales_order_batch_unique');
                });
            }

            $hasMultiBatch = DB::table('sales_order_shipments')
                ->select('sales_order_id')
                ->groupBy('sales_order_id')
                ->havingRaw('COUNT(*) > 1')
                ->exists();

            if (! $hasMultiBatch && ! in_array('sales_order_shipments_sales_order_id_unique', $existingIndexes, true)) {
                Schema::table('sales_order_shipments', function (Blueprint $table) {
                    $table->unique('sales_order_id', 'sales_order_shipments_sales_order_id_unique');
                });
            }

            $refreshedIndexes = collect(Schema::getIndexes('sales_order_shipments'))->pluck('name')->all();
            if (in_array('sos_sales_order_id_idx', $refreshedIndexes, true)
                && in_array('sales_order_shipments_sales_order_id_unique', $refreshedIndexes, true)) {
                Schema::table('sales_order_shipments', function (Blueprint $table) {
                    $table->dropIndex('sos_sales_order_id_idx');
                });
            }

            if (Schema::hasColumn('sales_order_shipments', 'batch_number')) {
                Schema::table('sales_order_shipments', function (Blueprint $table) {
                    $table->dropColumn('batch_number');
                });
            }
        }
    }
};
