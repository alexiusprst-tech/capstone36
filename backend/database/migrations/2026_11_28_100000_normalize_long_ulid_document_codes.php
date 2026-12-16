<?php

use App\Services\DocumentNumberGenerator;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        DB::transaction(function () {
            // 1. Normalize legacy long ULID Customer codes (CS-<26-char ULID>) -> CUS-0001
            if (Schema::hasTable('customers')) {
                $customers = DB::table('customers')->orderBy('id')->get(['id', 'code']);
                foreach ($customers as $customer) {
                    $code = (string) $customer->code;
                    if (strlen($code) <= 20 || ! str_starts_with($code, 'CS-')) {
                        continue;
                    }
                    $newCode = DocumentNumberGenerator::customerCode();
                    DB::table('customers')->where('id', $customer->id)->update(['code' => $newCode]);
                    if (Schema::hasTable('spj_projects')) {
                        DB::table('spj_projects')->where('customer_code', $code)->update(['customer_code' => $newCode]);
                    }
                }
            }

            // 2. Normalize legacy long ULID Warehouse Request codes (REQ-YYYY-<26-char ULID>) -> MR-YYYY-0001
            if (Schema::hasTable('warehouse_requests')) {
                $requests = DB::table('warehouse_requests')->orderBy('id')->get(['id', 'request_code', 'request_date']);
                foreach ($requests as $req) {
                    $oldCode = (string) $req->request_code;
                    if (strlen($oldCode) <= 20 || ! str_starts_with($oldCode, 'REQ-')) {
                        continue;
                    }
                    $year = preg_match('/^REQ-(\d{4})-/', $oldCode, $m)
                        ? (int) $m[1]
                        : (int) substr((string) ($req->request_date ?: now()->year), 0, 4);
                    $newCode = DocumentNumberGenerator::materialRequestCode($year);
                    DB::table('warehouse_requests')->where('id', $req->id)->update(['request_code' => $newCode]);
                    if (Schema::hasTable('purchase_transactions')) {
                        DB::table('purchase_transactions')
                            ->where('warehouse_request_code', $oldCode)
                            ->update(['warehouse_request_code' => $newCode]);
                    }
                }
            }

            // 3. Normalize legacy long ULID Purchase Order codes (PBYYYYMMDD<ULID> / PO-<ULID>) -> PO-YYYY-0001
            if (Schema::hasTable('purchase_transactions')) {
                $purchases = DB::table('purchase_transactions')->orderBy('id')->get([
                    'id', 'purchase_code', 'transaction_date', 'supplier_invoice_number',
                ]);
                foreach ($purchases as $po) {
                    $oldCode = (string) $po->purchase_code;
                    if (strlen($oldCode) <= 20) {
                        continue;
                    }
                    $year = preg_match('/^(?:PB|PO-)(\d{4})/', $oldCode, $m)
                        ? (int) $m[1]
                        : (int) substr((string) ($po->transaction_date ?: now()->year), 0, 4);
                    $newCode = DocumentNumberGenerator::purchaseCode($year);

                    $updates = ['purchase_code' => $newCode];
                    $oldSupInv = (string) ($po->supplier_invoice_number ?? '');
                    $newSupInv = null;
                    if ($oldSupInv !== '' && strlen($oldSupInv) > 22 && str_starts_with($oldSupInv, 'INV-SUP-')) {
                        $newSupInv = preg_replace('/^PO-/', 'INVS-', $newCode);
                        $updates['supplier_invoice_number'] = $newSupInv;
                    }

                    DB::table('purchase_transactions')->where('id', $po->id)->update($updates);

                    if (Schema::hasTable('warehouse_requests')) {
                        DB::table('warehouse_requests')
                            ->where('purchase_code', $oldCode)
                            ->update(['purchase_code' => $newCode]);
                    }

                    if (Schema::hasTable('purchase_payments')) {
                        $payQuery = DB::table('purchase_payments')->where('purchase_transaction_id', $po->id);
                        if ($newSupInv !== null) {
                            (clone $payQuery)->update(['supplier_invoice_number' => $newSupInv]);
                        }
                        // Only shorten internal/unpaid payment references; preserve live paid external gateway IDs.
                        foreach ((clone $payQuery)->get(['id', 'provider', 'status', 'provider_order_id']) as $pay) {
                            $oldRef = (string) $pay->provider_order_id;
                            if (strlen($oldRef) > 24 && ($pay->provider === 'manual_demo' || $pay->status !== 'paid')) {
                                $newRef = DocumentNumberGenerator::purchasePaymentReference($newCode);
                                DB::table('purchase_payments')->where('id', $pay->id)->update(['provider_order_id' => $newRef]);
                            }
                        }
                    }
                }
            }
        });
    }

    public function down(): void
    {
        // Data normalization of ULID codes is non-destructive and forward-only; codes remain valid unique keys.
    }
};
