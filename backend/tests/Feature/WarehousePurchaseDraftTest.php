<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\PurchaseTransaction;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Carbon;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class WarehousePurchaseDraftTest extends TestCase
{
    use LazilyRefreshDatabase;

    private function role(string $role): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => $role]));
    }

    private function payload(): array
    {
        $this->travelTo(Carbon::parse('2026-11-20T12:00:00+07:00'));
        Product::create(['sku' => 'DRAFT-PURCHASE-A', 'name' => 'Barang Katalog A', 'category' => 'QA', 'unit' => 'PCS', 'stock' => 2, 'sell_price' => 150]);
        Product::create(['sku' => 'DRAFT-PURCHASE-B', 'name' => 'Barang Katalog B', 'category' => 'QA', 'unit' => 'BOX', 'stock' => 0, 'sell_price' => 100]);
        $supplier = Supplier::create(['code' => 'SUP-DRAFT', 'name' => 'Supplier Pengajuan', 'is_active' => true]);
        $this->role('WAREHOUSE');

        return [
            'purpose' => 'Pengisian stok gudang reguler',
            'notes' => 'Dari form Gudang berbasis katalog',
            'procurement_draft' => [
                'transaction_date' => '2026-11-20',
                'supplier_id' => $supplier->id,
                'payment_method' => 'Transfer',
                'discount' => 0.10,
            ],
            'items' => [
                ['sku' => 'DRAFT-PURCHASE-A', 'qty' => 3, 'est_price' => 100.10, 'est_discount' => 0.05],
                ['sku' => 'DRAFT-PURCHASE-B', 'qty' => 2, 'est_price' => 50.00, 'est_discount' => 0],
            ],
        ];
    }

    public function test_warehouse_creates_catalog_request_without_project_or_invoice_and_persists_exact_totals(): void
    {
        $payload = $this->payload();
        $saved = $this->postJson('/api/warehouse/requests', $payload)->assertCreated()
            ->assertJsonPath('data.sales_order_id', null)
            ->assertJsonPath('data.order_number', null)
            ->assertJsonPath('data.project_name', null)
            ->assertJsonPath('data.requirements_changed', false)
            ->assertJsonPath('data.procurement_draft.default_supplier', 'Supplier Pengajuan')
            ->assertJsonPath('data.procurement_draft.transaction_date', '2026-11-20')
            ->assertJsonPath('data.procurement_draft.payment_method', 'Transfer')
            ->assertJsonPath('data.procurement_draft.discount', 0.1)
            ->assertJsonPath('data.procurement_draft.subtotal', 400.15)
            ->assertJsonPath('data.procurement_draft.total_price', 400.05)
            ->assertJsonPath('data.total_est_cost', '400.05')->json('data');

        $this->assertArrayNotHasKey('invoice_number', $saved['procurement_draft']);
        $this->assertStringStartsWith('PO-2026-', $saved['procurement_draft']['purchase_code']);
        $this->assertNull($saved['purchase_code']);
        $this->assertDatabaseCount('purchase_transactions', 0);
        $this->assertDatabaseHas('products', ['sku' => 'DRAFT-PURCHASE-A', 'stock' => 2]);
        $this->getJson('/api/warehouse/requests')->assertOk()
            ->assertJsonPath('data.0.requirements_changed', false)
            ->assertJsonPath('data.0.procurement_draft', $saved['procurement_draft']);
    }

    #[TestWith(['procurement_draft.supplier_id', 999999])]
    #[TestWith(['procurement_draft.transaction_date', 'not-a-date'])]
    #[TestWith(['procurement_draft.payment_method', 'Lunas'])]
    #[TestWith(['procurement_draft.discount', 500])]
    #[TestWith(['items.0.est_discount', 101])]
    #[TestWith(['items.0.sku', 'SKU-TIDAK-TERDAFTAR'])]
    #[TestWith(['procurement_draft', []])]
    #[TestWith(['procurement_draft.purchase_code', 'FAKE-CODE'])]
    #[TestWith(['procurement_draft.invoice_number', 'LEGACY-FAKTUR'])]
    public function test_invalid_draft_is_rejected_without_creating_a_request(string $field, mixed $value): void
    {
        $payload = $this->payload();
        data_set($payload, $field, $value);
        $this->postJson('/api/warehouse/requests', $payload)->assertUnprocessable();
        $this->assertDatabaseCount('warehouse_requests', 0);
        $this->assertDatabaseCount('purchase_transactions', 0);
        $this->assertDatabaseHas('products', ['sku' => 'DRAFT-PURCHASE-A', 'stock' => 2]);
    }

    public function test_archived_product_and_inactive_supplier_cannot_be_selected(): void
    {
        $payload = $this->payload();
        Product::where('sku', 'DRAFT-PURCHASE-B')->firstOrFail()->delete();
        $this->postJson('/api/warehouse/requests', $payload)->assertUnprocessable();

        Product::withTrashed()->where('sku', 'DRAFT-PURCHASE-B')->firstOrFail()->restore();
        Supplier::whereKey($payload['procurement_draft']['supplier_id'])->update(['is_active' => false]);
        $this->postJson('/api/warehouse/requests', $payload)->assertUnprocessable();
        $this->assertDatabaseCount('warehouse_requests', 0);
    }

    public function test_finance_issues_po_from_standalone_request_and_receiving_reallocates_waiting_draft_orders(): void
    {
        $payload = $this->payload();

        $this->role('MARKETING');
        $customer = Customer::factory()->create();
        $this->putJson('/api/orders/ORD-WAITING-STOCK', [
            'version' => 0,
            'details' => ['clientId' => $customer->id, 'clientName' => $customer->name, 'projectName' => 'Proyek Menunggu Stok'],
            'items' => [['sku' => 'DRAFT-PURCHASE-A', 'name' => 'Barang Katalog A', 'unit' => 'PCS', 'qty' => 5, 'price' => 150]],
        ])->assertOk()->assertJsonPath('data.stockReadiness.status', 'Menunggu Stok');

        $this->role('WAREHOUSE');
        $saved = $this->postJson('/api/warehouse/requests', $payload)->assertCreated()->json('data');

        $this->role('FINANCE');
        $draft = $saved['procurement_draft'];
        $purchase = $this->postJson('/api/purchases', [
            ...$draft,
            'warehouse_request_code' => $saved['request_code'],
            'items' => [
                ['sku' => 'DRAFT-PURCHASE-A', 'unit' => 'PCS', 'qty' => 3, 'harga_beli' => 100.10, 'diskon_nominal' => 0.05],
                ['sku' => 'DRAFT-PURCHASE-B', 'unit' => 'BOX', 'qty' => 2, 'harga_beli' => 50.00, 'diskon_nominal' => 0],
            ],
        ])->assertCreated()
            ->assertJsonPath('data.purchase_code', $draft['purchase_code'])
            ->assertJsonPath('data.invoice_number', null)
            ->assertJsonPath('data.request_purpose', 'Pengisian stok gudang reguler')
            ->assertJsonPath('data.status', 'DIPESAN')
            ->assertJsonPath('data.total_price', '400.05')
            ->json('data');

        $this->assertDatabaseHas('warehouse_requests', ['id' => $saved['id'], 'purchase_code' => $draft['purchase_code']]);
        $this->assertDatabaseHas('products', ['sku' => 'DRAFT-PURCHASE-A', 'stock' => 2]);

        PurchaseTransaction::where('purchase_code', $purchase['purchase_code'])->update([
            'supplier_progress' => [
                'supplier_status' => 'Dikirim ke Gudang CV',
                'delivery_info' => ['shipping_status' => 'Menuju Alamat Gudang CV Alpharo (Out for Delivery)'],
            ],
        ]);

        $this->role('WAREHOUSE');
        $this->postJson("/api/purchases/{$purchase['purchase_code']}/receive", [
            'version' => $purchase['progress_version'],
            'idempotency_key' => 'b5b49b15-1d8a-4e20-90b3-5ef8df1f10aa',
            'received_date' => '2026-11-20',
            'items' => [
                ['line_index' => 0, 'accepted_qty' => 3, 'rejected_qty' => 0],
                ['line_index' => 1, 'accepted_qty' => 2, 'rejected_qty' => 0],
            ],
        ])->assertOk()->assertJsonPath('data.purchase.status', 'DITERIMA_GUDANG');

        $this->assertDatabaseHas('products', ['sku' => 'DRAFT-PURCHASE-A', 'stock' => 5]);
        $this->assertDatabaseHas('products', ['sku' => 'DRAFT-PURCHASE-B', 'stock' => 2]);

        $this->role('MARKETING');
        $orders = collect($this->getJson('/api/orders')->assertOk()->json('data'));
        $waitingOrder = $orders->firstWhere('orderNumber', 'ORD-WAITING-STOCK');
        $this->assertSame('Siap Diajukan', $waitingOrder['stockReadiness']['status']);
    }
}
