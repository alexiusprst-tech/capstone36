<?php

use App\Models\SalesOrderShipment;
use App\Models\SpjProject;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sales_order_shipments')) {
            return;
        }

        $shipments = SalesOrderShipment::with('salesOrder')->get();
        foreach ($shipments as $shipment) {
            $orderNumber = $shipment->salesOrder?->order_number;
            if (! $orderNumber) {
                continue;
            }

            if ($shipment->tracking_number !== $orderNumber) {
                $shipment->update(['tracking_number' => $orderNumber]);
            }

            if (Schema::hasTable('spj_projects')) {
                $project = SpjProject::where('metadata->source_order_number', $orderNumber)->first();
                if ($project && isset($project->warehouse_data['tracking_number'])) {
                    $whData = $project->warehouse_data;
                    $whData['tracking_number'] = $orderNumber;
                    $project->update(['warehouse_data' => $whData]);
                }
            }
        }
    }

    public function down(): void
    {
        // Data normalization to canonical order_number is intentionally non-destructive.
    }
};
