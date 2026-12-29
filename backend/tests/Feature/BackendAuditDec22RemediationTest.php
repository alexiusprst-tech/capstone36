<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Driver;
use App\Models\InvoicePayment;
use App\Models\InvoicePaymentProof;
use App\Models\PaymentWebhookEvent;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\PurchaseTransaction;
use App\Models\SalesOrder;
use App\Models\SalesOrderShipment;
use App\Models\SpjDocument;
use App\Models\SpjProject;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WarehouseRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesPaidSpjOrder;
use Tests\TestCase;

class BackendAuditDec22RemediationTest extends TestCase
{
    use CreatesPaidSpjOrder;
    use RefreshDatabase;

    private function actingRole(string $role, array $extra = []): User
    {
        $user = User::factory()->create(['role' => $role, ...$extra]);
        Sanctum::actingAs($user);

        return $user;
    }

    public function test_be01_catalog_sell_price_is_enforced_against_client_price_tampering(): void
    {
        $this->actingRole('MARKETING');
        $customer = Customer::factory()->create(['name' => 'SMAN 1 Uji Harga']);
        Product::create([
            'sku' => 'BE01-LAPTOP',
            'name' => 'Laptop Katalog Resmi',
            'category' => 'Elektronik',
            'unit' => 'UNIT',
            'stock' => 10,
            'sell_price' => 12_000_000,
        ]);

        $saved = $this->putJson('/api/orders/ORD-BE01-PRICE', [
            'version' => 0,
            'details' => [
                'clientId' => $customer->id,
                'clientName' => $customer->name,
                'projectName' => 'Pengadaan Laptop Sekolah',
            ],
            'items' => [
                ['sku' => 'BE01-LAPTOP', 'name' => 'Laptop Katalog Resmi', 'unit' => 'UNIT', 'qty' => 2, 'price' => 100],
            ],
        ])->assertOk()->json('data');

        $this->assertEquals(12_000_000, $saved['items'][0]['price']);
        $this->assertEquals(24_000_000, $saved['subtotal']);
    }

    public function test_be04_portal_order_and_director_revision_allow_full_updates_until_resubmitted(): void
    {
        User::factory()->create(['role' => 'MARKETING']);
        $customer = Customer::factory()->create(['name' => 'SMPN 44 Revisi']);
        Product::create(['sku' => 'BE04-A', 'name' => 'Printer Tipe A', 'category' => 'Elektronik', 'unit' => 'UNIT', 'stock' => 10, 'sell_price' => 2_000_000]);
        Product::create(['sku' => 'BE04-B', 'name' => 'Printer Tipe B', 'category' => 'Elektronik', 'unit' => 'UNIT', 'stock' => 10, 'sell_price' => 2_500_000]);

        $portal = $this->postJson('/api/public/orders', [
            'clientId' => $customer->id,
            'contactPerson' => 'Ibu Kepala Sekolah',
            'phone' => '081234567890',
            'email' => 'kepsek@smpn44.test',
            'projectName' => 'Pengajuan Printer Portal',
            'items' => [['sku' => 'BE04-A', 'name' => 'Printer Tipe A', 'unit' => 'UNIT', 'qty' => 3, 'price' => 2_000_000]],
        ])->assertCreated()->json('data');

        $orderNo = $portal['orderNumber'];

        // Marketing reviews unreviewed portal order and completes SPJ details.
        $this->actingRole('MARKETING');
        $reviewed = $this->putJson("/api/orders/{$orderNo}", [
            'version' => 1,
            'details' => [
                'clientId' => $customer->id,
                'clientName' => $customer->name,
                'projectName' => 'Pengajuan Printer Portal',
                'namaKegiatan' => 'Belanja Modal Printer Sekolah',
                'penanggungJawabNip' => '197801012005012001',
                'paguAnggaran' => 7_000_000,
            ],
            'items' => [['sku' => 'BE04-A', 'name' => 'Printer Tipe A', 'unit' => 'UNIT', 'qty' => 3, 'price' => 2_000_000]],
        ])->assertOk()->json('data');

        $this->assertSame('Belanja Modal Printer Sekolah', $reviewed['namaKegiatan']);
        $this->assertSame('197801012005012001', $reviewed['penanggungJawabNip']);

        // Submit -> Director returns for revision asking to switch SKU A to SKU B.
        $this->postJson("/api/orders/{$orderNo}/submit", ['version' => $reviewed['version']])->assertOk();

        $this->actingRole('DIREKTUR');
        $revised = $this->postJson("/api/orders/{$orderNo}/revise", [
            'notes' => 'Ganti Printer Tipe A menjadi Printer Tipe B (2 unit).',
        ])->assertOk()->json('data');
        $this->assertTrue((bool) ($revised['directorRevisionPending'] ?? false));

        // Marketing swaps SKU A -> SKU B and updates projectName per Director's revision instruction.
        $this->actingRole('MARKETING');
        $updatedAfterRevise = $this->putJson("/api/orders/{$orderNo}", [
            'version' => $revised['version'],
            'details' => [
                'clientId' => $customer->id,
                'clientName' => $customer->name,
                'projectName' => 'Pengadaan Printer Tipe B Revisi',
                'namaKegiatan' => 'Belanja Modal Printer Tipe B',
                'penanggungJawabNip' => '197801012005012001',
            ],
            'items' => [['sku' => 'BE04-B', 'name' => 'Printer Tipe B', 'unit' => 'UNIT', 'qty' => 2, 'price' => 1]],
        ])->assertOk()->json('data');

        $this->assertSame('BE04-B', $updatedAfterRevise['items'][0]['sku']);
        $this->assertEquals(2_500_000, $updatedAfterRevise['items'][0]['price']);
        $this->assertSame('Pengadaan Printer Tipe B Revisi', $updatedAfterRevise['projectName']);

        // Re-submit clears directorRevisionPending.
        $resubmitted = $this->postJson("/api/orders/{$orderNo}/submit", ['version' => $updatedAfterRevise['version']])
            ->assertOk()
            ->json('data');
        $this->assertFalse((bool) ($resubmitted['directorRevisionPending'] ?? false));
    }

