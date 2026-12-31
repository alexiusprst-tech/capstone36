<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class SystemRevisionR1ToR10Test extends TestCase
{
    use RefreshDatabase;

    private function role(string $role): User
    {
        $user = User::factory()->create(['role' => $role]);
        Sanctum::actingAs($user);

        return $user;
    }

    public function test_r2_orders_at_or_above_five_million_require_director_while_under_five_million_go_straight_to_finance(): void
    {
        $this->role('MARKETING');
        $customer = Customer::factory()->create(['name' => 'SMPN 111 Jakarta']);
        Product::create(['sku' => 'REV-SKU-SMALL', 'name' => 'Kertas HVS A4', 'category' => 'ATK', 'unit' => 'RIM', 'stock' => 20, 'sell_price' => 50000]);
        Product::create(['sku' => 'REV-SKU-5M', 'name' => 'Paket Perangkat Tepat 5 Juta', 'category' => 'Elektronik', 'unit' => 'UNIT', 'stock' => 10, 'sell_price' => 4504504.50]);

        // 1. Order < Rp 5.000.000 (Rp 111.000) bypasses Director -> straight to Siap Invoice at Finance.
        $small = $this->putJson('/api/orders/ORD-REV-UNDER5M', [
            'version' => 0,
            'details' => ['clientId' => $customer->id, 'clientName' => $customer->name, 'projectName' => 'Pengadaan ATK Ringan'],
            'items' => [['sku' => 'REV-SKU-SMALL', 'name' => 'Kertas HVS A4', 'unit' => 'RIM', 'qty' => 2, 'price' => 50000]],
        ])->assertOk()->json('data');

        $this->postJson('/api/orders/ORD-REV-UNDER5M/submit', ['version' => $small['version']])
            ->assertOk()
            ->assertJsonPath('data.status', 'Siap Invoice');

        $this->role('FINANCE');
        $this->postJson('/api/orders/ORD-REV-UNDER5M/invoice', [
            'invoiceDate' => '2026-12-10',
            'dueDate' => '2026-12-17',
            'paymentType' => 'Penuh',
        ])->assertOk()->assertJsonPath('data.status', 'Menunggu Pembayaran');

        // 2. Order >= Rp 5.000.000 (exact Rp 5.000.000) MUST go to Menunggu Verifikasi & block Finance until Director approves.
        $this->role('MARKETING');
        $saved = $this->putJson('/api/orders/ORD-REV-R2', [
            'version' => 0,
            'details' => ['clientId' => $customer->id, 'clientName' => $customer->name, 'projectName' => 'Pengadaan Tepat 5 Juta'],
            'items' => [['sku' => 'REV-SKU-5M', 'name' => 'Paket Perangkat Tepat 5 Juta', 'unit' => 'UNIT', 'qty' => 1, 'price' => 4504504.50]],
        ])->assertOk()->json('data');
        $this->assertSame(5000000, $saved['grandTotal']);

        $this->postJson('/api/orders/ORD-REV-R2/submit', ['version' => $saved['version']])
            ->assertOk()
            ->assertJsonPath('data.status', 'Menunggu Verifikasi');

        // Finance is strictly blocked from issuing invoice before Director approval.
        $this->role('FINANCE');
        $this->postJson('/api/orders/ORD-REV-R2/invoice', [
            'invoiceDate' => '2026-12-10',
            'dueDate' => '2026-12-17',
            'paymentType' => 'Penuh',
        ])->assertConflict();

        // Director approves -> Finance can now issue invoice.
        $this->role('DIREKTUR');
        $this->postJson('/api/orders/ORD-REV-R2/approve', ['notes' => 'Disetujui Direktur'])
            ->assertOk()
            ->assertJsonPath('data.status', 'Siap Invoice');

        $this->role('FINANCE');
        $this->postJson('/api/orders/ORD-REV-R2/invoice', [
            'invoiceDate' => '2026-12-10',
            'dueDate' => '2026-12-17',
            'paymentType' => 'Penuh',
        ])->assertOk()->assertJsonPath('data.status', 'Menunggu Pembayaran');
    }

    public function test_r3_non_catalog_custom_items_are_rejected_in_marketing_and_public_portal(): void
    {
        User::factory()->create(['role' => 'MARKETING']);
        $customer = Customer::factory()->create(['name' => 'SMPN 222 Jakarta']);
        Product::create(['sku' => 'CAT-001', 'name' => 'Spidol Papan', 'category' => 'ATK', 'unit' => 'PCS', 'stock' => 10]);

        // Public portal rejects missing/non-catalog SKU.
        $this->postJson('/api/public/orders', [
            'clientId' => $customer->id,
            'contactPerson' => 'Pak Ahmad',
            'phone' => '081234567890',
            'email' => 'ahmad@smpn222.test',
            'projectName' => 'Pengadaan Custom',
            'items' => [['sku' => 'CST-9999', 'name' => 'Barang Custom', 'unit' => 'Unit', 'qty' => 1, 'price' => 100000]],
        ])->assertUnprocessable();

        // Marketing rejects non-catalog SKU.
        $this->role('MARKETING');
        $this->putJson('/api/orders/ORD-REV-R3', [
            'version' => 0,
            'details' => ['clientId' => $customer->id, 'clientName' => $customer->name, 'projectName' => 'Order Non Katalog'],
            'items' => [['sku' => 'CUSTOM-SKU', 'name' => 'Custom Item', 'unit' => 'UNIT', 'qty' => 1, 'price' => 100000]],
        ])->assertUnprocessable();
    }

    public function test_r5_marketing_edit_order_only_updates_qty_and_locks_customer_details_and_price(): void
    {
        $this->role('MARKETING');
        $customerA = Customer::factory()->create(['name' => 'SMPN A']);
        $customerB = Customer::factory()->create(['name' => 'SMPN B']);
        Product::create(['sku' => 'R5-SKU-A', 'name' => 'Kursi Siswa', 'category' => 'Mebel', 'unit' => 'UNIT', 'stock' => 50, 'sell_price' => 100000]);
        Product::create(['sku' => 'R5-SKU-B', 'name' => 'Meja Siswa', 'category' => 'Mebel', 'unit' => 'UNIT', 'stock' => 50, 'sell_price' => 200000]);

        $created = $this->putJson('/api/orders/ORD-REV-R5', [
            'version' => 0,
            'details' => ['clientId' => $customerA->id, 'clientName' => $customerA->name, 'projectName' => 'Proyek Awal'],
            'items' => [['sku' => 'R5-SKU-A', 'name' => 'Kursi Siswa', 'unit' => 'UNIT', 'qty' => 2, 'price' => 100000]],
        ])->assertOk()->json('data');

        // Attempt to change customer, project name, unit price, and qty -> ONLY qty updates; customer/project/price stay locked.
        $edited = $this->putJson('/api/orders/ORD-REV-R5', [
            'version' => $created['version'],
            'details' => ['clientId' => $customerB->id, 'clientName' => $customerB->name, 'projectName' => 'Proyek Diubah'],
            'items' => [['sku' => 'R5-SKU-A', 'name' => 'Nama Diubah', 'unit' => 'UNIT', 'qty' => 5, 'price' => 999999]],
        ])->assertOk()->json('data');

        $this->assertSame($customerA->id, $edited['clientId']);
        $this->assertSame('SMPN A', $edited['clientName']);
        $this->assertSame('Proyek Awal', $edited['projectName']);
        $this->assertSame(5, $edited['items'][0]['qty']);
        $this->assertEquals(100000, $edited['items'][0]['price']);
        $this->assertSame('Kursi Siswa', $edited['items'][0]['name']);

        // Attempt to add/swap items on edit -> rejected with 422.
        $this->putJson('/api/orders/ORD-REV-R5', [
            'version' => $edited['version'],
            'details' => ['clientId' => $customerA->id, 'clientName' => $customerA->name, 'projectName' => 'Proyek Awal'],
            'items' => [
                ['sku' => 'R5-SKU-A', 'name' => 'Kursi Siswa', 'unit' => 'UNIT', 'qty' => 5, 'price' => 100000],
                ['sku' => 'R5-SKU-B', 'name' => 'Meja Siswa', 'unit' => 'UNIT', 'qty' => 1, 'price' => 200000],
            ],
        ])->assertUnprocessable();
    }

    public function test_r6_r7_shortage_order_goes_marketing_to_warehouse_auto_procurement_then_wh_acc_then_director(): void
    {
        $this->role('MARKETING');
        $customer = Customer::factory()->create(['name' => 'SMKN 10 Jakarta']);
        $product = Product::create(['sku' => 'R6-PROJ', 'name' => 'Proyektor LCD', 'category' => 'Elektronik', 'unit' => 'UNIT', 'stock' => 2, 'hpp' => 3000000, 'sell_price' => 4000000]);
        $supplier = Supplier::create(['code' => 'SUP-R7', 'name' => 'PT Distributor Proyektor', 'is_active' => true]);

        $created = $this->putJson('/api/orders/ORD-REV-R6', [
            'version' => 0,
            'details' => ['clientId' => $customer->id, 'clientName' => $customer->name, 'projectName' => 'Pengadaan Proyektor'],
            'items' => [['sku' => 'R6-PROJ', 'name' => 'Proyektor LCD', 'unit' => 'UNIT', 'qty' => 5, 'price' => 4000000]],
        ])->assertOk()->json('data');

        $this->assertSame(3, $created['stockReadiness']['items'][0]['shortage']);
        $this->assertSame(3, $created['stockReadiness']['items'][0]['unrequestedShortage']);

        // Marketing requests Warehouse fulfillment (R6).
        $requested = $this->postJson('/api/orders/ORD-REV-R6/request-warehouse')
            ->assertOk()
            ->json('data');
        $this->assertNotNull($requested['warehouseRequestedAt']);
        $this->assertNull($requested['warehouseApprovedAt']);

        // Warehouse cannot ACC while shortage > 0.
        $this->role('WAREHOUSE');
        $this->postJson('/api/warehouse/orders/ORD-REV-R6/approve-stock')->assertUnprocessable();

        // Warehouse creates auto-filled shortage procurement (R7) for exact shortage qty = 3 with Transfer default.
        $mr = $this->postJson('/api/warehouse/requests', [
            'sales_order_id' => $requested['serverId'],
            'order_number' => 'ORD-REV-R6',
            'purpose' => 'Pemenuhan kekurangan stok pesanan ORD-REV-R6',
            'procurement_draft' => [
                'transaction_date' => '2026-12-10',
                'supplier_id' => $supplier->id,
                'payment_method' => 'Transfer',
                'discount' => 0,
            ],
            'items' => [['sku' => 'R6-PROJ', 'qty' => 3, 'est_price' => 3000000]],
        ])->assertCreated()->json('data');
        $this->assertSame('Transfer', $mr['procurement_draft']['payment_method']);

        // Simulate stock replenishment arrival (stock += 3 -> total 5).
        $product->update(['stock' => 5]);

        // Even when stock is now 5, Marketing CANNOT submit to Director until Warehouse clicks ACC Stok Siap (D1).
        $this->role('MARKETING');
        $orderModel = SalesOrder::where('order_number', 'ORD-REV-R6')->firstOrFail();
        $this->postJson('/api/orders/ORD-REV-R6/submit', ['version' => $orderModel->version])
            ->assertConflict();

        // Warehouse approves stock readiness (ACC Stok Siap).
        $this->role('WAREHOUSE');
        $approved = $this->postJson('/api/warehouse/orders/ORD-REV-R6/approve-stock')
            ->assertOk()
            ->json('data');
        $this->assertNotNull($approved['warehouseApprovedAt']);

        // Now Marketing can submit to Director!
        $this->role('MARKETING');
        $this->postJson('/api/orders/ORD-REV-R6/submit', ['version' => $approved['version']])
            ->assertOk()
            ->assertJsonPath('data.status', 'Menunggu Verifikasi');
    }

    public function test_r9_director_only_uses_three_main_routes_and_redirects_legacy_monitoring_reports(): void
    {
        $director = User::factory()->create(['role' => 'DIREKTUR']);
        $this->actingAs($director)->get('/director/dashboard')->assertOk();
        $this->actingAs($director)->get('/director/verification')->assertOk();
        $this->actingAs($director)->get('/director/accounts')->assertOk();
        $this->actingAs($director)->get('/director/monitoring')->assertRedirect('/director/dashboard');
        $this->actingAs($director)->get('/director/reports')->assertRedirect('/director/dashboard');
    }
}
