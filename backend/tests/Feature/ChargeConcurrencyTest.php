<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InvoicePayment;
use App\Models\SalesOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChargeConcurrencyTest extends TestCase
{
    use RefreshDatabase;

    public function test_overlapping_and_retried_requests_preserve_one_provider_reference(): void
    {
        config(['services.midtrans.is_production' => false, 'services.midtrans.server_key' => 'SB-Mid-server-TESTKEY123']);
        $finance = User::factory()->create(['role' => 'FINANCE']);
        Sanctum::actingAs($finance);
        $school = Customer::factory()->create();
        $order = SalesOrder::create(['order_number' => 'ORD-QA-BNI', 'created_by' => $finance->id, 'customer_id' => $school->id,
            'details' => ['clientName' => $school->name], 'items' => [], 'subtotal' => 100000, 'tax' => 0, 'grand_total' => 100000, 'history' => []]);
        $order->forceFill(['status' => 'Menunggu Pembayaran', 'invoice' => ['invoiceNumber' => 'INV-QA-BNI', 'totalAmount' => 100000]])->save();
        $route = '/api/orders/'.$order->order_number.'/payments/instruction';
        $body = ['method' => 'Virtual Account', 'bank' => 'bni'];
        $providerIds = [];
        $statusLookups = 0;
        Http::preventStrayRequests();
        Http::fake(function (Request $request) use ($route, $body, &$providerIds, &$statusLookups) {
            if ($request->method() === 'GET') {
                $statusLookups++;

                return Http::response(['status_code' => '404'], 404);
            }
            $providerIds[] = $request['transaction_details']['order_id'];
            if (count($providerIds) === 1) {
                $this->postJson($route, $body)->assertConflict();

                return Http::response([], 503);
            }

            return Http::response(['order_id' => end($providerIds), 'transaction_status' => 'pending',
                'status_code' => '201', 'transaction_id' => 'bni-test-id', 'gross_amount' => '100000.00',
                'va_numbers' => [['bank' => 'bni', 'va_number' => '88001122']]]);
        });
        $this->postJson($route, $body)->assertStatus(503);
        $this->postJson($route, $body)->assertCreated();
        $this->postJson($route, [...$body, 'force_new' => true])->assertConflict();
        $this->postJson($route, $body)->assertCreated();
        $this->assertCount(2, $providerIds);
        $this->assertSame($providerIds[0], $providerIds[1]);
        $this->assertSame(1, $statusLookups);
        $this->assertSame('88001122', InvoicePayment::sole()->va_number);
    }
}
