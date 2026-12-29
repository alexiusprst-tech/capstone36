<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InvoiceDelivery;
use App\Models\InvoicePayment;
use App\Models\InvoicePaymentProof;
use App\Models\SalesOrder;
use App\Models\User;
use App\Services\InvoiceEmailSender;
use App\Services\InvoicePaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

class InvoicePaymentProofTest extends TestCase
{
    use RefreshDatabase;

    private User $finance;

    private SalesOrder $order;

    private InvoicePayment $payment;

    private InvoicePaymentService $service;

    protected function setUp(): void
    {
        parent::setUp();
        config(['services.midtrans.manual_demo' => true, 'services.midtrans.is_production' => false]);
        Storage::fake('local');
        Http::preventStrayRequests();
        $this->finance = User::factory()->create(['role' => 'FINANCE']);
        $this->order = SalesOrder::forceCreate([
            'order_number' => 'ORD-SEKOLAH-B', 'customer_id' => Customer::factory()->create()->id,
            'created_by' => $this->finance->id, 'status' => 'Menunggu Pembayaran',
            'details' => [], 'items' => [], 'history' => [],
            'subtotal' => 5000000, 'tax' => 550000, 'grand_total' => 5550000,
            'invoice' => ['invoiceNumber' => 'INV-SEKOLAH-B', 'totalAmount' => 5550000, 'remainingAmount' => 5550000],
        ]);
        $this->payment = InvoicePayment::create([
            'sales_order_id' => $this->order->id, 'customer_id' => $this->order->customer_id,
            'invoice_number' => 'INV-SEKOLAH-B', 'provider' => 'midtrans', 'provider_order_id' => 'SIM-ORDER-TEST',
            'amount' => 5550000, 'currency' => 'IDR', 'status' => 'pending', 'requires_manual_review' => true,
            'va_number' => '123456789', 'payment_method' => 'Virtual Account', 'payment_channel' => 'bca',
            'expires_at' => now()->addHour(),
        ]);
        $this->service = app(InvoicePaymentService::class);
    }

    private function receipt(): UploadedFile
    {
        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jWioAAAAASUVORK5CYII=');

        return UploadedFile::fake()->createWithContent('bukti-sekolah.png', $png);
    }

    public function test_rejected_proof_can_be_resubmitted_and_approved_once_even_after_instruction_expiry(): void
    {
        Sanctum::actingAs($this->finance);
        $url = '/api/orders/'.$this->order->order_number.'/payments';
        $body = ['invoiceNumber' => 'INV-SEKOLAH-B', 'amount' => 5550000];
        $this->postJson($url.'/manual-settlement', $body)->assertUnprocessable();

        $first = $this->service->submitProof($this->order, $this->payment->id, $this->receipt());
        $again = $this->service->submitProof($this->order, $this->payment->id, $this->receipt());
        $this->assertEquals($first->id, $again->id);
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $this->getJson('/api/payments')->assertOk()->assertJsonPath('data.0.proofStatus', 'pending');
        $this->getJson($url)->assertOk()->assertJsonPath('data.proof.paymentId', $this->payment->id);
        $fileUrl = $url.'/proofs/'.$first->id.'/file';
        $this->get($fileUrl)->assertOk()->assertHeader('Content-Type', 'image/png');
        Sanctum::actingAs(User::factory()->create(['role' => 'MARKETING']));
        $this->get($fileUrl)->assertForbidden();
        $this->postJson($url.'/manual-settlement', [...$body, 'proofId' => $first->id])->assertForbidden();
        Sanctum::actingAs($this->finance);
        $reject = $url.'/proofs/'.$first->id.'/reject';
        $this->postJson($reject, [])->assertUnprocessable();
        $this->postJson($reject, ['reason' => 'Nominal belum terlihat'])->assertOk()->assertJsonPath('data.status', 'rejected');
        $this->postJson($url.'/manual-settlement', [...$body, 'proofId' => $first->id])->assertConflict();
        $this->assertFalse($this->order->fresh()->isPaid());

        $second = $this->service->submitProof($this->order, $this->payment->id, $this->receipt());
        $this->assertNotEquals($first->id, $second->id);
        $this->travel(2)->hours();
        $this->getJson('/api/payments')->assertOk();
        $accept = [...$body, 'proofId' => $second->id];
        $this->postJson($url.'/manual-settlement', $accept)->assertOk()->assertJsonPath('data.id', $this->payment->id);
        $version = $this->order->fresh()->version;
        $this->postJson($url.'/manual-settlement', $accept)->assertOk();
        $this->postJson($url.'/proofs/'.$second->id.'/reject', ['reason' => 'Salah klik'])->assertConflict();
        $this->assertSame($version, $this->order->fresh()->version);
        $this->assertSame($this->finance->id, $second->fresh()->reviewed_by);
        $this->assertSame(0, $this->order->fresh()->invoice['remainingAmount']);
        $this->assertSame('Virtual Account', $this->order->fresh()->invoice['paidMethod']);
        $this->assertDatabaseCount('invoice_payments', 1);
        $this->assertDatabaseCount('invoice_payment_proofs', 2);
    }