    public function test_be05_rejected_po_followup_cancels_po_and_reopens_mr_for_alternate_supplier(): void
    {
        Product::create(['sku' => 'BE05-SKU', 'name' => 'Monitor 24 Inci', 'category' => 'TI', 'unit' => 'UNIT', 'stock' => 0, 'sell_price' => 2_000_000]);
        $supplierA = Supplier::create(['code' => 'SUP00101', 'name' => 'PT Supplier A Tolak', 'email' => 'supa@test.id', 'is_active' => true]);
        $supplierB = Supplier::create(['code' => 'SUP00102', 'name' => 'PT Supplier B Pengganti', 'email' => 'supb@test.id', 'is_active' => true]);
        $supplierAUser = User::factory()->create(['role' => 'SUPPLIER', 'email' => $supplierA->email, 'supplier_id' => $supplierA->id]);

        $this->actingRole('WAREHOUSE');
        $mr = $this->postJson('/api/warehouse/requests', [
            'purpose' => 'Pengadaan Monitor Gudang',
            'procurement_draft' => [
                'transaction_date' => '2026-12-22',
                'supplier_id' => $supplierA->id,
                'payment_method' => 'Transfer',
                'discount' => 0,
            ],
            'items' => [['sku' => 'BE05-SKU', 'qty' => 4, 'est_price' => 1_500_000]],
        ])->assertCreated()->json('data');

        $this->actingRole('FINANCE');
        $poA = $this->postJson('/api/purchases', [
            'purchase_code' => $mr['procurement_draft']['purchase_code'],
            'warehouse_request_id' => $mr['id'],
            'transaction_date' => '2026-12-22',
            'supplier_id' => $supplierA->id,
            'payment_method' => 'Transfer',
            'items' => [['sku' => 'BE05-SKU', 'qty' => 4, 'harga_beli' => 1_500_000]],
        ])->assertCreated()->json('data');

        // Supplier A rejects the PO.
        Sanctum::actingAs($supplierAUser);
        $rejected = $this->postJson("/api/purchases/{$poA['purchase_code']}/supplier-progress", [
            'action' => 'reject',
            'version' => $poA['progress_version'],
            'progress' => ['rejection_reason' => 'Stok distributor kosong'],
        ])->assertOk()->json('data');
        $this->assertSame('PERLU_TINDAK_LANJUT', $rejected['status']);

        // Finance runs followup -> PO A is cancelled and MR reopens to MENUNGGU_FINANCE.
        $this->actingRole('FINANCE');
        $followed = $this->postJson("/api/purchases/{$poA['purchase_code']}/supplier-progress", [
            'action' => 'followup',
            'version' => $rejected['progress_version'],
            'progress' => [
                'followup_reference' => 'ALIH-SUP-B',
                'followup_notes' => 'PO dibatalkan dan dialihkan ke PT Supplier B Pengganti.',
            ],
        ])->assertOk()->json('data');

        $this->assertSame('DIBATALKAN', $followed['status']);
        $freshMr = WarehouseRequest::findOrFail($mr['id']);
        $this->assertSame('MENUNGGU_FINANCE', $freshMr->status);
        $this->assertNull($freshMr->purchase_code);
        $this->assertNotSame($poA['purchase_code'], $freshMr->procurement_draft['purchase_code']);

        // Finance issues replacement PO B to Supplier B from the reopened MR!
        $poB = $this->postJson('/api/purchases', [
            'purchase_code' => $freshMr->procurement_draft['purchase_code'],
            'warehouse_request_id' => $freshMr->id,
            'transaction_date' => '2026-12-22',
            'supplier_id' => $supplierB->id,
            'payment_method' => 'Transfer',
            'items' => [['sku' => 'BE05-SKU', 'qty' => 4, 'harga_beli' => 1_550_000]],
        ])->assertCreated()->json('data');

        $this->assertSame('DIPESAN', $poB['status']);
        $this->assertSame('DIPROSES_PEMBELIAN', $freshMr->fresh()->status);

        // Finance can also cancel an unshipped/unpaid PO directly via /cancel.
        $this->postJson("/api/purchases/{$poB['purchase_code']}/cancel", ['reason' => 'Uji pembatalan langsung'])
            ->assertOk()
            ->assertJsonPath('data.status', 'DIBATALKAN');
        $this->assertSame('MENUNGGU_FINANCE', $freshMr->fresh()->status);
    }

