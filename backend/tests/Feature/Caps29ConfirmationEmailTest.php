<?php

namespace Tests\Feature;

use App\Exceptions\ConfirmationDeliveryUncertainException;
use App\Models\Customer;
use App\Models\InvoiceDelivery;
use App\Models\InvoicePayment;
use App\Models\InvoicePaymentProof;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\User;
use App\Services\InvoiceEmailSender;
use App\Services\InvoicePaymentService;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

/**
 * Mandatory CAPS-29 verification suite (T2-01 through T2-06) using synthetic invoice Rp6.160.000,
 * one test Customer, two Finance sessions, and Mailtrap Sandbox mailbox inspection.
 */
class Caps29ConfirmationEmailTest extends TestCase
{
    use RefreshDatabase;

    private const INVOICE_AMOUNT = 6_160_000;

    private const SANDBOX_RECIPIENT = 'bendahara-uji@sekolah-sandbox.test';

    private const INVOICE_NUMBER = 'INV-CAPS29-6160';

    private User $financeOne;

    private User $financeTwo;

    private Customer $customer;

    private SalesOrder $order;

    private InvoicePayment $payment;

    private InvoicePaymentProof $proof;

    /** @var list<array<string, mixed>> */
    private array $sandboxMailbox = [];

    private int $mailerCallCount = 0;

    /** @var (\Closure(Request): PromiseInterface)|null */
    private ?\Closure $mailtrapHandler = null;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        Http::preventStrayRequests();
        Http::fake([
            'https://sandbox.api.mailtrap.io/api/send/*' => function ($request) {
                if ($this->mailtrapHandler) {
                    return ($this->mailtrapHandler)($request);
                }

                return Http::response(['success' => true, 'message_ids' => ['sandbox-default']], 200);
            },
        ]);

        config([
            'services.midtrans.manual_demo' => true,
            'services.midtrans.server_key' => 'SB-Mid-server-caps29-test',
            'services.midtrans.is_production' => false,
            'mail.invoice_mailer' => 'mailtrap_sandbox',
            'mail.from.address' => 'finance@alpharo.test',
            'mail.from.name' => 'CV Alpharo Artha Jaya',
            'services.mailtrap_sandbox.inbox_id' => '998877',
            'services.mailtrap_sandbox.token' => 'sandbox-token-caps29',
        ]);

        $this->financeOne = User::factory()->create(['role' => 'FINANCE', 'name' => 'Finance Satu']);
        $this->financeTwo = User::factory()->create(['role' => 'FINANCE', 'name' => 'Finance Dua']);

        Product::create([
            'sku' => 'PRJ-6160',
            'name' => 'Paket Proyektor Kelas Digital',
            'category' => 'Elektronik',
            'unit' => 'PAKET',
            'stock' => 10,
            'min_stock' => 1,
            'sell_price' => 5549550,
            'hpp' => 4500000,
            'status' => 'Tersedia',
        ]);

        $this->customer = Customer::factory()->create([
            'code' => 'CUST-CAPS29',
            'name' => 'SMAN Uji CAPS-29 Jakarta',
            'email' => self::SANDBOX_RECIPIENT,
            'phone' => '081261606160',
            'address' => 'Jl. Pengujian CAPS-29 No. 1, Jakarta',
        ]);

        $subtotal = 5_549_550;
        $tax = 610_450; // 5.549.550 + 610.450 = Rp6.160.000

        $this->order = SalesOrder::create([
            'order_number' => 'ORD-CAPS29-001',
            'customer_id' => $this->customer->id,
            'created_by' => $this->financeOne->id,
            'details' => [
                'clientId' => $this->customer->id,
                'clientName' => $this->customer->name,
                'projectId' => 'PRJ-CAPS29-001',
                'projectName' => 'Pengadaan Proyektor Uji CAPS-29',
                'email' => self::SANDBOX_RECIPIENT,
                'phone' => $this->customer->phone,
            ],
            'items' => [[
                'sku' => 'PRJ-6160',
                'name' => 'Paket Proyektor Kelas Digital',
                'unit' => 'PAKET',
                'qty' => 1,
                'price' => $subtotal,
                'total' => $subtotal,
            ]],
            'subtotal' => $subtotal,
            'tax' => $tax,
            'grand_total' => self::INVOICE_AMOUNT,
            'history' => [],
        ]);

