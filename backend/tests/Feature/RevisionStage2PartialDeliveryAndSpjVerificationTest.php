<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InvoiceDelivery;
use App\Models\InvoicePayment;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SpjProject;
use App\Models\User;
use App\Services\InventoryTransaction;
use App\Services\SalesOrderInventory;
use Database\Seeders\SpjProjectSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RevisionStage2PartialDeliveryAndSpjVerificationTest extends TestCase
{
    use RefreshDatabase;

    private string $spjStorageRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->spjStorageRoot = storage_path('framework/testing/spj-stage2-'.Str::uuid());
        config(['spj.storage_root' => $this->spjStorageRoot]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->spjStorageRoot);
        parent::tearDown();
    }

    private function setupPaidOrderForStagedDelivery(int $stock = 10, int $orderedQty = 10): array
    {
        $this->seed(SpjProjectSeeder::class);
        $admin = User::factory()->create(['role' => 'ADMINISTRASI', 'name' => 'Siti Administrasi']);
        $warehouse = User::factory()->create(['role' => 'WAREHOUSE', 'name' => 'Rudi Gudang']);

        $product = Product::create([
            'sku' => 'SKU-STAGE2-01',
            'name' => 'Laptop Pembelajaran Chromebook',
            'category' => 'Elektronik',
            'unit' => 'UNIT',
            'stock' => $stock,
            'min_stock' => 2,
            'sell_price' => 500000,
            'hpp' => 400000,
            'status' => Product::stockStatus($stock, 2),
        ]);

        $project = SpjProject::where('project_id', 'PR00001')->firstOrFail();
        $customer = Customer::factory()->create([
            'name' => $project->customer_name,
            'address' => 'Jl. Pendidikan No. 10, Jakarta Timur',
            'contact_person' => 'Drs. Hendra Kusuma',
        ]);

        $amount = $orderedQty * 500000;
        $orderNumber = 'ORD-STAGE2-010';
        $invoiceNumber = 'INV-STAGE2-010';

        $orderItems = [[
            'sku' => $product->sku,
            'name' => $product->name,
            'unit' => $product->unit,
            'qty' => $orderedQty,
            'price' => 500000,
            'total' => $amount,
        ]];

        $spjItems = [[
            'code' => $product->sku,
            'item_name' => $product->name,
            'quantity' => $orderedQty,
            'unit' => $product->unit,
            'price' => 500000,
        ]];

        $order = new SalesOrder([
            'order_number' => $orderNumber,
            'created_by' => $admin->id,
            'customer_id' => $customer->id,
            'details' => [
                'projectId' => $project->project_id,
                'projectName' => $project->project_name,
                'clientName' => $customer->name,
                'penanggungJawabNama' => 'Drs. Hendra Kusuma',
                'customerProfile' => [
                    'address' => $customer->address,
                    'phone' => '021-88990011',
                ],
            ],
            'items' => $orderItems,
            'subtotal' => $amount,
            'tax' => 0,
            'grand_total' => $amount,
            'history' => [],
        ]);
        $order->forceFill([
            'submitted_at' => now(),
            'approved_by' => $admin->id,
            'approved_at' => now(),
            'status' => 'Lunas',
            'invoice' => [
                'invoiceNumber' => $invoiceNumber,
                'clientName' => $customer->name,
                'projectName' => $project->project_name,
                'items' => $orderItems,
                'subtotal' => $amount,
                'tax' => 0,
                'status' => 'Lunas',
                'totalAmount' => $amount,
                'paidAmount' => $amount,
                'remainingAmount' => 0,
                'paidAt' => now()->format('Y-m-d'),
            ],
        ])->save();

        InventoryTransaction::run(fn () => app(SalesOrderInventory::class)->allocate($order));

        InvoicePayment::create([
            'sales_order_id' => $order->id,
            'customer_id' => $customer->id,
            'invoice_number' => $invoiceNumber,
            'provider_order_id' => 'MID-'.$orderNumber,
            'provider' => 'midtrans',
            'requires_manual_review' => false,
            'payment_method' => 'QRIS',
            'payment_channel' => 'qris',
            'currency' => 'IDR',
            'status' => 'paid',
            'amount' => $amount,
            'verified_at' => now(),
            'paid_at' => now(),
        ]);

        $delivery = new InvoiceDelivery([
            'sales_order_id' => $order->id,
            'customer_id' => $customer->id,
            'requested_by' => $admin->id,
            'invoice_number' => $invoiceNumber,
            'recipient' => 'adm@sekolah.sch.id',
            'channel' => 'email',
            'token_hash' => hash('sha256', 'stage2-token-'.$order->id),
            'expires_at' => now()->addDays(14),
        ]);
        $delivery->forceFill(['status' => 'sent'])->save();

        $project->update([
            'project_value' => $amount,
            'invoice_value' => $amount,
            'invoice_paid' => $amount,
            'finance_status' => 'LUNAS',
            'warehouse_status' => 'PENDING',
            'warehouse_data' => [],
            'items' => $spjItems,
            'metadata' => [
                ...($project->metadata ?? []),
                'source_order_number' => $orderNumber,
                'customer_address' => $customer->address,
            ],
        ]);
        $project->documents()->update(['file_path' => null, 'status' => 'DRAFT', 'form_data' => null]);

        Sanctum::actingAs($admin);
        $url = '/api/spj/projects/'.$project->project_id;
        foreach (['spk', 'faktur', 'kuitansi'] as $docKey) {
            $this->postJson($url.'/documents/'.$docKey.'/generate')->assertOk();
        }
        $this->putJson($url.'/documents/surat_jalan', [
            'doc_number' => '020/SJ-AAJ/XII/2026',
            'form_data' => ['doc_number' => '020/SJ-AAJ/XII/2026', 'nama_supir' => 'Pak Hendra Wijaya'],
        ])->assertOk();
        $this->postJson($url.'/documents/surat_jalan/generate')->assertOk();

        return compact('admin', 'warehouse', 'product', 'customer', 'order', 'project');
    }

    public function test_partial_staged_delivery_tracks_batches_stock_receipts_and_gates_spj_realization_verification(): void
    {
        // Ordered 10 units, initial warehouse physical stock only has 6 units ready right now!
        ['admin' => $admin, 'warehouse' => $warehouse, 'product' => $product, 'order' => $order, 'project' => $project] =
            $this->setupPaidOrderForStagedDelivery(stock: 6, orderedQty: 10);

        Sanctum::actingAs($warehouse);

        // Queue exposes partial capability even when stock is 6 of 10
        $queueBefore = $this->getJson('/api/warehouse/shipments')->assertOk();
        $queueBefore->assertJsonPath('data.queue.0.order_number', $order->order_number)
            ->assertJsonPath('data.queue.0.ordered_total_qty', 10)
            ->assertJsonPath('data.queue.0.shipped_total_qty', 0)
            ->assertJsonPath('data.queue.0.total_qty', 10)
            ->assertJsonPath('data.queue.0.stock_ready', true)
            ->assertJsonPath('data.queue.0.full_stock_ready', false)
            ->assertJsonPath('data.queue.0.next_batch_number', 1);

        // Attempting to ship 8 units when only 6 in stock fails with 422
        $this->postJson("/api/warehouse/orders/{$order->order_number}/ship", [
            'items' => [['sku' => $product->sku, 'qty' => 8]],
        ])->assertUnprocessable();

        // Dispatch Batch 1 (Tahap 1): 6 units
        $batch1 = $this->postJson("/api/warehouse/orders/{$order->order_number}/ship", [
            'notes' => 'Pengiriman Tahap 1 sebanyak 6 unit.',
            'items' => [['sku' => $product->sku, 'qty' => 6]],
        ])->assertCreated();

        $batch1->assertJsonPath('data.batch_number', 1)
            ->assertJsonPath('data.tracking_number', $order->order_number)
            ->assertJsonPath('data.total_qty', 6);
        $this->assertSame(0, $product->fresh()->stock);

        // Order remains in queue for remaining 4 units (awaiting restock)
        $queueMid = $this->getJson('/api/warehouse/shipments')->assertOk();
        $queueMid->assertJsonPath('data.queue.0.order_number', $order->order_number)
            ->assertJsonPath('data.queue.0.is_partial', true)
            ->assertJsonPath('data.queue.0.shipped_total_qty', 6)
            ->assertJsonPath('data.queue.0.total_qty', 4)
            ->assertJsonPath('data.queue.0.next_batch_number', 2)
            ->assertJsonPath('data.queue.0.suggested_tracking_number', "{$order->order_number}-T2")
            ->assertJsonPath('data.queue.0.stock_ready', false);

        // Customer confirms receipt of Batch 1 on Public Portal
        $photo1 = UploadedFile::fake()->image('bukti-tahap-1.jpg', 600, 400);
        $confirm1 = $this->post("/api/public/orders/{$order->order_number}/confirm-receipt", [
            'recipient_name' => 'Ibu Rina (Wakasek Sarpras)',
            'receipt_notes' => 'Tahap 1 diterima 6 unit kondisi baik.',
            'receipt_photo' => $photo1,
        ], ['Accept' => 'application/json'])->assertOk();

        // Because 4 units are still unshipped, Order MUST stay 'Lunas' (not prematurely 'Selesai')
        $this->assertSame('Lunas', $order->fresh()->status);
        $confirm1->assertJsonPath('data.deliverySummary.orderedQty', 10)
            ->assertJsonPath('data.deliverySummary.shippedQty', 6)
            ->assertJsonPath('data.deliverySummary.receivedQty', 6)
            ->assertJsonPath('data.deliverySummary.remainingToShipQty', 4)
            ->assertJsonPath('data.deliverySummary.allDeliveredAndReceived', false);

        // Point 5 Gate 1: Administration inspects SPJ realization -> Goods status is DITERIMA_SEBAGIAN, cannot verify complete!
        Sanctum::actingAs($admin);
        $spjDocsMid = $this->getJson("/api/spj/projects/{$project->project_id}/documents")->assertOk();
        $spjDocsMid->assertJsonPath('readiness.realization.goods.status', 'DITERIMA_SEBAGIAN')
            ->assertJsonPath('readiness.realization.goods.received_qty', 6)
            ->assertJsonPath('readiness.realization.goods.ordered_qty', 10)
            ->assertJsonPath('readiness.realization.goods.is_received_complete', false)
            ->assertJsonPath('readiness.realization.can_verify_complete', false);

        $this->postJson("/api/spj/projects/{$project->project_id}/verify-realization", [
            'action' => 'verify_complete',
            'doc_received_by' => 'Drs. Hendra Kusuma',
        ])->assertUnprocessable();

        // Warehouse receives restock of 5 units, then dispatches Batch 2 (Tahap 2) for remaining 4 units
        $product->update(['stock' => 5, 'status' => 'Tersedia']);
        Sanctum::actingAs($warehouse);

        // Attempting to over-ship 5 units when only 4 remain is rejected with 422
        $this->postJson("/api/warehouse/orders/{$order->order_number}/ship", [
            'items' => [['sku' => $product->sku, 'qty' => 5]],
        ])->assertUnprocessable();

        $batch2 = $this->postJson("/api/warehouse/orders/{$order->order_number}/ship", [
            'notes' => 'Pelunasan pengiriman Tahap 2 sisa 4 unit.',
            'items' => [['sku' => $product->sku, 'qty' => 4]],
        ])->assertCreated();

        $batch2->assertJsonPath('data.batch_number', 2)
            ->assertJsonPath('data.tracking_number', "{$order->order_number}-T2")
            ->assertJsonPath('data.total_qty', 4);
        $this->assertSame(1, $product->fresh()->stock);

        // Order is now 100% shipped -> removed from dispatch queue, 3rd dispatch rejected
        $this->getJson('/api/warehouse/shipments')->assertOk()->assertJsonCount(0, 'data.queue');
        $this->postJson("/api/warehouse/orders/{$order->order_number}/ship", [])->assertUnprocessable();

        // Public Portal lookup by Batch 2 tracking code "{$order->order_number}-T2" works and exposes both batches
        $portalBatch2 = $this->getJson("/api/public/orders/{$order->order_number}-T2")->assertOk();
        $portalBatch2->assertJsonCount(2, 'data.shipments')
            ->assertJsonPath('data.shipment.trackingNumber', "{$order->order_number}-T2")
            ->assertJsonPath('data.shipment.canConfirmReceipt', true);

        // Customer confirms Batch 2 receipt -> now 10/10 received, Order transitions to 'Selesai'!
        $photo2 = UploadedFile::fake()->image('bukti-tahap-2.jpg', 600, 400);
        $this->post("/api/public/orders/{$order->order_number}/confirm-receipt", [
            'shipment_id' => $batch2->json('data.id'),
            'recipient_name' => 'Drs. Hendra Kusuma',
            'receipt_notes' => 'Sisa 4 unit Tahap 2 diterima lengkap.',
            'receipt_photo' => $photo2,
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('data.deliverySummary.receivedQty', 10)
            ->assertJsonPath('data.deliverySummary.allDeliveredAndReceived', true);

        $this->assertSame('Selesai', $order->fresh()->status);
        $this->assertSame('TERKIRIM', $project->fresh()->warehouse_status);

        // Point 5 Gate 2: Goods are now 100% received, BUT post-delivery SPJ docs (HP, BAST, Bukti Foto) are not yet generated -> verify_complete still rejected!
        Sanctum::actingAs($admin);
        $this->postJson("/api/spj/projects/{$project->project_id}/verify-realization", [
            'action' => 'verify_complete',
            'doc_received_by' => 'Drs. Hendra Kusuma',
        ])->assertUnprocessable();

        // Generate post-delivery handover documents & upload external bukti_foto
        foreach (['hasil_pemeriksaan', 'bast_sekolah', 'bast_company'] as $docKey) {
            $this->postJson("/api/spj/projects/{$project->project_id}/documents/{$docKey}/generate")->assertOk();
        }
        $fotoSpj = UploadedFile::fake()->image('dokumentasi-serah-terima.jpg', 800, 600);
        $this->post("/api/spj/projects/{$project->project_id}/documents/bukti_foto/upload-external", [
            'file' => $fotoSpj,
            'notes' => 'Foto serah terima 10 unit Chromebook',
        ], ['Accept' => 'application/json'])->assertOk();

        // Record Document Handover ('handover' -> DISERAHKAN), then Final Verification ('verify_complete' -> DITERIMA_LENGKAP)
        $this->postJson("/api/spj/projects/{$project->project_id}/verify-realization", [
            'action' => 'handover',
            'doc_verification_notes' => 'Bundel fisik 15 dokumen SPJ dikirim ke Kepala Sekolah.',
        ])->assertOk()
            ->assertJsonPath('data.realization.documents.delivery_status', 'DISERAHKAN');

        $verified = $this->postJson("/api/spj/projects/{$project->project_id}/verify-realization", [
            'action' => 'verify_complete',
            'doc_received_by' => 'Drs. Hendra Kusuma',
            'doc_verification_notes' => 'Dokumen SPJ & 10 unit barang telah diterima lengkap dan ditandatangani.',
        ])->assertOk();

        $verified->assertJsonPath('data.realization.goods.is_received_complete', true)
            ->assertJsonPath('data.realization.documents.delivery_status', 'DITERIMA_LENGKAP')
            ->assertJsonPath('data.realization.is_verified_complete', true);

        $project->refresh();
        $this->assertSame('SELESAI', $project->status);
        $this->assertSame('DITERIMA_LENGKAP', $project->doc_delivery_status);
        $this->assertSame('Drs. Hendra Kusuma', $project->doc_received_by);
        $this->assertNotNull($project->spj_verified_at);

        // Customer Portal reflects completed SPJ + Goods realization status
        $this->getJson("/api/public/orders/{$order->order_number}")->assertOk()
            ->assertJsonPath('data.spjRealization.goodsReceivedComplete', true)
            ->assertJsonPath('data.spjRealization.docDeliveryStatus', 'DITERIMA_LENGKAP')
            ->assertJsonPath('data.spjRealization.isVerifiedComplete', true);
    }
}
