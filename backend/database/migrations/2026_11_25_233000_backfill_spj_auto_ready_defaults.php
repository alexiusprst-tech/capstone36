<?php

use App\Models\SpjProject;
use App\Services\SpjProjectFromOrder;
use App\Services\SpjReadiness;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $projection = app(SpjProjectFromOrder::class);
        SpjReadiness::paidOrders()->select('sales_orders.id')->chunkById(100, function ($orders) use ($projection) {
            foreach ($orders as $candidate) {
                DB::transaction(function () use ($candidate, $projection) {
                    $order = SpjReadiness::paidOrders()->lockForUpdate()->find($candidate->id);
                    if (! $order) {
                        return;
                    }
                    $project = SpjProject::where('metadata->source_order_number', $order->order_number)->lockForUpdate()->first();
                    if (! $project) {
                        $projection->sync($order);

                        return;
                    }
                    $projection->applyPaidDefaults($order, $project);
                    if ($project->isDirty()) {
                        $project->save();
                    }
                    $projection->refreshDocumentCompleteness($project);
                }, 3);
            }
        });
    }

    public function down(): void
    {
        // A previously missing field may have been confirmed by Administration since migration.
    }
};
