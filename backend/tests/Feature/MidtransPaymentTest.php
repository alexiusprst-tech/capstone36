<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InvoicePayment;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SpjProject;
use App\Models\User;
use App\Services\SpjService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Mail\Transport\ArrayTransport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\Transport\TransportInterface;
use Tests\TestCase;

class MidtransPaymentTest extends TestCase
{
    use RefreshDatabase;

    private User $finance;

    private ArrayTransport $outbox;

    protected function setUp(): void
    {
        parent::setUp();
        $this->finance = User::factory()->create(['role' => 'FINANCE']);
        config([
            'services.midtrans.is_production' => false,
            'services.midtrans.server_key' => 'SB-Mid-server-TESTKEY123',
            'services.midtrans.signature_secret_key' => 'notification-fixture-secret',
            'services.midtrans.client_key' => 'SB-Mid-client-TESTKEY123',
            'mail.invoice_mailer' => 'smtp',
            'mail.mailers.smtp.transport' => 'smtp',
        ]);
        $this->outbox = new ArrayTransport;
        Mail::mailer('smtp')->setSymfonyTransport($this->outbox);
    }

    private function issuedOrder(float $unitPrice = 2_000_000, string $email = 'bendahara@sekolah.test'): array
    {
        $customer = Customer::factory()->create(['name' => 'SMAN 14 Jakarta', 'email' => $email]);
        $sku = 'MT-ITEM-'.$customer->id;
        Product::create(['sku' => $sku, 'name' => 'Proyektor Kelas', 'category' => 'Elektronik', 'unit' => 'UNIT', 'stock' => 10, 'sell_price' => $unitPrice]);

        Sanctum::actingAs(User::factory()->create(['role' => 'MARKETING']));
        $number = 'ORD-MT-'.$customer->id;
        $version = $this->putJson('/api/orders/'.$number, [
            'version' => 0,
            'details' => [
                'clientId' => $customer->id,
                'clientName' => $customer->name,
                'projectId' => 'PRJ-MT-'.$customer->id,
                'projectName' => 'Pengadaan Proyektor',
            ],
            'items' => [['sku' => $sku, 'name' => 'Proyektor Kelas', 'unit' => 'UNIT', 'qty' => 2, 'price' => $unitPrice]],
        ])->assertOk()->json('data.version');

        $submitted = $this->postJson('/api/orders/'.$number.'/submit', ['version' => $version])->assertOk()->json('data');
        if ($submitted['status'] === 'Menunggu Verifikasi') {
            Sanctum::actingAs(User::factory()->create(['role' => 'DIREKTUR']));
            $this->postJson('/api/orders/'.$number.'/approve')->assertOk();
        }
        Sanctum::actingAs($this->finance);
        $this->postJson('/api/orders/'.$number.'/invoice', [
            'invoiceDate' => '2026-11-23',
            'dueDate' => '2026-11-30',
            'paymentType' => 'Penuh',
        ])->assertOk();

        // Issue customer bearer link via CAPS-26 delivery.
        $this->postJson('/api/orders/'.$number.'/invoice/delivery')->assertOk();
        $msg = $this->outbox->messages()->last()->getOriginalMessage();
        preg_match('~/invoice-access/([a-f0-9]{64})\b~', $msg->getTextBody(), $m);
        $token = $m[1];

        return [
            'order' => SalesOrder::where('order_number', $number)->firstOrFail(),
            'customer' => $customer,
            'token' => $token,
        ];
    }

    private function signature(string $orderId, string $statusCode, string $grossAmount): string
    {
        return hash('sha512', $orderId.$statusCode.$grossAmount.'notification-fixture-secret');
    }