    public function test_be06_rejecting_order_cancels_open_mr_and_cleans_spj_and_active_order_blocks_product_archive(): void
    {
        $customer = Customer::factory()->create(['name' => 'SDN 06 Uji Reject']);
        $zeroStockProduct = Product::create([
            'sku' => 'BE06-ZERO',
            'name' => 'Meja Lipat Stok Kosong',
            'category' => 'Mebel',
            'unit' => 'UNIT',
            'stock' => 0,
            'sell_price' => 350_000,
        ]);

        $this->actingRole('MARKETING');
        $order = $this->putJson('/api/orders/ORD-BE06-TEST', [
            'version' => 0,
            'details' => [
                'clientId' => $customer->id,
                'clientName' => $customer->name,
                'projectId' => 'PRJ-BE06-0001',
                'projectName' => 'Pengadaan Meja Lipat',
            ],
            'items' => [['sku' => 'BE06-ZERO', 'name' => 'Meja Lipat Stok Kosong', 'unit' => 'UNIT', 'qty' => 3, 'price' => 350_000]],
        ])->assertOk()->json('data');

        $this->assertTrue(SpjProject::where('metadata->source_order_number', 'ORD-BE06-TEST')->exists());

        // Warehouse CANNOT archive product with stock = 0 while referenced in an active Draft order.
        $this->actingRole('WAREHOUSE');
        $this->deleteJson('/api/products/'.$zeroStockProduct->id)->assertConflict();

        $mr = $this->postJson('/api/warehouse/requests', [
            'sales_order_id' => $order['serverId'],
            'order_number' => 'ORD-BE06-TEST',
            'purpose' => 'Kekurangan stok ORD-BE06-TEST',
            'items' => [['sku' => 'BE06-ZERO', 'qty' => 3, 'est_price' => 250_000]],
        ])->assertCreated()->json('data');

        // Marketing rejects Draft order -> open MR becomes DIBATALKAN and unbundled SpjProject is deleted.
        $this->actingRole('MARKETING');
        $this->postJson('/api/orders/ORD-BE06-TEST/reject', ['notes' => 'Batal pengajuan sekolah'])->assertOk();

        $this->assertSame('DIBATALKAN', WarehouseRequest::findOrFail($mr['id'])->status);
        $this->assertFalse(SpjProject::where('metadata->source_order_number', 'ORD-BE06-TEST')->exists());

        // Once order is Ditolak and MR is DIBATALKAN, Warehouse CAN archive the product.
        $this->actingRole('WAREHOUSE');
        $this->deleteJson('/api/products/'.$zeroStockProduct->id)->assertOk();
    }

