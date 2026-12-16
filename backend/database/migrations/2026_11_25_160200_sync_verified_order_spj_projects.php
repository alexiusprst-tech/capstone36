<?php

use App\Services\SpjProjectFromOrder;
use App\Services\SpjReadiness;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // Rebuild the same projection as a new settlement, including older shared school projects.
        SpjReadiness::paidOrders()->select('sales_orders.id')->chunkById(100, function ($orders) {
            foreach ($orders as $candidate) {
                DB::transaction(function () use ($candidate) {
                    $order = SpjReadiness::paidOrders()->lockForUpdate()->find($candidate->id);
                    if ($order) {
                        app(SpjProjectFromOrder::class)->sync($order);
                    }
                }, 3);
            }
        });
    }

    public function down(): void
    {
        // Document records may already have been edited by Administration.
    }
};
