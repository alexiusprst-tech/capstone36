<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InvoiceDelivery;
use App\Models\InvoicePayment;
use App\Models\InvoicePaymentProof;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SalesOrderShipment;
use App\Models\SpjProject;
use App\Models\User;
use App\Services\CustomerPortalAccessService;
use App\Services\InvoiceEmailSender;
use App\Services\InvoicePaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class CustomerPortalPrivacyAndReceiptTest extends TestCase
{
    use RefreshDatabase;

    private User $finance;

    private User $warehouse;

    private Customer $customerA;

    private Customer $customerB;

    private SalesOrder $orderA;

    private SalesOrder $orderB;

    private string $tokenA;

    private string $tokenB;

    private InvoicePayment $paymentA;

    private InvoicePaymentProof $proofA;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        config([
            'services.midtrans.manual_demo' => true,
            'services.midtrans.server_key' => 'SB-Mid-server-privacy-test',
            'services.midtrans.is_production' => false,
            'mail.invoice_mailer' => 'smtp',
        ]);

        $this->finance = User::factory()->create(['role' => 'FINANCE', 'name' => 'Rina Finance']);
        $this->warehouse = User::factory()->create(['role' => 'WAREHOUSE', 'name' => 'Hendra Gudang']);

        Product::create([
            'sku' => 'ELK-LAP-01',
            'name' => 'Laptop Operasional Guru',
            'category' => 'Elektronik',
            'unit' => 'UNIT',
            'stock' => 25,
            'min_stock' => 5,
            'sell_price' => 8500000,
            'hpp' => 7000000,
            'status' => 'Tersedia',
        ]);

        $this->customerA = Customer::factory()->create([
            'code' => 'CUST-SYN-A',
            'name' => 'SMAN 1 Jakarta Pusat',
            'contact_person' => 'Bpk. Supriyadi',
            'email' => 'bendahara@sman1jkt.sch.id',
            'phone' => '081211112222',
            'address' => 'Jl. Budi Utomo No. 7, Sawah Besar, Jakarta Pusat',
        ]);

        $this->customerB = Customer::factory()->create([
            'code' => 'CUST-SYN-B',
            'name' => 'SMKN 99 Jakarta Timur',
            'contact_person' => 'Ibu Ratna Sari',
            'email' => 'keuangan@smkn99jkt.sch.id',
            'phone' => '081399998888',
            'address' => 'Jl. Pemuda No. 88, Rawamangun, Jakarta Timur',
        ]);

        $this->orderA = $this->makeInvoicedOrder(
            $this->customerA,
            'ORD-2026-SYNA',
            'PRJ-2026-SYNA',
            'INV-2026-SYNA',
            'Pengadaan Laptop Laboratorium SMAN 1',
            2,
            8500000,
        );

        $this->orderB = $this->makeInvoicedOrder(
            $this->customerB,
            'ORD-2026-SYNB',
            'PRJ-2026-SYNB',
            'INV-2026-SYNB',
            'Pengadaan Perangkat Multimedia SMKN 99',
            1,
            8500000,
        );

        $this->tokenA = str_repeat('a', 64);
        $this->tokenB = str_repeat('b', 64);

        $this->createActiveDelivery($this->orderA, $this->customerA, $this->tokenA);
        $this->createActiveDelivery($this->orderB, $this->customerB, $this->tokenB);

        $this->paymentA = InvoicePayment::create([
            'sales_order_id' => $this->orderA->id,
            'customer_id' => $this->customerA->id,
            'invoice_number' => 'INV-2026-SYNA',
            'provider' => 'midtrans',
            'requires_manual_review' => true,
            'provider_order_id' => 'CAPS-SYNA-VA-01',
            'payment_method' => 'Virtual Account',
            'payment_channel' => 'bca',
            'amount' => $this->orderA->grand_total,
            'currency' => 'IDR',
            'status' => 'pending',
            'va_bank' => 'bca',
            'va_number' => '778899001122',
            'expires_at' => now()->addDay(),
        ]);

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jWioAAAAASUVORK5CYII=');
        $this->proofA = app(InvoicePaymentService::class)->submitProof(
            $this->orderA,
            $this->paymentA->id,
            UploadedFile::fake()->createWithContent('syna-proof.png', $png),
        );
    }

    public function test_public_tracking_masks_sensitive_order_details_until_customer_is_authorized(): void
    {
        SalesOrderShipment::create([
            'shipment_number' => 'SHP-20261127-0001',
            'sales_order_id' => $this->orderA->id,
            'status' => 'Dikirim',
            'courier_name' => 'Armada Internal CV Alpharo',
            'tracking_number' => $this->orderA->order_number,
            'driver_name' => 'Pak Hendra',
            'destination_address' => $this->customerA->address,
            'items_snapshot' => $this->orderA->items,
            'dispatched_by' => $this->warehouse->id,
            'dispatched_at' => now()->subHour(),
        ]);

        // Anonymous lookup by order number exposes only general masked tracking (anti-BOLA/IDOR)
        $this->getJson('/api/public/orders/'.$this->orderA->order_number)
            ->assertOk()
            ->assertJsonPath('data.authorized', false)
            ->assertJsonPath('data.accessLevel', 'public_tracking')
            ->assertJsonPath('data.requiresVerification', true)
            ->assertJsonPath('data.order.orderNumber', 'ORD-2026-SYNA')
            ->assertJsonPath('data.order.projectId', 'PRJ-2026-SYNA')
            ->assertJsonPath('data.order.clientName', null)
            ->assertJsonPath('data.invoiceSent', true)
            ->assertJsonPath('data.invoice', null)
            ->assertJsonPath('data.payment', null)
            ->assertJsonPath('data.shipment.status', 'Dikirim')
            ->assertJsonPath('data.shipment.trackingNumber', 'ORD-2026-SYNA')
            ->assertJsonPath('data.shipment.destinationAddress', null);

        // Authorized lookup with active delivery token unlocks full invoice, payment, and destination details
        $this->getJson('/api/public/orders/'.$this->orderA->order_number, [
            'X-Customer-Access-Token' => $this->tokenA,
        ])->assertOk()
            ->assertJsonPath('data.authorized', true)
            ->assertJsonPath('data.accessLevel', 'customer_owner')
            ->assertJsonPath('data.requiresVerification', false)
            ->assertJsonPath('data.order.clientName', 'SMAN 1 Jakarta Pusat')
            ->assertJsonPath('data.invoice.invoiceNumber', 'INV-2026-SYNA')
            ->assertJsonPath('data.payment.vaNumber', '778899001122')
            ->assertJsonPath('data.shipment.destinationAddress', $this->customerA->address);
    }

    public function test_verify_access_endpoint_validates_delivery_tokens_and_owner_accounts_strictly(): void
    {
        $urlA = '/api/public/orders/'.$this->orderA->order_number;

        // 1. Plain email or phone credentials on /verify-access are strictly rejected (403)
        $this->postJson($urlA.'/verify-access', ['credential' => $this->customerA->email])->assertForbidden();
        $this->postJson($urlA.'/verify-access', ['credential' => $this->customerA->phone])->assertForbidden();
        $this->postJson($urlA.'/verify-access', ['credential' => $this->customerB->email])->assertForbidden();
        $this->postJson($urlA.'/verify-access', ['credential' => $this->tokenB])->assertForbidden();

        // 2. Customer A CAN verify using active invoice delivery link/token
        $verifyByActiveLink = $this->postJson($urlA.'/verify-access', [
            'credential' => 'http://localhost:8000/invoice-access/'.$this->tokenA,
        ])->assertOk()
            ->assertJsonPath('data.authorized', true)
            ->assertJsonPath('data.order.clientName', 'SMAN 1 Jakarta Pusat')
            ->assertJsonPath('data.invoice.invoiceNumber', 'INV-2026-SYNA')
            ->assertJsonPath('data.payment.vaNumber', '778899001122');

        $portalTokenA = (string) $verifyByActiveLink->json('data.accessToken');
        $proofImageUrl = (string) $verifyByActiveLink->json('data.proof.imageUrl');
        $this->assertNotEmpty($portalTokenA);
        $this->assertNotEmpty($proofImageUrl);

        $this->get($proofImageUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        // 3. Authenticated CLIENT account B is rejected on Order A /verify-access, whereas CLIENT account A succeeds
        $ownerAccountB = User::factory()->create(['role' => 'CLIENT', 'email' => $this->customerB->email]);
        Sanctum::actingAs($ownerAccountB);
        $this->postJson($urlA.'/verify-access')->assertForbidden();

        $ownerAccountA = User::factory()->create(['role' => 'CLIENT', 'email' => $this->customerA->email]);
        Sanctum::actingAs($ownerAccountA);
        $this->postJson($urlA.'/verify-access')
            ->assertOk()
            ->assertJsonPath('data.authorized', true)
            ->assertJsonPath('data.invoice.invoiceNumber', 'INV-2026-SYNA');
        $this->get($urlA.'/proof-file')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }

    public function test_revoked_and_expired_links_block_invoice_and_proof_until_paid_or_reissued(): void
    {
        $urlA = '/api/public/orders/'.$this->orderA->order_number;

        // Finance settles Order A as Lunas
        Sanctum::actingAs($this->finance);
        $this->postJson('/api/orders/'.$this->orderA->order_number.'/payments/manual-settlement', [
            'invoiceNumber' => 'INV-2026-SYNA',
            'amount' => $this->orderA->grand_total,
            'proofId' => $this->proofA->id,
        ])->assertOk();
        $this->assertTrue($this->orderA->fresh()->isPaid());

        // Finance revokes InvoiceDelivery link -> invoice & proof are hidden even under open Opsi 1 lookup!
        $this->deleteJson('/api/orders/'.$this->orderA->order_number.'/invoice/delivery')->assertOk();

        Auth::forgetGuards();
        Auth::shouldUse('web');

        $this->getJson($urlA)
            ->assertOk()
            ->assertJsonPath('data.invoiceSent', false)
            ->assertJsonPath('data.invoice', null)
            ->assertJsonPath('data.proof', null);
        $this->get($urlA.'/proof-file')->assertNotFound();
        $this->postJson($urlA.'/verify-access', ['credential' => $this->tokenA])->assertForbidden();

        // Expired unpaid delivery on Order B blocks payment creation (409) and hides unpaid invoice
        InvoiceDelivery::where('sales_order_id', $this->orderB->id)->update(['expires_at' => now()->subMinute()]);

        $this->getJson('/api/public/orders/'.$this->orderB->order_number)
            ->assertOk()
            ->assertJsonPath('data.invoiceSent', false)
            ->assertJsonPath('data.invoice', null);
        $this->postJson('/api/public/orders/'.$this->orderB->order_number.'/pay', [
            'method' => 'QRIS',
        ])->assertConflict();
    }

    public function test_legacy_spj_transactions_open_directly_by_code_and_enforce_verify_access_ownership(): void
    {
        SpjProject::create([
            'project_id' => 'PR-LEGACY-SYNA',
            'project_name' => 'Renovasi Ruang Lab SMAN 1',
            'customer_code' => $this->customerA->code,
            'customer_name' => $this->customerA->name,
            'status' => 'DIPROSES',
            'warehouse_status' => 'TERKIRIM',
            'finance_status' => 'LUNAS',
            'project_value' => 12500000,
            'metadata' => ['source_order_number' => 'ORD-LEGACY-SYNA'],
            'items' => [['item_name' => 'Meja Praktikum Kimia', 'quantity' => 5, 'unit' => 'SET', 'price' => 2500000]],
        ]);

        $this->getJson('/api/public/orders/ORD-LEGACY-SYNA')
            ->assertOk()
            ->assertJsonPath('data.authorized', false)
            ->assertJsonPath('data.requiresVerification', true)
            ->assertJsonPath('data.order.projectId', 'PR-LEGACY-SYNA')
            ->assertJsonPath('data.order.clientName', null)
            ->assertJsonPath('data.order.grandTotal', null)
            ->assertJsonPath('data.order.items', []);

        // Plain email credentials on /verify-access are rejected (403)
        $this->postJson('/api/public/orders/ORD-LEGACY-SYNA/verify-access', [
            'credential' => $this->customerA->email,
        ])->assertForbidden();

        // Customer B's authenticated account CANNOT verify access to Customer A's legacy transaction
        Sanctum::actingAs(User::factory()->create(['role' => 'CLIENT', 'email' => $this->customerB->email]));
        $this->postJson('/api/public/orders/ORD-LEGACY-SYNA/verify-access')->assertForbidden();

        // Customer A's authenticated CLIENT owner account CAN verify access
        Sanctum::actingAs(User::factory()->create(['role' => 'CLIENT', 'email' => $this->customerA->email]));
        $this->postJson('/api/public/orders/ORD-LEGACY-SYNA/verify-access')
            ->assertOk()
            ->assertJsonPath('data.authorized', true);
    }

    public function test_customer_confirms_receipt_once_after_dispatch_with_photo_and_warehouse_reads_persisted_result(): void
    {
        Sanctum::actingAs($this->finance);
        $this->postJson('/api/orders/'.$this->orderA->order_number.'/payments/manual-settlement', [
            'invoiceNumber' => 'INV-2026-SYNA',
            'amount' => $this->orderA->grand_total,
            'proofId' => $this->proofA->id,
        ])->assertOk();

        Auth::forgetGuards();
        Auth::shouldUse('web');

        $urlA = '/api/public/orders/'.$this->orderA->order_number;
        $authHeaders = ['X-Customer-Access-Token' => $this->tokenA];

        // 0. Unauthenticated confirm-receipt without token/owner session is rejected (403)
        $this->postJson($urlA.'/confirm-receipt', [
            'recipient_name' => 'Anonim Tanpa Token',
        ])->assertForbidden();

        // 1. Before Warehouse dispatches, authorized Customer cannot confirm receipt (409)
        $this->postJson($urlA.'/confirm-receipt', [
            'recipient_name' => 'Bpk. Supriyadi',
            'receipt_notes' => 'Coba konfirmasi sebelum dikirim.',
        ], $authHeaders)->assertConflict();

        // 2. Shipment is dispatched by Warehouse ('Dikirim')
        SalesOrderShipment::create([
            'shipment_number' => 'SHP-20261127-0099',
            'sales_order_id' => $this->orderA->id,
            'status' => 'Dikirim',
            'courier_name' => 'Armada Internal CV Alpharo',
            'tracking_number' => $this->orderA->order_number,
            'driver_name' => 'Hendra Wijaya',
            'destination_address' => $this->customerA->address,
            'items_snapshot' => $this->orderA->items,
            'dispatched_by' => $this->warehouse->id,
            'dispatched_at' => now()->subMinutes(45),
        ]);

        // 3. Authorized Customer confirms receipt ONCE with receipt photo -> server timestamp recorded, status becomes Diterima / Selesai
        $confirmed = $this->post($urlA.'/confirm-receipt', [
            'recipient_name' => 'Bpk. Supriyadi (Wakasek Sarpras)',
            'receipt_photo' => UploadedFile::fake()->image('bukti-terima-sekolah.jpg', 640, 480),
        ], ['Accept' => 'application/json', ...$authHeaders])->assertOk()
            ->assertJsonPath('data.order.status', 'Selesai')
            ->assertJsonPath('data.shipment.status', 'Diterima')
            ->assertJsonPath('data.shipment.receivedByName', 'Bpk. Supriyadi (Wakasek Sarpras)');

        $receivedAt = (string) $confirmed->json('data.shipment.receivedAt');
        $receiptPhotoUrl = (string) $confirmed->json('data.shipment.receiptPhotoUrl');
        $this->assertNotEmpty($receivedAt);
        $this->assertNotEmpty($receiptPhotoUrl);
        $this->get($urlA.'/receipt-photo')->assertForbidden();
        $this->get($receiptPhotoUrl)->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');

        // 4. Duplicate confirmation attempt is rejected (409) & original timestamp stays immutable
        $this->travel(5)->minutes();
        $this->postJson($urlA.'/confirm-receipt', [
            'recipient_name' => 'Bpk. Supriyadi Kedua',
        ], $authHeaders)->assertConflict();

        // 5. Reloading portal with customer token retains exact server timestamp & receiver data
        $this->getJson($urlA, $authHeaders)->assertOk()
            ->assertJsonPath('data.shipment.status', 'Diterima')
            ->assertJsonPath('data.shipment.receivedAt', $receivedAt)
            ->assertJsonPath('data.shipment.receivedByName', 'Bpk. Supriyadi (Wakasek Sarpras)');

        // 6. Warehouse immediately reads Customer receipt status, timestamp, receiver name, & photo flag
        Sanctum::actingAs($this->warehouse);
        $whList = $this->getJson('/api/warehouse/shipments')->assertOk();
        $whShipment = collect($whList->json('data.shipments'))->firstWhere('shipment_number', 'SHP-20261127-0099');
        $this->assertNotNull($whShipment);
        $this->assertSame('Diterima', $whShipment['status']);
        $this->assertSame($receivedAt, $whShipment['received_at']);
        $this->assertSame('Bpk. Supriyadi (Wakasek Sarpras)', $whShipment['received_by_name']);
        $this->assertTrue((bool) $whShipment['has_receipt_photo']);
        $this->assertSame(1, $whList->json('data.counts.delivered'));

        // 7. Director reads final status 'Selesai' on the exact same order
        $director = User::factory()->create(['role' => 'DIREKTUR', 'name' => 'Direktur Utama']);
        Sanctum::actingAs($director);
        $dirOrders = $this->getJson('/api/orders')->assertOk();
        $dirOrderA = collect($dirOrders->json('data'))->firstWhere('orderNumber', $this->orderA->order_number);
        $this->assertNotNull($dirOrderA);
        $this->assertSame('Selesai', $dirOrderA['status']);
    }

    public function test_portal_access_service_revokes_replaced_delivery_tokens_and_blocks_anonymous_proof_minting_when_expired(): void
    {
        $urlA = '/api/public/orders/'.$this->orderA->order_number;

        // 1. Finance settles Order A as Lunas
        Sanctum::actingAs($this->finance);
        $this->postJson('/api/orders/'.$this->orderA->order_number.'/payments/manual-settlement', [
            'invoiceNumber' => 'INV-2026-SYNA',
            'amount' => $this->orderA->grand_total,
            'proofId' => $this->proofA->id,
        ])->assertOk();
        Auth::forgetGuards();
        Auth::shouldUse('web');

        // 2. Replacing link immediately invalidates old link on /verify-access while replacement link succeeds
        $this->postJson($urlA.'/verify-access', ['credential' => $this->tokenA])->assertOk();

        InvoiceDelivery::where('sales_order_id', $this->orderA->id)->update(['revoked_at' => now()]);
        $replacementHexToken = str_repeat('c', 64);
        $this->createActiveDelivery($this->orderA->fresh(), $this->customerA, $replacementHexToken);

        $this->postJson($urlA.'/verify-access', ['credential' => $this->tokenA])->assertForbidden();
        $this->postJson($urlA.'/verify-access', ['credential' => $replacementHexToken])
            ->assertOk()
            ->assertJsonPath('data.invoice.invoiceNumber', 'INV-2026-SYNA');

        // 3. When no active delivery exists, CustomerPortalAccessService refuses to mint anonymous proof_file tokens
        $serviceTokenWithoutDelivery = app(CustomerPortalAccessService::class)
            ->issueProofFileToken($this->orderA->fresh(), $this->proofA, null);
        $this->assertNull($serviceTokenWithoutDelivery);

        // 4. Finance revocation blocks invoice & proof exposure even on paid (Lunas) Order A
        Sanctum::actingAs($this->finance);
        $this->deleteJson('/api/orders/'.$this->orderA->order_number.'/invoice/delivery')->assertOk();
        Auth::forgetGuards();
        Auth::shouldUse('web');

        $this->getJson($urlA)
            ->assertOk()
            ->assertJsonPath('data.invoice', null)
            ->assertJsonPath('data.proof', null);
        $this->get($urlA.'/proof-file')->assertNotFound();
    }

    private function makeInvoicedOrder(
        Customer $customer,
        string $orderNumber,
        string $projectId,
        string $invoiceNumber,
        string $projectName,
        int $qty,
        int $price,
    ): SalesOrder {
        $subtotal = $qty * $price;
        $tax = (int) round($subtotal * 0.11);
        $grandTotal = $subtotal + $tax;

        $order = SalesOrder::create([
            'order_number' => $orderNumber,
            'customer_id' => $customer->id,
            'created_by' => $this->finance->id,
            'details' => [
                'clientId' => $customer->id,
                'clientName' => $customer->name,
                'projectId' => $projectId,
                'projectName' => $projectName,
                'contactPerson' => $customer->contact_person,
                'email' => $customer->email,
                'phone' => $customer->phone,
                'address' => $customer->address,
                'date' => '2026-11-27',
                'customerProfile' => [
                    'code' => $customer->code,
                    'name' => $customer->name,
                    'contactPerson' => $customer->contact_person,
                    'phone' => $customer->phone,
                    'address' => $customer->address,
                ],
            ],
            'items' => [[
                'sku' => 'ELK-LAP-01',
                'name' => 'Laptop Operasional Guru',
                'unit' => 'UNIT',
                'qty' => $qty,
                'price' => $price,
                'total' => $subtotal,
            ]],
            'subtotal' => $subtotal,
            'tax' => $tax,
            'grand_total' => $grandTotal,
            'history' => [[
                'id' => 1,
                'stage' => 'Invoice Diterbitkan',
                'user' => $this->finance->name,
                'role' => 'FINANCE',
                'timestamp' => now()->toIso8601String(),
                'notes' => "Invoice {$invoiceNumber} senilai Rp ".number_format($grandTotal, 0, ',', '.')." untuk {$customer->name}",
            ]],
        ]);

        $order->forceFill([
            'status' => 'Menunggu Pembayaran',
            'submitted_at' => now()->subHours(3),
            'approved_by' => $this->finance->id,
            'approved_at' => now()->subHours(2),
            'invoice' => [
                'invoiceNumber' => $invoiceNumber,
                'orderNumber' => $orderNumber,
                'clientId' => $customer->id,
                'clientName' => $customer->name,
                'invoiceDate' => '2026-11-27',
                'dueDate' => '2026-12-04',
                'subtotal' => $subtotal,
                'tax' => $tax,
                'totalAmount' => $grandTotal,
                'paidAmount' => 0,
                'remainingAmount' => $grandTotal,
                'status' => 'Belum Dibayar',
                'paymentMethods' => ['Virtual Account', 'QRIS'],
                'items' => $order->items,
            ],
        ])->save();

        return $order->fresh();
    }

    private function createActiveDelivery(SalesOrder $order, Customer $customer, string $plainToken): InvoiceDelivery
    {
        return InvoiceDelivery::forceCreate([
            'sales_order_id' => $order->id,
            'customer_id' => $customer->id,
            'requested_by' => $this->finance->id,
            'invoice_number' => $order->invoice['invoiceNumber'],
            'recipient' => InvoiceEmailSender::recipientFor($customer->email),
            'default_recipient' => InvoiceEmailSender::usesDefaultRecipient(),
            'channel' => 'smtp',
            'token_hash' => hash('sha256', $plainToken),
            'status' => 'sent',
            'expires_at' => now()->addDays(7),
        ]);
    }
}