    public function test_be07_be08_rbac_r9_token_masking_and_notification_contracts(): void
    {
        // R9: Director blocked from mutating master drivers.
        $this->actingRole('DIREKTUR');
        $this->postJson('/api/drivers', ['name' => 'Sopir Ilegal'])->assertForbidden();

        // Non-Finance internal roles get masked VA tokens on pending customer payments.
        $marketing = User::factory()->create(['role' => 'MARKETING']);
        $customer = Customer::factory()->create();
        $order = SalesOrder::create([
            'order_number' => 'ORD-BE07-PAY',
            'customer_id' => $customer->id,
            'created_by' => $marketing->id,
            'status' => 'Menunggu Pembayaran',
            'version' => 2,
            'details' => ['clientName' => $customer->name, 'projectName' => 'Uji Token'],
            'items' => [['sku' => 'S1', 'name' => 'Item', 'unit' => 'PCS', 'qty' => 1, 'price' => 100000, 'total' => 100000]],
            'subtotal' => 100000,
            'tax' => 11000,
            'grand_total' => 111000,
            'history' => [],
            'invoice' => ['invoiceNumber' => 'INV-BE07-01', 'totalAmount' => 111000, 'status' => 'Belum Dibayar'],
        ]);
        $payment = InvoicePayment::create([
            'sales_order_id' => $order->id,
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-BE07-01',
            'provider' => 'midtrans',
            'provider_order_id' => 'PAY-BE07-01',
            'payment_method' => 'Virtual Account',
            'payment_channel' => 'bca',
            'amount' => 111000,
            'currency' => 'IDR',
            'status' => 'pending',
            'va_number' => '880011223344',
            'va_bank' => 'bca',
            'expires_at' => now()->addHour(),
        ]);
        InvoicePaymentProof::create([
            'invoice_payment_id' => $payment->id,
            'file_path' => 'invoice-payment-proofs/dummy.jpg',
            'mime_type' => 'image/jpeg',
            'file_sha256' => str_repeat('a', 64),
            'status' => 'pending',
        ]);

        Sanctum::actingAs($marketing);
        $this->getJson('/api/payments')->assertOk()->assertJsonPath('data.0.vaNumber', null);

        $this->actingRole('FINANCE');
        $this->getJson('/api/payments')->assertOk()->assertJsonPath('data.0.vaNumber', '880011223344');

        // Finance notification includes pending customer proof; Warehouse notification links to ?tab=inbound.
        PurchaseTransaction::create([
            'purchase_code' => 'PO-BE08-SHIP',
            'transaction_date' => '2026-12-22',
            'default_supplier' => 'PT Kirim Cepat',
            'subtotal' => 100000,
            'total_price' => 100000,
            'payment_method' => 'Transfer',
            'status' => 'DIPESAN',
            'supplier_progress' => ['supplier_status' => 'Dikirim ke Gudang CV'],
            'progress_version' => 2,
            'items' => [],
        ]);

        $finNotifs = collect($this->getJson('/api/notifications')->assertOk()->json('data'));
        $this->assertTrue($finNotifs->contains(fn ($n) => str_starts_with((string) $n['id'], 'fin-cust-proof-')));

        $this->actingRole('WAREHOUSE');
        $whNotifs = collect($this->getJson('/api/notifications')->assertOk()->json('data'));
        $recvNotif = $whNotifs->first(fn ($n) => str_starts_with((string) $n['id'], 'wh-recv-'));
        $this->assertNotNull($recvNotif);
        $this->assertSame('/warehouse/fulfillment?tab=inbound', $recvNotif['link']);
    }

