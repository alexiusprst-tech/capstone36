<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\SalesOrder;
use App\Models\SalesOrderShipment;
use App\Models\User;
use App\Services\CustomerPortalAccessService;
use App\Services\InvoiceEmailSender;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class UxRemediationTest extends TestCase
{
    use RefreshDatabase;

    public function test_director_can_access_director_accounts_page_while_other_roles_redirect(): void
    {
        $director = User::factory()->create(['role' => 'DIREKTUR']);
        $admin = User::factory()->create(['role' => 'ADMINISTRASI']);
        $marketing = User::factory()->create(['role' => 'MARKETING']);

        $this->actingAs($director)->get('/director/accounts')->assertOk();
        $this->actingAs($admin)->get('/director/accounts')->assertRedirect('/administration/dashboard');
        $this->actingAs($admin)->get('/administration/accounts')->assertRedirect('/director/accounts');
        $this->actingAs($marketing)->get('/director/accounts')->assertRedirect('/marketing/dashboard');
    }

    public function test_login_failure_returns_indonesian_message(): void
    {
        $user = User::factory()->create([
            'email' => 'operator@example.test',
            'password' => 'secret1234',
            'role' => 'MARKETING',
        ]);

        $this->postJson('/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'Email atau kata sandi tidak sesuai.');

        $this->postJson('/api/auth/login', [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'Email atau kata sandi tidak sesuai.');
    }

    public function test_cross_role_server_notifications_persist_read_and_dismiss_across_sessions(): void
    {
        $marketing = User::factory()->create(['role' => 'MARKETING']);
        $director = User::factory()->create(['role' => 'DIREKTUR']);

        $customer = Customer::create([
            'code' => 'CUS-0001',
            'name' => 'SMK Uji Notifikasi',
            'contact_person' => 'Budi Santoso',
            'phone' => '081234567890',
            'email' => 'smk.notif@example.test',
            'address' => 'Jl. Pendidikan No. 1',
            'profile' => [],
            'created_by' => $marketing->id,
        ]);

        $order = SalesOrder::forceCreate([
            'order_number' => 'ORD-2026-0099',
            'customer_id' => $customer->id,
            'created_by' => $marketing->id,
            'status' => 'Menunggu Verifikasi',
            'version' => 1,
            'details' => ['clientName' => $customer->name],
            'items' => [],
            'history' => [],
            'subtotal' => 6000000,
            'tax' => 660000,
            'grand_total' => 6660000,
        ]);

        $notifKey = "dir-verify-{$order->id}-v{$order->version}";

        // Director sees unread notification on a fresh session
        $this->actingAs($director, 'sanctum')
            ->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $notifKey,
                'role' => 'DIREKTUR',
                'isRead' => false,
                'link' => '/director/verification',
            ]);

        // Mark read persists across requests
        $this->actingAs($director, 'sanctum')
            ->postJson('/api/notifications/read', ['keys' => [$notifKey]])
            ->assertOk();

        $this->actingAs($director, 'sanctum')
            ->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonFragment([
                'id' => $notifKey,
                'isRead' => true,
            ]);

        // Dismiss removes it for this user
        $this->actingAs($director, 'sanctum')
            ->postJson('/api/notifications/dismiss', ['keys' => [$notifKey]])
            ->assertOk();

        $this->actingAs($director, 'sanctum')
            ->getJson('/api/notifications')
            ->assertOk()
            ->assertJsonMissing(['id' => $notifKey]);
    }

    public function test_default_single_recipient_routes_verification_email_and_masked_hint_to_configured_email(): void
    {
        config()->set('mail.invoice_mailer', 'smtp');
        config()->set('services.mailtrap_demo.use_default', true);
        config()->set('services.mailtrap_demo.recipient', 'alexiusprst@gmail.com');

        $marketing = User::factory()->create(['role' => 'MARKETING']);
        $customer = Customer::create([
            'code' => 'CUS-0099',
            'name' => 'SMK Negeri Uji Email',
            'contact_person' => 'Siti Aminah',
            'phone' => '081512345613',
            'email' => 'smkn.uji@gmail.com',
            'address' => 'Jl. Merdeka No. 9',
            'profile' => [],
            'created_by' => $marketing->id,
        ]);

        $order = SalesOrder::forceCreate([
            'order_number' => 'ORD-2026-0199',
            'customer_id' => $customer->id,
            'created_by' => $marketing->id,
            'status' => 'Menunggu Pembayaran',
            'version' => 1,
            'details' => ['clientName' => $customer->name, 'email' => $customer->email],
            'items' => [],
            'history' => [],
            'subtotal' => 1000000,
            'tax' => 110000,
            'grand_total' => 1110000,
        ]);

        $this->assertSame('alexiusprst@gmail.com', InvoiceEmailSender::recipientFor($customer->email));
        $this->assertSame('al***@gmail.com', app(CustomerPortalAccessService::class)->maskOrderVerificationHint($order));
    }

    public function test_public_portal_option1_direct_order_lookup_without_lockout(): void
    {
        $marketing = User::factory()->create(['role' => 'MARKETING']);
        $customer = Customer::create([
            'code' => 'CUS-0100',
            'name' => 'SMA Negeri Opsi 1',
            'contact_person' => 'Bpk. Rudi',
            'phone' => '081299998888',
            'email' => 'sma.opsi1@example.test',
            'address' => 'Jl. Sudirman No. 10',
            'profile' => [],
            'created_by' => $marketing->id,
        ]);

        SalesOrder::forceCreate([
            'order_number' => 'ORD-2026-0200',
            'customer_id' => $customer->id,
            'created_by' => $marketing->id,
            'status' => 'Menunggu Pembayaran',
            'version' => 1,
            'details' => ['clientName' => $customer->name, 'projectName' => 'Pengadaan Proyektor'],
            'items' => [['sku' => 'PRJ-01', 'name' => 'Proyektor HD', 'unit' => 'UNIT', 'qty' => 2, 'price' => 3000000, 'total' => 6000000]],
            'history' => [],
            'subtotal' => 6000000,
            'tax' => 660000,
            'grand_total' => 6660000,
        ]);

        // Direct lookup with only order number returns masked public tracking without 1-hour lockout
        $this->getJson('/api/public/orders/ORD-2026-0200')
            ->assertOk()
            ->assertJsonPath('data.authorized', false)
            ->assertJsonPath('data.requiresVerification', true)
            ->assertJsonPath('data.order.clientName', null);

        // Repeated failed lookups return 404 without 1-hour lockout
        $this->getJson('/api/public/orders/ORD-TEBAK-1')->assertNotFound();
        $this->getJson('/api/public/orders/ORD-TEBAK-2')->assertNotFound();
        $this->getJson('/api/public/orders/ORD-TEBAK-3')->assertNotFound();
        $this->getJson('/api/public/orders/ORD-2026-0200')->assertOk();
    }

    public function test_notifications_endpoint_succeeds_for_all_supported_roles(): void
    {
        foreach (['DIREKTUR', 'MARKETING', 'FINANCE', 'WAREHOUSE', 'ADMINISTRASI', 'SUPPLIER'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user, 'sanctum')
                ->getJson('/api/notifications')
                ->assertOk()
                ->assertJsonStructure(['data']);
        }
    }

    public function test_customer_confirm_receipt_uploads_and_streams_receipt_photo_for_portal_and_warehouse(): void
    {
        Storage::fake('local');

        $marketing = User::factory()->create(['role' => 'MARKETING']);
        $warehouse = User::factory()->create(['role' => 'WAREHOUSE']);
        $customer = Customer::create([
            'code' => 'CUS-0201',
            'name' => 'SMPN 12 Jakarta',
            'contact_person' => 'Bpk. Supriyadi',
            'phone' => '081211223344',
            'email' => 'smpn12@example.test',
            'address' => 'Jl. Kebayoran No. 12',
            'profile' => [],
            'created_by' => $marketing->id,
        ]);

        $order = SalesOrder::forceCreate([
            'order_number' => 'ORD-2026-0201',
            'customer_id' => $customer->id,
            'created_by' => $marketing->id,
            'status' => 'Dikirim',
            'version' => 1,
            'details' => ['clientName' => $customer->name, 'projectName' => 'Pengadaan Meja Siswa'],
            'items' => [['sku' => 'MJA-01', 'name' => 'Meja Siswa', 'unit' => 'UNIT', 'qty' => 5, 'price' => 500000, 'total' => 2500000]],
            'history' => [],
            'subtotal' => 2500000,
            'tax' => 275000,
            'grand_total' => 2775000,
        ]);

        $shipment = SalesOrderShipment::create([
            'shipment_number' => 'SHP-2026-0201',
            'sales_order_id' => $order->id,
            'status' => 'Tiba di Lokasi',
            'courier_name' => 'Armada CV Alpharo',
            'tracking_number' => $order->order_number,
            'driver_name' => 'Budi Santoso',
            'destination_address' => $customer->address,
            'items_snapshot' => $order->items,
            'dispatched_by' => $warehouse->id,
            'dispatched_at' => now()->subHours(2),
            'arrived_at' => now()->subMinutes(15),
        ]);

        // Anonymous confirm-receipt without owner session/token is rejected (403)
        $this->postJson('/api/public/orders/'.$order->order_number.'/confirm-receipt', [
            'recipient_name' => 'Bpk. Supriyadi',
        ])->assertForbidden();

        // Authenticate as the customer's CLIENT owner account
        $clientUser = User::factory()->create(['role' => 'CLIENT', 'email' => $customer->email, 'customer_id' => $customer->id]);
        $this->actingAs($clientUser, 'sanctum');

        // Reject invalid non-image upload without storing any file
        $invalidFile = UploadedFile::fake()->createWithContent('palsu.png', 'bukan gambar');
        $this->post('/api/public/orders/'.$order->order_number.'/confirm-receipt', [
            'recipient_name' => 'Bpk. Supriyadi',
            'receipt_photo' => $invalidFile,
        ], ['Accept' => 'application/json'])->assertUnprocessable();
        $this->assertEmpty(Storage::disk('local')->allFiles());

        // Accept valid PNG receipt photo without phone or notes
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jWioAAAAASUVORK5CYII=');
        $validPhoto = UploadedFile::fake()->createWithContent('bukti-terima.png', $png);

        $confirmed = $this->post('/api/public/orders/'.$order->order_number.'/confirm-receipt', [
            'recipient_name' => 'Bpk. Supriyadi',
            'receipt_photo' => $validPhoto,
        ], ['Accept' => 'application/json'])->assertOk();

        $confirmed->assertJsonPath('data.shipment.status', 'Diterima')
            ->assertJsonPath('data.shipment.receivedByName', 'Bpk. Supriyadi')
            ->assertJsonPath('data.shipment.receivedByPhone', null)
            ->assertJsonPath('data.shipment.receiptNotes', null)
            ->assertJsonPath('data.shipment.canConfirmReceipt', false);

        $portalPhotoUrl = (string) $confirmed->json('data.shipment.receiptPhotoUrl');
        $this->assertStringContainsString('/api/public/orders/ORD-2026-0201/receipt-photo', $portalPhotoUrl);
        $this->assertCount(1, Storage::disk('local')->allFiles('shipment-receipt-photos'));

        // Public portal streams receipt photo cleanly with private security headers
        $portalStream = $this->get($portalPhotoUrl)->assertOk();
        $portalStream->assertHeader('Content-Type', 'image/png');
        $this->assertStringContainsString('no-store', (string) $portalStream->headers->get('Cache-Control'));

        // Warehouse endpoint requires auth and streams the same receipt photo
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $this->getJson('/api/warehouse/shipments/'.$shipment->id.'/receipt-photo')->assertUnauthorized();
        $this->actingAs($warehouse, 'sanctum')
            ->getJson('/api/warehouse/shipments')
            ->assertOk()
            ->assertJsonPath('data.shipments.0.has_receipt_photo', true);

        $this->actingAs($warehouse, 'sanctum')
            ->get('/api/warehouse/shipments/'.$shipment->id.'/receipt-photo')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png');
    }
}
