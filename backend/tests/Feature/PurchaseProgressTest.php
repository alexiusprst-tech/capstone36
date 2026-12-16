<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\PurchaseTransaction;
use App\Models\Supplier;
use App\Models\User;
use App\Models\WarehouseRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\Support\ProcurementFixture;
use Tests\TestCase;

class PurchaseProgressTest extends TestCase
{
    use ProcurementFixture;
    use RefreshDatabase;

    private function purchase(string $code = 'PO-ONE'): PurchaseTransaction
    {
        return PurchaseTransaction::create([
            'purchase_code' => $code, 'transaction_date' => '2026-11-06', 'project_name' => 'Proyek uji',
            'default_supplier' => 'Supplier Uji', 'subtotal' => 100, 'total_price' => 100,
            'payment_method' => 'Tunai', 'status' => 'DIPESAN',
            'supplier_progress' => ['supplier_status' => 'Menunggu Konfirmasi'], 'progress_version' => 1,
            'items' => [['barang' => 'Barang', 'sku' => 'SKU-TEST', 'qty' => 1, 'harga_beli' => 100, 'subtotal' => 100]],
        ]);
    }

    private function supplier(string $name = 'Supplier Uji'): void
    {
        $user = User::factory()->create(['role' => 'SUPPLIER']);
        Supplier::create(['code' => 'SUP-'.$user->id, 'name' => $name, 'email' => $user->email, 'is_active' => true]);
        Sanctum::actingAs($user);
    }

    private function progress(string $action, int $version, array $progress, string $code = 'PO-ONE')
    {
        return $this->postJson('/api/purchases/'.$code.'/supplier-progress', compact('action', 'version', 'progress'));
    }

    public function test_shipping_survives_another_po_and_replays_do_not_repeat_history(): void
    {
        $purchase = $this->purchase();
        $this->supplier();
        $this->progress('confirm', 1, ['supplier_status' => 'Dikonfirmasi Supplier'])->assertOk();
        $delivery = ['surat_jalan' => 'SJ-001', 'courier' => 'Kurir Uji', 'tracking_number' => 'RESI-001', 'dispatch_date' => '2026-11-06'];
        $this->progress('dispatch', 2, ['supplier_status' => 'Dikirim ke Gudang CV', 'delivery_info' => $delivery])
            ->assertOk()->assertJsonPath('data.delivery_info.tracking_number', 'RESI-001');
        $this->progress('dispatch', 2, ['supplier_status' => 'Dikirim ke Gudang CV', 'delivery_info' => $delivery])->assertConflict();
        $this->progress('confirm', 3, ['supplier_status' => 'Dikonfirmasi Supplier'])->assertConflict();
        Sanctum::actingAs(User::factory()->create(['role' => 'FINANCE']));
        $mr = $this->linkedRequest([['sku' => 'SKU-TWO', 'name' => 'Barang kedua', 'qty' => 1]]);
        $this->postJson('/api/purchases', [
            'warehouse_request_id' => $mr->id, 'purchase_code' => 'PO-TWO', 'transaction_date' => '2026-11-06', 'project_name' => 'Proyek kedua',
            'default_supplier' => 'Supplier Uji', 'subtotal' => 100, 'total_price' => 100, 'payment_method' => 'Tunai',
            'items' => [['sku' => 'SKU-TWO', 'barang' => 'Barang kedua', 'qty' => 1, 'harga_beli' => 100, 'subtotal' => 100]],
        ])->assertCreated();
        $list = $this->getJson('/api/purchases')->assertOk();
        $data = collect($list->json('data'))->firstWhere('purchase_code', 'PO-ONE');
        $this->assertSame('Dikirim ke Gudang CV', $data['supplier_status']);
        $this->assertSame('RESI-001', $data['delivery_info']['tracking_number']);
        $this->assertCount(2, $purchase->fresh()->progress_history);
        $this->assertSame('Menunggu Konfirmasi', collect($list->json('data'))->firstWhere('purchase_code', 'PO-TWO')['supplier_status']);
    }