    public function test_be09_be11_get_endpoints_perform_zero_database_writes_and_compute_expired_counts(): void
    {
        $finance = $this->actingRole('FINANCE');
        $customer = Customer::factory()->create();
        $order = SalesOrder::create([
            'order_number' => 'ORD-BE09-GET',
            'customer_id' => $customer->id,
            'created_by' => $finance->id,
            'status' => 'Menunggu Pembayaran',
            'version' => 1,
            'details' => ['clientName' => $customer->name, 'projectName' => 'Uji Read Only'],
            'items' => [],
            'subtotal' => 50000,
            'tax' => 5500,
            'grand_total' => 55500,
            'history' => [],
        ]);
        InvoicePayment::create([
            'sales_order_id' => $order->id,
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-BE09-EXP',
            'provider' => 'midtrans',
            'provider_order_id' => 'PAY-BE09-EXP',
            'payment_method' => 'QRIS',
            'payment_channel' => 'qris',
            'amount' => 55500,
            'currency' => 'IDR',
            'status' => 'pending',
            'qris_string' => '00020101',
            'expires_at' => now()->subMinutes(5),
        ]);

        DB::flushQueryLog();
        DB::enableQueryLog();

        $res = $this->getJson('/api/payments?status=expired')->assertOk();
        $this->getJson('/api/purchases')->assertOk();

        $queries = collect(DB::getQueryLog())->pluck('query')->map(fn ($sql) => strtolower($sql));
        DB::disableQueryLog();

        $this->assertFalse(
            $queries->contains(fn ($sql) => str_starts_with(trim($sql), 'update ') || str_contains($sql, 'lock in share mode') || str_contains($sql, 'for share')),
            'GET /api/payments and GET /api/purchases must not run UPDATE or shared locks.'
        );
        $res->assertJsonPath('data.0.status', 'expired')
            ->assertJsonPath('meta.counts.expired', 1)
            ->assertJsonPath('meta.counts.pending', 0);
    }

    public function test_be10_be12_supplier_code_skips_manual_collision_driver_delete_guard_and_archived_category_rename(): void
    {
        $this->actingRole('FINANCE');
        Supplier::create(['code' => 'SUP00002', 'name' => 'Manual Supplier Dua', 'is_active' => true]);

        $auto1 = $this->postJson('/api/suppliers', ['name' => 'Auto Supplier Satu'])->assertCreated()->json('data');
        $auto2 = $this->postJson('/api/suppliers', ['name' => 'Auto Supplier Dua'])->assertCreated()->json('data');
        $this->assertSame('SUP00003', $auto1['code']);
        $this->assertSame('SUP00004', $auto2['code']);

        // Driver assigned to active unreceived shipment cannot be deleted.
        $wh = $this->actingRole('WAREHOUSE');
        $driver = Driver::create(['name' => 'Pak Budi Armada', 'phone' => '08111', 'is_active' => true]);
        $customer = Customer::factory()->create();
        $order = SalesOrder::create([
            'order_number' => 'ORD-BE10-DRV',
            'customer_id' => $customer->id,
            'created_by' => $wh->id,
            'status' => 'Menunggu Pembayaran',
            'version' => 1,
            'details' => ['clientName' => $customer->name, 'projectName' => 'Uji Sopir'],
            'items' => [],
            'subtotal' => 10000,
            'tax' => 1100,
            'grand_total' => 11100,
            'history' => [],
        ]);
        SalesOrderShipment::create([
            'shipment_number' => 'SHP-2026-0999',
            'sales_order_id' => $order->id,
            'status' => 'Dikirim',
            'courier_name' => 'Armada Internal CV Alpharo',
            'tracking_number' => 'ORD-BE10-DRV',
            'driver_name' => 'Pak Budi Armada',
            'destination_address' => 'Jakarta',
            'items_snapshot' => [],
            'dispatched_by' => $wh->id,
            'dispatched_at' => now(),
        ]);

        $this->deleteJson('/api/drivers/'.$driver->id)->assertConflict();

        // Archived product category rename propagates to trashed rows and blocks category deletion.
        $cat = ProductCategory::create(['name' => 'Kategori Arsip Lama']);
        $prod = Product::create([
            'sku' => 'BE12-ARCH',
            'name' => 'Barang Arsip',
            'category' => 'Kategori Arsip Lama',
            'unit' => 'PCS',
            'stock' => 0,
            'sell_price' => 10000,
        ]);
        $prod->delete();

        $this->deleteJson('/api/products/categories/'.$cat->id)->assertUnprocessable();
        $this->putJson('/api/products/categories/'.$cat->id, ['name' => 'Kategori Arsip Baru'])->assertOk();
        $this->postJson('/api/products/'.$prod->id.'/restore')->assertOk()
            ->assertJsonPath('data.category', 'Kategori Arsip Baru');
        $this->assertDatabaseMissing('product_categories', ['name' => 'Kategori Arsip Lama']);
    }

