<?php

use App\Models\Customer;
use App\Models\SalesOrder;
use App\Models\SpjProject;
use Database\Seeders\CustomerSeeder;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('customers')) {
            return;
        }

        // Only sync existing CS00001..CS00016 rows if the master seed set is already present
        // (avoids polluting empty test databases during RefreshDatabase).
        if (Customer::where('code', 'CS00001')->exists()) {
            (new CustomerSeeder)->run();

            if (Schema::hasTable('sales_orders')) {
                $byCode = Customer::whereIn('code', ['CS00005', 'CS00012'])->pluck('id', 'code');
                if (isset($byCode['CS00012'])) {
                    SalesOrder::whereNull('customer_id')
                        ->where('details->customerProfile->code', 'CS00012')
                        ->update(['customer_id' => $byCode['CS00012']]);
                }
                if (isset($byCode['CS00005'])) {
                    SalesOrder::whereNull('customer_id')
                        ->where('details->customerProfile->code', 'CS00005')
                        ->update(['customer_id' => $byCode['CS00005']]);
                }
            }

            if (Schema::hasTable('spj_projects')) {
                $sman2 = Customer::where('code', 'CS00016')->first();
                if ($sman2) {
                    $pr1 = SpjProject::where('project_id', 'PR00001')->first();
                    if ($pr1) {
                        $meta = $pr1->metadata ?? [];
                        $meta['customer_profile'] = array_merge($meta['customer_profile'] ?? [], $sman2->profile ?? [], [
                            'code' => $sman2->code,
                            'name' => $sman2->name,
                            'phone' => $sman2->phone,
                            'email' => $sman2->email,
                            'address' => $sman2->address,
                            'city' => $sman2->city,
                        ]);
                        $pr1->metadata = $meta;
                        $pr1->save();
                    }
                }
            }
        }
    }

    public function down(): void
    {
        // Additive data alignment only.
    }
};