        $this->order->forceFill([
            'status' => 'Menunggu Pembayaran',
            'submitted_at' => now()->subHours(2),
            'approved_by' => $this->financeOne->id,
            'approved_at' => now()->subHour(),
            'invoice' => [
                'invoiceNumber' => self::INVOICE_NUMBER,
                'orderNumber' => 'ORD-CAPS29-001',
                'clientId' => $this->customer->id,
                'clientName' => $this->customer->name,
                'invoiceDate' => '2026-11-27',
                'dueDate' => '2026-12-04',
                'subtotal' => $subtotal,
                'tax' => $tax,
                'totalAmount' => self::INVOICE_AMOUNT,
                'paidAmount' => 0,
                'remainingAmount' => self::INVOICE_AMOUNT,
                'status' => 'Belum Dibayar',
                'paymentMethods' => ['Virtual Account', 'QRIS'],
                'items' => $this->order->items,
            ],
        ])->save();

        InvoiceDelivery::forceCreate([
            'sales_order_id' => $this->order->id,
            'customer_id' => $this->customer->id,
            'requested_by' => $this->financeOne->id,
            'invoice_number' => self::INVOICE_NUMBER,
            'recipient' => self::SANDBOX_RECIPIENT,
            'default_recipient' => false,
            'channel' => 'mailtrap_sandbox',
            'token_hash' => hash('sha256', str_repeat('c', 64)),
            'status' => 'sent',
            'expires_at' => now()->addDays(7),
        ]);