    public function test_demo_customer_uploads_proof_before_finance_confirms_the_invoice(): void
    {
        config(['services.midtrans.manual_demo' => true]);
        Storage::fake('local');
        ['order' => $order, 'token' => $token] = $this->issuedOrder();
        $email = $this->outbox->messages()->last()->getOriginalMessage()->getTextBody();
        $this->assertStringContainsString('simulator Midtrans Sandbox', $email);
        $this->assertStringContainsString('mengunggah bukti pembayaran', $email);
        $link = '/invoice-access/'.$token;
        $portal = '/api/public/orders/'.$order->order_number;
        $url = '/api/orders/'.$order->order_number.'/payments/manual-settlement';
        $body = ['invoiceNumber' => $order->invoice['invoiceNumber'], 'amount' => $order->grand_total];
        $this->postJson($url, $body)->assertUnprocessable();
        Http::preventStrayRequests();
        Http::fake(['https://api.sandbox.midtrans.com/v2/charge' => Http::response([
            'status_code' => '201', 'transaction_status' => 'pending', 'transaction_id' => 'fixture-va',
            'va_numbers' => [['bank' => 'bca', 'va_number' => '22345678901']],
        ])]);
        $this->post($link.'/pay', ['method' => 'Virtual Account', 'bank' => 'bca'])->assertRedirect();
        $this->get($link)->assertOk()->assertSee('22345678901');
        $payment = InvoicePayment::where('sales_order_id', $order->id)->sole();
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+j/A8AAAAASUVORK5CYII=');
        $this->post($link.'/proof', [
            'payment_id' => $payment->id,
            'proof' => UploadedFile::fake()->createWithContent('bukti.png', $png),
        ])->assertRedirect();
        $proof = $this->getJson('/api/orders/'.$order->order_number.'/payments')->assertOk()->json('data.proof');
        $this->assertSame('pending', $proof['status']);
        $body['proofId'] = $proof['id'];
        $this->postJson($url, [...$body, 'amount' => $order->grand_total + 1])->assertConflict();
        $this->postJson($url, [...$body, 'invoiceNumber' => 'INV-KELIRU'])->assertConflict();
        $this->assertFalse($order->fresh()->isPaid());
        $this->postJson($url, $body)->assertOk();
        $order->refresh();
        $this->assertSame('manual_demo', $order->invoice['paymentSource']);
        $this->assertSame($this->finance->name, $order->invoice['paidByName']);
        $this->assertSame('Virtual Account', $order->invoice['paidMethod']);
        $this->assertNotEmpty($order->invoice['paidAt']);
        $this->assertSame(0, $order->invoice['remainingAmount']);
        $spj = SpjProject::where('project_id', $order->details['projectId'])->firstOrFail();
        $this->assertSame('LUNAS', $spj->finance_status);
        $this->assertEquals($order->grand_total, $spj->invoice_paid);
        $this->postJson($url, $body)->assertOk();
        $this->assertEquals($order->history, $order->fresh()->history);
        $this->assertSame($order->version, $order->fresh()->version);
        $this->postJson($portal.'/check-status', [], ['X-Customer-Access-Token' => $token])->assertOk()->assertJsonPath('data.invoice.isPaid', true)
            ->assertJsonPath('data.invoice.remainingAmount', 0);
        config(['services.midtrans.manual_demo' => false]);
        $this->get($link)->assertOk()->assertSee('Tagihan telah LUNAS.')->assertDontSee('Diverifikasi otomatis pada');
        $this->assertCount(2, $this->outbox->messages());
        $this->assertStringContainsString('Konfirmasi Pelunasan Invoice '.$order->invoice['invoiceNumber'], $this->outbox->messages()->last()->getOriginalMessage()->getSubject());
        $this->assertSame(1, InvoicePayment::where('sales_order_id', $order->id)->count());
        Http::assertSentCount(1);
    }

    public function test_manual_settlement_is_only_available_to_finance_in_the_enabled_demo_environment(): void
    {
        ['order' => $order] = $this->issuedOrder();
        $url = '/api/orders/'.$order->order_number.'/payments/manual-settlement';
        $body = ['invoiceNumber' => $order->invoice['invoiceNumber'], 'amount' => $order->grand_total];
        $this->postJson($url, $body)->assertForbidden();
        config(['services.midtrans.manual_demo' => true, 'services.midtrans.is_production' => true]);
        $this->postJson($url, $body)->assertForbidden();
        config(['services.midtrans.is_production' => false]);
        $this->app->instance('env', 'production');
        $this->postJson($url, $body)->assertForbidden();
        $this->app->instance('env', 'testing');
        foreach (['MARKETING', 'WAREHOUSE', 'ADMIN', 'DIREKTUR', 'SUPPLIER', 'CLIENT'] as $role) {
            Sanctum::actingAs(User::factory()->create(['role' => $role]));
            $this->postJson($url, $body)->assertForbidden();
        }
        $this->assertFalse($order->fresh()->isPaid());
        $this->assertDatabaseMissing('invoice_payments', ['sales_order_id' => $order->id]);
    }

