<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\PurchasePayment;
use App\Models\PurchaseTransaction;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SupplierPurchasePaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $finance;

    private User $warehouse;

    private User $supplierUser;

    private User $otherSupplierUser;

    private Supplier $supplier;

    protected function setUp(): void
    {
        parent::setUp();
        $this->finance = User::factory()->create(['role' => 'FINANCE']);
        $this->warehouse = User::factory()->create(['role' => 'WAREHOUSE']);
        $this->supplier = Supplier::create([
            'code' => 'SUP-MT-01',
            'name' => 'PT Mitra Distributor',
            'email' => 'mitra@supplier.test',
            'phone' => '081234567890',
            'is_active' => true,
        ]);
        $otherSupplier = Supplier::create([
            'code' => 'SUP-MT-02',
            'name' => 'PT Vendor Lain',
            'email' => 'lain@supplier.test',
            'phone' => '081200000000',
            'is_active' => true,
        ]);
        $this->supplierUser = User::factory()->create(['role' => 'SUPPLIER', 'email' => $this->supplier->email]);
        $this->otherSupplierUser = User::factory()->create(['role' => 'SUPPLIER', 'email' => $otherSupplier->email]);

        config([
            'services.midtrans.is_production' => false,
            'services.midtrans.server_key' => 'SB-Mid-server-TESTKEY123',
            'services.midtrans.signature_secret_key' => 'notification-fixture-secret',
            'services.midtrans.client_key' => 'SB-Mid-client-TESTKEY123',
        ]);
    }

    private function createPurchaseOrder(): PurchaseTransaction
    {
        $customer = Customer::factory()->create(['name' => 'SMAN 7 Jakarta']);
        $sku = 'SUP-PAY-SKU-'.$customer->id;
        Product::create(['sku' => $sku, 'name' => 'Proyektor HD', 'category' => 'Elektronik', 'unit' => 'UNIT', 'stock' => 0, 'sell_price' => 3_000_000]);

        Sanctum::actingAs(User::factory()->create(['role' => 'MARKETING']));
        $orderNumber = 'ORD-SUPPAY-'.$customer->id;
        $this->putJson('/api/orders/'.$orderNumber, [
            'version' => 0,
            'details' => [
                'clientId' => $customer->id,
                'clientName' => $customer->name,
                'projectId' => 'PRJ-SUPPAY-'.$customer->id,
                'projectName' => 'Pengadaan Proyektor',
            ],
            'items' => [['sku' => $sku, 'name' => 'Proyektor HD', 'unit' => 'UNIT', 'qty' => 2, 'price' => 3_000_000]],
        ])->assertOk();

        Sanctum::actingAs($this->warehouse);
        $mrId = $this->postJson('/api/warehouse/requests', [
            'order_number' => $orderNumber,
            'purpose' => 'Pengadaan stok proyektor',
            'items' => [['sku' => $sku, 'qty' => 2, 'est_price' => 2_500_000]],
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->finance);
        $poId = $this->postJson('/api/purchases', [
            'warehouse_request_id' => $mrId,
            'transaction_date' => '2026-11-23',
            'supplier_id' => $this->supplier->id,
            'payment_method' => 'Transfer',
            'items' => [['sku' => $sku, 'qty' => 2, 'harga_beli' => 2_500_000]],
        ])->assertCreated()->json('data.id');

        return PurchaseTransaction::findOrFail($poId);
    }

    private function signature(string $orderId, string $statusCode, string $grossAmount): string
    {
        return hash('sha512', $orderId.$statusCode.$grossAmount.'notification-fixture-secret');
    }

    public function test_supplier_sends_invoice_after_confirm_and_finance_pays_via_midtrans_until_paid(): void
    {
        $po = $this->createPurchaseOrder();
        $gross = number_format((float) $po->total_price, 2, '.', '');

        // 1. Supplier CANNOT send invoice before confirming PO.
        Sanctum::actingAs($this->supplierUser);
        $this->postJson('/api/purchases/'.$po->id.'/supplier-invoice', [
            'invoice_number' => 'INV-SUP-001',
            'invoice_date' => '2026-11-23',
            'due_date' => '2026-12-07',
        ])->assertConflict();

        // 2. Finance CANNOT pay before Supplier sends invoice.
        Sanctum::actingAs($this->finance);
        $this->postJson('/api/purchases/'.$po->id.'/payments/instruction', [
            'method' => 'Virtual Account',
            'bank' => 'bca',
        ])->assertConflict();

        // 3. Supplier confirms PO, then sends Supplier Invoice.
        Sanctum::actingAs($this->supplierUser);
        $this->postJson('/api/purchases/'.$po->purchase_code.'/supplier-progress', [
            'action' => 'confirm',
            'version' => $po->progress_version,
            'progress' => ['supplier_confirmation_date' => '2026-11-23', 'supplier_notes' => 'Siap diproses'],
        ])->assertOk();

        // Another supplier is blocked (403).
        Sanctum::actingAs($this->otherSupplierUser);
        $this->postJson('/api/purchases/'.$po->id.'/supplier-invoice', [
            'invoice_number' => 'INV-HACK-001',
            'invoice_date' => '2026-11-23',
            'due_date' => '2026-12-07',
        ])->assertForbidden();

        // Owning supplier succeeds once; duplicate rejected (409).
        Sanctum::actingAs($this->supplierUser);
        $this->postJson('/api/purchases/'.$po->id.'/supplier-invoice', [
            'invoice_number' => 'INV-SUP-001',
            'invoice_date' => '2026-11-23',
            'due_date' => '2026-12-07',
            'notes' => 'Mohon pembayaran sesuai PO.',
        ])->assertOk()
            ->assertJsonPath('data.payment_status', 'UNPAID')
            ->assertJsonPath('data.supplier_invoice.invoiceNumber', 'INV-SUP-001');

        $this->postJson('/api/purchases/'.$po->id.'/supplier-invoice', [
            'invoice_number' => 'INV-SUP-002',
            'invoice_date' => '2026-11-23',
            'due_date' => '2026-12-07',
        ])->assertConflict();

        // 4. Finance creates Midtrans BCA VA instruction (reused on repeat call).
        Http::preventStrayRequests();
        Http::fake([
            'https://api.sandbox.midtrans.com/v2/charge' => Http::response([
                'status_code' => '201',
                'transaction_id' => 'mt-po-va-1',
                'transaction_status' => 'pending',
                'currency' => 'IDR',
                'va_numbers' => [['bank' => 'bca', 'va_number' => '777888999000']],
                'expiry_time' => now('Asia/Jakarta')->addHours(24)->format('Y-m-d H:i:s'),
            ], 200),
        ]);

        Sanctum::actingAs($this->finance);
        $created = $this->postJson('/api/purchases/'.$po->id.'/payments/instruction', [
            'method' => 'Virtual Account',
            'bank' => 'bca',
        ])->assertCreated()
            ->assertJsonPath('data.vaNumber', '777888999000')
            ->json('data');

        $this->postJson('/api/purchases/'.$po->id.'/payments/instruction', [
            'method' => 'Virtual Account',
            'bank' => 'bca',
        ])->assertCreated();
        Http::assertSentCount(1);
        $this->assertDatabaseCount('purchase_payments', 1);

        // 5. Midtrans webhook verifies settlement -> marks PO PAID & never downgrades!
        Http::fake([
            'https://api.sandbox.midtrans.com/v2/'.$created['providerOrderId'].'/status' => Http::sequence()
                ->push([
                    'status_code' => '200',
                    'order_id' => $created['providerOrderId'],
                    'transaction_id' => 'mt-po-va-1',
                    'transaction_status' => 'settlement',
                    'currency' => 'IDR',
                    'gross_amount' => $gross,
                ], 200)
                ->push([
                    'status_code' => '202',
                    'order_id' => $created['providerOrderId'],
                    'transaction_id' => 'mt-po-va-1',
                    'transaction_status' => 'expire',
                    'currency' => 'IDR',
                    'gross_amount' => $gross,
                ], 200),
        ]);

        $this->postJson('/api/payments/midtrans/notification', [
            'order_id' => $created['providerOrderId'],
            'status_code' => '200',
            'gross_amount' => $gross,
            'currency' => 'IDR',
            'transaction_status' => 'settlement',
            'transaction_id' => 'mt-po-va-1',
            'signature_key' => $this->signature($created['providerOrderId'], '200', $gross),
        ])->assertOk()->assertJsonPath('decision', 'applied_paid');

        $this->assertTrue($po->fresh()->isPaid());
        $this->assertSame('PAID', $po->fresh()->payment_status);
        $this->assertSame('paid', PurchasePayment::find($created['id'])->status);

        // Late expire webhook does NOT downgrade PAID.
        $this->postJson('/api/payments/midtrans/notification', [
            'order_id' => $created['providerOrderId'],
            'status_code' => '202',
            'gross_amount' => $gross,
            'currency' => 'IDR',
            'transaction_status' => 'expire',
            'transaction_id' => 'mt-po-va-1',
            'signature_key' => $this->signature($created['providerOrderId'], '202', $gross),
        ])->assertOk()->assertJsonPath('decision', 'ignored_already_paid');
        $this->assertTrue($po->fresh()->isPaid());

        // 6. Both Finance and owning Supplier see the paid payment; other Supplier sees 0.
        Sanctum::actingAs($this->finance);
        $this->getJson('/api/purchase-payments?status=paid')->assertOk()
            ->assertJsonPath('meta.counts.paid', 1)
            ->assertJsonCount(1, 'data');

        Sanctum::actingAs($this->supplierUser);
        $this->getJson('/api/purchase-payments')->assertOk()
            ->assertJsonCount(1, 'data');

        Sanctum::actingAs($this->otherSupplierUser);
        $this->getJson('/api/purchase-payments')->assertOk()
            ->assertJsonCount(0, 'data');
    }
}
