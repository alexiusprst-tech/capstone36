<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\SalesOrder;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

/**
 * Regression guard for the Dec-2026 audit remediation (Stage 1-4).
 */
class AuditStageRemediationTest extends TestCase
{
    use RefreshDatabase;

    private function makeOrder(Customer $customer, User $creator, string $number, string $status, ?array $invoice = null): SalesOrder
    {
        $order = SalesOrder::create([
            'order_number' => $number,
            'customer_id' => $customer->id,
            'created_by' => $creator->id,
            'status' => $status,
            'version' => 1,
            'details' => ['clientName' => $customer->name, 'projectName' => 'Pengadaan Uji'],
            'items' => [['sku' => 'SKU-RG', 'name' => 'Buku Uji', 'unit' => 'PCS', 'qty' => 1, 'price' => 100000, 'total' => 100000]],
            'subtotal' => 100000,
            'tax' => 11000,
            'grand_total' => 111000,
            'history' => [],
        ]);
        if ($invoice !== null) {
            $order->invoice = $invoice;
            $order->save();
        }

        return $order;
    }

    public function test_api_first_login_gate_blocks_business_endpoints_but_allows_password_change_routes(): void
    {
        $user = User::factory()->create(['role' => 'MARKETING', 'must_change_password' => true]);
        Sanctum::actingAs($user);

        $this->getJson('/api/orders')->assertForbidden();
        $this->getJson('/api/auth/user')->assertOk();
    }

    public function test_public_customer_list_is_available_for_guest_portal(): void
    {
        $customer = Customer::factory()->create(['name' => 'SDN Regresi 01']);

        $this->getJson('/api/public/customers')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonFragment(['id' => $customer->id, 'name' => 'SDN Regresi 01']);
    }

    public function test_marketing_reject_persists_rejected_status_and_reason(): void
    {
        $marketing = User::factory()->create(['role' => 'MARKETING']);
        $customer = Customer::factory()->create();
        $this->makeOrder($customer, $marketing, 'ORD-RG-REJECT', 'Draft');

        Sanctum::actingAs($marketing);
        $this->postJson('/api/orders/ORD-RG-REJECT/reject', ['notes' => 'Dana sekolah belum cair'])->assertOk();

        $order = SalesOrder::where('order_number', 'ORD-RG-REJECT')->firstOrFail();
        $this->assertSame('Ditolak', $order->status);
        $this->assertSame('Dana sekolah belum cair', $order->details['rejectionReason'] ?? null);

        // Rejecting a non-Draft order must fail with conflict.
        $this->postJson('/api/orders/ORD-RG-REJECT/reject')->assertStatus(409);
    }

    public function test_reject_and_remind_endpoints_enforce_roles(): void
    {
        $marketing = User::factory()->create(['role' => 'MARKETING']);
        $finance = User::factory()->create(['role' => 'FINANCE']);
        $customer = Customer::factory()->create();
        $this->makeOrder($customer, $marketing, 'ORD-RG-ROLE', 'Draft');

        Sanctum::actingAs($finance);
        $this->postJson('/api/orders/ORD-RG-ROLE/reject')->assertForbidden();

        Sanctum::actingAs($marketing);
        $this->postJson('/api/orders/ORD-RG-ROLE/remind-marketing')->assertForbidden();
    }

    public function test_finance_payment_reminder_requires_invoice_and_is_recorded(): void
    {
        $marketing = User::factory()->create(['role' => 'MARKETING']);
        $finance = User::factory()->create(['role' => 'FINANCE', 'name' => 'Finance Regresi']);
        $customer = Customer::factory()->create();
        $this->makeOrder($customer, $marketing, 'ORD-RG-NOINV', 'Siap Invoice');
        $this->makeOrder($customer, $marketing, 'ORD-RG-REMIND', 'Menunggu Pembayaran', [
            'invoiceNumber' => 'INV-RG-REMIND',
            'orderNumber' => 'ORD-RG-REMIND',
            'totalAmount' => 111000,
            'invoiceDate' => '2026-12-01',
            'dueDate' => '2026-12-15',
            'status' => 'Belum Dibayar',
        ]);

        Sanctum::actingAs($finance);
        $this->postJson('/api/orders/ORD-RG-NOINV/remind-marketing')->assertStatus(409);
        $this->postJson('/api/orders/ORD-RG-REMIND/remind-marketing')->assertOk();

        $order = SalesOrder::where('order_number', 'ORD-RG-REMIND')->firstOrFail();
        $this->assertSame('Finance Regresi', $order->details['lastPaymentReminderBy'] ?? null);
        $this->assertNotEmpty($order->details['lastPaymentReminderAt'] ?? null);
    }

    public function test_customer_lookup_rejects_numeric_prefix_coercion(): void
    {
        $marketing = User::factory()->create(['role' => 'MARKETING']);
        $customer = Customer::factory()->create();
        Sanctum::actingAs($marketing);

        $this->getJson('/api/customers/'.$customer->id)->assertOk();
        $this->getJson('/api/customers/'.$customer->id.'ABC')->assertNotFound();
    }
}
