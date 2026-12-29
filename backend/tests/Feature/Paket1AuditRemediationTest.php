<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\User;
use App\Services\FinanceInvoiceDocument;
use App\Services\SalesOrderInventory;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Paket1AuditRemediationTest extends TestCase
{
    use RefreshDatabase;

    public function test_aud001_rkas_seed_requires_warehouse_role_and_public_sensitive_files_are_absent(): void
    {
        $this->getJson('/api/products/rkas-seed')->assertUnauthorized();

        foreach (['MARKETING', 'FINANCE', 'ADMINISTRASI', 'DIREKTUR', 'CLIENT', 'SUPPLIER'] as $role) {
            Sanctum::actingAs(User::factory()->create(['role' => $role]));
            $this->getJson('/api/products/rkas-seed')->assertForbidden();
        }

        Sanctum::actingAs(User::factory()->create(['role' => 'WAREHOUSE']));
        $res = $this->getJson('/api/products/rkas-seed')->assertOk();
        $this->assertIsArray($res->json('products'));
        $this->assertGreaterThan(0, count($res->json('products')));

        $this->assertFileDoesNotExist(public_path('data/products_seed.json'));
        $this->assertDirectoryDoesNotExist(public_path('docs'));
    }

    public function test_aud001_finance_invoice_document_renders_from_private_master_template(): void
    {
        $this->assertFileExists(storage_path('app/templates/invoice/Kuitansi-TEMPLATE.docx'));

        $invoice = [
            'invoiceNumber' => 'INV-2026-S000901',
            'orderNumber' => 'ORD-AUD001-01',
            'clientName' => 'SDN Uji Template Privat',
            'projectName' => 'Pengadaan Buku Tulis',
            'totalAmount' => 1500000,
            'invoiceDate' => '2026-11-27',
            'receipt' => [
                'number' => 'KWT-001',
                'salesInvoiceNumber' => 'INV-2026-S000901',
                'activity' => 'Pengadaan Buku Tulis',
                'fundingSource' => 'BOP',
                'fiscalYear' => '2026',
            ],
        ];

        $service = app(FinanceInvoiceDocument::class);
        $docx = $service->render($invoice, 'docx');
        $this->assertStringStartsWith("PK\x03\x04", $docx);

        $pdf = $service->render($invoice, 'pdf');
        $this->assertStringStartsWith('%PDF-', $pdf);
    }

    public function test_aud004_anonymous_portal_order_does_not_allocate_stock_until_marketing_reviews(): void
    {
        $marketing = User::factory()->create(['role' => 'MARKETING']);
        $customer = Customer::factory()->create(['name' => 'SMPN Uji Portal']);
        $product = Product::create([
            'sku' => 'AUD004-LAPTOP',
            'name' => 'Laptop Uji Stok',
            'category' => 'Elektronik',
            'unit' => 'UNIT',
            'stock' => 10,
            'sell_price' => 500000,
        ]);

        // Excessive qty must be rejected.
        $this->postJson('/api/public/orders', [
            'clientId' => $customer->id,
            'contactPerson' => 'Pak Budi',
            'phone' => '08123456789',
            'email' => 'budi@smpn.test',
            'projectName' => 'Pengajuan Massal Tidak Wajar',
            'items' => [['sku' => $product->sku, 'name' => $product->name, 'unit' => 'UNIT', 'qty' => 100001, 'price' => 500000]],
        ])->assertStatus(422);

        // Legitimate anonymous portal submission succeeds without reserving stock.
        $portal = $this->postJson('/api/public/orders', [
            'clientId' => $customer->id,
            'contactPerson' => 'Pak Budi',
            'phone' => '08123456789',
            'email' => 'budi@smpn.test',
            'projectName' => 'Pengadaan Laptop Portal',
            'items' => [['sku' => $product->sku, 'name' => $product->name, 'unit' => 'UNIT', 'qty' => 10, 'price' => 500000]],
        ])->assertCreated()->json('data');

        $portalOrder = SalesOrder::where('order_number', $portal['orderNumber'])->firstOrFail();

        $this->assertSame(
            0,
            (int) DB::table('sales_order_allocations')->where('sales_order_id', $portalOrder->id)->sum('qty'),
            'Anonymous portal order must not reserve stock in sales_order_allocations.'
        );

        // Even after reallocateDrafts(), unreviewed public_portal draft must not reserve stock.
        app(SalesOrderInventory::class)->reallocateDrafts();
        $this->assertSame(
            0,
            (int) DB::table('sales_order_allocations')->where('sales_order_id', $portalOrder->id)->sum('qty')
        );

        // Internal catalog still sees full 10 units available.
        Sanctum::actingAs(User::factory()->create(['role' => 'MARKETING']));
        $productsRes = $this->getJson('/api/products?search=AUD004-LAPTOP')->assertOk();
        $row = collect($productsRes->json('data'))->firstWhere('sku', 'AUD004-LAPTOP');
        $this->assertSame(0, (int) $row['allocated_stock']);
        $this->assertSame(10, (int) $row['available_stock']);

        // Once Marketing explicitly runs stock-check, stock IS allocated.
        $this->postJson('/api/orders/'.$portalOrder->order_number.'/stock-check')->assertOk();
        $this->assertSame(
            10,
            (int) DB::table('sales_order_allocations')->where('sales_order_id', $portalOrder->id)->sum('qty')
        );
    }

    public function test_aud002_account_creation_enforces_role_hierarchy_and_blocks_ghost_admin(): void
    {
        $admin = User::factory()->create(['role' => 'ADMINISTRASI']);
        $direktur = User::factory()->create(['role' => 'DIREKTUR']);
        $ghostAdmin = User::factory()->create(['role' => 'ADMIN']);

        // Ghost ADMIN role is rejected completely.
        Sanctum::actingAs($ghostAdmin);
        $this->getJson('/api/admin/accounts')->assertForbidden();
        $this->postJson('/api/admin/accounts', [
            'name' => 'Should Fail',
            'email' => 'fail.ghost@alpharo.test',
            'role' => 'MARKETING',
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
        ])->assertForbidden();

        // ADMINISTRASI no longer has access to account management (exclusive to DIREKTUR).
        Sanctum::actingAs($admin);
        $this->getJson('/api/admin/accounts')->assertForbidden();

        foreach (['DIREKTUR', 'FINANCE', 'MARKETING'] as $blockedRole) {
            $this->postJson('/api/admin/accounts', [
                'name' => "Blocked {$blockedRole}",
                'email' => strtolower($blockedRole).'.blocked@alpharo.test',
                'role' => $blockedRole,
                'password' => 'SecretPass123!',
                'password_confirmation' => 'SecretPass123!',
            ])->assertForbidden();
        }

        // DIREKTUR can list accounts and create all roles including DIREKTUR and FINANCE.
        Sanctum::actingAs($direktur);
        $listDir = $this->getJson('/api/admin/accounts')->assertOk();
        $this->assertContains('DIREKTUR', $listDir->json('creatable_roles'));
        $this->assertContains('FINANCE', $listDir->json('creatable_roles'));
        $this->assertContains('MARKETING', $listDir->json('creatable_roles'));

        $this->postJson('/api/admin/accounts', [
            'name' => 'Staff Marketing Baru',
            'email' => 'marketing.baru@alpharo.test',
            'role' => 'MARKETING',
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
        ])->assertCreated();

        $this->postJson('/api/admin/accounts', [
            'name' => 'Finance Baru',
            'email' => 'finance.baru@alpharo.test',
            'role' => 'FINANCE',
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
        ])->assertCreated();

        $this->postJson('/api/admin/accounts', [
            'name' => 'Direktur Baru',
            'email' => 'direktur.baru@alpharo.test',
            'role' => 'DIREKTUR',
            'password' => 'SecretPass123!',
            'password_confirmation' => 'SecretPass123!',
        ])->assertCreated();
    }
}
