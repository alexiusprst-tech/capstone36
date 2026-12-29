<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\PaymentWebhookEvent;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SpjProject;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ReleaseGateDec26RemediationTest extends TestCase
{
    use RefreshDatabase;

    public function test_midtrans_webhook_validates_scalar_fields_and_bounds_rejected_signature_payload(): void
    {
        $this->postJson('/api/payments/midtrans/notification', [
            'unexpected_nested' => ['blob' => str_repeat('X', 2048)],
        ])->assertUnprocessable();

        $this->assertSame(0, PaymentWebhookEvent::count());

        $this->postJson('/api/payments/midtrans/notification', [
            'order_id' => 'INV-FAKE-0001',
            'status_code' => '200',
            'gross_amount' => '150000.00',
            'signature_key' => 'invalid-signature',
            'untrusted_huge_tree' => ['deep' => str_repeat('Y', 4096)],
        ])->assertForbidden()->assertJsonPath('decision', 'rejected_signature');

        $event = PaymentWebhookEvent::firstOrFail();
        $this->assertArrayNotHasKey('untrusted_huge_tree', $event->payload);
        $this->assertSame('INV-FAKE-0001', $event->payload['order_id'] ?? null);
    }

    public function test_must_change_password_redirects_profile_and_notifications_and_whitelists_user_api(): void
    {
        $user = User::factory()->create([
            'role' => 'MARKETING',
            'must_change_password' => true,
        ]);

        $this->withoutVite();
        $this->actingAs($user)->get('/marketing/profile')->assertRedirect('/change-password');
        $this->actingAs($user)->get('/marketing/notifications')->assertRedirect('/change-password');
        $this->actingAs($user)->get('/change-password')->assertOk();

        $me = $this->actingAs($user)->getJson('/api/auth/user')->assertOk()->json('user');
        $this->assertArrayHasKey('id', $me);
        $this->assertArrayHasKey('must_change_password', $me);
        $this->assertArrayNotHasKey('email_verified_at', $me);
        $this->assertArrayNotHasKey('updated_at', $me);

        $director = User::factory()->create(['role' => 'DIREKTUR', 'must_change_password' => false]);
        Sanctum::actingAs($director);
        $accounts = $this->getJson('/api/admin/accounts')->assertOk()->json();
        $this->assertArrayNotHasKey('default_initial_password', $accounts);
    }

    public function test_client_and_supplier_accounts_auto_bind_by_email_and_support_explicit_rebind(): void
    {
        $director = User::factory()->create(['role' => 'DIREKTUR', 'must_change_password' => false]);
        $customer = Customer::create([
            'code' => 'CUST-BIND-01',
            'name' => 'SMAN 99 Jakarta',
            'contact_person' => 'Budi',
            'phone' => '08123456789',
            'email' => 'resmi@sman99.sch.id',
            'address' => 'Jl. Pendidikan No. 99',
            'profile' => [],
        ]);
        $supplier = Supplier::create([
            'code' => 'SUP-BIND-01',
            'name' => 'PT Mitra Pemasok',
            'email' => 'mitra@pemasok.test',
            'phone' => '08129876543',
            'is_active' => true,
        ]);

        Sanctum::actingAs($director);

        $this->postJson('/api/admin/accounts', [
            'name' => 'Akun Client Cocok Email',
            'email' => 'resmi@sman99.sch.id',
            'role' => 'CLIENT',
        ])->assertCreated()->assertJsonPath('user.customer_id', $customer->id);

        $unlinkedClient = User::factory()->create([
            'role' => 'CLIENT',
            'customer_id' => null,
            'must_change_password' => false,
        ]);

        $this->patchJson("/api/admin/accounts/{$unlinkedClient->id}", [
            'customer_id' => null,
        ])->assertUnprocessable()->assertJsonValidationErrors('customer_id');

        $this->patchJson("/api/admin/accounts/{$unlinkedClient->id}", [
            'customer_id' => $customer->id,
        ])->assertOk()->assertJsonPath('user.customer_id', $customer->id);

        $unlinkedSupplier = User::factory()->create([
            'role' => 'SUPPLIER',
            'supplier_id' => null,
            'must_change_password' => false,
        ]);

        $this->patchJson("/api/admin/accounts/{$unlinkedSupplier->id}", [
            'supplier_id' => $supplier->id,
        ])->assertOk()->assertJsonPath('user.supplier_id', $supplier->id);
    }

    public function test_public_portal_locks_priced_catalog_sku_and_rejects_zero_priced_submission(): void
    {
        User::factory()->create(['role' => 'MARKETING', 'must_change_password' => false]);
        $customer = Customer::create([
            'code' => 'CUST-ZP-01',
            'name' => 'SMPN 1 Uji',
            'contact_person' => 'Ibu Sari',
            'phone' => '081234567890',
            'email' => 'sari@smpn1uji.sch.id',
            'address' => 'Jl. Uji No. 1',
            'profile' => [],
        ]);
        Product::create([
            'sku' => 'SKU-UNPRICED',
            'name' => 'Barang Belum Dihargai',
            'category' => 'ATK',
            'unit' => 'PCS',
            'stock' => 50,
            'sell_price' => 0,
        ]);
        Product::create([
            'sku' => 'SKU-PRICED',
            'name' => 'Kertas Resmi',
            'category' => 'ATK',
            'unit' => 'RIM',
            'stock' => 50,
            'sell_price' => 75000,
        ]);

        $this->postJson('/api/public/orders', [
            'clientId' => $customer->id,
            'clientName' => $customer->name,
            'contactPerson' => 'Ibu Sari',
            'phone' => '081234567890',
            'email' => 'sari@smpn1uji.sch.id',
            'address' => 'Jl. Uji No. 1',
            'projectName' => 'Pengadaan ATK',
            'items' => [
                ['sku' => 'SKU-UNPRICED', 'name' => 'Barang Belum Dihargai', 'unit' => 'PCS', 'qty' => 2, 'price' => 0],
            ],
        ])->assertUnprocessable();

        $created = $this->postJson('/api/public/orders', [
            'clientId' => $customer->id,
            'clientName' => $customer->name,
            'contactPerson' => 'Ibu Sari',
            'phone' => '081234567890',
            'email' => 'sari@smpn1uji.sch.id',
            'address' => 'Jl. Uji No. 1',
            'projectName' => 'Pengadaan Kertas Resmi',
            'items' => [
                ['sku' => 'SKU-PRICED', 'name' => 'Kertas Resmi', 'unit' => 'RIM', 'qty' => 2, 'price' => 1],
            ],
        ])->assertCreated()->json('data');

        $saved = SalesOrder::where('order_number', $created['orderNumber'])->firstOrFail();
        $this->assertSame(75000.0, (float) $saved->items[0]['price']);
    }

    public function test_director_revision_unlocks_customer_change_and_draft_delete_removes_orphan_spj_files(): void
    {
        $tmpRoot = storage_path('framework/testing/spj-cleanup-'.uniqid());
        File::ensureDirectoryExists($tmpRoot.'/generated_docs/spj');
        config(['spj.storage_root' => $tmpRoot]);

        try {
            $customerA = Customer::create([
                'code' => 'CUST-REV-A',
                'name' => 'SMAN 1 Salah Pilih',
                'contact_person' => 'PIC A',
                'phone' => '081200000001',
                'email' => 'a@sekolah.test',
                'address' => 'Jl. A No. 1',
                'profile' => [],
            ]);
            $customerB = Customer::create([
                'code' => 'CUST-REV-B',
                'name' => 'SMAN 2 Instansi Benar',
                'contact_person' => 'PIC B',
                'phone' => '081200000002',
                'email' => 'b@sekolah.test',
                'address' => 'Jl. B No. 2',
                'profile' => [],
            ]);
            Product::create([
                'sku' => 'SKU-REV-6M',
                'name' => 'Laptop Operasional',
                'category' => 'TI',
                'unit' => 'UNIT',
                'stock' => 10,
                'sell_price' => 6_000_000,
            ]);

            $marketing = User::factory()->create(['role' => 'MARKETING', 'must_change_password' => false]);
            $director = User::factory()->create(['role' => 'DIREKTUR', 'must_change_password' => false]);

            Sanctum::actingAs($marketing);
            $created = $this->putJson('/api/orders/ORD-REV-CUST', [
                'version' => 0,
                'details' => [
                    'clientId' => $customerA->id,
                    'clientName' => $customerA->name,
                    'projectId' => 'PRJ-2026-REV1',
                    'projectName' => 'Pengadaan Laptop Sekolah',
                ],
                'items' => [
                    ['sku' => 'SKU-REV-6M', 'name' => 'Laptop Operasional', 'unit' => 'UNIT', 'qty' => 1, 'price' => 6_000_000],
                ],
            ])->assertOk()->json('data');

            $submitted = $this->postJson('/api/orders/ORD-REV-CUST/submit', [
                'version' => $created['version'],
            ])->assertOk()->assertJsonPath('data.status', 'Menunggu Verifikasi')->json('data');

            Sanctum::actingAs($director);
            $revised = $this->postJson('/api/orders/ORD-REV-CUST/revise', [
                'notes' => 'Instansi salah pilih, ubah ke SMAN 2 Instansi Benar.',
            ])->assertOk()->assertJsonPath('data.status', 'Draft')->json('data');

            Sanctum::actingAs($marketing);
            $updated = $this->putJson('/api/orders/ORD-REV-CUST', [
                'version' => $revised['version'],
                'details' => [
                    'clientId' => $customerB->id,
                    'clientName' => $customerB->name,
                    'projectName' => 'Pengadaan Laptop Sekolah Revisi',
                    'docNumbers' => [
                        'penawaran' => 'server-46/SPH/AAJ/XII/2026',
                        'suratJalan' => 'server-46/SJ/AAJ/XII/2026',
                        'faktur' => 'server-46/FP/AAJ/XII/2026',
                        'kuitansi' => 'server-46/KW/AAJ/XII/2026',
                    ],
                    'customerProfile' => [
                        'code' => $customerA->code,
                        'name' => $customerA->name,
                        'address' => $customerA->address,
                    ],
                ],
                'items' => [
                    ['sku' => 'SKU-REV-6M', 'name' => 'Laptop Operasional', 'unit' => 'UNIT', 'qty' => 1, 'price' => 6_000_000],
                ],
            ])->assertOk()->json('data');

            $savedOrder = SalesOrder::where('order_number', 'ORD-REV-CUST')->firstOrFail();
            $this->assertSame($customerB->id, (int) $savedOrder->customer_id);
            $this->assertSame('SMAN 2 Instansi Benar', $updated['clientName'] ?? ($savedOrder->details['clientName'] ?? null));
            $this->assertSame('Jl. B No. 2', $savedOrder->details['address'] ?? null);
            $this->assertSame($customerB->code, $savedOrder->details['customerProfile']['code'] ?? null);
            $this->assertSame('Jl. B No. 2', $savedOrder->details['customerProfile']['address'] ?? null);
            $this->assertSame('046/FP/AAJ/XII/2026', $savedOrder->details['docNumbers']['faktur'] ?? null);

            $project = SpjProject::where('metadata->source_order_number', 'ORD-REV-CUST')->firstOrFail();
            $this->assertSame('SMAN 2 Instansi Benar', $project->customer_name);
            $this->assertSame('Jl. B No. 2', $project->metadata['customer_profile']['address'] ?? null);

            $relDocPath = 'generated_docs/spj/orphan-test.docx';
            $absDocPath = $tmpRoot.DIRECTORY_SEPARATOR.str_replace('/', DIRECTORY_SEPARATOR, $relDocPath);
            File::put($absDocPath, 'dummy-spj-docx');
            $doc = $project->documents()->where('doc_key', 'spk')->firstOrFail();
            $doc->update([
                'status' => 'FINAL',
                'file_path' => $relDocPath,
            ]);
            $this->assertFileExists($absDocPath);

            $this->deleteJson('/api/orders/ORD-REV-CUST')->assertOk();
            $this->assertDatabaseMissing('spj_documents', ['id' => $doc->id]);
            $this->assertFileDoesNotExist($absDocPath);
        } finally {
            File::deleteDirectory($tmpRoot);
        }
    }

    public function test_historical_orders_with_server_prefix_in_doc_numbers_are_sanitized_on_read_and_invoice_download(): void
    {
        $customer = Customer::create([
            'code' => 'CUST-HIST-01',
            'name' => 'SMA Negeri Historis 1',
            'contact_person' => 'Pak Hendra',
            'phone' => '081299990001',
            'email' => 'hist1@sekolah.test',
            'address' => 'Jl. Historis No. 4',
            'profile' => [],
        ]);
        $finance = User::factory()->create(['role' => 'FINANCE', 'must_change_password' => false]);

        $order = SalesOrder::forceCreate([
            'order_number' => 'ORD-2026-HIST04',
            'created_by' => $finance->id,
            'customer_id' => $customer->id,
            'status' => 'Menunggu Pembayaran',
            'version' => 3,
            'subtotal' => 2_000_000,
            'tax' => 220_000,
            'grand_total' => 2_220_000,
            'submitted_by' => $finance->id,
            'submitted_at' => now(),
            'details' => [
                'clientId' => $customer->id,
                'clientName' => $customer->name,
                'projectName' => 'Pengadaan Historis',
                'docNumbers' => [
                    'penawaran' => 'server-4/SPH/AAJ/XII/2026',
                    'suratJalan' => 'server-4/SJ/AAJ/XII/2026',
                    'faktur' => 'server-4/FP/AAJ/XII/2026',
                    'kuitansi' => 'server-4/KW/AAJ/XII/2026',
                ],
            ],
            'items' => [
                ['sku' => 'SKU-H1', 'name' => 'Kertas A4', 'unit' => 'RIM', 'qty' => 20, 'price' => 100_000, 'total' => 2_000_000],
            ],
            'history' => [],
            'invoice' => [
                'id' => 'server-4',
                'invoiceNumber' => 'INV-2026-0004',
                'invoiceDate' => '2026-12-20',
                'dueDate' => '2026-12-27',
                'clientName' => $customer->name,
                'totalAmount' => 2_220_000,
                'subtotal' => 2_000_000,
                'tax' => 220_000,
                'status' => 'Belum Dibayar',
                'receipt' => [
                    'number' => 'server-4/KW/AAJ/XII/2026',
                    'salesInvoiceNumber' => 'server-4/FP/AAJ/XII/2026',
                ],
            ],
        ]);

        Sanctum::actingAs($finance);
        $rows = $this->getJson('/api/orders')->assertOk()->json('data');
        $found = collect($rows)->firstWhere('orderNumber', $order->order_number);

        $this->assertNotNull($found);
        $this->assertSame('004/SPH/AAJ/XII/2026', $found['docNumbers']['penawaran'] ?? null);
        $this->assertSame('004/FP/AAJ/XII/2026', $found['docNumbers']['faktur'] ?? null);
        $this->assertSame('004/KW/AAJ/XII/2026', $found['invoice']['receipt']['number'] ?? null);
        $this->assertSame('004/FP/AAJ/XII/2026', $found['invoice']['receipt']['salesInvoiceNumber'] ?? null);

        $docxBytes = $this->get('/api/orders/'.$order->order_number.'/invoice/download?format=docx')
            ->assertOk()
            ->getContent();
        $tmpZip = tempnam(sys_get_temp_dir(), 'inv_docx_');
        file_put_contents($tmpZip, $docxBytes);
        $zip = new \ZipArchive;
        $this->assertTrue($zip->open($tmpZip) === true);
        $xml = (string) $zip->getFromName('word/document.xml');
        $zip->close();
        @unlink($tmpZip);

        $this->assertStringNotContainsString('server-4/', $xml);
        $this->assertStringContainsString('004/FP/AAJ/XII/2026', $xml);
    }
}