    public function test_be03_be13_dual_midtrans_supplier_po_settlement_works_in_production_and_links_webhook_fk(): void
    {
        config([
            'app.env' => 'production',
            'services.midtrans.manual_demo' => false,
            'services.midtrans.is_production' => false,
            'services.midtrans.server_key' => 'SB-Mid-server-PRODLIKE',
            'services.midtrans.signature_secret_key' => 'prodlike-webhook-secret',
        ]);

        Product::create(['sku' => 'BE13-SKU', 'name' => 'Server Rack', 'category' => 'TI', 'unit' => 'UNIT', 'stock' => 0]);
        $supplier = Supplier::create(['code' => 'SUP00999', 'name' => 'PT Mitra Midtrans PO', 'email' => 'mitrapo@test.id', 'is_active' => true]);
        $supplierUser = User::factory()->create(['role' => 'SUPPLIER', 'email' => $supplier->email, 'supplier_id' => $supplier->id]);

        $this->actingRole('WAREHOUSE');
        $mrId = $this->postJson('/api/warehouse/requests', [
            'purpose' => 'Pengadaan Server Rack',
            'items' => [['sku' => 'BE13-SKU', 'qty' => 1, 'est_price' => 4_000_000]],
        ])->assertCreated()->json('data.id');

        $this->actingRole('FINANCE');
        $po = $this->postJson('/api/purchases', [
            'warehouse_request_id' => $mrId,
            'transaction_date' => '2026-12-22',
            'supplier_id' => $supplier->id,
            'payment_method' => 'Transfer',
            'items' => [['sku' => 'BE13-SKU', 'qty' => 1, 'harga_beli' => 4_000_000]],
        ])->assertCreated()->json('data');

        Sanctum::actingAs($supplierUser);
        $this->postJson("/api/purchases/{$po['purchase_code']}/supplier-progress", [
            'action' => 'confirm',
            'version' => $po['progress_version'],
            'progress' => ['supplier_confirmation_date' => '2026-12-22'],
        ])->assertOk();
        $this->postJson("/api/purchases/{$po['id']}/supplier-invoice", [
            'invoice_number' => 'INV-SUP-BE13',
            'invoice_date' => '2026-12-22',
            'due_date' => '2026-12-29',
        ])->assertOk();

        Http::preventStrayRequests();
        Http::fake([
            'https://api.sandbox.midtrans.com/v2/charge' => Http::response([
                'status_code' => '201',
                'transaction_id' => 'mt-po-tx-13',
                'transaction_status' => 'pending',
                'currency' => 'IDR',
                'va_numbers' => [['bank' => 'bca', 'va_number' => '70012345678']],
                'expiry_time' => now('Asia/Jakarta')->addHours(24)->format('Y-m-d H:i:s'),
            ], 200),
        ]);

        $this->actingRole('FINANCE');
        $instruction = $this->postJson("/api/purchases/{$po['id']}/payments/instruction", [
            'method' => 'Virtual Account',
            'bank' => 'bca',
        ])->assertCreated()->json('data');

        $providerOrderId = $instruction['providerOrderId'];
        $gross = '4000000.00';

        Http::fake([
            "https://api.sandbox.midtrans.com/v2/{$providerOrderId}/status" => Http::response([
                'status_code' => '200',
                'order_id' => $providerOrderId,
                'transaction_id' => 'mt-po-tx-13',
                'transaction_status' => 'settlement',
                'fraud_status' => 'accept',
                'gross_amount' => $gross,
                'currency' => 'IDR',
                'settlement_time' => now('Asia/Jakarta')->format('Y-m-d H:i:s'),
            ], 200),
        ]);

        $webhookPayload = [
            'order_id' => $providerOrderId,
            'status_code' => '200',
            'gross_amount' => $gross,
            'currency' => 'IDR',
            'transaction_id' => 'mt-po-tx-13',
            'transaction_status' => 'settlement',
            'fraud_status' => 'accept',
            'signature_key' => hash('sha512', $providerOrderId.'200'.$gross.'prodlike-webhook-secret'),
        ];

        $this->postJson('/api/payments/midtrans/notification', $webhookPayload)
            ->assertOk()
            ->assertJsonPath('decision', 'applied_paid');

        $this->assertSame('PAID', PurchaseTransaction::findOrFail($po['id'])->payment_status);
        $webhookRecord = PaymentWebhookEvent::where('provider_order_id', $providerOrderId)->firstOrFail();
        $this->assertSame($instruction['id'], $webhookRecord->purchase_payment_id);
    }

