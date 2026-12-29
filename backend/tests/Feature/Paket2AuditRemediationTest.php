<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InvoicePayment;
use App\Models\InvoicePaymentProof;
use App\Models\OrderDocument;
use App\Models\PurchaseTransaction;
use App\Models\SalesOrder;
use App\Models\Supplier;
use App\Models\User;
use App\Services\CustomerPortalAccessService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Paket2AuditRemediationTest extends TestCase
{
    use RefreshDatabase;

    public function test_aud003_explicit_fk_bindings_and_ambiguous_email_fail_closed(): void
    {
        $this->assertTrue(Schema::hasColumn('users', 'customer_id'));
        $this->assertTrue(Schema::hasColumn('users', 'supplier_id'));

        $custA = Customer::factory()->create(['name' => 'SDN Alpha', 'email' => 'shared@school.test']);
        $custB = Customer::factory()->create(['name' => 'SDN Beta', 'email' => 'shared@school.test']);

        // Unbound CLIENT with ambiguous email MUST fail closed.
        $ambiguousClient = User::factory()->create(['role' => 'CLIENT', 'email' => 'shared@school.test']);
        $access = app(CustomerPortalAccessService::class);
        $this->assertFalse($access->isAuthenticatedCustomerOwner($ambiguousClient, $custA->id, $custA));
        $this->assertFalse($access->isAuthenticatedCustomerOwner($ambiguousClient, $custB->id, $custB));

        // Explicitly bound CLIENT can download own invoice and is blocked from other customer's invoice.
        $boundClient = User::factory()->create([
            'role' => 'CLIENT',
            'email' => 'kepsek@alpha.test',
            'customer_id' => $custA->id,
        ]);
        $marketing = User::factory()->create(['role' => 'MARKETING']);
        $orderA = SalesOrder::create([
            'order_number' => 'ORD-AUD003-A',
            'customer_id' => $custA->id,
            'created_by' => $marketing->id,
            'status' => 'Menunggu Pembayaran',
            'version' => 1,
            'details' => ['clientName' => $custA->name, 'projectName' => 'Pengadaan A'],
            'items' => [['sku' => 'SKU-A', 'name' => 'Buku A', 'unit' => 'PCS', 'qty' => 1, 'price' => 100000, 'total' => 100000]],
            'subtotal' => 100000,
            'tax' => 11000,
            'grand_total' => 111000,
            'history' => [],
        ]);
        $orderA->invoice = [
            'invoiceNumber' => 'INV-AUD003-A',
            'orderNumber' => 'ORD-AUD003-A',
            'clientName' => $custA->name,
            'projectName' => 'Pengadaan A',
            'totalAmount' => 111000,
            'invoiceDate' => '2026-11-27',
            'status' => 'Belum Dibayar',
        ];
        $orderA->save();
        $orderB = SalesOrder::create([
            'order_number' => 'ORD-AUD003-B',
            'customer_id' => $custB->id,
            'created_by' => $marketing->id,
            'status' => 'Menunggu Pembayaran',
            'version' => 1,
            'details' => ['clientName' => $custB->name, 'projectName' => 'Pengadaan B'],
            'items' => [['sku' => 'SKU-B', 'name' => 'Buku B', 'unit' => 'PCS', 'qty' => 1, 'price' => 100000, 'total' => 100000]],
            'subtotal' => 100000,
            'tax' => 11000,
            'grand_total' => 111000,
            'history' => [],
        ]);
        $orderB->invoice = [
            'invoiceNumber' => 'INV-AUD003-B',
            'orderNumber' => 'ORD-AUD003-B',
            'clientName' => $custB->name,
            'projectName' => 'Pengadaan B',
            'totalAmount' => 111000,
            'invoiceDate' => '2026-11-27',
            'status' => 'Belum Dibayar',
        ];
        $orderB->save();

        Sanctum::actingAs($boundClient);
        $this->get('/api/orders/ORD-AUD003-A/invoice/download?format=pdf')->assertOk();
        $this->get('/api/orders/ORD-AUD003-B/invoice/download?format=pdf')->assertForbidden();

        // Explicitly bound SUPPLIER can view own supplier profile even when login email differs, and cannot view others.
        $supA = Supplier::create(['code' => 'SUP-A03', 'name' => 'PT Vendor A', 'email' => 'billing@vendora.test', 'is_active' => true]);
        $supB = Supplier::create(['code' => 'SUP-B03', 'name' => 'PT Vendor B', 'email' => 'billing@vendorb.test', 'is_active' => true]);
        $supUser = User::factory()->create([
            'role' => 'SUPPLIER',
            'email' => 'ops@vendora.test',
            'supplier_id' => $supA->id,
        ]);

        Sanctum::actingAs($supUser);
        $this->getJson('/api/suppliers/'.$supA->id)->assertOk()->assertJsonPath('data.code', 'SUP-A03');
        $this->getJson('/api/suppliers/'.$supB->id)->assertForbidden();
    }

    public function test_aud003_database_seeder_keeps_client_account_as_client_role(): void
    {
        $this->seed(DatabaseSeeder::class);
        $client = User::where('email', 'client@alpharo.co.id')->first();
        $this->assertNotNull($client);
        $this->assertSame('CLIENT', strtoupper((string) $client->role));
    }

    public function test_aud005_sanctum_expiration_password_change_and_single_use_reset(): void
    {
        $expiration = config('sanctum.expiration');
        $this->assertIsInt($expiration);
        $this->assertGreaterThan(0, $expiration);

        $user = User::factory()->create([
            'email' => 'operator.aud005@alpharo.test',
            'role' => 'MARKETING',
            'password' => Hash::make('OldPassword123!'),
        ]);

        // Change password requires valid current_password.
        Sanctum::actingAs($user);
        $this->putJson('/api/auth/password', [
            'current_password' => 'WrongPassword!',
            'password' => 'NewPassword456!',
            'password_confirmation' => 'NewPassword456!',
        ])->assertStatus(422);

        $this->putJson('/api/auth/password', [
            'current_password' => 'OldPassword123!',
            'password' => 'NewPassword456!',
            'password_confirmation' => 'NewPassword456!',
        ])->assertOk();
        $this->assertTrue(Hash::check('NewPassword456!', $user->fresh()->password));

        // Forgot password returns generic 200 for both existing & missing emails.
        $this->postJson('/api/auth/forgot-password', ['email' => 'nonexistent@alpharo.test'])->assertOk();
        $this->postJson('/api/auth/forgot-password', ['email' => 'operator.aud005@alpharo.test'])->assertOk();
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'operator.aud005@alpharo.test']);

        // Create a known token to test reset + single-use + token revocation.
        $plainToken = Str::random(64);
        DB::table('password_reset_tokens')->updateOrInsert(
            ['email' => 'operator.aud005@alpharo.test'],
            ['token' => Hash::make($plainToken), 'created_at' => now()]
        );
        $user->createToken('old-device');
        $this->assertSame(1, $user->tokens()->count());

        $this->postJson('/api/auth/reset-password', [
            'email' => 'operator.aud005@alpharo.test',
            'token' => $plainToken,
            'password' => 'ResetPassword789!',
            'password_confirmation' => 'ResetPassword789!',
        ])->assertOk();

        $this->assertTrue(Hash::check('ResetPassword789!', $user->fresh()->password));
        $this->assertSame(0, $user->tokens()->count(), 'Reset password must revoke active Sanctum tokens.');

        // Replay of the same token must fail (single-use).
        $this->postJson('/api/auth/reset-password', [
            'email' => 'operator.aud005@alpharo.test',
            'token' => $plainToken,
            'password' => 'ReplayPassword000!',
            'password_confirmation' => 'ReplayPassword000!',
        ])->assertStatus(422);
    }

    public function test_aud007_and_aud008_upload_hardening_delete_rbac_and_supplier_progress_boundary(): void
    {
        $marketing = User::factory()->create(['role' => 'MARKETING']);
        $finance = User::factory()->create(['role' => 'FINANCE']);
        $admin = User::factory()->create(['role' => 'ADMINISTRASI']);
        $direktur = User::factory()->create(['role' => 'DIREKTUR']);

        // 1. upload-scan rejects unknown order_number.
        Sanctum::actingAs($admin);
        $this->post('/api/documents/upload-scan', [
            'order_number' => 'ORD-DOES-NOT-EXIST',
            'doc_type' => 'BAST',
            'title' => 'Scan BAST',
            'file' => UploadedFile::fake()->image('scan.png'),
        ], ['Accept' => 'application/json'])->assertStatus(422);

        // 2. DELETE /api/documents/{id} restricted strictly to ADMINISTRASI.
        $doc = OrderDocument::create([
            'order_number' => 'ORD-DOC-TEST',
            'doc_type' => 'BAST',
            'title' => 'Arsip Uji',
            'file_path' => 'generated_docs/orders/test/dummy.pdf',
            'file_name' => 'dummy.pdf',
            'file_size' => 10,
            'mime_type' => 'application/pdf',
            'status' => 'SIGNED',
            'generated_by' => $admin->id,
        ]);

        Sanctum::actingAs($marketing);
        $this->deleteJson('/api/documents/'.$doc->id)->assertForbidden();
        Sanctum::actingAs($finance);
        $this->deleteJson('/api/documents/'.$doc->id)->assertForbidden();
        Sanctum::actingAs($admin);
        $this->deleteJson('/api/documents/'.$doc->id)->assertOk();

        // 3. FINANCE cannot execute supplier confirm/dispatch/reject on supplier-progress.
        $supplier = Supplier::create(['code' => 'SUP-P2', 'name' => 'PT Supplier P2', 'email' => 'sup.p2@vendor.test', 'is_active' => true]);
        $po = PurchaseTransaction::create([
            'purchase_code' => 'PO-AUD008-01',
            'transaction_date' => '2026-11-27',
            'project_name' => 'Pengadaan Uji',
            'supplier_id' => $supplier->id,
            'default_supplier' => $supplier->name,
            'subtotal' => 100000,
            'total_price' => 100000,
            'payment_method' => 'Transfer',
            'status' => 'DIPESAN',
            'supplier_progress' => ['supplier_status' => 'Menunggu Konfirmasi'],
            'progress_version' => 1,
            'items' => [['sku' => 'SKU-1', 'barang' => 'Barang', 'qty' => 1, 'harga_beli' => 100000, 'subtotal' => 100000]],
        ]);

        Sanctum::actingAs($finance);
        $this->postJson('/api/purchases/'.$po->purchase_code.'/supplier-progress', [
            'action' => 'confirm',
            'version' => 1,
            'progress' => ['supplier_notes' => 'Dipalsukan finance'],
        ])->assertForbidden();

        // 4. DIREKTUR can read Customer payment proof file.
        Storage::fake('local');
        Storage::disk('local')->put('payment_proofs/aud008_proof.png', 'fake-png-bytes');
        $customer = Customer::factory()->create();
        $order = SalesOrder::create([
            'order_number' => 'ORD-AUD008-PROOF',
            'customer_id' => $customer->id,
            'created_by' => $marketing->id,
            'status' => 'Menunggu Pembayaran',
            'version' => 1,
            'details' => ['clientName' => $customer->name, 'projectName' => 'Proof Audit'],
            'items' => [['sku' => 'SKU-1', 'name' => 'Item', 'unit' => 'PCS', 'qty' => 1, 'price' => 100000, 'total' => 100000]],
            'subtotal' => 100000,
            'tax' => 11000,
            'grand_total' => 111000,
            'invoice' => ['invoiceNumber' => 'INV-AUD008-1', 'totalAmount' => 111000],
            'history' => [],
        ]);
        $payment = InvoicePayment::create([
            'sales_order_id' => $order->id,
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-AUD008-1',
            'provider' => 'midtrans',
            'provider_order_id' => 'ORD-AUD008-MID',
            'payment_method' => 'Virtual Account',
            'payment_channel' => 'bca',
            'amount' => 111000,
            'currency' => 'IDR',
            'status' => 'pending',
        ]);
        $proof = InvoicePaymentProof::create([
            'invoice_payment_id' => $payment->id,
            'sales_order_id' => $order->id,
            'customer_id' => $customer->id,
            'invoice_number' => 'INV-AUD008-1',
            'file_path' => 'payment_proofs/aud008_proof.png',
            'file_name' => 'aud008_proof.png',
            'file_sha256' => hash('sha256', 'fake-png-bytes'),
            'mime_type' => 'image/png',
            'file_size' => 14,
            'status' => 'pending_review',
        ]);

        Sanctum::actingAs($direktur);
        $this->get('/api/orders/ORD-AUD008-PROOF/payments/proofs/'.$proof->id.'/file')->assertOk();
    }
}
