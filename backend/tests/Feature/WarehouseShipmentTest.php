<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InvoicePayment;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SpjProject;
use App\Models\User;
use App\Services\InventoryTransaction;
use App\Services\SalesOrderInventory;
use App\Services\SpjService;
use Database\Seeders\SpjProjectSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class WarehouseShipmentTest extends TestCase
{
    use RefreshDatabase;

    private string $spjStorageRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->spjStorageRoot = storage_path('framework/testing/spj-shipment-'.Str::uuid());
        config(['spj.storage_root' => $this->spjStorageRoot]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->spjStorageRoot);
        parent::tearDown();
    }

    private function createPaidOrderWithSpj(
        string $sku = 'ATK-SHIP-01',
        int $stock = 10,
        int $qty = 3,
        int $price = 500000,
        string $projectCode = 'PR00001'
    ): array {
        $this->seed(SpjProjectSeeder::class);
        $admin = User::factory()->create(['role' => 'ADMINISTRASI']);
        $warehouse = User::factory()->create(['role' => 'WAREHOUSE']);

        $product = Product::query()->firstOrCreate(
            ['sku' => $sku],
            [
                'name' => 'Printer Sekolah Dasar',
                'category' => 'Elektronik',
                'unit' => 'UNIT',
                'stock' => $stock,
                'min_stock' => 2,
                'sell_price' => $price,
                'hpp' => 400000,
                'status' => Product::stockStatus($stock, 2),
            ]
        );

        $project = SpjProject::where('project_id', $projectCode)->firstOrFail();
        $customer = Customer::factory()->create([
            'name' => $project->customer_name,
            'address' => 'Jl. Pendidikan No. 45, Jakarta Timur',
        ]);

        $amount = $qty * $price;
        $orderNumber = 'ORD-2026-014';
        if (SalesOrder::where('order_number', $orderNumber)->exists()) {
            $orderNumber = 'ORD-'.$project->project_id;
        }
        $invoiceNumber = 'INV-'.$orderNumber;

        $orderItems = [[
            'sku' => $product->sku,
            'name' => $product->name,
            'unit' => $product->unit,
            'qty' => $qty,
            'price' => $price,
            'total' => $amount,
        ]];

        $spjItems = [[
            'code' => $product->sku,
            'item_name' => $product->name,
            'quantity' => $qty,
            'unit' => $product->unit,
            'price' => $price,
        ]];

        $order = new SalesOrder([
            'order_number' => $orderNumber,
            'created_by' => $admin->id,
            'customer_id' => $customer->id,
            'details' => [
                'projectId' => $project->project_id,
                'projectName' => $project->project_name,
                'clientName' => $customer->name,
                'customerProfile' => [
                    'address' => $customer->address,
                    'phone' => '021-88997766',
                ],
            ],
            'items' => $orderItems,
            'subtotal' => $amount,
            'tax' => 0,
            'grand_total' => $amount,
            'history' => [],
        ]);
        $order->forceFill([
            'submitted_at' => now(),
            'approved_by' => $admin->id,
            'approved_at' => now(),
            'status' => 'Lunas',
            'invoice' => [
                'invoiceNumber' => $invoiceNumber,
                'clientName' => $customer->name,
                'projectName' => $project->project_name,
                'items' => $orderItems,
                'subtotal' => $amount,
                'tax' => 0,
                'status' => 'Lunas',
                'totalAmount' => $amount,
                'paidAmount' => $amount,
                'remainingAmount' => 0,
                'paidAt' => now()->format('Y-m-d'),
            ],
        ])->save();

        InventoryTransaction::run(fn () => app(SalesOrderInventory::class)->allocate($order));

        InvoicePayment::create([
            'sales_order_id' => $order->id,
            'customer_id' => $customer->id,
            'invoice_number' => $invoiceNumber,
            'provider_order_id' => 'MID-'.$orderNumber,
            'provider' => 'midtrans',
            'requires_manual_review' => false,
            'payment_method' => 'QRIS',
            'payment_channel' => 'qris',
            'currency' => 'IDR',
            'status' => 'paid',
            'amount' => $amount,
            'verified_at' => now(),
            'paid_at' => now(),
        ]);

        $project->update([
            'project_value' => $amount,
            'invoice_value' => $amount,
            'invoice_paid' => $amount,
            'finance_status' => 'LUNAS',
            'warehouse_status' => 'PENDING',
            'warehouse_data' => [],
            'items' => $spjItems,
            'metadata' => [
                ...($project->metadata ?? []),
                'source_order_number' => $orderNumber,
                'customer_address' => $customer->address,
            ],
        ]);
        $project->documents()->update(['file_path' => null, 'status' => 'DRAFT', 'form_data' => null]);

        return compact('admin', 'warehouse', 'product', 'customer', 'order', 'project');
    }

    private function generatePreDispatchSpj(
        SpjProject $project,
        User $admin,
        string $sjNumber = '015/SJ-AAJ/XI/2026',
        string $sjDriver = 'Pak Hendra Wijaya'
    ): void {
        Sanctum::actingAs($admin);
        $url = '/api/spj/projects/'.$project->project_id;
        foreach (['spk', 'faktur', 'kuitansi'] as $docKey) {
            $this->postJson($url.'/documents/'.$docKey.'/generate')->assertOk();
        }
        $this->putJson($url.'/documents/surat_jalan', [
            'doc_number' => $sjNumber,
            'form_data' => [
                'doc_number' => $sjNumber,
                'nama_supir' => $sjDriver,
            ],
        ])->assertOk();
        $this->postJson($url.'/documents/surat_jalan/generate')->assertOk();
    }

    public function test_queue_exposes_default_internal_courier_spj_driver_and_order_number_as_resi(): void
    {
        ['admin' => $admin, 'warehouse' => $warehouse, 'order' => $paidOrder, 'project' => $project, 'customer' => $customer] = $this->createPaidOrderWithSpj();

        SalesOrder::create([
            'order_number' => 'ORD-DRAFT-UNPAID',
            'created_by' => $admin->id,
            'customer_id' => $customer->id,
            'status' => 'Draft',
            'details' => ['clientName' => $customer->name, 'projectName' => 'Pesanan Draft'],
            'items' => [['sku' => 'ATK-SHIP-01', 'name' => 'Printer Sekolah Dasar', 'unit' => 'UNIT', 'qty' => 1, 'price' => 500000]],
            'subtotal' => 500000,
            'tax' => 0,
            'grand_total' => 500000,
            'history' => [],
        ]);

        Sanctum::actingAs($warehouse);
        $beforeSpj = $this->getJson('/api/warehouse/shipments')->assertOk();
        $beforeSpj->assertJsonCount(1, 'data.queue')
            ->assertJsonPath('data.queue.0.order_number', $paidOrder->order_number)
            ->assertJsonPath('data.queue.0.spj_ready', false)
            ->assertJsonPath('data.counts.awaiting_spj', 1)
            ->assertJsonPath('data.counts.ready_to_ship', 0);

        $this->generatePreDispatchSpj($project, $admin, '015/SJ-AAJ/XI/2026', 'Pak Hendra Wijaya');

        Sanctum::actingAs($warehouse);
        $afterSpj = $this->getJson('/api/warehouse/shipments')->assertOk();
        $afterSpj->assertJsonPath('data.queue.0.spj_ready', true)
            ->assertJsonPath('data.queue.0.default_courier_name', 'Armada Internal CV Alpharo')
            ->assertJsonPath('data.queue.0.default_driver_name', 'Pak Hendra Wijaya')
            ->assertJsonPath('data.queue.0.surat_jalan_number', '015/SJ-AAJ/XI/2026')
            ->assertJsonPath('data.queue.0.suggested_tracking_number', $paidOrder->order_number)
            ->assertJsonPath('data.counts.ready_to_ship', 1);

        $this->assertArrayNotHasKey('tracking_url', $afterSpj->json('data.queue.0'));
        $this->assertArrayNotHasKey('vehicle_plate', $afterSpj->json('data.queue.0'));
    }

    public function test_dispatch_rejects_unpaid_or_spj_incomplete_orders(): void
    {
        ['admin' => $admin, 'warehouse' => $warehouse, 'product' => $product, 'order' => $order, 'customer' => $customer] = $this->createPaidOrderWithSpj();

        $unpaid = SalesOrder::create([
            'order_number' => 'ORD-UNPAID-99',
            'created_by' => $admin->id,
            'customer_id' => $customer->id,
            'status' => 'Menunggu Pembayaran',
            'details' => ['clientName' => $customer->name],
            'items' => [['sku' => $product->sku, 'name' => $product->name, 'unit' => $product->unit, 'qty' => 1, 'price' => 500000]],
            'subtotal' => 500000,
            'tax' => 0,
            'grand_total' => 500000,
            'history' => [],
        ]);

        Sanctum::actingAs($warehouse);
        $this->postJson('/api/warehouse/orders/'.$unpaid->order_number.'/ship', [])->assertUnprocessable();
        $this->postJson('/api/warehouse/orders/'.$order->order_number.'/ship', [])->assertUnprocessable();

        $this->assertSame(10, $product->fresh()->stock);
        $this->assertDatabaseHas('sales_order_allocations', ['sales_order_id' => $order->id, 'qty' => 3]);
    }

    public function test_dispatch_uses_internal_cv_courier_inherits_spj_driver_deducts_stock_once_and_enables_portal_resi_lookup(): void
    {
        ['admin' => $admin, 'warehouse' => $warehouse, 'product' => $product, 'order' => $order, 'project' => $project] = $this->createPaidOrderWithSpj(stock: 10, qty: 3);
        $this->generatePreDispatchSpj($project, $admin, '015/SJ-AAJ/XI/2026', 'Pak Hendra Wijaya');

        Sanctum::actingAs($warehouse);
        $response = $this->postJson('/api/warehouse/orders/'.$order->order_number.'/ship', [
            'driver_name' => 'Supir Lain yang Tidak Boleh Menimpa SJ',
            'notes' => 'Dikirim pagi hari ke ruang TU sekolah.',
        ])->assertCreated();

        $shipmentNumber = (string) $response->json('data.shipment_number');
        $trackingNumber = (string) $response->json('data.tracking_number');
        $this->assertNotEmpty($shipmentNumber);
        $this->assertSame($order->order_number, $trackingNumber);

        $response->assertJsonPath('data.status', 'Dikirim')
            ->assertJsonPath('data.courier_name', 'Armada Internal CV Alpharo')
            ->assertJsonPath('data.tracking_number', $order->order_number)
            ->assertJsonPath('data.driver_name', 'Pak Hendra Wijaya')
            ->assertJsonPath('data.spj_bundle_version', 1);
        $this->assertArrayNotHasKey('tracking_url', $response->json('data'));
        $this->assertArrayNotHasKey('vehicle_plate', $response->json('data'));

        // Physical stock deducted once (10 -> 7) and active allocation released
        $this->assertSame(7, $product->fresh()->stock);
        $this->assertDatabaseMissing('sales_order_allocations', ['sales_order_id' => $order->id]);
        $this->assertDatabaseHas('inventory_movements', [
            'product_id' => $product->id,
            'actor_id' => $warehouse->id,
            'type' => 'SHIPMENT',
            'before_stock' => 10,
            'after_stock' => 7,
            'delta' => -3,
            'reference_type' => 'sales_order_shipment',
            'reference_id' => $shipmentNumber,
        ]);

        // All generated SPJ docs stay current & Surat Jalan PDF downloadable without empty plate brackets
        $project->refresh();
        $this->assertSame('DALAM_PERJALANAN', $project->warehouse_status);
        $this->assertSame('Pak Hendra Wijaya', $project->warehouse_data['driver_name'] ?? null);
        $spjService = app(SpjService::class);
        foreach (['spk', 'faktur', 'kuitansi', 'surat_jalan'] as $docKey) {
            $doc = $project->documents()->where('doc_key', $docKey)->firstOrFail();
            $this->assertTrue($spjService->isCurrentGeneration($project, $doc), "Dokumen {$docKey} harus tetap current.");
        }

        // Customer can track courier & order directly in Public Portal using Nomor Resi Surat Pengantar!
        $portalLookup = $this->getJson('/api/public/orders/'.$trackingNumber)->assertOk();
        $portalLookup->assertJsonPath('data.order.orderNumber', $order->order_number)
            ->assertJsonPath('data.shipment.trackingNumber', $trackingNumber)
            ->assertJsonPath('data.shipment.courierName', 'Armada Internal CV Alpharo')
            ->assertJsonPath('data.shipment.driverName', 'Pak Hendra Wijaya')
            ->assertJsonPath('data.shipment.status', 'Dikirim');

        // Duplicate dispatch attempt MUST fail and NEVER deduct stock a second time
        $this->postJson('/api/warehouse/orders/'.$order->order_number.'/ship', [])->assertUnprocessable();
        $this->assertSame(7, $product->fresh()->stock);
        $this->assertSame(1, DB::table('inventory_movements')->where('type', 'SHIPMENT')->count());
    }

    public function test_non_warehouse_roles_are_forbidden_from_dispatching(): void
    {
        ['admin' => $admin, 'order' => $order, 'project' => $project] = $this->createPaidOrderWithSpj();
        $this->generatePreDispatchSpj($project, $admin);

        foreach (['MARKETING', 'FINANCE', 'ADMINISTRASI', 'DIREKTUR'] as $role) {
            Sanctum::actingAs(User::factory()->create(['role' => $role]));
            $this->getJson('/api/warehouse/shipments')->assertOk();
            $this->postJson('/api/warehouse/orders/'.$order->order_number.'/ship', [])->assertForbidden();
        }
    }

    public function test_warehouse_sets_single_arrived_status_and_customer_portal_reflects_it_immediately(): void
    {
        ['admin' => $admin, 'warehouse' => $warehouse, 'order' => $order, 'project' => $project] = $this->createPaidOrderWithSpj();
        $this->generatePreDispatchSpj($project, $admin, '015/SJ-AAJ/XI/2026', 'Pak Hendra Wijaya');

        Sanctum::actingAs($warehouse);
        $dispatched = $this->postJson('/api/warehouse/orders/'.$order->order_number.'/ship', [])
            ->assertCreated();
        $shipmentNumber = (string) $dispatched->json('data.shipment_number');

        // Non-warehouse roles cannot update shipment arrival status
        Sanctum::actingAs($admin);
        $this->patchJson('/api/warehouse/shipments/'.$shipmentNumber.'/status')
            ->assertForbidden();

        // Warehouse sets the single arrival status ('Tiba di Lokasi')
        Sanctum::actingAs($warehouse);
        $arrived = $this->patchJson('/api/warehouse/shipments/'.$shipmentNumber.'/status')
            ->assertOk();

        $arrived->assertJsonPath('data.status', 'Tiba di Lokasi');
        $this->assertNotEmpty($arrived->json('data.arrived_at'));

        // Customer Portal immediately sees 'Tiba di Lokasi' and arrival timestamp
        $portal = $this->getJson('/api/public/orders/'.$order->order_number)->assertOk();
        $portal->assertJsonPath('data.shipment.status', 'Tiba di Lokasi');
        $this->assertNotEmpty($portal->json('data.shipment.arrivedAt'));

        // Repeating the arrival status update is rejected cleanly (422)
        $this->patchJson('/api/warehouse/shipments/'.$shipmentNumber.'/status')
            ->assertUnprocessable();
    }
}