    public function test_mismatched_file_content_is_rejected_without_storing_a_receipt(): void
    {
        try {
            $this->service->submitProof($this->order, $this->payment->id, UploadedFile::fake()->createWithContent('bukti.png', 'file bukan gambar'));
            $this->fail('Invalid file accepted.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('proof', $e->errors());
        }
        $this->assertSame(0, InvoicePaymentProof::count());
        $this->assertEmpty(Storage::disk('local')->allFiles());
    }

    public function test_sync_cannot_bypass_manual_review_after_demo_is_disabled(): void
    {
        config(['services.midtrans.manual_demo' => false]);
        try {
            $this->service->syncStatus($this->payment);
            $this->fail('Gateway sync bypassed manual review.');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame(409, $e->getStatusCode());
        }
        $this->assertFalse($this->order->fresh()->isPaid());
    }

    public function test_customer_can_upload_and_preview_proof_directly_from_public_portal_after_invoice_delivery(): void
    {
        $portalUrl = '/api/public/orders/'.$this->order->order_number;

        $this->post($portalUrl.'/proof', [
            'payment_id' => $this->payment->id,
            'proof' => $this->receipt(),
        ], ['Accept' => 'application/json'])->assertConflict();
        $this->get($portalUrl.'/proof-file')->assertNotFound();

        $token = str_repeat('a', 64);
        $customer = Customer::findOrFail($this->order->customer_id);
        $customer->update(['email' => 'bendahara@sekolah.sch.id']);
        InvoiceDelivery::forceCreate([
            'sales_order_id' => $this->order->id,
            'customer_id' => $customer->id,
            'requested_by' => $this->finance->id,
            'invoice_number' => 'INV-SEKOLAH-B',
            'recipient' => InvoiceEmailSender::recipientFor($customer->email),
            'default_recipient' => InvoiceEmailSender::usesDefaultRecipient(),
            'channel' => 'email',
            'token_hash' => hash('sha256', $token),
            'status' => 'sent',
            'expires_at' => now()->addDays(7),
        ]);

        $customerHeaders = ['X-Customer-Access-Token' => $token, 'Accept' => 'application/json'];

        $this->getJson($portalUrl, $customerHeaders)
            ->assertOk()
            ->assertJsonPath('data.payment.id', $this->payment->id)
            ->assertJsonPath('data.proof', null);

        $upload = $this->post($portalUrl.'/proof', [
            'payment_id' => $this->payment->id,
            'proof' => $this->receipt(),
        ], $customerHeaders)
            ->assertCreated()
            ->assertJsonPath('data.proof.status', 'pending')
            ->assertJsonPath('data.invoice.proofStatus', 'pending');

        $firstProofId = $upload->json('data.proof.id');
        $proofImageUrl = (string) $upload->json('data.proof.imageUrl');
        $this->assertStringContainsString('/api/public/orders/ORD-SEKOLAH-B/proof-file?v='.$firstProofId, $proofImageUrl);

        $this->get($proofImageUrl)
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff');

        Sanctum::actingAs($this->finance);
        $this->postJson('/api/orders/'.$this->order->order_number.'/payments/proofs/'.$firstProofId.'/reject', [
            'reason' => 'Tangkapan layar terpotong',
        ])->assertOk();

        $this->getJson($portalUrl, $customerHeaders)
            ->assertOk()
            ->assertJsonPath('data.proof.status', 'rejected')
            ->assertJsonPath('data.proof.reason', 'Tangkapan layar terpotong');

        $secondUpload = $this->post($portalUrl.'/proof', [
            'payment_id' => $this->payment->id,
            'proof' => $this->receipt(),
        ], $customerHeaders)
            ->assertCreated()
            ->assertJsonPath('data.proof.status', 'pending');

        $secondProofId = $secondUpload->json('data.proof.id');
        $this->assertNotSame($firstProofId, $secondProofId);

        $this->postJson('/api/orders/'.$this->order->order_number.'/payments/manual-settlement', [
            'invoiceNumber' => 'INV-SEKOLAH-B',
            'amount' => 5550000,
            'proofId' => $secondProofId,
        ])->assertOk();

        config(['services.midtrans.manual_demo' => false]);
        $paidLookup = $this->getJson($portalUrl, $customerHeaders)
            ->assertOk()
            ->assertJsonPath('data.invoice.isPaid', true)
            ->assertJsonPath('data.proof.status', 'approved');
        $this->get((string) $paidLookup->json('data.proof.imageUrl'))->assertOk()->assertHeader('Content-Type', 'image/png');
    }

    public function test_customer_invoice_email_link_renders_and_streams_uploaded_proof_image(): void
    {
        $token = str_repeat('b', 64);
        $customer = Customer::findOrFail($this->order->customer_id);
        $customer->update(['email' => 'kepsek@sekolah.sch.id']);
        InvoiceDelivery::forceCreate([
            'sales_order_id' => $this->order->id,
            'customer_id' => $customer->id,
            'requested_by' => $this->finance->id,
            'invoice_number' => 'INV-SEKOLAH-B',
            'recipient' => InvoiceEmailSender::recipientFor($customer->email),
            'default_recipient' => InvoiceEmailSender::usesDefaultRecipient(),
            'channel' => 'email',
            'token_hash' => hash('sha256', $token),
            'status' => 'sent',
            'expires_at' => now()->addDays(7),
        ]);

        $link = '/invoice-access/'.$token;
        $this->get($link.'/proof-file')->assertNotFound();

        $this->post($link.'/proof', [
            'payment_id' => $this->payment->id,
            'proof' => $this->receipt(),
        ])->assertRedirect();

        $this->get($link)
            ->assertOk()
            ->assertSee('/invoice-access/'.$token.'/proof-file', false)
            ->assertSee('Bukti pembayaran yang diunggah');

        $this->get($link.'/proof-file')
            ->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Referrer-Policy', 'no-referrer');
    }
}