        $this->payment = InvoicePayment::create([
            'sales_order_id' => $this->order->id,
            'customer_id' => $this->customer->id,
            'created_by' => $this->financeOne->id,
            'invoice_number' => self::INVOICE_NUMBER,
            'provider' => 'midtrans',
            'requires_manual_review' => true,
            'provider_order_id' => 'CAPS29-VA-0001',
            'payment_method' => 'Virtual Account',
            'payment_channel' => 'bca',
            'amount' => self::INVOICE_AMOUNT,
            'currency' => 'IDR',
            'status' => 'pending',
            'va_bank' => 'bca',
            'va_number' => '880061600001',
            'expires_at' => now()->addDay(),
        ]);

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jWioAAAAASUVORK5CYII=');
        $this->proof = app(InvoicePaymentService::class)->submitProof(
            $this->order,
            $this->payment->id,
            UploadedFile::fake()->createWithContent('bukti-6160.png', $png),
        );
    }

    /**
     * T2-01: Bukti bayar sudah diunggah, Finance belum menetapkan Lunas.
     * Konfirmasi pelunasan belum dapat dikirim; mailbox mencatat 0 pesan.
     */
    public function test_t2_01_proof_uploaded_before_settlement_blocks_confirmation_and_sends_zero_emails(): void
    {
        $this->fakeMailtrapSandboxSuccess();

        $this->assertSame('pending', $this->proof->status);
        $this->assertFalse($this->order->fresh()->isPaid());

        Sanctum::actingAs($this->financeOne);
        $this->postJson('/api/payments/'.$this->payment->id.'/resend-confirmation')
            ->assertConflict();

        $this->assertSame(0, $this->mailerCallCount);
        $this->assertCount(0, $this->sandboxMailbox);
        $this->assertNull($this->payment->fresh()->confirmation_sent_at);
    }

    /**
     * T2-02: Finance menetapkan invoice Lunas dan pengiriman pertama berhasil.
     * Mailbox menerima 1 pesan dengan nomor invoice, nominal Rp6.160.000, dan penerima sandbox yang benar; waktu pengiriman tercatat.
     */
    public function test_t2_02_finance_settles_invoice_and_first_confirmation_email_succeeds_once(): void
    {
        $this->fakeMailtrapSandboxSuccess();

        Sanctum::actingAs($this->financeOne);
        $res = $this->postJson('/api/orders/'.$this->order->order_number.'/payments/manual-settlement', [
            'invoiceNumber' => self::INVOICE_NUMBER,
            'amount' => self::INVOICE_AMOUNT,
            'proofId' => $this->proof->id,
        ])->assertOk();

        $res->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.confirmationStatus', 'sent')
            ->assertJsonPath('data.confirmationRecipient', self::SANDBOX_RECIPIENT)
            ->assertJsonPath('data.canRetryConfirmation', false);

        $this->assertNotEmpty($res->json('data.confirmationSentAt'));
        $this->assertSame(1, $this->mailerCallCount);
        $this->assertCount(1, $this->sandboxMailbox);

        $mail = $this->sandboxMailbox[0];
        $this->assertSame(self::SANDBOX_RECIPIENT, $mail['to'][0]['email']);
        $this->assertStringContainsString(self::INVOICE_NUMBER, $mail['subject']);
        $this->assertStringContainsString(self::INVOICE_NUMBER, $mail['text']);
        $this->assertStringContainsString('Rp 6.160.000', $mail['text']);
    }

    /**
     * T2-03: Dua sesi Finance mencoba ulang pengiriman gagal yang sama secara bersamaan.
     * Satu permintaan memperoleh klaim; permintaan kedua yang datang saat klaim aktif mendapat 409; total 1 pemanggilan mailer dan 1 pesan.
     */
    public function test_t2_03_concurrent_finance_retry_allows_single_claim_and_returns_409_to_competing_session(): void
    {
        // Settle while Mailtrap rejects so initial status is 'failed' with 0 accepted messages
        $this->fakeMailtrapSandboxPreAcceptFailure();
        Sanctum::actingAs($this->financeOne);
        $this->postJson('/api/orders/'.$this->order->order_number.'/payments/manual-settlement', [
            'invoiceNumber' => self::INVOICE_NUMBER,
            'amount' => self::INVOICE_AMOUNT,
            'proofId' => $this->proof->id,
        ])->assertOk()->assertJsonPath('data.confirmationStatus', 'failed');

        $this->mailerCallCount = 0;
        $this->sandboxMailbox = [];
        $competingResponseStatus = null;

        // While FinanceOne is mid-flight inside deliverPaymentConfirmation (after short claim transaction committed!),
        // FinanceTwo simultaneously hits POST /api/payments/{payment}/resend-confirmation.
        $this->mailtrapHandler = function ($request) use (&$competingResponseStatus) {
            $this->mailerCallCount++;
            $payload = $request->data();
            $this->sandboxMailbox[] = $payload;

            // Verify claim is already committed in DB BEFORE mailer finishes!
            $inFlight = InvoicePayment::findOrFail($this->payment->id);
            $this->assertSame('processing', $inFlight->confirmation_status);
            $this->assertNotNull($inFlight->confirmation_claimed_at);

            // Session 2 (FinanceTwo) attempts concurrent retry right while Session 1's mailer call is active
            Sanctum::actingAs($this->financeTwo);
            $competing = $this->postJson('/api/payments/'.$this->payment->id.'/resend-confirmation');
            $competingResponseStatus = $competing->status();

            return Http::response(['success' => true, 'message_ids' => ['sandbox-msg-1']], 200);
        };

        Sanctum::actingAs($this->financeOne);
        $winner = $this->postJson('/api/payments/'.$this->payment->id.'/resend-confirmation')->assertOk();

        $this->assertSame(409, $competingResponseStatus);
        $this->assertSame(1, $this->mailerCallCount);
        $this->assertCount(1, $this->sandboxMailbox);
        $winner->assertJsonPath('data.confirmationStatus', 'sent')
            ->assertJsonPath('data.canRetryConfirmation', false);
    }

    /**
     * T2-04: Mailer dipastikan gagal sebelum menerima pesan, lalu Finance mencoba lagi.
     * Percobaan gagal tercatat, invoice tetap Lunas, dan percobaan berikutnya berhasil; hasil akhir 1 pesan.
     */
    public function test_t2_04_definitive_pre_accept_mailer_failure_keeps_invoice_paid_and_succeeds_on_retry(): void
    {
        $this->fakeMailtrapSandboxPreAcceptFailure();

        Sanctum::actingAs($this->financeOne);
        $settled = $this->postJson('/api/orders/'.$this->order->order_number.'/payments/manual-settlement', [
            'invoiceNumber' => self::INVOICE_NUMBER,
            'amount' => self::INVOICE_AMOUNT,
            'proofId' => $this->proof->id,
        ])->assertOk();

        // Invoice MUST stay Lunas even when confirmation email failed
        $this->assertTrue($this->order->fresh()->isPaid());
        $settled->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.confirmationStatus', 'failed')
            ->assertJsonPath('data.canRetryConfirmation', true);
        $this->assertNotNull($this->payment->fresh()->confirmation_failed_at);
        $this->assertCount(0, $this->sandboxMailbox);

        // Mailer recovers -> Finance clicks "Coba kirim lagi" -> succeeds with 1 final message
        $this->fakeMailtrapSandboxSuccess();
        $retried = $this->postJson('/api/payments/'.$this->payment->id.'/resend-confirmation')
            ->assertOk()
            ->assertJsonPath('data.confirmationStatus', 'sent')
            ->assertJsonPath('data.canRetryConfirmation', false);

        $this->assertNotEmpty($retried->json('data.confirmationSentAt'));
        $this->assertCount(1, $this->sandboxMailbox);
        $this->assertTrue($this->order->fresh()->isPaid());
    }

    /**
     * T2-05: Mailer mungkin sudah menerima pesan, tetapi aplikasi kehilangan respons.
     * Sistem menandai hasil 'needs_check' (Perlu diperiksa); memuat ulang atau menekan tombol berulang tidak memicu email kedua otomatis.
     */
    public function test_t2_05_lost_mailer_response_marks_needs_check_and_blocks_automatic_duplicate_sends(): void
    {
        $uncertainCalls = 0;
        $this->app->bind(InvoiceEmailSender::class, function () use (&$uncertainCalls) {
            return new class($uncertainCalls) extends InvoiceEmailSender
            {
                public function __construct(private int &$calls) {}

                public function sendPaymentConfirmation(InvoicePayment $payment, string $recipient): bool
                {
                    $this->calls++;
                    throw new ConfirmationDeliveryUncertainException('Read timeout setelah payload terkirim ke Mailtrap.');
                }
            };
        });

        Sanctum::actingAs($this->financeOne);
        $settled = $this->postJson('/api/orders/'.$this->order->order_number.'/payments/manual-settlement', [
            'invoiceNumber' => self::INVOICE_NUMBER,
            'amount' => self::INVOICE_AMOUNT,
            'proofId' => $this->proof->id,
        ])->assertOk();

        $this->assertTrue($this->order->fresh()->isPaid());
        $settled->assertJsonPath('data.confirmationStatus', 'needs_check')
            ->assertJsonPath('data.canRetryConfirmation', false);
        $this->assertSame(1, $uncertainCalls);

        // Reloading order payments endpoint or pressing resend button repeatedly MUST NOT invoke mailer a second time
        $this->getJson('/api/orders/'.$this->order->order_number.'/payments')
            ->assertOk()
            ->assertJsonPath('data.latest.confirmationStatus', 'needs_check')
            ->assertJsonPath('data.latest.canRetryConfirmation', false);

        $this->postJson('/api/payments/'.$this->payment->id.'/resend-confirmation')->assertConflict();
        $this->postJson('/api/payments/'.$this->payment->id.'/resend-confirmation')->assertConflict();
        $this->assertSame(1, $uncertainCalls);
    }

    /**
     * T2-06: Email telah berhasil dikirim, kemudian Finance membuka kembali halaman invoice.
     * Status dan waktu kirim bertahan setelah muat ulang; tombol "Coba kirim lagi" tidak tersedia dan resend idempoten (0 pesan baru).
     */
    public function test_t2_06_sent_confirmation_status_and_timestamp_persist_when_finance_reopens_invoice(): void
    {
        $this->fakeMailtrapSandboxSuccess();

        Sanctum::actingAs($this->financeOne);
        $settled = $this->postJson('/api/orders/'.$this->order->order_number.'/payments/manual-settlement', [
            'invoiceNumber' => self::INVOICE_NUMBER,
            'amount' => self::INVOICE_AMOUNT,
            'proofId' => $this->proof->id,
        ])->assertOk();

        $sentAt = (string) $settled->json('data.confirmationSentAt');
        $this->assertNotEmpty($sentAt);
        $this->assertSame(1, $this->mailerCallCount);

        // Finance reopens Invoice Detail Drawer (GET /api/orders/{order}/payments) & Payments list (GET /api/payments)
        $this->travel(10)->minutes();
        $reopened = $this->getJson('/api/orders/'.$this->order->order_number.'/payments')->assertOk();
        $reopened->assertJsonPath('data.isPaid', true)
            ->assertJsonPath('data.latest.confirmationStatus', 'sent')
            ->assertJsonPath('data.latest.confirmationSentAt', $sentAt)
            ->assertJsonPath('data.latest.confirmationRecipient', self::SANDBOX_RECIPIENT)
            ->assertJsonPath('data.latest.canRetryConfirmation', false);

        $list = $this->getJson('/api/payments?search='.self::INVOICE_NUMBER)->assertOk();
        $list->assertJsonPath('data.0.confirmationStatus', 'sent')
            ->assertJsonPath('data.0.confirmationSentAt', $sentAt)
            ->assertJsonPath('data.0.canRetryConfirmation', false);

        // Direct API call after sent remains idempotent with 0 extra mailer calls
        $this->postJson('/api/payments/'.$this->payment->id.'/resend-confirmation')->assertOk();
        $this->assertSame(1, $this->mailerCallCount);
        $this->assertCount(1, $this->sandboxMailbox);
    }

    /**
     * T2-07: Mailer sudah menerima satu pesan lalu proses PHP berhenti sebelum menyimpan 'sent' (tertinggal di 'processing').
     * Setelah lewat dua menit, membuka kembali invoice menampilkan 'needs_check', tombol coba ulang tetap tersembunyi,
     * dan permintaan kirim ulang tidak mengambil klaim baru (jumlah pesan tetap 1).
     */
    public function test_t2_07_expired_processing_claim_after_worker_stop_becomes_needs_check_and_prevents_second_email(): void
    {
        // Simulate mailer accepting 1 message, then worker terminating abruptly before finalizing 'sent'
        $this->mailtrapHandler = function ($request) {
            $this->mailerCallCount++;
            $this->sandboxMailbox[] = $request->data();

            return Http::response(['success' => true, 'message_ids' => ['sandbox-before-crash']], 200);
        };

        $this->app->bind(InvoiceEmailSender::class, function () {
            $mailerCallCount = &$this->mailerCallCount;
            $sandboxMailbox = &$this->sandboxMailbox;

            return new class($mailerCallCount, $sandboxMailbox) extends InvoiceEmailSender
            {
                /**
                 * @param  list<array<string, mixed>>  $mailbox
                 */
                public function __construct(private int &$calls, private array &$mailbox) {}

                public function deliverPaymentConfirmation(InvoicePayment $payment, string $recipient): array
                {
                    $this->calls++;
                    $this->mailbox[] = [
                        'invoice' => $payment->invoice_number,
                        'amount' => $payment->amount,
                        'recipient' => $recipient,
                    ];

                    // Simulate abrupt worker stop BEFORE InvoicePaymentService writes confirmation_status = 'sent'
                    throw new RuntimeException('Simulated PHP worker crash after mailer accepted message.');
                }
            };
        });

        Sanctum::actingAs($this->financeOne);
        $this->postJson('/api/orders/'.$this->order->order_number.'/payments/manual-settlement', [
            'invoiceNumber' => self::INVOICE_NUMBER,
            'amount' => self::INVOICE_AMOUNT,
            'proofId' => $this->proof->id,
        ])->assertOk();

        // Confirm DB row was genuinely left stuck in 'processing' while mailbox already received 1 message
        $stuck = $this->payment->fresh();
        $this->assertTrue($this->order->fresh()->isPaid());
        $this->assertSame('processing', $stuck->confirmation_status);
        $this->assertNull($stuck->confirmation_sent_at);
        $this->assertSame(1, $this->mailerCallCount);
        $this->assertCount(1, $this->sandboxMailbox);

        // Advance time past the 2-minute claim window -> Finance reopens invoice
        $this->travel(3)->minutes();

        $reopened = $this->getJson('/api/orders/'.$this->order->order_number.'/payments')->assertOk();
        $reopened->assertJsonPath('data.isPaid', true)
            ->assertJsonPath('data.latest.confirmationStatus', 'needs_check')
            ->assertJsonPath('data.latest.canRetryConfirmation', false);

        $list = $this->getJson('/api/payments?search='.self::INVOICE_NUMBER)->assertOk();
        $list->assertJsonPath('data.0.confirmationStatus', 'needs_check')
            ->assertJsonPath('data.0.canRetryConfirmation', false);

        // Even if Finance calls resend-confirmation directly after 2 minutes, it transitions to needs_check & blocks with 409 (0 new emails!)
        $this->postJson('/api/payments/'.$this->payment->id.'/resend-confirmation')->assertConflict();
        $this->assertSame('needs_check', $this->payment->fresh()->confirmation_status);
        $this->assertSame(1, $this->mailerCallCount);
        $this->assertCount(1, $this->sandboxMailbox);
    }

    /**
     * T2-08: Server SMTP lokal nyata menerima isi pesan (DATA -> 354 -> body -> CRLF.CRLF) lalu menahan respons akhir 250
     * hingga SocketStream Symfony Mailer mengalami timeout baca nyata ('Connection to "..." timed out.').
     * Hasil: invoice tetap Lunas, status 'needs_check', tombol coba ulang tersembunyi, dan percobaan ulang menghasilkan 0 panggilan mailer tambahan.
     */
    public function test_t2_08_real_local_smtp_holding_final_response_past_timeout_marks_needs_check_and_blocks_retry(): void
    {
        $captureFile = storage_path('framework/testing/caps29-smtp-capture-'.uniqid('', true).'.eml');
        @unlink($captureFile);

        $fixtureScript = base_path('tests/Fixtures/hold_after_data_smtp_server.php');
        $proc = proc_open(
            [PHP_BINARY, $fixtureScript, $captureFile, '2200000'],
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $pipes,
        );
        $this->assertIsResource($proc);

        try {
            $readyLine = fgets($pipes[1]);
            $this->assertNotFalse($readyLine, 'Local SMTP fixture server did not announce its port.');
            $port = (int) (json_decode((string) $readyLine, true)['port'] ?? 0);
            $this->assertGreaterThan(0, $port);

            config([
                'mail.invoice_mailer' => 'smtp',
                'mail.to' => null,
                'mail.mailers.smtp' => [
                    'transport' => 'smtp',
                    'scheme' => 'smtp',
                    'host' => '127.0.0.1',
                    'port' => $port,
                    'encryption' => null,
                    'username' => null,
                    'password' => null,
                    'timeout' => 0.8,
                    'auto_tls' => false,
                ],
            ]);
            Mail::purge('smtp');

            Sanctum::actingAs($this->financeOne);
            $settled = $this->postJson('/api/orders/'.$this->order->order_number.'/payments/manual-settlement', [
                'invoiceNumber' => self::INVOICE_NUMBER,
                'amount' => self::INVOICE_AMOUNT,
                'proofId' => $this->proof->id,
            ])->assertOk();

            // 1. Local SMTP server genuinely received the full email body before holding 250
            $this->assertFileExists($captureFile);
            $rawCapturedMail = (string) file_get_contents($captureFile);
            $this->assertStringContainsString(self::INVOICE_NUMBER, $rawCapturedMail);
            $this->assertStringContainsString('Rp 6.160.000', $rawCapturedMail);
            $this->assertStringContainsString(self::SANDBOX_RECIPIENT, $rawCapturedMail);

            // 2. Real Symfony SocketStream read timeout ('Connection to "127.0.0.1:..." timed out.') was classified as 'needs_check', NOT 'failed'!
            $this->assertTrue($this->order->fresh()->isPaid());
            $settled->assertJsonPath('data.status', 'paid')
                ->assertJsonPath('data.confirmationStatus', 'needs_check')
                ->assertJsonPath('data.canRetryConfirmation', false);

            // 3. Subsequent retry calls are blocked with 409 and make ZERO additional mailer invocations
            $extraMailerCalls = 0;
            $this->app->bind(InvoiceEmailSender::class, function () use (&$extraMailerCalls) {
                return new class($extraMailerCalls) extends InvoiceEmailSender
                {
                    public function __construct(private int &$calls) {}

                    public function sendPaymentConfirmation(InvoicePayment $payment, string $recipient): bool
                    {
                        $this->calls++;

                        return true;
                    }
                };
            });

            $this->postJson('/api/payments/'.$this->payment->id.'/resend-confirmation')->assertConflict();
            $this->assertSame(0, $extraMailerCalls);
        } finally {
            foreach ($pipes as $pipe) {
                if (is_resource($pipe)) {
                    @fclose($pipe);
                }
            }
            if (is_resource($proc)) {
                @proc_terminate($proc);
                @proc_close($proc);
            }
            @unlink($captureFile);
        }
    }

    /**
     * T2-09: Gateway mengembalikan 504 setelah meneruskan permintaan ke Mailtrap, atau respons HTTP 200 tidak memuat hasil JSON yang dapat dibaca.
     * Aplikasi mempertahankan status invoice Lunas, menandai notifikasi sebagai 'needs_check' (tombol "Coba kirim lagi" tersembunyi),
     * dan pemanggilan ulang menghasilkan 409 serta nol permintaan email tambahan ke Mailtrap.
     */
    public function test_t2_09_mailtrap_504_gateway_timeout_and_unreadable_200_response_mark_needs_check_and_block_retry(): void
    {
        // Sub-case A: Gateway returns 504 after request was sent
        $this->mailtrapHandler = function ($request) {
            $this->mailerCallCount++;
            $this->sandboxMailbox[] = $request->data();

            return Http::response('<html><head><title>504 Gateway Time-out</title></head></html>', 504, [
                'Content-Type' => 'text/html',
            ]);
        };

        Sanctum::actingAs($this->financeOne);
        $settled = $this->postJson('/api/orders/'.$this->order->order_number.'/payments/manual-settlement', [
            'invoiceNumber' => self::INVOICE_NUMBER,
            'amount' => self::INVOICE_AMOUNT,
            'proofId' => $this->proof->id,
        ])->assertOk();

        $this->assertTrue($this->order->fresh()->isPaid());
        $settled->assertJsonPath('data.status', 'paid')
            ->assertJsonPath('data.confirmationStatus', 'needs_check')
            ->assertJsonPath('data.canRetryConfirmation', false);
        $this->assertSame(1, $this->mailerCallCount);

        // Re-fetching order payment state keeps needs_check and button hidden
        $this->getJson('/api/orders/'.$this->order->order_number.'/payments')
            ->assertOk()
            ->assertJsonPath('data.isPaid', true)
            ->assertJsonPath('data.latest.confirmationStatus', 'needs_check')
            ->assertJsonPath('data.latest.canRetryConfirmation', false);

        // Retry call returns 409 Conflict and triggers 0 additional Mailtrap requests
        $this->postJson('/api/payments/'.$this->payment->id.'/resend-confirmation')->assertConflict();
        $this->assertSame(1, $this->mailerCallCount);
        $this->assertCount(1, $this->sandboxMailbox);

        // Sub-case B: Reset confirmation state to failed, then Mailtrap returns 200 OK with unreadable/missing 'success' result
        $this->payment->forceFill([
            'confirmation_status' => 'failed',
            'confirmation_claimed_at' => null,
            'confirmation_sent_at' => null,
            'confirmation_failed_at' => now()->subMinute(),
        ])->save();

        $this->mailtrapHandler = function ($request) {
            $this->mailerCallCount++;
            $this->sandboxMailbox[] = $request->data();

            return Http::response(['message_ids' => ['sandbox-ambiguous-200']], 200);
        };

        $this->postJson('/api/payments/'.$this->payment->id.'/resend-confirmation')
            ->assertStatus(503);

        $this->getJson('/api/orders/'.$this->order->order_number.'/payments')
            ->assertOk()
            ->assertJsonPath('data.isPaid', true)
            ->assertJsonPath('data.latest.confirmationStatus', 'needs_check')
            ->assertJsonPath('data.latest.canRetryConfirmation', false);

        $this->assertTrue($this->order->fresh()->isPaid());
        $this->assertSame(2, $this->mailerCallCount);

        // Subsequent retry after ambiguous 200 OK is blocked with 409 and sends 0 additional requests
        $this->postJson('/api/payments/'.$this->payment->id.'/resend-confirmation')->assertConflict();
        $this->assertSame(2, $this->mailerCallCount);
    }

    private function fakeMailtrapSandboxSuccess(): void
    {
        $this->mailtrapHandler = function ($request) {
            $this->mailerCallCount++;
            $this->sandboxMailbox[] = $request->data();

            return Http::response(['success' => true, 'message_ids' => ['sandbox-ok']], 200);
        };
    }

    private function fakeMailtrapSandboxPreAcceptFailure(): void
    {
        $this->mailtrapHandler = function () {
            $this->mailerCallCount++;

            return Http::response(['success' => false, 'errors' => ['Invalid recipient email address']], 422);
        };
    }
}
