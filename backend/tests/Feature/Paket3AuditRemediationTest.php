<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InvoicePayment;
use App\Models\SalesOrder;
use App\Models\SpjDocument;
use App\Models\SpjProject;
use App\Models\User;
use App\Services\InvoiceEmailSender;
use App\Services\SpjService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Tests\TestCase;

class Paket3AuditRemediationTest extends TestCase
{
    use RefreshDatabase;

    public function test_aud009_portal_404_lookup_uses_bounded_queries_without_full_table_scan(): void
    {
        $customer = Customer::factory()->create();
        $marketing = User::factory()->create(['role' => 'MARKETING']);

        for ($i = 1; $i <= 5; $i++) {
            SalesOrder::create([
                'order_number' => "ORD-SCAN-00{$i}",
                'customer_id' => $customer->id,
                'created_by' => $marketing->id,
                'status' => 'Draft',
                'version' => 1,
                'details' => ['projectId' => "PRJ-SCAN-00{$i}", 'clientName' => $customer->name, 'projectName' => "Proyek {$i}"],
                'items' => [['sku' => 'SKU-1', 'name' => 'Item', 'unit' => 'PCS', 'qty' => 1, 'price' => 1000, 'total' => 1000]],
                'subtotal' => 1000,
                'tax' => 110,
                'grand_total' => 1110,
                'history' => [],
            ]);
        }

        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->getJson('/api/public/orders/ORD-NONEXISTENT-999')->assertNotFound();
        $queries = DB::getQueryLog();
        DB::disableQueryLog();

        $this->assertLessThanOrEqual(5, count($queries), '404 lookup should execute bounded indexed/SQL queries only.');
        foreach ($queries as $q) {
            $sql = strtolower($q['query']);
            $this->assertFalse(
                str_contains($sql, 'from "sales_orders" order by "id" desc') && ! str_contains($sql, 'where'),
                'Full table scan on sales_orders detected: '.$q['query']
            );
            $this->assertFalse(
                str_contains($sql, 'from "spj_projects" order by "id" desc') && ! str_contains($sql, 'where'),
                'Full table scan on spj_projects detected: '.$q['query']
            );
        }
    }

    public function test_aud013_spj_document_defaults_use_business_timezone_wib_at_midnight_boundary(): void
    {
        // 2026-11-27 17:30:00 UTC === 2026-11-28 00:30:00 Asia/Jakarta (WIB)
        Carbon::setTestNow(Carbon::create(2026, 11, 27, 17, 30, 0, 'UTC'));
        try {
            $project = SpjProject::create([
                'project_id' => 'PRJ-WIB-TEST',
                'project_name' => 'Uji Batas Tanggal WIB',
                'customer_name' => 'SDN WIB',
                'status' => 'DIPROSES',
            ]);
            SpjDocument::create([
                'project_id' => 'PRJ-WIB-TEST',
                'doc_key' => 'spph',
                'doc_order' => 3,
                'doc_name' => 'SPPH',
                'doc_category' => 'PENGADAAN',
                'status' => 'DRAFT',
            ]);

            $doc = app(SpjService::class)->uploadExternalDocument(
                $project,
                'spph',
                UploadedFile::fake()->create('spph.pdf', 10, 'application/pdf'),
                ['notes' => 'Uploaded at 00:30 WIB']
            );

            $this->assertSame('28/11/2026', $doc->doc_date, 'External doc_date must use Asia/Jakarta WIB date, not UTC.');
        } finally {
            Carbon::setTestNow();
        }
    }

    public function test_aud010_request_id_health_check_and_sanitized_email_failure_logging(): void
    {
        $res = $this->get('/up')->assertOk();
        $this->assertNotEmpty($res->headers->get('X-Request-Id'));

        config([
            'mail.invoice_mailer' => 'mailtrap_demo',
            'services.mailtrap_demo.token' => 'secret-mailtrap-token-xyz',
            'services.mailtrap_demo.recipient' => 'secret.customer@school.test',
        ]);

        Http::fake([
            'https://send.api.mailtrap.io/*' => Http::response(['success' => false, 'errors' => ['rejected']], 400),
        ]);

        $warnings = [];
        Log::listen(function ($event) use (&$warnings) {
            if ($event->level === 'warning') {
                $warnings[] = ['message' => $event->message, 'context' => $event->context];
            }
        });

        $customer = Customer::factory()->create();
        $marketing = User::factory()->create(['role' => 'MARKETING']);
        $order = SalesOrder::create([
            'order_number' => 'ORD-AUD010-LOG',
            'customer_id' => $customer->id,
            'created_by' => $marketing->id,
            'status' => 'Selesai',
            'version' => 1,
            'details' => ['clientName' => $customer->name, 'projectName' => 'Log Uji'],
            'items' => [['sku' => 'SKU-1', 'name' => 'Item', 'unit' => 'PCS', 'qty' => 1, 'price' => 10000, 'total' => 10000]],
            'subtotal' => 10000,
            'tax' => 1100,
            'grand_total' => 11100,
            'history' => [],
        ]);
        $payment = InvoicePayment::create([
            'sales_order_id' => $order->id,
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-AUD010-1',
            'provider' => 'midtrans',
            'provider_order_id' => 'ORD-AUD010-MID',
            'payment_method' => 'Virtual Account',
            'payment_channel' => 'bca',
            'amount' => 11100,
            'currency' => 'IDR',
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        $outcome = app(InvoiceEmailSender::class)->deliverPaymentConfirmation($payment, 'secret.customer@school.test');
        $this->assertSame('failed', $outcome['outcome']);
        $this->assertNotEmpty($warnings, 'Email delivery failure must emit a sanitized warning log.');

        $serialized = json_encode($warnings);
        $this->assertStringNotContainsString('secret-mailtrap-token-xyz', (string) $serialized);
        $this->assertStringNotContainsString('secret.customer@school.test', (string) $serialized);
    }

    public function test_aud011_security_headers_and_named_rate_limiters_are_configured(): void
    {
        $res = $this->getJson('/api/regions')->assertOk();
        $this->assertSame('SAMEORIGIN', $res->headers->get('X-Frame-Options'));
        $this->assertSame('nosniff', $res->headers->get('X-Content-Type-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $res->headers->get('Referrer-Policy'));
        $this->assertNotEmpty($res->headers->get('Permissions-Policy'));
        $this->assertNotEmpty($res->headers->get('Content-Security-Policy'));

        foreach (['portal-catalog', 'portal-order-lookup', 'portal-payment', 'heavy-document-ops'] as $limiter) {
            $this->assertNotNull(RateLimiter::limiter($limiter), "Named rate limiter '{$limiter}' must be registered.");
        }
    }
}