    public function test_supplier_cannot_modify_another_suppliers_po_or_confirm_arrival(): void
    {
        $this->purchase();
        $this->supplier('Supplier Lain');
        $this->progress('confirm', 1, ['supplier_status' => 'Dikonfirmasi Supplier'])->assertForbidden();
        $this->progress('arrival', 1, ['supplier_status' => 'Dikirim ke Gudang CV'])->assertForbidden();
    }

    public function test_supplier_can_record_supplier_progress_but_anonymous_and_finance_cannot(): void
    {
        $this->purchase();
        $this->progress('confirm', 1, ['supplier_status' => 'Dikonfirmasi Supplier'])->assertUnauthorized();
        Sanctum::actingAs(User::factory()->create(['role' => 'FINANCE']));
        $this->progress('confirm', 1, ['supplier_status' => 'Dikonfirmasi Supplier'])->assertForbidden();
        $this->supplier();
        $this->progress('confirm', 1, ['supplier_status' => 'Dikonfirmasi Supplier'])->assertOk();
    }

    public function test_legacy_confirmation_can_be_recovered_once_without_creating_another_purchase(): void
    {
        $purchase = $this->purchase();
        $purchase->update(['supplier_progress' => null, 'progress_version' => 0]);
        $this->supplier();
        $this->progress('recover', 0, ['supplier_status' => 'Dikonfirmasi Supplier', 'warehouse_arrived' => true])->assertOk()
            ->assertJsonPath('data.warehouse_arrived', false);
        $this->progress('recover', 1, ['supplier_status' => 'Dikonfirmasi Supplier'])->assertConflict();
        $this->assertDatabaseCount('purchase_transactions', 1);
        $this->assertCount(1, $purchase->fresh()->progress_history);
    }

    public function test_received_purchase_cannot_return_to_confirmation(): void
    {
        $purchase = $this->purchase();
        $purchase->update(['status' => 'DITERIMA_GUDANG']);
        $this->supplier();
        $this->getJson('/api/purchases')->assertOk()->assertJsonPath('data.0.supplier_status', 'Diterima Gudang (Lengkap & Sesuai)');
        $this->progress('confirm', 1, ['supplier_status' => 'Dikonfirmasi Supplier'])->assertConflict();
    }