    public function test_e2e01_marketing_can_save_portal_order_with_extra_customer_profile_keys(): void
    {
        User::factory()->create(['role' => 'MARKETING']);
        $customer = Customer::factory()->create(['name' => 'SMAN 9 Portal Uji']);
        Product::create([
            'sku' => 'E2E01-HDMI',
            'name' => 'Adapter HDMI to VGA',
            'category' => 'Elektronik',
            'unit' => 'PCS',
            'stock' => 20,
            'sell_price' => 120031,
        ]);

        $portal = $this->postJson('/api/public/orders', [
            'clientId' => $customer->id,
            'contactPerson' => 'Bpk. Supriyadi',
            'phone' => '081288997766',
            'email' => 'bendahara@sman9.test',
            'projectName' => 'Pengadaan Multimedia Portal E2E01',
            'items' => [['sku' => 'E2E01-HDMI', 'name' => 'Adapter HDMI to VGA', 'unit' => 'PCS', 'qty' => 1, 'price' => 120031]],
        ])->assertCreated()->json('data');

        $this->actingRole('MARKETING');
        $loaded = collect($this->getJson('/api/orders')->assertOk()->json('data'))
            ->firstWhere('orderNumber', $portal['orderNumber']);

        // Simulate full object spread sent by frontend saveOrderDraft including legacy extra keys in customerProfile
        $payloadDetails = [
            ...$loaded,
            'namaKegiatan' => 'Penyediaan Sarana Multimedia Kelas',
            'penanggungJawabNama' => 'Bpk. Supriyadi, S.Pd.',
            'customerProfile' => [
                ...($loaded['customerProfile'] ?? []),
                'contactPerson' => 'Bpk. Supriyadi',
                'extraLegacyKey' => 'ignored-safely',
            ],
        ];

        $saved = $this->putJson("/api/orders/{$portal['orderNumber']}", [
            'version' => $loaded['version'],
            'details' => $payloadDetails,
            'items' => $loaded['items'],
        ])->assertOk()->json('data');

        $this->assertTrue((bool) ($saved['stockReservedByMarketing'] ?? false));
        $this->assertSame('Siap Diajukan', $saved['stockReadiness']['status']);
        $this->assertSame('Bpk. Supriyadi, S.Pd.', $saved['penanggungJawabNama']);
    }

