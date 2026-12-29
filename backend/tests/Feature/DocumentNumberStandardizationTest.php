<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\PurchaseTransaction;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WarehouseRequest;
use App\Services\DocumentNumberGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DocumentNumberStandardizationTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_entities_generate_short_consistent_4digit_year_codes(): void
    {
        $year = DocumentNumberGenerator::businessYear();
        $marketing = User::factory()->create(['role' => 'MARKETING']);
        $warehouse = User::factory()->create(['role' => 'WAREHOUSE']);
        $finance = User::factory()->create(['role' => 'FINANCE']);

        // 1. Customer -> CUS-0001
        Sanctum::actingAs($marketing);
        $cust = $this->postJson('/api/customers', [
            'name' => 'SDN Standar Kode',
            'contactPerson' => 'Bu Sari',
            'phone' => '081234567890',
            'email' => 'sari@sdn.test',
            'address' => 'Jl. Merdeka 1',
            'city' => 'JAKARTA PUSAT',
        ])->assertCreated()->json('data');
        $this->assertSame('CUS-0001', $cust['code']);

        // 2. Portal Order & Project -> ORD-YYYY-0001 & PRJ-YYYY-0001
        $product = Product::create([
            'sku' => 'STD-01',
            'name' => 'Buku Standar',
            'category' => 'ATK',
            'unit' => 'PCS',
            'stock' => 2,
            'sell_price' => 50000,
        ]);
        $portal = $this->postJson('/api/public/orders', [
            'clientId' => $cust['id'],
            'contactPerson' => 'Bu Sari',
            'phone' => '081234567890',
            'email' => 'sari@sdn.test',
            'projectName' => 'Pengadaan Buku Standar',
            'items' => [['sku' => 'STD-01', 'name' => 'Buku Standar', 'unit' => 'PCS', 'qty' => 5, 'price' => 50000]],
        ])->assertCreated()->json('data');
        $this->assertSame("ORD-{$year}-0001", $portal['orderNumber']);
        $this->assertSame("PRJ-{$year}-0001", $portal['projectId']);

        // 3. Warehouse Request -> MR-YYYY-0001 & Purchase Order -> PO-YYYY-0001
        $supplier = Supplier::create(['code' => 'SUP00001', 'name' => 'PT Vendor Standar', 'is_active' => true]);
        Sanctum::actingAs($warehouse);
        $mr = $this->postJson('/api/warehouse/requests', [
            'order_number' => $portal['orderNumber'],
            'purpose' => 'Pemenuhan stok order',
            'items' => [['sku' => 'STD-01', 'qty' => 3, 'est_price' => 40000]],
        ])->assertCreated()->json('data');
        $this->assertSame("MR-{$year}-0001", $mr['request_code']);

        Sanctum::actingAs($finance);
        $po = $this->postJson('/api/purchases', [
            'warehouse_request_code' => $mr['request_code'],
            'transaction_date' => now()->toDateString(),
            'default_supplier' => $supplier->name,
            'payment_method' => 'Transfer',
            'items' => [['sku' => 'STD-01', 'unit' => 'PCS', 'qty' => 3, 'harga_beli' => 40000]],
        ])->assertCreated()->json('data');
        $this->assertSame("PO-{$year}-0001", $po['purchase_code']);
        $this->assertSame("PO-{$year}-0001", WarehouseRequest::find($mr['id'])->purchase_code);

        // 4. Invoice & Payment references -> INV-YYYY-0001, PAY-..., PAYPO-... (all <= 20 chars)
        $invNumber = DocumentNumberGenerator::invoiceNumber(1, $year);
        $this->assertSame("INV-{$year}-0001", $invNumber);
        $payRef = DocumentNumberGenerator::paymentReference($invNumber);
        $payPoRef = DocumentNumberGenerator::purchasePaymentReference($po['purchase_code']);
        $this->assertMatchesRegularExpression('/^PAY-\d{4}-\d{4}-[A-Z0-9]{4}$/', $payRef);
        $this->assertMatchesRegularExpression('/^PAYPO-\d{4}-\d{4}-[A-Z0-9]{4}$/', $payPoRef);
        $this->assertLessThanOrEqual(20, strlen($payRef));
        $this->assertLessThanOrEqual(20, strlen($payPoRef));
    }

    public function test_legacy_ulid_codes_migration_normalizes_long_codes_safely_and_idempotently(): void
    {
        $customer = Customer::factory()->create(['code' => 'CS-01M8CND5APDBNB6GAXGKYM8F5D']);
        $req = WarehouseRequest::create([
            'request_code' => 'REQ-2026-01M8CND5APDBNB6GAXGKYM8F5D',
            'request_date' => '2026-11-27',
            'requested_by' => 'Gudang',
            'purpose' => 'Uji Migrasi',
            'status' => 'DIPROSES_PEMBELIAN',
            'total_est_cost' => 100000,
            'items' => [['sku' => 'SKU-1', 'name' => 'Item', 'unit' => 'PCS', 'qty' => 1]],
            'purchase_code' => 'PB2026112701M8CND5APDBNB6GAXGKYM8F5D',
        ]);
        $po = PurchaseTransaction::create([
            'purchase_code' => 'PB2026112701M8CND5APDBNB6GAXGKYM8F5D',
            'transaction_date' => '2026-11-27',
            'supplier_invoice_number' => 'INV-SUP-PB2026112701M8CND5APDBNB',
            'warehouse_request_id' => $req->id,
            'warehouse_request_code' => $req->request_code,
            'default_supplier' => 'PT Uji',
            'subtotal' => 100000,
            'total_price' => 100000,
            'payment_method' => 'Transfer',
            'status' => 'DIPESAN',
            'items' => [['sku' => 'SKU-1', 'barang' => 'Item', 'qty' => 1, 'harga_beli' => 100000, 'subtotal' => 100000]],
        ]);

        $migration = require database_path('migrations/2026_11_28_100000_normalize_long_ulid_document_codes.php');
        $migration->up();
        // Run a second time to verify idempotency.
        $migration->up();

        $this->assertSame('CUS-0001', $customer->fresh()->code);
        $this->assertSame('MR-2026-0001', $req->fresh()->request_code);
        $this->assertSame('PO-2026-0001', $po->fresh()->purchase_code);
        $this->assertSame('PO-2026-0001', $req->fresh()->purchase_code);
        $this->assertSame('MR-2026-0001', $po->fresh()->warehouse_request_code);
        $this->assertSame('INVS-2026-0001', $po->fresh()->supplier_invoice_number);
    }
}