    public function test_warehouse_request_cannot_be_used_to_issue_a_duplicate_po(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'FINANCE']));
        $request = WarehouseRequest::create(['request_code' => 'REQ-ONE', 'request_date' => '2026-11-06',
            'requested_by' => 'Gudang', 'purchase_code' => 'PO-ONE', 'status' => 'DIPROSES_PEMBELIAN']);
        $this->postJson('/api/purchases', ['purchase_code' => 'PO-DUP', 'transaction_date' => '2026-11-06',
            'project_name' => 'Proyek', 'warehouse_request_id' => $request->id, 'warehouse_request_code' => 'REQ-ONE',
            'subtotal' => 100, 'total_price' => 100, 'payment_method' => 'Tunai',
            'items' => [['sku' => 'SKU-TEST', 'barang' => 'Barang', 'qty' => 1, 'harga_beli' => 100, 'subtotal' => 100]],
        ])->assertConflict();
        $this->assertDatabaseCount('purchase_transactions', 0);
        $this->assertSame('PO-ONE', $request->fresh()->purchase_code);
    }

    public function test_tracking_arrival_and_replacement_preserve_the_shipping_record(): void
    {
        $this->purchase();
        $this->supplier();
        $supplier = User::where('role', 'SUPPLIER')->firstOrFail();
        $delivery = ['surat_jalan' => 'SJ-ONE', 'courier' => 'Kurir', 'tracking_number' => 'RESI-ONE', 'dispatch_date' => '2026-11-06'];
        $this->progress('confirm', 1, ['supplier_status' => 'Dikonfirmasi Supplier'])->assertOk();
        $this->progress('dispatch', 2, ['supplier_status' => 'Dikirim ke Gudang CV', 'delivery_info' => $delivery])->assertOk();
        $this->progress('tracking', 3, ['supplier_status' => 'Dikirim ke Gudang CV', 'delivery_info' => [...$delivery, 'shipping_status' => 'Tiba di Gudang']])->assertOk();
        $warehouse = User::factory()->create(['role' => 'WAREHOUSE']);
        Sanctum::actingAs($warehouse);
        $this->progress('arrival', 4, ['supplier_status' => 'Dikirim ke Gudang CV'])->assertOk()->assertJsonPath('data.warehouse_arrived', true);
        $this->progress('arrival', 5, ['supplier_status' => 'Dikirim ke Gudang CV'])->assertConflict();
        $this->progress('discrepancy', 5, ['supplier_status' => 'Ketidaksesuaian Fisik (Menunggu Retur)', 'discrepancy_reason' => 'Barang rusak'])->assertOk();
        Sanctum::actingAs(User::factory()->create(['role' => 'FINANCE']));
        $this->progress('followup', 6, ['followup_reference' => 'RETUR-ONE', 'followup_notes' => 'Supplier mengganti barang rusak'])->assertOk();
        Sanctum::actingAs($supplier);
        $this->progress('replacement', 7, ['supplier_status' => 'Barang Pengganti Dikirim', 'delivery_info' => [...$delivery, 'tracking_number' => 'RESI-REPLACEMENT']])
            ->assertOk()->assertJsonPath('data.warehouse_arrived', false)->assertJsonPath('data.discrepancy_reason', 'Barang rusak');
        $this->progress('tracking', 8, ['delivery_info' => ['shipping_status' => 'Menuju Alamat Gudang CV Alpharo (Out for Delivery)']])->assertOk();
        Sanctum::actingAs($warehouse);
        Product::create(['sku' => 'SKU-TEST', 'name' => 'Barang', 'category' => 'QA', 'unit' => 'UNIT', 'stock' => 0]);
        $this->postJson('/api/purchases/PO-ONE/receive', ['version' => 9, 'idempotency_key' => 'a09e1e50-ce33-460d-a78b-39a94a6efaa0', 'items' => [['line_index' => 0, 'accepted_qty' => 1, 'rejected_qty' => 0]]])->assertOk();
        $this->getJson('/api/purchases')->assertOk()->assertJsonPath('data.0.supplier_status', 'Diterima Gudang (Lengkap & Sesuai)')
            ->assertJsonPath('data.0.delivery_info.tracking_number', 'RESI-REPLACEMENT');
    }

    public function test_warehouse_receiving_is_gated_by_out_for_delivery_and_supplier_can_reship_directly_after_rejection(): void
    {
        $warehouse = User::factory()->create(['role' => 'WAREHOUSE']);
        Sanctum::actingAs($warehouse);
        Product::create(['sku' => 'SKU-LOOP', 'name' => 'Barang Uji Retur', 'category' => 'QA', 'unit' => 'UNIT', 'stock' => 0]);
        $mr = $this->linkedRequest([['sku' => 'SKU-LOOP', 'name' => 'Barang Uji Retur', 'qty' => 2]], 'Supplier Uji', 'REQ-LOOP');
        $purchase = PurchaseTransaction::create([
            'purchase_code' => 'PO-LOOP',
            'transaction_date' => '2026-12-08',
            'project_name' => 'Proyek uji retur',
            'warehouse_request_id' => $mr->id,
            'warehouse_request_code' => $mr->request_code,
            'default_supplier' => 'Supplier Uji',
            'subtotal' => 200,
            'total_price' => 200,
            'payment_method' => 'Transfer',
            'status' => 'DIPESAN',
            'supplier_progress' => ['supplier_status' => 'Menunggu Konfirmasi'],
            'progress_version' => 1,
            'items' => [['barang' => 'Barang Uji Retur', 'sku' => 'SKU-LOOP', 'unit' => 'UNIT', 'qty' => 2, 'harga_beli' => 100, 'subtotal' => 200]],
        ]);
        $mr->update(['purchase_code' => 'PO-LOOP', 'status' => 'DIPROSES_PEMBELIAN']);

        $this->supplier();
        $supplier = User::where('role', 'SUPPLIER')->firstOrFail();

        // 1. Blocked before Supplier confirms or ships
        Sanctum::actingAs($warehouse);
        $this->postJson('/api/purchases/PO-LOOP/receive', [
            'version' => 1,
            'idempotency_key' => '11111111-1111-4111-8111-111111111111',
            'items' => [['line_index' => 0, 'accepted_qty' => 2, 'rejected_qty' => 0]],
        ])->assertConflict();

        // 2. Supplier confirms & dispatches (still Dispatched -> Warehouse still blocked)
        Sanctum::actingAs($supplier);
        $this->progress('confirm', 1, ['supplier_status' => 'Dikonfirmasi Supplier'], 'PO-LOOP')->assertOk();
        $delivery = ['surat_jalan' => 'SJ-LOOP-1', 'courier' => 'Armada Supplier', 'tracking_number' => 'RESI-LOOP-1', 'dispatch_date' => '2026-12-08'];
        $this->progress('dispatch', 2, ['delivery_info' => $delivery], 'PO-LOOP')->assertOk();

        Sanctum::actingAs($warehouse);
        $this->postJson('/api/purchases/PO-LOOP/receive', [
            'version' => 3,
            'idempotency_key' => '22222222-2222-4222-8222-222222222222',
            'items' => [['line_index' => 0, 'accepted_qty' => 2, 'rejected_qty' => 0]],
        ])->assertConflict();

        // 3. Supplier updates status to Menuju Alamat Gudang -> Warehouse accepts 1 & rejects 1
        Sanctum::actingAs($supplier);
        $this->progress('tracking', 3, [
            'delivery_info' => ['shipping_status' => 'Menuju Alamat Gudang CV Alpharo (Out for Delivery)'],
        ], 'PO-LOOP')->assertOk();

        Sanctum::actingAs($warehouse);
        $rejectedResp = $this->postJson('/api/purchases/PO-LOOP/receive', [
            'version' => 4,
            'idempotency_key' => '33333333-3333-4333-8333-333333333333',
            'items' => [['line_index' => 0, 'accepted_qty' => 1, 'rejected_qty' => 1, 'reason' => 'Unit retak pada kemasan']],
        ])->assertOk();
        $rejectedResp->assertJsonPath('data.purchase.status', 'PERLU_TINDAK_LANJUT')
            ->assertJsonPath('data.purchase.supplier_status', 'Ketidaksesuaian Fisik (Menunggu Retur)')
            ->assertJsonPath('data.purchase.discrepancy_items.0.damaged_qty', 1)
            ->assertJsonPath('data.purchase.discrepancy_items.0.notes', 'Unit retak pada kemasan')
            ->assertJsonPath('data.purchase.received_at', null);
        $this->assertSame(1, Product::where('sku', 'SKU-LOOP')->value('stock'));
        $this->assertSame('PERLU_TINDAK_LANJUT', $mr->fresh()->status);

        // 4. Warehouse cannot receive again while waiting for Supplier reshipment
        $this->postJson('/api/purchases/PO-LOOP/receive', [
            'version' => 5,
            'idempotency_key' => '44444444-4444-4444-8444-444444444444',
            'items' => [['line_index' => 0, 'accepted_qty' => 1, 'rejected_qty' => 0]],
        ])->assertConflict();

        // 5. Supplier directly reships without waiting for Finance followup (Opsi 1A)
        Sanctum::actingAs($supplier);
        $this->progress('replacement', 5, [
            'delivery_info' => [
                'surat_jalan' => 'SJ-LOOP-REP',
                'courier' => 'Armada Pengganti',
                'tracking_number' => 'RESI-LOOP-REP',
                'dispatch_date' => '2026-12-08',
            ],
        ], 'PO-LOOP')->assertOk()
            ->assertJsonPath('data.pending_followup', false)
            ->assertJsonPath('data.status', 'DIPESAN')
            ->assertJsonPath('data.supplier_status', 'Barang Pengganti Dikirim')
            ->assertJsonPath('data.delivery_info.shipping_status', 'Barang Pengganti Sedang Dikirim (Retur)');
        $this->assertSame('DIPROSES_PEMBELIAN', $mr->fresh()->status);

        // 6. Warehouse still blocked until replacement status is Menuju Alamat Gudang (Opsi 3A)
        Sanctum::actingAs($warehouse);
        $this->postJson('/api/purchases/PO-LOOP/receive', [
            'version' => 6,
            'idempotency_key' => '55555555-5555-4555-8555-555555555555',
            'items' => [['line_index' => 0, 'accepted_qty' => 1, 'rejected_qty' => 0]],
        ])->assertConflict();

        // 7. Supplier updates replacement to Menuju Alamat Gudang -> Warehouse accepts remaining 1 unit
        Sanctum::actingAs($supplier);
        $this->progress('tracking', 6, [
            'delivery_info' => ['shipping_status' => 'Menuju Alamat Gudang CV Alpharo (Out for Delivery)'],
        ], 'PO-LOOP')->assertOk();

        Sanctum::actingAs($warehouse);
        $this->postJson('/api/purchases/PO-LOOP/receive', [
            'version' => 7,
            'idempotency_key' => '66666666-6666-4666-8666-666666666666',
            'items' => [['line_index' => 0, 'accepted_qty' => 1, 'rejected_qty' => 0]],
        ])->assertOk()
            ->assertJsonPath('data.purchase.status', 'DITERIMA_GUDANG')
            ->assertJsonPath('data.purchase.supplier_status', 'Diterima Gudang (Lengkap & Sesuai)');
        $this->assertSame(2, Product::where('sku', 'SKU-LOOP')->value('stock'));
        $this->assertSame('SELESAI', $mr->fresh()->status);
    }

    public function test_warehouse_upload_proof_photo_works_for_both_reject_and_accept_with_scoped_access(): void
    {
        Storage::fake('local');
        $warehouse = User::factory()->create(['role' => 'WAREHOUSE']);
        Sanctum::actingAs($warehouse);
        Product::create(['sku' => 'SKU-PHOTO', 'name' => 'Barang Foto', 'category' => 'QA', 'unit' => 'UNIT', 'stock' => 0]);
        $mr = $this->linkedRequest([['sku' => 'SKU-PHOTO', 'name' => 'Barang Foto', 'qty' => 2]], 'Supplier Uji', 'REQ-PHOTO');
        $purchase = PurchaseTransaction::create([
            'purchase_code' => 'PO-PHOTO',
            'transaction_date' => '2026-12-08',
            'project_name' => 'Proyek bukti foto',
            'warehouse_request_id' => $mr->id,
            'warehouse_request_code' => $mr->request_code,
            'default_supplier' => 'Supplier Uji',
            'subtotal' => 200,
            'total_price' => 200,
            'payment_method' => 'Transfer',
            'status' => 'DIPESAN',
            'supplier_progress' => [
                'supplier_status' => 'Dikirim ke Gudang CV',
                'delivery_info' => ['shipping_status' => 'Menuju Alamat Gudang CV Alpharo (Out for Delivery)'],
            ],
            'progress_version' => 1,
            'items' => [['barang' => 'Barang Foto', 'sku' => 'SKU-PHOTO', 'unit' => 'UNIT', 'qty' => 2, 'harga_beli' => 100, 'subtotal' => 200]],
        ]);
        $mr->update(['purchase_code' => 'PO-PHOTO', 'status' => 'DIPROSES_PEMBELIAN']);

        $this->supplier('Supplier Uji');
        $owningSupplier = User::where('role', 'SUPPLIER')->firstOrFail();

        // 1. Warehouse rejects with 3 multipart proof photos
        Sanctum::actingAs($warehouse);
        $rejectRes = $this->post('/api/purchases/PO-PHOTO/receive', [
            'version' => 1,
            'idempotency_key' => '77777777-7777-4777-8777-777777777777',
            'received_date' => '2026-12-08',
            'notes' => 'Kemasan penyok dan layar retak',
            'items' => json_encode([[
                'line_index' => 0,
                'accepted_qty' => 0,
                'rejected_qty' => 2,
                'reason' => 'Kemasan penyok dan layar retak',
            ]]),
            'proof_photos' => [
                UploadedFile::fake()->image('tolak-1.png', 640, 480),
                UploadedFile::fake()->image('tolak-2.jpg', 640, 480),
                UploadedFile::fake()->image('tolak-3.png', 640, 480),
            ],
        ], ['Accept' => 'application/json'])->assertOk();

        $rejectReceiptId = $rejectRes->json('data.receipt.id');
        $rejectRes->assertJsonPath('data.receipt.has_proof_photo', true)
            ->assertJsonPath('data.receipt.proof_photo_name', 'tolak-1.png')
            ->assertJsonCount(3, 'data.receipt.proof_photo_items');
        $this->assertSame(0, Product::where('sku', 'SKU-PHOTO')->value('stock'));

        // Owning supplier & warehouse can stream all 3 photos; out-of-range index returns 404; other supplier gets 403
        $this->get("/api/purchases/{$purchase->id}/receipts/{$rejectReceiptId}/photo?index=0")
            ->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->get("/api/purchases/{$purchase->id}/receipts/{$rejectReceiptId}/photo?index=1")->assertOk();
        $this->get("/api/purchases/{$purchase->id}/receipts/{$rejectReceiptId}/photo?index=2")->assertOk();
        $this->get("/api/purchases/{$purchase->id}/receipts/{$rejectReceiptId}/photo?index=3")->assertNotFound();

        Sanctum::actingAs($owningSupplier);
        $this->get("/api/purchases/{$purchase->id}/receipts/{$rejectReceiptId}/photo")->assertOk();

        $otherSupplierUser = User::factory()->create(['role' => 'SUPPLIER']);
        Supplier::create(['code' => 'SUP-OTHER', 'name' => 'Supplier Lain', 'email' => $otherSupplierUser->email, 'is_active' => true]);
        Sanctum::actingAs($otherSupplierUser);
        $this->get("/api/purchases/{$purchase->id}/receipts/{$rejectReceiptId}/photo")->assertForbidden();

        // 2. Owning supplier reships -> Menuju Alamat Gudang -> Warehouse accepts with proof photo
        Sanctum::actingAs($owningSupplier);
        $this->progress('replacement', 2, [
            'delivery_info' => ['surat_jalan' => 'SJ-PHOTO-REP', 'courier' => 'Kurir', 'tracking_number' => 'RESI-PHOTO-REP', 'dispatch_date' => '2026-12-08'],
        ], 'PO-PHOTO')->assertOk();
        $this->progress('tracking', 3, [
            'delivery_info' => ['shipping_status' => 'Menuju Alamat Gudang CV Alpharo (Out for Delivery)'],
        ], 'PO-PHOTO')->assertOk();

        Sanctum::actingAs($warehouse);
        $acceptRes = $this->post('/api/purchases/PO-PHOTO/receive', [
            'version' => 4,
            'idempotency_key' => '88888888-8888-4888-8888-888888888888',
            'received_date' => '2026-12-08',
            'notes' => 'Barang pengganti diterima mulus',
            'items' => json_encode([[
                'line_index' => 0,
                'accepted_qty' => 2,
                'rejected_qty' => 0,
                'reason' => '',
            ]]),
            'proof_photo' => UploadedFile::fake()->image('terima-gudang.jpg', 640, 480),
        ], ['Accept' => 'application/json'])->assertOk();

        $acceptReceiptId = $acceptRes->json('data.receipt.id');
        $acceptRes->assertJsonPath('data.purchase.status', 'DITERIMA_GUDANG')
            ->assertJsonPath('data.receipt.has_proof_photo', true)
            ->assertJsonPath('data.receipt.proof_photo_name', 'terima-gudang.jpg');
        $this->assertSame(2, Product::where('sku', 'SKU-PHOTO')->value('stock'));
        $this->get("/api/purchases/{$purchase->id}/receipts/{$acceptReceiptId}/photo")->assertOk();
    }
}