    public function test_e2e02_corrupt_external_pdf_returns_422_instead_of_500_when_bundling_pdf(): void
    {
        $tmpRoot = storage_path('framework/testing/spj-e2e02-'.Str::uuid());
        config(['spj.storage_root' => $tmpRoot]);

        try {
            $admin = $this->actingRole('ADMINISTRASI');
            $project = SpjProject::create([
                'project_id' => 'PR-E2E02-PDF',
                'project_name' => 'Uji Validasi FPDI Eksternal',
                'customer_name' => 'SMAN 9 Jakarta',
                'company_name' => 'CV ALPHARO ARTHA JAYA',
                'project_value' => 1_110_000,
                'invoice_value' => 1_110_000,
                'invoice_paid' => 1_110_000,
                'finance_status' => 'LUNAS',
                'director_approval' => ['status' => 'Disetujui', 'name' => 'Direktur Uji', 'title' => 'Direktur'],
                'items' => [['item_name' => 'Adapter HDMI', 'quantity' => 1, 'unit' => 'PCS', 'price' => 1_000_000, 'price_nego' => 1_000_000]],
            ]);
            $this->linkPaidSpjOrder($project, $admin);
            SpjDocument::create([
                'project_id' => $project->project_id,
                'doc_key' => 'bast_sekolah',
                'doc_order' => 10,
                'doc_name' => 'BERITA ACARA SERAH TERIMA',
                'status' => 'DRAFT',
                'doc_number' => 'BAST/E2E02/2026',
                'doc_date' => '23/12/2026',
            ]);

            $badPdf = UploadedFile::fake()->createWithContent('corrupt-bast.pdf', '%PDF-1.4 broken xref');
            $this->post("/api/spj/projects/{$project->project_id}/documents/bast_sekolah/upload-external", [
                'file' => $badPdf,
                'doc_number' => 'BAST/ERR/2026',
            ], ['Accept' => 'application/json'])->assertOk();

            $res = $this->postJson("/api/spj/projects/{$project->project_id}/bundle", ['format' => 'pdf'])
                ->assertStatus(422)
                ->assertJsonValidationErrors(['document']);
            $this->assertStringContainsString('Berkas PDF eksternal', json_encode($res->json('errors')) ?: $res->json('message'));
        } finally {
            if (is_dir($tmpRoot)) {
                File::deleteDirectory($tmpRoot);
            }
        }
    }

    public function test_e2e07_finance_payments_index_returns_full_columns_alongside_proof_status(): void
    {
        $finance = $this->actingRole('FINANCE');
        $customer = Customer::factory()->create(['name' => 'SMAN 14 Pembayaran']);
        $order = new SalesOrder;
        $order->forceFill([
            'order_number' => 'ORD-E2E07-PAY',
            'customer_id' => $customer->id,
            'created_by' => $finance->id,
            'status' => 'Lunas',
            'version' => 2,
            'details' => ['clientId' => $customer->id, 'clientName' => $customer->name, 'projectName' => 'Uji Dashboard Payment'],
            'items' => [['sku' => 'SKU-1', 'name' => 'Barang Uji', 'unit' => 'PCS', 'qty' => 1, 'price' => 100000, 'total' => 100000]],
            'subtotal' => 100000,
            'tax' => 11000,
            'grand_total' => 111000,
            'history' => [],
            'invoice' => ['invoiceNumber' => 'INV-E2E07-001', 'totalAmount' => 111000, 'paidAmount' => 111000, 'remainingAmount' => 0, 'status' => 'Lunas'],
        ])->save();

        $payment = InvoicePayment::create([
            'sales_order_id' => $order->id,
            'invoice_number' => 'INV-E2E07-001',
            'provider' => 'manual_demo',
            'provider_order_id' => 'PAY-E2E07-0001',
            'payment_method' => 'Virtual Account',
            'payment_channel' => 'bca',
            'va_bank' => 'BCA',
            'amount' => 111000,
            'currency' => 'IDR',
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        InvoicePaymentProof::create([
            'invoice_payment_id' => $payment->id,
            'file_path' => 'invoice-payment-proofs/dummy.png',
            'file_sha256' => str_repeat('b', 64),
            'mime_type' => 'image/png',
            'status' => 'approved',
        ]);

        $res = $this->getJson('/api/payments?status=paid')->assertOk();
        $row = collect($res->json('data'))->firstWhere('providerOrderId', 'PAY-E2E07-0001');
        $this->assertNotNull($row);
        $this->assertSame('INV-E2E07-001', $row['invoiceNumber']);
        $this->assertSame('SMAN 14 Pembayaran', $row['clientName']);
        $this->assertSame(111000, $row['amount']);
        $this->assertSame('approved', $row['proofStatus']);
    }
}