    public function test_customer_can_create_midtrans_va_and_qris_without_account_and_reuses_active_pending(): void
    {
        ['order' => $order, 'token' => $token] = $this->issuedOrder();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.sandbox.midtrans.com/v2/charge' => Http::sequence()
                ->push([
                    'status_code' => '201',
                    'status_message' => 'Success, Bank Transfer transaction is created',
                    'transaction_id' => 'mt-tx-va-1',
                    'transaction_status' => 'pending',
                    'currency' => 'IDR',
                    'va_numbers' => [['bank' => 'bca', 'va_number' => '12345678901']],
                    'expiry_time' => now('Asia/Jakarta')->addHours(24)->format('Y-m-d H:i:s'),
                ], 200)
                ->push([
                    'status_code' => '201',
                    'status_message' => 'Success, QRIS transaction is created',
                    'transaction_id' => 'mt-tx-qris-1',
                    'transaction_status' => 'pending',
                    'currency' => 'IDR',
                    'qr_string' => '00020101021226620014ID.CO.GOPAY',
                    'actions' => [['name' => 'generate-qr-code', 'url' => 'https://api.sandbox.midtrans.com/v2/qris/mt-tx-qris-1/qr-code']],
                    'expiry_time' => now('Asia/Jakarta')->addMinutes(30)->format('Y-m-d H:i:s'),
                ], 200),
        ]);

        Auth::forgetGuards();
        Auth::shouldUse('web');

        // 1. Customer creates BCA VA.
        $this->post('/invoice-access/'.$token.'/pay', ['method' => 'Virtual Account', 'bank' => 'bca'])
            ->assertRedirect();
        $this->get('/invoice-access/'.$token)->assertOk()
            ->assertSee('12345678901')
            ->assertSee('BCA')
            ->assertSee('Menunggu Pembayaran');

        // 2. Repeated BCA VA request reuses existing active pending instruction (no 2nd Midtrans charge).
        $this->post('/invoice-access/'.$token.'/pay', ['method' => 'Virtual Account', 'bank' => 'bca'])
            ->assertRedirect();
        Http::assertSentCount(1);
        $this->assertDatabaseCount('invoice_payments', 1);

        // 3. Customer switches to QRIS -> creates QRIS instruction.
        $this->post('/invoice-access/'.$token.'/pay', ['method' => 'QRIS'])
            ->assertRedirect();
        Http::assertSentCount(2);
        $this->get('/invoice-access/'.$token)->assertOk()
            ->assertSee('https://api.sandbox.midtrans.com/v2/qris/mt-tx-qris-1/qr-code')
            ->assertSee('QRIS');
        $this->assertSame('Menunggu Pembayaran', $order->fresh()->status);
    }

    public function test_webhook_rejects_bad_signature_and_mismatched_amount_and_verifies_valid_settlement_once(): void
    {
        ['order' => $order, 'token' => $token] = $this->issuedOrder();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.sandbox.midtrans.com/v2/charge' => Http::response([
                'status_code' => '201',
                'transaction_id' => 'mt-tx-100',
                'transaction_status' => 'pending',
                'currency' => 'IDR',
                'va_numbers' => [['bank' => 'bni', 'va_number' => '880011223344']],
                'expiry_time' => now('Asia/Jakarta')->addHours(24)->format('Y-m-d H:i:s'),
            ], 200),
        ]);

        $created = $this->postJson('/api/orders/'.$order->order_number.'/payments/instruction', [
            'method' => 'Virtual Account',
            'bank' => 'bni',
        ])->assertCreated()->json('data');

        $providerOrderId = $created['providerOrderId'];
        $gross = number_format($order->grand_total, 2, '.', '');

        // Unpaid invoice must NOT pass SPJ kuitansi validation (CAPS-135).
        $project = SpjProject::where('project_id', 'PRJ-MT-'.$order->customer_id)->firstOrFail();
        $this->assertFalse(app(SpjService::class)->validateDocumentData($project, 'kuitansi')['is_complete']);

        // 1. Invalid signature -> 403, stays unpaid (CAPS-125).
        $this->postJson('/api/payments/midtrans/notification', [
            'order_id' => $providerOrderId,
            'status_code' => '200',
            'gross_amount' => $gross,
            'transaction_status' => 'settlement',
            'signature_key' => hash('sha512', $providerOrderId.'200'.$gross.'SB-Mid-server-TESTKEY123'),
        ])->assertForbidden()->assertJsonPath('decision', 'rejected_signature');
        $this->assertFalse($order->fresh()->isPaid());

        // 2. Mismatched amount -> 409, stays unpaid (CAPS-126).
        $wrongGross = '1000.00';
        $this->postJson('/api/payments/midtrans/notification', [
            'order_id' => $providerOrderId,
            'status_code' => '200',
            'gross_amount' => $wrongGross,
            'currency' => 'IDR',
            'transaction_status' => 'settlement',
            'transaction_id' => 'mt-tx-100',
            'signature_key' => $this->signature($providerOrderId, '200', $wrongGross),
        ])->assertConflict()->assertJsonPath('decision', 'rejected_mismatch');
        $this->assertFalse($order->fresh()->isPaid());

        // 3. Valid settlement webhook -> marks paid, syncs SPJ, sends 1 confirmation email (CAPS-127, CAPS-128, CAPS-120).
        $beforeEmails = count($this->outbox->messages());
        $validPayload = [
            'order_id' => $providerOrderId,
            'status_code' => '200',
            'gross_amount' => $gross,
            'currency' => 'IDR',
            'transaction_status' => 'settlement',
            'transaction_id' => 'mt-tx-100',
            'settlement_time' => '2026-11-23 20:15:00',
            'signature_key' => $this->signature($providerOrderId, '200', $gross),
        ];
        $statusUrl = 'https://api.sandbox.midtrans.com/v2/'.$providerOrderId.'/status';
        Http::fake([$statusUrl => Http::sequence()
            ->push([...$validPayload, 'transaction_status' => 'pending'])
            ->push($validPayload)->push($validPayload)
            ->push([...$validPayload, 'transaction_status' => 'expire'])]);
        $this->postJson('/api/payments/midtrans/notification', $validPayload)
            ->assertOk()->assertJsonPath('decision', 'applied_pending');
        $this->assertFalse($order->fresh()->isPaid());
        $this->postJson('/api/payments/midtrans/notification', $validPayload)
            ->assertOk()->assertJsonPath('decision', 'applied_paid');

        $order->refresh();
        $this->assertTrue($order->isPaid());
        $this->assertSame('Lunas', $order->status);
        $this->assertSame('Lunas', $order->invoice['status']);
        $this->assertSame(0, $order->invoice['remainingAmount']);
        $this->assertSame($order->grand_total, $order->invoice['paidAmount']);
        $this->assertSame('LUNAS', $project->fresh()->finance_status);
        $this->assertEquals($order->grand_total, $project->fresh()->invoice_paid);
        $this->assertTrue(app(SpjService::class)->validateDocumentData($project->fresh(), 'kuitansi')['is_complete']);
        $this->assertCount($beforeEmails + 1, $this->outbox->messages());

        // 4. Duplicate settlement webhook -> ignored, no 2nd confirmation email (CAPS-127, CAPS-120).
        $this->postJson('/api/payments/midtrans/notification', $validPayload)
            ->assertOk()->assertJsonPath('decision', 'ignored_duplicate');
        $this->assertCount($beforeEmails + 1, $this->outbox->messages());

        // 5. Late expire webhook after paid -> ignored, never downgrades Lunas (TC19).
        $this->postJson('/api/payments/midtrans/notification', [
            'order_id' => $providerOrderId,
            'status_code' => '202',
            'gross_amount' => $gross,
            'currency' => 'IDR',
            'transaction_status' => 'expire',
            'transaction_id' => 'mt-tx-100',
            'signature_key' => $this->signature($providerOrderId, '202', $gross),
        ])->assertOk()->assertJsonPath('decision', 'ignored_already_paid');
        $this->assertTrue($order->fresh()->isPaid());

        // 6. Customer page shows Lunas confirmation (CAPS-119).
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $this->get('/invoice-access/'.$token)->assertOk()
            ->assertSee('Tagihan telah LUNAS.')
            ->assertSee($providerOrderId);
    }

    public function test_expired_attempt_allows_new_attempt_and_localhost_status_sync_verifies_payment(): void
    {
        ['order' => $order] = $this->issuedOrder();
        Http::preventStrayRequests();
        Http::fake([
            'https://api.sandbox.midtrans.com/v2/charge' => Http::sequence()
                ->push([
                    'status_code' => '201',
                    'transaction_id' => 'mt-tx-exp-1',
                    'transaction_status' => 'pending',
                    'currency' => 'IDR',
                    'permata_va_number' => '856200011122',
                    'expiry_time' => now('Asia/Jakarta')->addMinutes(20)->format('Y-m-d H:i:s'),
                ], 200)
                ->push([
                    'status_code' => '201',
                    'transaction_id' => 'mt-tx-new-2',
                    'transaction_status' => 'pending',
                    'currency' => 'IDR',
                    'va_numbers' => [['bank' => 'bri', 'va_number' => '26215999888']],
                    'expiry_time' => now('Asia/Jakarta')->addHours(24)->format('Y-m-d H:i:s'),
                ], 200),
        ]);

        // Create Permata VA then travel past expiry (CAPS-33 / CAPS-133 & CAPS-134).
        $first = $this->postJson('/api/orders/'.$order->order_number.'/payments/instruction', [
            'method' => 'Virtual Account',
            'bank' => 'permata',
        ])->assertCreated()->json('data');

        $this->travelTo(Carbon::parse($first['expiresAt'])->addMinute());
        $this->getJson('/api/payments?status=expired')->assertOk()
            ->assertJsonPath('data.0.providerOrderId', $first['providerOrderId'])
            ->assertJsonPath('data.0.status', 'expired');

        // Retry creates a new attempt with a new provider_order_id without creating a 2nd invoice.
        $second = $this->postJson('/api/orders/'.$order->order_number.'/payments/instruction', [
            'method' => 'Virtual Account',
            'bank' => 'bri',
            'force_new' => true,
        ])->assertCreated()->json('data');
        $this->assertNotSame($first['providerOrderId'], $second['providerOrderId']);
        $this->assertDatabaseCount('sales_orders', 1);

        // Replace status fake with exact second provider_order_id & fail email transport to prove email failure doesn't roll back payment!
        $transport = $this->createMock(TransportInterface::class);
        $transport->method('send')->willThrowException(new TransportException('SMTP down'));
        Mail::mailer('smtp')->setSymfonyTransport($transport);

        Http::fake([
            'https://api.sandbox.midtrans.com/v2/'.$second['providerOrderId'].'/status' => Http::response([
                'status_code' => '200',
                'order_id' => $second['providerOrderId'],
                'transaction_id' => 'mt-tx-new-2',
                'transaction_status' => 'settlement',
                'currency' => 'IDR',
                'gross_amount' => number_format($order->grand_total, 2, '.', ''),
            ], 200),
        ]);

        $this->postJson('/api/payments/'.$second['id'].'/sync')->assertOk()
            ->assertJsonPath('data.status', 'paid');
        $this->assertTrue($order->fresh()->isPaid());
        $this->assertNull(InvoicePayment::find($second['id'])->confirmation_sent_at);

        // Finance retries confirmation email after SMTP recovers (TC31 / CAPS-29) — idempotent, sends once.
        Mail::mailer('smtp')->setSymfonyTransport($this->outbox);
        $beforeRetry = count($this->outbox->messages());
        $this->postJson('/api/payments/'.$second['id'].'/resend-confirmation')->assertOk()
            ->assertJsonPath('data.confirmationRecipient', 'bendahara@sekolah.test');
        $this->assertCount($beforeRetry + 1, $this->outbox->messages());

        // Repeat resend does NOT send a duplicate email.
        $this->postJson('/api/payments/'.$second['id'].'/resend-confirmation')->assertOk();
        $this->assertCount($beforeRetry + 1, $this->outbox->messages());
    }

    public function test_customer_check_status_detects_earlier_paid_attempt_and_failed_filter_includes_cancelled(): void
    {
        ['order' => $order, 'token' => $token] = $this->issuedOrder();
        $gross = number_format($order->grand_total, 2, '.', '');
        Http::preventStrayRequests();
        Http::fake([
            'https://api.sandbox.midtrans.com/v2/charge' => Http::sequence()
                ->push([
                    'status_code' => '201',
                    'transaction_id' => 'mt-tx-first-va',
                    'transaction_status' => 'pending',
                    'currency' => 'IDR',
                    'va_numbers' => [['bank' => 'bca', 'va_number' => '112233445566']],
                    'expiry_time' => now('Asia/Jakarta')->addHours(24)->format('Y-m-d H:i:s'),
                ], 200)
                ->push([
                    'status_code' => '201',
                    'transaction_id' => 'mt-tx-second-qris',
                    'transaction_status' => 'pending',
                    'currency' => 'IDR',
                    'qr_string' => '00020101021226620014ID.CO.GOPAY',
                    'actions' => [['name' => 'generate-qr-code', 'url' => 'https://api.sandbox.midtrans.com/v2/qris/mt-tx-second-qris/qr-code']],
                    'expiry_time' => now('Asia/Jakarta')->addMinutes(30)->format('Y-m-d H:i:s'),
                ], 200),
        ]);

        // Customer creates VA BCA (#1), then switches to QRIS (#2).
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $this->post('/invoice-access/'.$token.'/pay', ['method' => 'Virtual Account', 'bank' => 'bca'])->assertRedirect();
        $this->post('/invoice-access/'.$token.'/pay', ['method' => 'QRIS'])->assertRedirect();

        $vaAttempt = InvoicePayment::where('sales_order_id', $order->id)->where('payment_channel', 'bca')->firstOrFail();
        $qrisAttempt = InvoicePayment::where('sales_order_id', $order->id)->where('payment_channel', 'qris')->firstOrFail();

        // Customer actually pays VA BCA (#1) while QRIS (#2) stays pending.
        Http::fake([
            'https://api.sandbox.midtrans.com/v2/'.$qrisAttempt->provider_order_id.'/status' => Http::response([
                'status_code' => '201',
                'order_id' => $qrisAttempt->provider_order_id,
                'transaction_id' => 'mt-tx-second-qris',
                'transaction_status' => 'pending',
                'currency' => 'IDR',
                'gross_amount' => $gross,
            ], 200),
            'https://api.sandbox.midtrans.com/v2/'.$vaAttempt->provider_order_id.'/status' => Http::response([
                'status_code' => '200',
                'order_id' => $vaAttempt->provider_order_id,
                'transaction_id' => 'mt-tx-first-va',
                'transaction_status' => 'settlement',
                'currency' => 'IDR',
                'gross_amount' => $gross,
            ], 200),
        ]);

        $this->post('/invoice-access/'.$token.'/check-status')->assertRedirect();
        $this->assertTrue($order->fresh()->isPaid());
        $this->assertSame('paid', $vaAttempt->fresh()->status);
        $this->assertSame('cancelled', $qrisAttempt->fresh()->status);

        // Finance ?status=failed filter includes cancelled attempts matching meta.counts.failed.
        Sanctum::actingAs($this->finance);
        $this->getJson('/api/payments?status=failed')->assertOk()
            ->assertJsonPath('meta.counts.failed', 1)
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $qrisAttempt->id);

        // Audit log records not_found & rejected_mismatch webhook events (TC18).
        $this->postJson('/api/payments/midtrans/notification', [
            'order_id' => 'UNKNOWN-ORDER-999',
            'status_code' => '200',
            'gross_amount' => $gross,
            'transaction_status' => 'settlement',
            'signature_key' => $this->signature('UNKNOWN-ORDER-999', '200', $gross),
        ])->assertNotFound();
        $this->assertDatabaseHas('payment_webhook_events', [
            'provider_order_id' => 'UNKNOWN-ORDER-999',
            'decision' => 'not_found',
        ]);
    }

    public function test_provider_access_denial_is_visible_to_finance_and_preserves_unpaid_invoice(): void
    {
        ['order' => $order] = $this->issuedOrder();
        Http::preventStrayRequests();
        Http::fake(['https://api.sandbox.midtrans.com/v2/charge' => Http::response(['error' => 'Access denied'], 403)]);
        $this->postJson('/api/orders/'.$order->order_number.'/payments/instruction', ['method' => 'QRIS'])
            ->assertStatus(503)->assertSee('Midtrans menolak akses');
        $this->assertDatabaseHas('invoice_payments', ['sales_order_id' => $order->id, 'status' => 'failed', 'provider_status' => 'access_denied']);
        $this->assertFalse($order->fresh()->isPaid());
        Http::assertSentCount(1);
    }

    public function test_zero_amount_invoice_and_unauthorized_roles_are_rejected(): void
    {
        $customer = Customer::factory()->create(['name' => 'SMAN Zero Test', 'email' => 'zero@sekolah.test']);
        $zeroOrder = SalesOrder::forceCreate([
            'order_number' => 'ORD-ZERO-'.$customer->id,
            'customer_id' => $customer->id,
            'created_by' => $this->finance->id,
            'status' => 'Menunggu Pembayaran',
            'version' => 1,
            'details' => ['clientId' => $customer->id, 'clientName' => $customer->name, 'projectName' => 'Zero Invoice'],
            'items' => [],
            'history' => [],
            'subtotal' => 0,
            'tax' => 0,
            'grand_total' => 0,
            'invoice' => [
                'invoiceNumber' => 'INV-ZERO-'.$customer->id,
                'invoiceDate' => '2026-11-23',
                'dueDate' => '2026-11-30',
                'totalAmount' => 0,
                'paidAmount' => 0,
                'remainingAmount' => 0,
                'status' => 'Belum Dibayar',
            ],
        ]);
        Sanctum::actingAs($this->finance);
        $this->postJson('/api/orders/'.$zeroOrder->order_number.'/invoice/delivery')->assertOk();
        $emailBody = $this->outbox->messages()->last()->getOriginalMessage()->getTextBody();
        preg_match('#/invoice-access/([a-f0-9]{64})#', $emailBody, $matches);
        $zeroToken = $matches[1] ?? '';

        $this->postJson('/api/orders/'.$zeroOrder->order_number.'/payments/instruction', [
            'method' => 'QRIS',
        ])->assertUnprocessable();

        // Rp 0 invoice must NEVER display "Tagihan telah LUNAS." (TC35).
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $this->get('/invoice-access/'.$zeroToken)->assertOk()
            ->assertDontSee('Tagihan telah LUNAS.');

        ['order' => $order] = $this->issuedOrder();
        Sanctum::actingAs(User::factory()->create(['role' => 'MARKETING']));
        $this->getJson('/api/payments')->assertOk();
        $this->postJson('/api/orders/'.$order->order_number.'/payments/instruction', ['method' => 'QRIS'])
            ->assertForbidden();

        Sanctum::actingAs(User::factory()->create(['role' => 'CLIENT']));
        $this->getJson('/api/payments')->assertForbidden();
    }

    public function test_public_portal_order_payment_is_gated_until_finance_sends_invoice_and_completes_via_midtrans(): void
    {
        $customer = Customer::factory()->create(['name' => 'SMPN 5 Jakarta', 'email' => 'keuangan@smpn5.test']);
        $sku = 'PORTAL-SKU-'.$customer->id;
        Product::create(['sku' => $sku, 'name' => 'Laptop Guru', 'category' => 'Elektronik', 'unit' => 'UNIT', 'stock' => 5, 'sell_price' => 3_000_000]);

        Sanctum::actingAs(User::factory()->create(['role' => 'MARKETING']));
        $orderNumber = 'ORD-PORTAL-'.$customer->id;
        $version = $this->putJson('/api/orders/'.$orderNumber, [
            'version' => 0,
            'details' => [
                'clientId' => $customer->id,
                'clientName' => $customer->name,
                'projectId' => 'PRJ-PORTAL-'.$customer->id,
                'projectName' => 'Pengadaan Laptop Portal',
                'notes' => 'Rahasia internal margin',
            ],
            'items' => [['sku' => $sku, 'name' => 'Laptop Guru', 'unit' => 'UNIT', 'qty' => 1, 'price' => 3_000_000]],
        ])->assertOk()->json('data.version');

        $this->postJson('/api/orders/'.$orderNumber.'/submit', ['version' => $version])->assertOk()->assertJsonPath('data.status', 'Siap Invoice');
        Sanctum::actingAs($this->finance);
        $this->postJson('/api/orders/'.$orderNumber.'/invoice', [
            'invoiceDate' => '2026-11-23',
            'dueDate' => '2026-11-30',
            'paymentType' => 'Penuh',
        ])->assertOk();

        // 1. Before Finance sends invoice -> portal hides invoice & rejects /pay (409).
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $this->getJson('/api/public/catalog?search=Laptop')->assertOk()
            ->assertJsonPath('data.0.sku', $sku)
            ->assertJsonMissingPath('data.0.hpp')
            ->assertJsonMissingPath('data.0.last_buy_price');
        $this->getJson('/api/public/orders/'.$orderNumber)->assertOk()
            ->assertJsonPath('data.invoiceSent', false)
            ->assertJsonPath('data.invoice', null)
            ->assertDontSee('Rahasia internal margin');
        $this->postJson('/api/public/orders/'.$orderNumber.'/pay', ['method' => 'Virtual Account', 'bank' => 'bca'])
            ->assertConflict();

        // 2. Finance sends invoice notification email -> portal activates VA/QRIS payment.
        Sanctum::actingAs($this->finance);
        $this->postJson('/api/orders/'.$orderNumber.'/invoice/delivery')->assertOk();
        $emailBody = $this->outbox->messages()->last()->getOriginalMessage()->getTextBody();
        $this->assertStringContainsString($orderNumber, $emailBody);
        $this->assertStringContainsString('/portal?tab=tracking', $emailBody);

        $order = SalesOrder::where('order_number', $orderNumber)->firstOrFail();
        $gross = number_format($order->grand_total, 2, '.', '');

        Http::preventStrayRequests();
        Http::fake([
            'https://api.sandbox.midtrans.com/v2/charge' => Http::response([
                'status_code' => '201',
                'transaction_id' => 'mt-portal-va-1',
                'transaction_status' => 'pending',
                'currency' => 'IDR',
                'va_numbers' => [['bank' => 'bca', 'va_number' => '998877665544']],
                'expiry_time' => now('Asia/Jakarta')->addHours(24)->format('Y-m-d H:i:s'),
            ], 200),
        ]);

        // 3. Authorized Customer creates BCA VA directly inside /portal API using emailed token (or PIC verification).
        Auth::forgetGuards();
        Auth::shouldUse('web');
        preg_match('/\/invoice-access\/([a-f0-9]{64})/i', $emailBody, $tokenMatches);
        $this->assertNotEmpty($tokenMatches[1] ?? null);
        $customerHeaders = ['X-Customer-Access-Token' => $tokenMatches[1]];

        // Under Opsi 1 (open lookup by order number), once Finance has delivered the invoice, looking up by order number exposes the delivered invoice directly.
        $this->getJson('/api/public/orders/'.$orderNumber)->assertOk()
            ->assertJsonPath('data.requiresVerification', false)
            ->assertJsonPath('data.invoiceSent', true)
            ->assertJsonPath('data.invoice.invoiceNumber', $order->invoice['invoiceNumber']);

        $this->getJson('/api/public/orders/'.$orderNumber, $customerHeaders)->assertOk()
            ->assertJsonPath('data.invoiceSent', true)
            ->assertJsonPath('data.invoice.invoiceNumber', $order->invoice['invoiceNumber']);

        $created = $this->postJson('/api/public/orders/'.$orderNumber.'/pay', [
            'method' => 'Virtual Account',
            'bank' => 'bca',
        ], $customerHeaders)->assertCreated()
            ->assertJsonPath('data.payment.vaNumber', '998877665544')
            ->json('data.payment');

        // 4. Customer pays & clicks verify inside /portal -> becomes Lunas.
        Http::fake([
            'https://api.sandbox.midtrans.com/v2/'.$created['providerOrderId'].'/status' => Http::response([
                'status_code' => '200',
                'order_id' => $created['providerOrderId'],
                'transaction_id' => 'mt-portal-va-1',
                'transaction_status' => 'settlement',
                'currency' => 'IDR',
                'gross_amount' => $gross,
            ], 200),
        ]);

        $this->postJson('/api/public/orders/'.$orderNumber.'/check-status', [], $customerHeaders)->assertOk()
            ->assertJsonPath('data.invoice.isPaid', true)
            ->assertJsonPath('data.order.status', 'Lunas');
        $this->assertTrue($order->fresh()->isPaid());

        // 5. Guest submits a brand new order from /portal -> persisted in DB & immediately trackable!
        Auth::forgetGuards();
        Auth::shouldUse('web');
        $portalCreated = $this->postJson('/api/public/orders', [
            'clientId' => $customer->id,
            'contactPerson' => 'Bu Indah',
            'phone' => '08123456789',
            'email' => 'keuangan@smpn5.test',
            'projectName' => 'Pengadaan Laptop Portal Baru',
            'items' => [['sku' => $sku, 'name' => 'Laptop Guru', 'unit' => 'UNIT', 'qty' => 1, 'price' => 18900]],
        ])->assertCreated()->json('data');

        $this->getJson('/api/public/orders/'.$portalCreated['orderNumber'])->assertOk()
            ->assertJsonPath('data.order.orderNumber', $portalCreated['orderNumber'])
            ->assertJsonPath('data.order.projectId', $portalCreated['projectId'])
            ->assertJsonPath('data.order.status', 'Draft')
            ->assertJsonPath('data.order.timeline.0.stage', 'Pengajuan dari Portal Customer')
            ->assertJsonPath('data.invoiceSent', false);

        // Also trackable by projectId, lowercase/whitespace, and invoiceNumber for existing system orders.
        $this->getJson('/api/public/orders/'.strtolower($portalCreated['projectId']))->assertOk()
            ->assertJsonPath('data.order.orderNumber', $portalCreated['orderNumber']);
        $this->getJson('/api/public/orders/'.rawurlencode(' '.$order->invoice['invoiceNumber'].' '), $customerHeaders)->assertOk()
            ->assertJsonPath('data.order.orderNumber', $orderNumber)
            ->assertJsonPath('data.invoice.isPaid', true);

        // Legacy SPJ project without a sales_orders row is also trackable (read-only, invoiceSent = false).
        SpjProject::create([
            'project_id' => 'PR-LEGACY-99',
            'project_name' => 'Proyek Legacy SPJ',
            'customer_name' => $customer->name,
            'status' => 'DIPROSES',
            'warehouse_status' => 'TERKIRIM',
            'finance_status' => 'LUNAS',
            'project_value' => 5000000,
            'metadata' => ['source_order_number' => 'ORD-LEGACY-099'],
            'items' => [['item_name' => 'Meja Belajar', 'quantity' => 5, 'unit' => 'UNIT', 'price' => 1000000]],
        ]);
        $this->getJson('/api/public/orders/ORD-LEGACY-099')->assertOk()
            ->assertJsonPath('data.order.projectId', 'PR-LEGACY-99')
            ->assertJsonPath('data.order.status', 'Terkirim')
            ->assertJsonPath('data.invoiceSent', false);
        $this->getJson('/api/public/orders/PR-LEGACY-99')->assertOk()
            ->assertJsonPath('data.order.orderNumber', 'ORD-LEGACY-099');
    }
}
