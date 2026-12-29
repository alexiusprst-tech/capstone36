<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\PurchasePayment;
use App\Models\PurchaseTransaction;
use App\Models\Supplier;
use App\Models\User;
use App\Services\PurchasePaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class PurchasePaymentProofTest extends TestCase
{
    use RefreshDatabase;

    private User $finance;

    private User $warehouse;

    private User $marketing;

    private User $supplierUser;

    private User $otherSupplierUser;

    private Supplier $supplier;

    private PurchaseTransaction $purchase;

    private PurchasePayment $payment;

    private PurchasePaymentService $service;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'services.midtrans.manual_demo' => true,
            'services.midtrans.is_production' => false,
            'services.midtrans.server_key' => 'SB-Mid-server-TESTKEY123',
            'services.midtrans.client_key' => 'SB-Mid-client-TESTKEY123',
        ]);

        Storage::fake('local');
        Http::preventStrayRequests();

        $this->finance = User::factory()->create(['role' => 'FINANCE', 'name' => 'Staf Finance Alpharo']);
        $this->warehouse = User::factory()->create(['role' => 'WAREHOUSE']);
        $this->marketing = User::factory()->create(['role' => 'MARKETING']);

        $this->supplier = Supplier::create([
            'code' => 'SUP-PRF-01',
            'name' => 'PT Mitra Bukti Prima',
            'email' => 'mitra-bukti@supplier.test',
            'phone' => '081234567890',
            'is_active' => true,
        ]);
        $otherSupplier = Supplier::create([
            'code' => 'SUP-PRF-02',
            'name' => 'PT Vendor Asing',
            'email' => 'asing@supplier.test',
            'phone' => '081299999999',
            'is_active' => true,
        ]);

        $this->supplierUser = User::factory()->create([
            'role' => 'SUPPLIER',
            'name' => 'Admin PT Mitra Bukti Prima',
            'email' => $this->supplier->email,
        ]);
        $this->otherSupplierUser = User::factory()->create([
            'role' => 'SUPPLIER',
            'name' => 'Admin PT Vendor Asing',
            'email' => $otherSupplier->email,
        ]);

        $this->purchase = $this->createInvoicedPurchase();
        $this->payment = PurchasePayment::create([
            'purchase_transaction_id' => $this->purchase->id,
            'supplier_id' => $this->supplier->id,
            'created_by' => $this->finance->id,
            'purchase_code' => $this->purchase->purchase_code,
            'supplier_invoice_number' => 'INV-SUP-PRF-01',
            'provider' => 'midtrans',
            'requires_manual_review' => true,
            'provider_order_id' => 'PO-SIM-TEST-001',
            'payment_method' => 'Virtual Account',
            'payment_channel' => 'bca',
            'amount' => 5_000_000,
            'currency' => 'IDR',
            'status' => 'pending',
            'va_number' => '777888999111',
            'va_bank' => 'bca',
            'expires_at' => now()->addHour(),
        ]);

        $this->service = app(PurchasePaymentService::class);
    }

    private function createInvoicedPurchase(): PurchaseTransaction
    {
        $customer = Customer::factory()->create(['name' => 'SMAN 12 Jakarta']);
        $sku = 'PRF-SKU-'.$customer->id;
        Product::create(['sku' => $sku, 'name' => 'Laptop Kerja', 'category' => 'TI', 'unit' => 'UNIT', 'stock' => 0]);

        Sanctum::actingAs($this->warehouse);
        $mrId = $this->postJson('/api/warehouse/requests', [
            'purpose' => 'Pengadaan stok laptop gudang',
            'items' => [['sku' => $sku, 'qty' => 2, 'est_price' => 2_500_000]],
        ])->assertCreated()->json('data.id');

        Sanctum::actingAs($this->finance);
        $poId = $this->postJson('/api/purchases', [
            'warehouse_request_id' => $mrId,
            'transaction_date' => '2026-11-27',
            'supplier_id' => $this->supplier->id,
            'payment_method' => 'Transfer',
            'items' => [['sku' => $sku, 'qty' => 2, 'harga_beli' => 2_500_000]],
        ])->assertCreated()->json('data.id');

        $po = PurchaseTransaction::findOrFail($poId);

        Sanctum::actingAs($this->supplierUser);
        $this->postJson('/api/purchases/'.$po->purchase_code.'/supplier-progress', [
            'action' => 'confirm',
            'version' => $po->progress_version,
            'progress' => ['supplier_confirmation_date' => '2026-11-27', 'supplier_notes' => 'Siap kirim'],
        ])->assertOk();

        $this->postJson('/api/purchases/'.$po->id.'/supplier-invoice', [
            'invoice_number' => 'INV-SUP-PRF-01',
            'invoice_date' => '2026-11-27',
            'due_date' => '2026-12-11',
            'notes' => 'Mohon lampirkan bukti transfer/VA.',
        ])->assertOk();

        return $po->fresh();
    }

    private function receiptPng(string $name = 'bukti-finance.png'): UploadedFile
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jWioAAAAASUVORK5CYII=');

        return UploadedFile::fake()->createWithContent($name, $png);
    }

    public function test_finance_uploads_proof_and_owning_supplier_reviews_rejects_and_approves_settlement(): void
    {
        $baseUrl = '/api/purchases/'.$this->purchase->id.'/payments';

        // Non-Finance roles cannot upload payment proof.
        Sanctum::actingAs($this->supplierUser);
        $this->post($baseUrl.'/proof', [
            'payment_id' => $this->payment->id,
            'proof' => $this->receiptPng(),
        ], ['Accept' => 'application/json'])->assertForbidden();

        Sanctum::actingAs($this->marketing);
        $this->post($baseUrl.'/proof', [
            'payment_id' => $this->payment->id,
            'proof' => $this->receiptPng(),
        ], ['Accept' => 'application/json'])->assertForbidden();

        // Finance uploads proof (idempotent when identical file is re-submitted while pending).
        Sanctum::actingAs($this->finance);
        $firstRes = $this->post($baseUrl.'/proof', [
            'payment_id' => $this->payment->id,
            'proof' => $this->receiptPng(),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.proof.status', 'pending');

        $firstProofId = $firstRes->json('data.proof.id');
        $this->assertNotEmpty($firstProofId);

        $duplicateRes = $this->post($baseUrl.'/proof', [
            'payment_id' => $this->payment->id,
            'proof' => $this->receiptPng(),
        ], ['Accept' => 'application/json'])->assertCreated();

        $this->assertSame($firstProofId, $duplicateRes->json('data.proof.id'));
        $this->assertCount(1, Storage::disk('local')->allFiles());

        // Purchase list & payment list expose proof status without leaking file_path.
        $this->getJson('/api/purchases')
            ->assertOk()
            ->assertJsonPath('data.0.proof_status', 'pending');

        $this->getJson('/api/purchase-payments')
            ->assertOk()
            ->assertJsonPath('meta.manualDemoEnabled', true)
            ->assertJsonPath('data.0.proofStatus', 'pending');

        $this->getJson($baseUrl)
            ->assertOk()
            ->assertJsonPath('data.manualDemoEnabled', true)
            ->assertJsonPath('data.proof.id', $firstProofId)
            ->assertJsonPath('data.proof.status', 'pending')
            ->assertJsonMissingPath('data.proof.file_path');

        // Finance and owning Supplier can stream private proof file with nosniff header; Marketing & other Supplier cannot.
        $fileUrl = $baseUrl.'/proofs/'.$firstProofId.'/file';
        $this->get($fileUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        Sanctum::actingAs($this->supplierUser);
        $this->get($fileUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        Sanctum::actingAs($this->otherSupplierUser);
        $this->get($fileUrl)->assertForbidden();
        $this->getJson($baseUrl)->assertForbidden();

        Sanctum::actingAs($this->marketing);
        $this->get($fileUrl)->assertForbidden();

        // Finance CANNOT self-approve or reject its own proof (Supplier is the verifier!).
        Sanctum::actingAs($this->finance);
        $this->postJson($baseUrl.'/proofs/'.$firstProofId.'/approve', [
            'invoiceNumber' => 'INV-SUP-PRF-01',
            'amount' => 5_000_000,
        ])->assertForbidden();
        $this->postJson($baseUrl.'/proofs/'.$firstProofId.'/reject', [
            'reason' => 'Coba tolak sendiri',
        ])->assertForbidden();

        // Other Supplier CANNOT approve or reject another Supplier's proof.
        Sanctum::actingAs($this->otherSupplierUser);
        $this->postJson($baseUrl.'/proofs/'.$firstProofId.'/approve', [
            'invoiceNumber' => 'INV-SUP-PRF-01',
            'amount' => 5_000_000,
        ])->assertForbidden();

        // Owning Supplier rejects proof (requires reason).
        Sanctum::actingAs($this->supplierUser);
        $this->postJson($baseUrl.'/proofs/'.$firstProofId.'/reject', [])->assertUnprocessable();
        $this->postJson($baseUrl.'/proofs/'.$firstProofId.'/reject', [
            'reason' => 'Gambar bukti terpotong pada bagian nominal',
        ])->assertOk()
            ->assertJsonPath('data.status', 'rejected')
            ->assertJsonPath('data.reason', 'Gambar bukti terpotong pada bagian nominal');

        $this->postJson($baseUrl.'/proofs/'.$firstProofId.'/approve', [
            'invoiceNumber' => 'INV-SUP-PRF-01',
            'amount' => 5_000_000,
        ])->assertConflict();
        $this->assertFalse($this->purchase->fresh()->isPaid());

        // Finance sees rejection reason and uploads a replacement proof.
        Sanctum::actingAs($this->finance);
        $secondRes = $this->post($baseUrl.'/proof', [
            'payment_id' => $this->payment->id,
            'proof' => $this->receiptPng('bukti-perbaikan.png'),
        ], ['Accept' => 'application/json'])
            ->assertCreated()
            ->assertJsonPath('data.proof.status', 'pending');

        $secondProofId = $secondRes->json('data.proof.id');
        $this->assertNotSame($firstProofId, $secondProofId);

        // Even after instruction expiry window passes, owning Supplier can approve the submitted pending proof once.
        $this->travel(2)->hours();

        Sanctum::actingAs($this->supplierUser);
        $approveBody = [
            'invoiceNumber' => 'INV-SUP-PRF-01',
            'amount' => 5_000_000,
        ];
        $this->postJson($baseUrl.'/proofs/'.$secondProofId.'/approve', $approveBody)
            ->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('purchase.payment_status', 'PAID');

        // Repeat approval is idempotent; rejecting an already-approved proof returns 409 Conflict.
        $this->postJson($baseUrl.'/proofs/'.$secondProofId.'/approve', $approveBody)->assertOk();
        $this->postJson($baseUrl.'/proofs/'.$secondProofId.'/reject', ['reason' => 'Terlambat'])->assertConflict();

        $freshPo = $this->purchase->fresh();
        $this->assertTrue($freshPo->isPaid());
        $this->assertSame('PAID', $freshPo->payment_status);
        $this->assertSame('Lunas', $freshPo->toArray()['supplier_invoice']['status']);
        $this->assertDatabaseCount('purchase_payment_proofs', 2);
    }

    public function test_non_image_upload_is_rejected_without_persisting_file(): void
    {
        Sanctum::actingAs($this->finance);
        $fakeFile = UploadedFile::fake()->createWithContent('palsu.png', 'bukan konten gambar');

        $this->post('/api/purchases/'.$this->purchase->id.'/payments/proof', [
            'payment_id' => $this->payment->id,
            'proof' => $fakeFile,
        ], ['Accept' => 'application/json'])->assertUnprocessable();

        $this->assertEmpty(Storage::disk('local')->allFiles());
    }

    public function test_midtrans_sync_cannot_bypass_supplier_proof_review_when_manual_review_is_required(): void
    {
        config(['services.midtrans.manual_demo' => false]);

        try {
            $this->service->syncStatus($this->payment);
            $this->fail('Sync bypassed manual proof review.');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(409, $e->getStatusCode());
        }

        $this->assertFalse($this->purchase->fresh()->isPaid());
    }

    public function test_demo_supplier_alias_account_can_update_supplier_progress_on_synnex_po_while_other_suppliers_are_forbidden(): void
    {
        $synnex = Supplier::create([
            'code' => 'SUP00001',
            'name' => 'PT Synnex Metrodata Indonesia',
            'email' => 'sales@synnexmetrodata.com',
            'is_active' => true,
        ]);

        $demoSupplierUser = User::factory()->create([
            'name' => 'PT Synnex Metrodata Indonesia (Akun Demo Supplier)',
            'email' => 'supplier@alpharo.co.id',
            'role' => 'SUPPLIER',
        ]);

        $po = PurchaseTransaction::create([
            'purchase_code' => 'PB20261028091522',
            'transaction_date' => '2026-10-28',
            'default_supplier' => $synnex->name,
            'subtotal' => 24500000,
            'discount' => 0,
            'total_price' => 24500000,
            'payment_method' => 'Transfer Bank BCA',
            'status' => 'DIPESAN',
            'supplier_progress' => [
                'supplier_status' => 'Dikirim ke Gudang CV',
                'delivery_info' => [
                    'surat_jalan' => 'SJ/SNX/X/2026/102',
                    'courier' => 'JNE Trucking',
                    'tracking_number' => 'JNET-298371928',
                    'dispatch_date' => '2026-10-29',
                    'shipping_status' => 'Kurir Mengambil Barang (Dispatched)',
                ],
                'warehouse_arrived' => true,
            ],
            'progress_version' => 4,
            'items' => [['sku' => 'PRD-SRV-01', 'barang' => 'Server Tower', 'supplier' => $synnex->name, 'qty' => 2, 'harga_beli' => 12250000, 'subtotal' => 24500000]],
            'created_by' => 'Finance',
        ]);

        // Unrelated Supplier user is still strictly forbidden (403)
        Sanctum::actingAs($this->otherSupplierUser);
        $this->postJson('/api/purchases/'.$po->purchase_code.'/supplier-progress', [
            'action' => 'tracking',
            'version' => 4,
            'progress' => [
                'delivery_info' => ['shipping_status' => 'Coba ubah PO milik Synnex'],
            ],
        ])->assertForbidden();

        // Seeded demo Supplier account (supplier@alpharo.co.id) resolves SUP00001 across /suppliers, /purchases, and /supplier-progress
        Sanctum::actingAs($demoSupplierUser);
        $this->getJson('/api/suppliers')->assertOk()
            ->assertJsonPath('data.0.code', 'SUP00001');
        $this->getJson('/api/purchases')->assertOk()
            ->assertJsonFragment(['purchase_code' => 'PB20261028091522']);

        $this->postJson('/api/purchases/'.$po->purchase_code.'/supplier-progress', [
            'action' => 'tracking',
            'version' => 4,
            'progress' => [
                'delivery_info' => [
                    'shipping_status' => 'Tiba di Area Bongkar Muat Gudang CV Alpharo',
                    'current_location' => 'Gudang Utama CV Alpharo',
                ],
            ],
        ])->assertOk()
            ->assertJsonPath('data.progress_version', 5)
            ->assertJsonPath('data.delivery_info.shipping_status', 'Tiba di Area Bongkar Muat Gudang CV Alpharo');
    }
}
