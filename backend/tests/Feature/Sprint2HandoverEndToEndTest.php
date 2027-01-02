<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Models\SalesOrder;
use App\Models\SpjProject;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Tahap 3 Sprint 2 Handover & End-to-End Integration Verification Suite (CAPS-35, CAPS-36, CAPS-37, CAPS-38).
 *
 * Traces one synthetic high-value transaction (ORD-S2-E2E-6160 · Rp6.160.000 = Rp5.549.550 + PPN 11% Rp610.450)
 * from Marketing input through Warehouse stock check, Director approval, Finance invoice & link delivery,
 * Customer payment simulation & proof upload, Finance verification & CAPS-29 confirmation email,
 * Administrasi pre-dispatch SPJ generation & bundle seal, Warehouse dispatch & arrival,
 * Customer confirm-once receipt (persisted across reload), and post-delivery signed BAST & photo upload.
 * Also verifies companion branches: Rp5.000.000 exact boundary, Director revision request, and procurement QC rejection/replacement.
 */
class Sprint2HandoverEndToEndTest extends TestCase
{
    use RefreshDatabase;

    private User $marketing;

    private User $warehouse;

    private User $director;

    private User $finance;

    private User $admin;

    private User $supplierUser;

    private Supplier $supplier;

    private Customer $schoolCustomer;

    /** @var list<array<string, mixed>> */
    private array $sentEmails = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $spjStorageRoot = storage_path('framework/testing/spj-handover-'.Str::random(8));
        config([
            'spj.storage_root' => $spjStorageRoot,
            'services.midtrans.manual_demo' => true,
            'services.midtrans.server_key' => 'SB-Mid-server-handover-test',
            'services.midtrans.is_production' => false,
            'mail.invoice_mailer' => 'mailtrap_sandbox',
            'mail.from.address' => 'finance@alpharo.test',
            'mail.from.name' => 'CV Alpharo Artha Jaya',
            'services.mailtrap_sandbox.inbox_id' => '998877',
            'services.mailtrap_sandbox.token' => 'sandbox-token-handover',
        ]);

        Http::preventStrayRequests();
        Http::fake([
            'https://sandbox.api.mailtrap.io/api/send/*' => function ($request) {
                $this->sentEmails[] = $request->data();

                return Http::response([
                    'success' => true,
                    'message_ids' => ['mt-handover-'.count($this->sentEmails)],
                ], 200);
            },
            'https://api.sandbox.midtrans.com/v2/charge' => function ($request) {
                $payload = $request->data();
                $orderId = (string) ($payload['transaction_details']['order_id'] ?? 'CAPS-VA-0001');
                $amount = (int) ($payload['transaction_details']['gross_amount'] ?? 6160000);

                return Http::response([
                    'status_code' => '201',
                    'status_message' => 'Transaksi sedang diproses',
                    'transaction_id' => 'mid-tx-'.$orderId,
                    'order_id' => $orderId,
                    'gross_amount' => number_format($amount, 2, '.', ''),
                    'currency' => 'IDR',
                    'payment_type' => 'bank_transfer',
                    'transaction_status' => 'pending',
                    'fraud_status' => 'accept',
                    'va_numbers' => [[
                        'bank' => 'bca',
                        'va_number' => '880061600001',
                    ]],
                    'expiry_time' => now()->addDay()->format('Y-m-d H:i:s'),
                ], 200);
            },
        ]);

        ProductCategory::firstOrCreate(['name' => 'Elektronik']);
        ProductUnit::firstOrCreate(['name' => 'PAKET']);
        ProductUnit::firstOrCreate(['name' => 'UNIT']);

        $this->marketing = User::factory()->create([
            'name' => 'Budi Hartono, S.T.',
            'email' => 'marketing.handover@alpharo.test',
            'role' => 'MARKETING',
        ]);
        $this->warehouse = User::factory()->create([
            'name' => 'Hendra Gudang',
            'email' => 'warehouse.handover@alpharo.test',
            'role' => 'WAREHOUSE',
        ]);
        $this->director = User::factory()->create([
            'name' => 'Franklin Janwar',
            'email' => 'director.handover@alpharo.test',
            'role' => 'DIREKTUR',
        ]);
        $this->finance = User::factory()->create([
            'name' => 'Siti Rahayu',
            'email' => 'finance.handover@alpharo.test',
            'role' => 'FINANCE',
        ]);
        $this->admin = User::factory()->create([
            'name' => 'Rina Administrasi',
            'email' => 'admin.handover@alpharo.test',
            'role' => 'ADMINISTRASI',
        ]);
        $this->supplierUser = User::factory()->create([
            'name' => 'PT Synnex Metrodata Indonesia',
            'email' => 'supplier@alpharo.co.id',
            'role' => 'SUPPLIER',
        ]);

