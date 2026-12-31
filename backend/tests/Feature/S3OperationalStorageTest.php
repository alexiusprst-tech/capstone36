<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InvoiceDelivery;
use App\Models\InvoicePayment;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderShipment;
use App\Models\SpjProject;
use App\Models\User;
use App\Services\InvoicePaymentService;
use App\Services\OperationalStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class S3OperationalStorageTest extends TestCase
{
    use RefreshDatabase;

    private string $isolatedRoot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->isolatedRoot = storage_path('framework/testing/spj-s3-root-'.Str::uuid());
        File::ensureDirectoryExists($this->isolatedRoot.'/templates');
        File::copyDirectory(storage_path('app/templates'), $this->isolatedRoot.'/templates');

        config([
            'filesystems.operational_disk' => 's3',
            'spj.storage_root' => $this->isolatedRoot,
            'spj.letterhead_template' => $this->isolatedRoot.'/templates/master/Surat-Pesanan-TEMPLATE.docx',
            'services.midtrans.manual_demo' => true,
            'services.midtrans.is_production' => false,
        ]);

        Storage::fake('s3');
    }

    protected function tearDown(): void
    {
        if (isset($this->isolatedRoot) && is_dir($this->isolatedRoot)) {
            File::deleteDirectory($this->isolatedRoot);
        }
        parent::tearDown();
    }

    public function test_private_receipt_photos_and_spj_artifacts_survive_ephemeral_container_wipe_via_s3(): void
    {
        $this->assertSame('s3', OperationalStorage::privateDiskName());
        $this->assertTrue(OperationalStorage::isRemoteEnabled());

        $marketing = User::factory()->create(['role' => 'MARKETING']);
        $finance = User::factory()->create(['role' => 'FINANCE']);
        $admin = User::factory()->create(['role' => 'ADMINISTRASI']);
        $warehouse = User::factory()->create(['role' => 'WAREHOUSE']);

        $customer = Customer::factory()->create([
            'name' => 'SMAN 88 S3 Persistence',
            'email' => 'sman88-s3@example.test',
        ]);
        $clientUser = User::factory()->create([
            'role' => 'CLIENT',
            'email' => $customer->email,
            'customer_id' => $customer->id,
        ]);
        Product::create([
            'sku' => 'S3-ITEM-01',
            'name' => 'Laptop S3 Uji',
            'category' => 'Elektronik',
            'unit' => 'UNIT',
            'stock' => 10,
            'sell_price' => 2_000_000,
        ]);

        // 1. Create, submit (< Rp 5M -> Siap Invoice), issue invoice, and settle order so SPJ project unlocks
        Sanctum::actingAs($marketing);
        $saved = $this->putJson('/api/orders/ORD-S3-0001', [
            'version' => 0,
            'details' => [
                'clientId' => $customer->id,
                'clientName' => $customer->name,
                'projectId' => 'PRJ-S3-0001',
                'projectName' => 'Pengadaan Laptop S3',
            ],
            'items' => [['sku' => 'S3-ITEM-01', 'name' => 'Laptop S3 Uji', 'unit' => 'UNIT', 'qty' => 2, 'price' => 2_000_000]],
        ])->assertOk()->json('data');

        $this->postJson('/api/orders/ORD-S3-0001/submit', ['version' => $saved['version']])->assertOk();

        Sanctum::actingAs($finance);
        $this->postJson('/api/orders/ORD-S3-0001/invoice', [
            'invoiceDate' => '2026-12-30',
            'dueDate' => '2027-01-06',
            'paymentType' => 'Penuh',
        ])->assertOk();

        // Mark order paid via real S3 proof upload + Finance manual-settlement
        $order = SalesOrder::where('order_number', 'ORD-S3-0001')->firstOrFail();
        $invNo = $order->invoice['invoiceNumber'];
        InvoiceDelivery::create([
            'sales_order_id' => $order->id,
            'customer_id' => $customer->id,
            'requested_by' => $finance->id,
            'invoice_number' => $invNo,
            'recipient' => $customer->email,
            'default_recipient' => false,
            'channel' => 'smtp',
            'token_hash' => hash('sha256', str_repeat('b', 64)),
            'status' => 'sent',
            'expires_at' => now()->addDays(7),
        ]);
        $pendingPayment = InvoicePayment::create([
            'sales_order_id' => $order->id,
            'customer_id' => $customer->id,
            'created_by' => $finance->id,
            'invoice_number' => $invNo,
            'provider' => 'midtrans',
            'requires_manual_review' => true,
            'provider_order_id' => 'MT-S3-0001',
            'payment_method' => 'Virtual Account',
            'payment_channel' => 'bca',
            'va_number' => '880011223344',
            'currency' => 'IDR',
            'amount' => $order->grand_total,
            'status' => 'pending',
            'expires_at' => now()->addHours(24),
        ]);

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jWioAAAAASUVORK5CYII=');
        $proof = app(InvoicePaymentService::class)->submitProof(
            $order,
            $pendingPayment->id,
            UploadedFile::fake()->createWithContent('bukti-bayar-s3.png', $png),
        );
        $this->assertCount(1, Storage::disk('s3')->allFiles('invoice-payment-proofs'));

        Sanctum::actingAs($finance);
        $this->postJson('/api/orders/ORD-S3-0001/payments/manual-settlement', [
            'invoiceNumber' => $invNo,
            'amount' => $order->grand_total,
            'proofId' => $proof->id,
        ])->assertOk();
        $this->get("/api/orders/ORD-S3-0001/payments/proofs/{$proof->id}/file")
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');

        // 2. Administrasi generates required SPJ documents -> mirrored to S3 automatically
        Sanctum::actingAs($admin);
        $project = SpjProject::where('project_id', 'PRJ-S3-0001')->firstOrFail();
        foreach (['spk', 'faktur', 'kuitansi'] as $docKey) {
            $this->postJson("/api/spj/projects/{$project->project_id}/documents/{$docKey}/generate")->assertOk();
        }
        $this->putJson("/api/spj/projects/{$project->project_id}/documents/surat_jalan", [
            'doc_number' => 'SJ-S3-01',
            'form_data' => ['doc_number' => 'SJ-S3-01', 'nama_supir' => 'Pak Hendra'],
        ])->assertOk();
        $this->postJson("/api/spj/projects/{$project->project_id}/documents/surat_jalan/generate")->assertOk();

        // Verify files were mirrored onto the remote S3 disk
        $s3Files = Storage::disk('s3')->allFiles('storage-app/generated_docs');
        $this->assertGreaterThanOrEqual(8, count($s3Files));

        // 3. Simulate ephemeral Render container restart: WIPE all local generated_docs!
        File::deleteDirectory($this->isolatedRoot.'/generated_docs');
        $this->assertDirectoryDoesNotExist($this->isolatedRoot.'/generated_docs');

        // 4. Mark Ready & Download PDF MUST succeed by auto-hydrating from S3 with intact SHA-256 hashes!
        $this->postJson("/api/spj/projects/{$project->project_id}/mark-ready")
            ->assertOk()
            ->assertJsonPath('data.ready', true);

        $this->get("/api/spj/projects/{$project->project_id}/documents/kuitansi/download?format=pdf")
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        // 5. Customer confirms receipt with photo -> stored directly on S3 disk and streamed back cleanly
        SalesOrderShipment::create([
            'shipment_number' => 'SHP-S3-0001',
            'sales_order_id' => $order->id,
            'status' => 'Dikirim',
            'courier_name' => 'Armada Internal CV Alpharo',
            'tracking_number' => $order->order_number,
            'driver_name' => 'Pak Hendra',
            'destination_address' => 'Jl. Uji S3 No. 1',
            'items_snapshot' => $order->items,
            'dispatched_by' => $warehouse->id,
            'dispatched_at' => now()->subHour(),
        ]);

        Sanctum::actingAs($clientUser);
        $confirmed = $this->post("/api/public/orders/{$order->order_number}/confirm-receipt", [
            'recipient_name' => 'Bpk. Budi S3',
            'receipt_photo' => UploadedFile::fake()->createWithContent('terima-s3.png', $png),
        ], ['Accept' => 'application/json'])->assertOk();

        $this->assertCount(1, Storage::disk('s3')->allFiles('shipment-receipt-photos'));
        $photoUrl = (string) $confirmed->json('data.shipment.receiptPhotoUrl');
        $this->get($photoUrl)->assertOk()->assertHeader('Content-Type', 'image/png');
    }
}