        $this->supplier = Supplier::create([
            'code' => 'SUP00001',
            'name' => 'PT Synnex Metrodata Indonesia',
            'category' => 'Distributor TI',
            'contact_person' => 'Ahmad Fauzi',
            'email' => 'supplier@alpharo.co.id',
            'phone' => '02129345678',
            'address' => 'APL Tower Lt. 42, Jakarta Barat',
            'status' => 'Aktif',
        ]);

        $this->schoolCustomer = Customer::factory()->create([
            'code' => 'CS-S2-6160',
            'name' => 'SMAN Uji Serah Terima Jakarta',
            'contact_person' => 'Bpk. Supriyadi, S.Pd.',
            'email' => 'bendahara-e2e@sekolah-sandbox.test',
            'phone' => '081288006160',
            'address' => 'Jl. Pendidikan Raya No. 27, Jakarta Timur',
        ]);
    }

    /**
     * Main End-to-End Handover Transaction (CAPS-35, CAPS-36, CAPS-37, CAPS-38):
     * Single synthetic order ORD-S2-E2E-6160 (Rp6.160.000 = subtotal Rp5.549.550 + PPN 11% Rp610.450)
     * traced across all 5 internal roles + Customer portal up to confirm-once receipt and post-delivery BAST/photo.
     */
    public function test_single_synthetic_transaction_rp6160000_from_marketing_approval_to_customer_receipt_and_post_delivery_attachments(): void
    {
        $product = Product::create([
            'sku' => 'PRJ-E2E-6160',
            'name' => 'Paket Proyektor Interaktif Kelas Digital',
            'category' => 'Elektronik',
            'unit' => 'PAKET',
            'stock' => 5,
            'min_stock' => 1,
            'sell_price' => 5549549.55,
            'hpp' => 4500000,
            'status' => 'Tersedia',
        ]);

        $orderNumber = 'ORD-S2-E2E-6160';

        // 1. MARKETING: Create Draft order (554.954.955 sen -> subtotal Rp5.549.550, PPN 11% Rp610.450, grand_total Rp6.160.000)
        Sanctum::actingAs($this->marketing);
        $draftRes = $this->putJson("/api/orders/{$orderNumber}", [
            'version' => 0,
            'details' => [
                'clientId' => $this->schoolCustomer->id,
                'clientName' => $this->schoolCustomer->name,
                'projectId' => 'PRJ-S2-6160',
                'projectName' => 'Pengadaan Proyektor Kelas Digital SMAN Uji',
                'namaKegiatan' => 'Penyediaan Sarana Pembelajaran Multimedia',
                'rincianKegiatan' => 'Pengadaan 1 Paket Proyektor Interaktif Kelas Digital',
                'tahunAnggaran' => '2026',
                'sumberDana' => 'BOP',
                'kategori' => 'Pengadaan Barang',
                'paguAnggaran' => 6160000,
                'penanggungJawabNama' => 'Bpk. Supriyadi, S.Pd.',
                'penanggungJawabJabatan' => 'Kepala Sekolah',
                'kotaTandaTangan' => 'Jakarta Timur',
                'date' => '2026-11-27',
            ],
            'items' => [[
                'sku' => 'PRJ-E2E-6160',
                'name' => 'Paket Proyektor Interaktif Kelas Digital',
                'unit' => 'PAKET',
                'qty' => 1,
                'price' => 5549549.55,
            ]],
        ])->assertOk();

        $draftRes->assertJsonPath('data.orderNumber', $orderNumber)
            ->assertJsonPath('data.status', 'Draft')
            ->assertJsonPath('data.subtotal', 5549550)
            ->assertJsonPath('data.tax', 610450)
            ->assertJsonPath('data.grandTotal', 6160000)
            ->assertJsonPath('data.stockReadiness.status', 'Siap Diajukan')
            ->assertJsonPath('data.stockReadiness.items.0.estimatedUnitCost', 4500000);

        // 2. MARKETING: Stock Check & Submit for Approval (> Rp5.000.000 -> Menunggu Verifikasi)
        $checked = $this->postJson("/api/orders/{$orderNumber}/stock-check")
            ->assertOk()
            ->json('data');

        $submitted = $this->postJson("/api/orders/{$orderNumber}/submit", [
            'version' => $checked['version'],
        ])->assertOk()
            ->assertJsonPath('data.status', 'Menunggu Verifikasi')
            ->assertJsonPath('data.submittedBy', 'Budi Hartono, S.T.')
            ->json('data');

        // Negative Gate: Finance CANNOT issue invoice before Director approves
        Sanctum::actingAs($this->finance);
        $this->postJson("/api/orders/{$orderNumber}/invoice", [
            'invoiceDate' => '2026-11-27',
            'dueDate' => '2026-12-04',
        ])->assertConflict();

        // 3. DIREKTUR: Approve high-value order (> Rp5.000.000) -> Siap Invoice
        Sanctum::actingAs($this->director);
        $this->postJson("/api/orders/{$orderNumber}/approve", [
            'notes' => 'Stok tersedia dan margin proyek layak. Disetujui untuk penerbitan invoice Finance.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'Siap Invoice')
            ->assertJsonPath('data.approvedBy', 'Franklin Janwar');

        // 4. FINANCE: Issue Invoice & Send Customer Access Link via Mailtrap Sandbox
        Sanctum::actingAs($this->finance);
        $invoiced = $this->postJson("/api/orders/{$orderNumber}/invoice", [
            'invoiceDate' => '2026-11-27',
            'dueDate' => '2026-12-04',
            'paymentType' => 'Penuh',
            'terminCount' => 1,
        ])->assertOk()
            ->assertJsonPath('data.status', 'Menunggu Pembayaran')
            ->assertJsonPath('data.invoice.totalAmount', 6160000)
            ->assertJsonPath('data.invoice.paidAmount', 0)
            ->assertJsonPath('data.invoice.remainingAmount', 6160000)
            ->assertJsonPath('data.invoice.status', 'Belum Dibayar')
            ->json('data');

        $invoiceNumber = (string) $invoiced['invoice']['invoiceNumber'];
        $expectedYear = now(config('app.business_timezone', 'Asia/Jakarta'))->format('Y');
        $this->assertMatchesRegularExpression("/^INV-{$expectedYear}-\\d{4,}$/", $invoiceNumber);

        $deliveryRes = $this->postJson("/api/orders/{$orderNumber}/invoice/delivery")
            ->assertOk()
            ->assertJsonPath('data.active', true)
            ->assertJsonPath('data.latest.status', 'sent')
            ->assertJsonPath('data.latest.channel', 'mailtrap_sandbox');

        $this->assertCount(1, $this->sentEmails);
        $invoiceMailText = (string) ($this->sentEmails[0]['text'] ?? '');
        $this->assertSame(1, preg_match('~/invoice-access/([a-f0-9]{64})~', $invoiceMailText, $tokenMatch));
        $customerToken = $tokenMatch[1];

        // Negative Gate: Unpaid invoice CANNOT be marked SPJ Ready or Dispatched by Warehouse
        $spjProject = SpjProject::where('metadata->source_order_number', $orderNumber)->firstOrFail();
        $spjProjectId = $spjProject->project_id;

        Sanctum::actingAs($this->admin);
        $this->postJson("/api/spj/projects/{$spjProjectId}/mark-ready")->assertUnprocessable();

        Sanctum::actingAs($this->warehouse);
        $this->postJson("/api/warehouse/orders/{$orderNumber}/ship", [
            'driver_name' => 'Pak Dedi Armada',
            'destination_address' => $this->schoolCustomer->address,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('payment');
        $this->assertSame(5, $product->fresh()->stock);

        // 5. CUSTOMER: Create BCA VA instruction via token-authenticated portal API & upload payment proof (invoice stays Belum Dibayar)
        $payInstructionRes = $this->withHeader('X-Customer-Access-Token', $customerToken)
            ->postJson("/api/public/orders/{$orderNumber}/pay", [
                'method' => 'Virtual Account',
                'bank' => 'bca',
            ])->assertCreated()
            ->assertJsonPath('data.payment.paymentMethod', 'Virtual Account')
            ->assertJsonPath('data.payment.vaBank', 'BCA')
            ->assertJsonPath('data.payment.vaNumber', '880061600001')
            ->assertJsonPath('data.payment.amount', 6160000)
            ->assertJsonPath('data.payment.status', 'pending');

        $paymentId = (int) $payInstructionRes->json('data.payment.id');
        $providerOrderId = (string) $payInstructionRes->json('data.payment.providerOrderId');
        $this->assertNotEmpty($providerOrderId);

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jWioAAAAASUVORK5CYII=');
        $proofRes = $this->withHeader('X-Customer-Access-Token', $customerToken)
            ->post("/api/public/orders/{$orderNumber}/proof", [
                'payment_id' => $paymentId,
                'proof' => UploadedFile::fake()->createWithContent('bukti-va-6160.png', $pngBytes),
            ], ['Accept' => 'application/json'])->assertCreated();

        $proofId = (int) $proofRes->json('data.proof.id');
        $this->assertSame('pending', $proofRes->json('data.proof.status'));
        $this->assertFalse(SalesOrder::where('order_number', $orderNumber)->firstOrFail()->isPaid());

        // 6. FINANCE: Verify & Settle Payment (Tandai lunas) -> triggers CAPS-29 confirmation email
        Sanctum::actingAs($this->finance);
        $settledRes = $this->postJson("/api/orders/{$orderNumber}/payments/manual-settlement", [
            'invoiceNumber' => $invoiceNumber,
            'amount' => 6160000,
            'proofId' => $proofId,
        ])->assertOk()
            ->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.amount', 6160000)
            ->assertJsonPath('data.confirmationStatus', 'sent')
            ->assertJsonPath('data.canRetryConfirmation', false);

        $this->assertCount(2, $this->sentEmails);
        $this->assertStringContainsString('Konfirmasi Pelunasan Invoice '.$invoiceNumber, (string) $this->sentEmails[1]['subject']);
        $this->assertStringContainsString('Rp 6.160.000', (string) $this->sentEmails[1]['text']);

        // Cross-Role Reconciliation (CAPS-35 & CAPS-27): Finance and Director see identical order & invoice amounts
        $financeOrderView = collect($this->getJson('/api/orders')->assertOk()->json('data'))
            ->firstWhere('orderNumber', $orderNumber);
        Sanctum::actingAs($this->director);
        $directorOrderView = collect($this->getJson('/api/orders')->assertOk()->json('data'))
            ->firstWhere('orderNumber', $orderNumber);

        $this->assertSame(6160000, $financeOrderView['grandTotal']);
        $this->assertSame(6160000, $directorOrderView['grandTotal']);
        $this->assertSame($invoiceNumber, $financeOrderView['invoice']['invoiceNumber']);
        $this->assertSame($invoiceNumber, $directorOrderView['invoice']['invoiceNumber']);
        $this->assertSame('Lunas', $financeOrderView['invoice']['status']);
        $this->assertSame('Lunas', $directorOrderView['invoice']['status']);
        $this->assertSame(6160000, $directorOrderView['invoice']['paidAmount']);
        $this->assertSame(0, $directorOrderView['invoice']['remainingAmount']);

        // Negative Gate: Paid order WITHOUT pre-dispatch SPJ documents still CANNOT be shipped by Warehouse
        Sanctum::actingAs($this->warehouse);
        $this->postJson("/api/warehouse/orders/{$orderNumber}/ship", [
            'driver_name' => 'Pak Dedi Armada',
            'destination_address' => $this->schoolCustomer->address,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors('document');

        // 7. ADMINISTRASI: Generate Pre-Dispatch SPJ Documents (1..14) & Mark Bundle Ready (CAPS-24 / CAPS-36)
        Sanctum::actingAs($this->admin);
        $docsList = $this->getJson("/api/spj/projects/{$spjProjectId}/documents")
            ->assertOk()
            ->json('data');
        $preDispatchAndSupportingKeys = collect($docsList)
            ->reject(fn (array $d) => $d['doc_key'] === 'bukti_foto')
            ->pluck('doc_key')
            ->values()
            ->all();
        $this->assertCount(14, $preDispatchAndSupportingKeys);

        $this->postJson("/api/spj/projects/{$spjProjectId}/bulk-generate", [
            'doc_keys' => $preDispatchAndSupportingKeys,
        ])->assertOk()
            ->assertJsonPath('data.success_count', 14)
            ->assertJsonPath('data.failed_count', 0);

        // Pre-dispatch bundle is ready even before post-delivery signed BAST & bukti_foto are uploaded
        $readyRes = $this->postJson("/api/spj/projects/{$spjProjectId}/mark-ready")
            ->assertOk()
            ->assertJsonPath('data.ready', true)
            ->assertJsonPath('data.eligible', true)
            ->assertJsonPath('data.version', 1);
        $bundleVersion = (int) $readyRes->json('data.version');

        // 8. WAREHOUSE: Dispatch Goods with SPJ Bundle & Record Arrival at Location (CAPS-30 / CAPS-36)
        Sanctum::actingAs($this->warehouse);
        $queueBeforeShip = $this->getJson('/api/warehouse/shipments')
            ->assertOk()
            ->assertJsonPath('data.counts.ready_to_ship', 1);

        $shipRes = $this->postJson("/api/warehouse/orders/{$orderNumber}/ship", [
            'driver_name' => 'Pak Dedi Armada',
            'destination_address' => $this->schoolCustomer->address,
            'notes' => 'Pengiriman disertai berkas SPJ pra-kirim lengkap.',
        ])->assertCreated()
            ->assertJsonPath('data.order_number', $orderNumber)
            ->assertJsonPath('data.invoice_number', $invoiceNumber)
            ->assertJsonPath('data.spj_project_id', $spjProjectId)
            ->assertJsonPath('data.spj_bundle_version', $bundleVersion)
            ->assertJsonPath('data.status', 'Dikirim')
            ->assertJsonPath('data.courier_name', 'Armada Internal CV Alpharo')
            ->assertJsonPath('data.tracking_number', $orderNumber);

        $shipmentNumber = (string) $shipRes->json('data.shipment_number');
        $this->assertMatchesRegularExpression('/^SHP-\d{4}-\d{4,}$/', $shipmentNumber);

        // Physical stock deducted exactly once (5 -> 4) and recorded in stock_movements
        $this->assertSame(4, $product->fresh()->stock);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'type' => 'SHIPMENT',
            'reference_id' => $shipmentNumber,
            'before_stock' => 5,
            'after_stock' => 4,
        ]);

        // Duplicate dispatch attempt is rejected without second stock deduction
        $this->postJson("/api/warehouse/orders/{$orderNumber}/ship", [
            'driver_name' => 'Pak Dedi Armada',
            'destination_address' => $this->schoolCustomer->address,
        ])->assertUnprocessable();
        $this->assertSame(4, $product->fresh()->stock);

        // Warehouse records 'Tiba di Lokasi' (distinct from Customer 'Diterima')
        $arrivedRes = $this->patchJson("/api/warehouse/shipments/{$shipmentNumber}/status")
            ->assertOk()
            ->assertJsonPath('data.status', 'Tiba di Lokasi');
        $this->assertNotNull($arrivedRes->json('data.arrived_at'));
        $this->assertNull($arrivedRes->json('data.received_at'));
        $this->assertSame('Lunas', SalesOrder::where('order_number', $orderNumber)->value('status'));

        // 9. CUSTOMER PORTAL (Opsi 1): Open lookup by order number, Verify Access contract, Confirm Receipt Once, Reload Persistence & Cross-Role Visibility
        $this->flushHeaders();
        $this->getJson("/api/public/orders/{$orderNumber}")
            ->assertOk()
            ->assertJsonPath('data.requiresVerification', false)
            ->assertJsonPath('data.invoice.invoiceNumber', $invoiceNumber)
            ->assertJsonPath('data.shipment.status', 'Tiba di Lokasi')
            ->assertJsonPath('data.shipment.canConfirmReceipt', true);

        // /verify-access still rejects raw phone or email credentials (403) while accepting the active invoice delivery link/token
        $this->postJson("/api/public/orders/{$orderNumber}/verify-access", [
            'credential' => '081288006160',
        ])->assertForbidden();
        $this->postJson("/api/public/orders/{$orderNumber}/verify-access", [
            'credential' => 'bendahara-e2e@sekolah-sandbox.test',
        ])->assertForbidden();

        $verifiedAccess = $this->postJson("/api/public/orders/{$orderNumber}/verify-access", [
            'credential' => $customerToken,
        ])->assertOk()
            ->assertJsonPath('data.requiresVerification', false);

        $portalAccessToken = (string) $verifiedAccess->json('data.accessToken');
        $proofImageUrl = (string) $verifiedAccess->json('data.proof.imageUrl');
        $this->assertNotEmpty($portalAccessToken);
        $this->assertNotEmpty($proofImageUrl);
        $this->get($proofImageUrl)->assertOk()->assertHeader('Content-Type', 'image/png');

        // Customer confirms receipt once
        $confirmedReceipt = $this->withHeader('X-Customer-Access-Token', $portalAccessToken)
            ->postJson("/api/public/orders/{$orderNumber}/confirm-receipt", [
                'recipient_name' => 'Bpk. Supriyadi, S.Pd.',
                'recipient_phone' => '081288006160',
                'receipt_notes' => '1 paket proyektor diterima lengkap dalam kondisi baik sesuai Surat Jalan SPJ.',
            ])->assertOk()
            ->assertJsonPath('data.order.status', 'Selesai')
            ->assertJsonPath('data.shipment.status', 'Diterima')
            ->assertJsonPath('data.shipment.receivedByName', 'Bpk. Supriyadi, S.Pd.')
            ->assertJsonPath('data.shipment.receivedByPhone', '081288006160')
            ->assertJsonPath('data.shipment.canConfirmReceipt', false);

        $firstReceivedAt = (string) $confirmedReceipt->json('data.shipment.receivedAt');
        $this->assertNotEmpty($firstReceivedAt);

        // Reload check: Customer re-queries portal and sees persisted receipt
        $this->withHeader('X-Customer-Access-Token', $portalAccessToken)
            ->getJson("/api/public/orders/{$orderNumber}")
            ->assertOk()
            ->assertJsonPath('data.order.status', 'Selesai')
            ->assertJsonPath('data.shipment.status', 'Diterima')
            ->assertJsonPath('data.shipment.receivedAt', $firstReceivedAt)
            ->assertJsonPath('data.shipment.receivedByName', 'Bpk. Supriyadi, S.Pd.')
            ->assertJsonPath('data.shipment.canConfirmReceipt', false);

        // Second confirmation attempt is rejected (409) and does NOT overwrite first record
        $this->withHeader('X-Customer-Access-Token', $portalAccessToken)
            ->postJson("/api/public/orders/{$orderNumber}/confirm-receipt", [
                'recipient_name' => 'Percobaan Kedua',
                'receipt_notes' => 'Tidak boleh mengubah catatan pertama.',
            ])->assertConflict();

        // Warehouse and Director see the updated receipt according to their role permissions
        Sanctum::actingAs($this->warehouse);
        $this->getJson('/api/warehouse/shipments')
            ->assertOk()
            ->assertJsonPath('data.shipments.0.shipment_number', $shipmentNumber)
            ->assertJsonPath('data.shipments.0.status', 'Diterima')
            ->assertJsonPath('data.shipments.0.received_by_name', 'Bpk. Supriyadi, S.Pd.')
            ->assertJsonPath('data.shipments.0.received_at', $firstReceivedAt);

        Sanctum::actingAs($this->director);
        $directorFinalOrder = collect($this->getJson('/api/orders')->assertOk()->json('data'))
            ->firstWhere('orderNumber', $orderNumber);
        $this->assertSame('Selesai', $directorFinalOrder['status']);
        $this->assertSame('Barang Diterima Pemesan', collect($directorFinalOrder['timeline'])->last()['stage']);

        // 10. ADMINISTRASI: Upload Post-Delivery Signed BAST & Receipt Photo (Susulan) without altering valid shipment
        Sanctum::actingAs($this->admin);
        $this->post("/api/spj/projects/{$spjProjectId}/documents/bast_sekolah/upload-external", [
            'file' => UploadedFile::fake()->create('BAST-Sekolah-Bertanda-Tangan.pdf', 120, 'application/pdf'),
            'doc_number' => 'BAST/SMAN-UJI/XI/2026',
            'doc_date' => '27/11/2026',
            'notes' => 'BAST bertanda tangan kepala sekolah pasca-serah terima barang.',
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('data.status', 'DOKUMEN_EKSTERNAL');

        $this->post("/api/spj/projects/{$spjProjectId}/documents/bukti_foto/upload-external", [
            'file' => UploadedFile::fake()->createWithContent('foto-serah-terima.png', $pngBytes),
            'doc_number' => 'DOK-FOTO/XI/2026',
            'doc_date' => '27/11/2026',
            'notes' => 'Foto dokumentasi penerimaan barang di lokasi sekolah.',
        ], ['Accept' => 'application/json'])->assertOk()
            ->assertJsonPath('data.status', 'DOKUMEN_EKSTERNAL');

        $this->assertDatabaseHas('sales_order_shipments', [
            'shipment_number' => $shipmentNumber,
            'status' => 'Diterima',
            'received_by_name' => 'Bpk. Supriyadi, S.Pd.',
        ]);
    }

    /**
     * Companion Verification:
     * 1. Exact Rp5.000.000 boundary (Rp5.000.000 -> Siap Invoice directly; Rp5.000.001 -> Menunggu Verifikasi)
     * 2. Director revision request blocks Finance invoice until Marketing updates & resubmits and Director approves
     * 3. Stock shortage -> Warehouse MR -> Finance PO -> QC partial rejection -> Finance follow-up -> Replacement receipt
     */
    public function test_companion_branches_boundary_5m_director_revision_and_procurement_qc_replacement(): void
    {
        Product::create([
            'sku' => 'BND-ITEM-UNDER',
            'name' => 'Unit Perangkat Uji Di Bawah Lima Juta',
            'category' => 'Elektronik',
            'unit' => 'UNIT',
            'stock' => 10,
            'min_stock' => 1,
            'sell_price' => 4504504,
            'hpp' => 3800000,
            'status' => 'Tersedia',
        ]);
        Product::create([
            'sku' => 'BND-ITEM',
            'name' => 'Unit Perangkat Uji Batas Approval',
            'category' => 'Elektronik',
            'unit' => 'UNIT',
            'stock' => 10,
            'min_stock' => 1,
            'sell_price' => 4504504.50,
            'hpp' => 3800000,
            'status' => 'Tersedia',
        ]);
        Product::create([
            'sku' => 'BND-ITEM-OVER',
            'name' => 'Unit Perangkat Uji Batas Di Atas Lima Juta',
            'category' => 'Elektronik',
            'unit' => 'UNIT',
            'stock' => 10,
            'min_stock' => 1,
            'sell_price' => 4504505.41,
            'hpp' => 3800000,
            'status' => 'Tersedia',
        ]);

        // Branch A0: Under Rp5.000.000 (Rp4.999.999) bypasses Director -> straight to Siap Invoice
        Sanctum::actingAs($this->marketing);
        $under5m = $this->putJson('/api/orders/ORD-S2-UNDER-4999999', [
            'version' => 0,
            'details' => [
                'clientId' => $this->schoolCustomer->id,
                'clientName' => $this->schoolCustomer->name,
                'projectName' => 'Uji Di Bawah Lima Juta Tanpa Approval Direktur',
            ],
            'items' => [[
                'sku' => 'BND-ITEM-UNDER',
                'name' => 'Unit Perangkat Uji Di Bawah Lima Juta',
                'unit' => 'UNIT',
                'qty' => 1,
                'price' => 4504504,
            ]],
        ])->assertOk()->json('data');

        $this->assertSame(4999999, $under5m['grandTotal']);
        $this->postJson('/api/orders/ORD-S2-UNDER-4999999/submit', ['version' => $under5m['version']])
            ->assertOk()
            ->assertJsonPath('data.status', 'Siap Invoice');

        // Branch A1: Exactly Rp5.000.000 (>= Rp5.000.000) requires Director -> Menunggu Verifikasi
        $exact5m = $this->putJson('/api/orders/ORD-S2-BND-5000000', [
            'version' => 0,
            'details' => [
                'clientId' => $this->schoolCustomer->id,
                'clientName' => $this->schoolCustomer->name,
                'projectName' => 'Uji Batas Tepat Lima Juta',
            ],
            'items' => [[
                'sku' => 'BND-ITEM',
                'name' => 'Unit Perangkat Uji Batas Approval',
                'unit' => 'UNIT',
                'qty' => 1,
                'price' => 4504504.50,
            ]],
        ])->assertOk()->json('data');

        $this->assertSame(5000000, $exact5m['grandTotal']);
        $this->postJson('/api/orders/ORD-S2-BND-5000000/submit', ['version' => $exact5m['version']])
            ->assertOk()
            ->assertJsonPath('data.status', 'Menunggu Verifikasi');

        // Branch A2: Rp5.000.001 (price 4.504.505,41 + 11% = Rp5.000.001) requires Director -> Menunggu Verifikasi & supports Revision
        $over5m = $this->putJson('/api/orders/ORD-S2-REV-5000001', [
            'version' => 0,
            'details' => [
                'clientId' => $this->schoolCustomer->id,
                'clientName' => $this->schoolCustomer->name,
                'projectName' => 'Uji Batas Di Atas Lima Juta & Revisi Direktur',
            ],
            'items' => [[
                'sku' => 'BND-ITEM-OVER',
                'name' => 'Unit Perangkat Uji Batas Di Atas Lima Juta',
                'unit' => 'UNIT',
                'qty' => 1,
                'price' => 4504505.41,
            ]],
        ])->assertOk()->json('data');

        $this->assertSame(5000001, $over5m['grandTotal']);
        $this->postJson('/api/orders/ORD-S2-REV-5000001/submit', ['version' => $over5m['version']])
            ->assertOk()
            ->assertJsonPath('data.status', 'Menunggu Verifikasi');

        // Director requests revision -> returns to Draft -> Finance cannot issue invoice
        Sanctum::actingAs($this->director);
        $revised = $this->postJson('/api/orders/ORD-S2-REV-5000001/revise', [
            'notes' => 'Perbaiki spesifikasi dan harga penawaran sebelum disetujui.',
        ])->assertOk()
            ->assertJsonPath('data.status', 'Draft')
            ->assertJsonPath('data.revisionNotes', 'Perbaiki spesifikasi dan harga penawaran sebelum disetujui.')
            ->json('data');

        Sanctum::actingAs($this->finance);
        $this->postJson('/api/orders/ORD-S2-REV-5000001/invoice', [
            'invoiceDate' => '2026-11-27',
            'dueDate' => '2026-12-04',
        ])->assertConflict();

        // Branch B: Stock shortage -> MR -> PO -> QC partial rejection -> Finance follow-up -> Replacement
        Product::create([
            'sku' => 'MON-SHORT-01',
            'name' => 'Monitor LED 27 Inci Kurang Stok',
            'category' => 'Elektronik',
            'unit' => 'UNIT',
            'stock' => 0,
            'min_stock' => 1,
            'sell_price' => 3000000,
            'hpp' => 2400000,
            'status' => 'Habis',
        ]);

        Sanctum::actingAs($this->marketing);
        $shortOrder = $this->putJson('/api/orders/ORD-S2-PROC-001', [
            'version' => 0,
            'details' => [
                'clientId' => $this->schoolCustomer->id,
                'clientName' => $this->schoolCustomer->name,
                'projectName' => 'Pengadaan Monitor Cabang Pengadaan & QC',
            ],
            'items' => [[
                'sku' => 'MON-SHORT-01',
                'name' => 'Monitor LED 27 Inci Kurang Stok',
                'unit' => 'UNIT',
                'qty' => 2,
                'price' => 3000000,
            ]],
        ])->assertOk()->json('data');

        $this->postJson('/api/orders/ORD-S2-PROC-001/submit', ['version' => $shortOrder['version']])
            ->assertUnprocessable();

        Sanctum::actingAs($this->warehouse);
        $mrRes = $this->postJson('/api/warehouse/requests', [
            'order_number' => 'ORD-S2-PROC-001',
            'purpose' => 'Pemenuhan kekurangan 2 unit monitor ORD-S2-PROC-001',
            'items' => [[
                'sku' => 'MON-SHORT-01',
                'name' => 'Monitor LED 27 Inci Kurang Stok',
                'unit' => 'UNIT',
                'qty' => 2,
                'est_price' => 2400000,
            ]],
        ])->assertCreated();
        $mrCode = (string) $mrRes->json('data.request_code');

        Sanctum::actingAs($this->finance);
        $poRes = $this->postJson('/api/purchases', [
            'warehouse_request_code' => $mrCode,
            'supplier_id' => $this->supplier->id,
            'transaction_date' => '2026-11-27',
            'payment_method' => 'Transfer Bank',
            'items' => [[
                'sku' => 'MON-SHORT-01',
                'barang' => 'Monitor LED 27 Inci Kurang Stok',
                'unit' => 'UNIT',
                'qty' => 2,
                'harga_beli' => 2400000,
            ]],
        ])->assertCreated();
        $poId = (int) $poRes->json('data.id');
        $poCode = (string) $poRes->json('data.purchase_code');

        // Supplier confirms & dispatches PO, Warehouse marks arrival, then QC accepts 1 and rejects 1
        Sanctum::actingAs($this->supplierUser);
        $v1 = (int) $poRes->json('data.progress_version');
        $confirmRes = $this->postJson("/api/purchases/{$poCode}/supplier-progress", [
            'action' => 'confirm',
            'version' => $v1,
            'progress' => ['supplier_notes' => 'PO diterima oleh PT Synnex Metrodata Indonesia.'],
        ])->assertOk();

        $dispatchPoRes = $this->postJson("/api/purchases/{$poCode}/supplier-progress", [
            'action' => 'dispatch',
            'version' => (int) $confirmRes->json('data.progress_version'),
            'progress' => [
                'delivery_info' => [
                    'courier' => 'Armada Internal Supplier',
                    'tracking_number' => 'B 1234 SYN',
                    'surat_jalan' => 'SJ-SYN-2026-01',
                    'dispatch_date' => '2026-11-27',
                ],
            ],
        ])->assertOk();

        Sanctum::actingAs($this->warehouse);
        $arrivalPoRes = $this->postJson("/api/purchases/{$poCode}/supplier-progress", [
            'action' => 'arrival',
            'version' => (int) $dispatchPoRes->json('data.progress_version'),
            'progress' => ['warehouse_arrived' => true],
        ])->assertOk();

        $qcFirst = $this->postJson("/api/purchases/{$poId}/receive", [
            'version' => (int) $arrivalPoRes->json('data.progress_version'),
            'idempotency_key' => (string) Str::uuid(),
            'received_date' => '2026-11-27',
            'items' => [[
                'line_index' => 0,
                'accepted_qty' => 1,
                'rejected_qty' => 1,
                'reason' => 'Panel layar 1 unit retak saat pemeriksaan QC gudang.',
            ]],
        ])->assertOk()
            ->assertJsonPath('data.purchase.status', 'PERLU_TINDAK_LANJUT')
            ->assertJsonPath('data.purchase.pending_followup', true);

        // Finance must record follow-up before replacement can be received
        Sanctum::actingAs($this->finance);
        $followupRes = $this->postJson("/api/purchases/{$poCode}/supplier-progress", [
            'action' => 'followup',
            'version' => (int) $qcFirst->json('data.purchase.progress_version'),
            'progress' => [
                'followup_reference' => 'BA-KLAIM-SYN-01',
                'followup_notes' => 'Supplier menyetujui pengiriman 1 unit pengganti.',
            ],
        ])->assertOk();

        Sanctum::actingAs($this->supplierUser);
        $replacementSend = $this->postJson("/api/purchases/{$poCode}/supplier-progress", [
            'action' => 'replacement',
            'version' => (int) $followupRes->json('data.progress_version'),
            'progress' => [
                'delivery_info' => [
                    'courier' => 'Armada Internal Supplier',
                    'tracking_number' => 'B 1234 SYN-R1',
                    'surat_jalan' => 'SJ-SYN-2026-01R',
                    'dispatch_date' => '2026-11-27',
                ],
            ],
        ])->assertOk();

        Sanctum::actingAs($this->warehouse);
        $arrivalReplacement = $this->postJson("/api/purchases/{$poCode}/supplier-progress", [
            'action' => 'arrival',
            'version' => (int) $replacementSend->json('data.progress_version'),
            'progress' => ['warehouse_arrived' => true],
        ])->assertOk();

        $this->postJson("/api/purchases/{$poId}/receive", [
            'version' => (int) $arrivalReplacement->json('data.progress_version'),
            'idempotency_key' => (string) Str::uuid(),
            'received_date' => '2026-11-27',
            'items' => [[
                'line_index' => 0,
                'accepted_qty' => 1,
                'rejected_qty' => 0,
            ]],
        ])->assertOk()
            ->assertJsonPath('data.purchase.status', 'DITERIMA_GUDANG')
            ->assertJsonPath('data.purchase.pending_followup', false);

        // Now all 2 units are in stock and allocated -> Marketing can submit ORD-S2-PROC-001
        Sanctum::actingAs($this->marketing);
        $readyShortOrder = SalesOrder::where('order_number', 'ORD-S2-PROC-001')->firstOrFail();
        $this->postJson('/api/orders/ORD-S2-PROC-001/submit', ['version' => $readyShortOrder->version])
            ->assertOk()
            ->assertJsonPath('data.status', 'Menunggu Verifikasi');
    }
}
