<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SpjProject;
use App\Models\User;
use App\Services\SpjDocumentContent;
use App\Services\SpjProjectFromOrder;
use Database\Seeders\SpjProjectSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesPaidSpjOrder;
use Tests\TestCase;

class RevisionStage1UnifiedCategoryAndPortalTest extends TestCase
{
    use CreatesPaidSpjOrder, RefreshDatabase;

    public function test_procurement_category_is_unified_across_portal_marketing_order_and_spj_documents(): void
    {
        $marketing = User::factory()->create(['role' => 'MARKETING', 'name' => 'Budi Hartono, S.T.']);
        $admin = User::factory()->create(['role' => 'ADMINISTRASI', 'name' => 'Siti Admin']);

        $customer = Customer::create([
            'code' => 'CST-REV1',
            'name' => 'SMAN 99 Jakarta',
            'city' => 'JAKARTA TIMUR',
            'address' => 'Jl. Pendidikan No. 99',
            'contact_person' => 'Drs. Hendra',
            'phone' => '081234567890',
            'email' => 'adm@sman99.sch.id',
            'profile' => [],
        ]);

        $product = Product::create([
            'sku' => 'SKU-REV1-01',
            'name' => 'Meja Belajar Siswa',
            'category' => 'Mebeler',
            'unit' => 'SET',
            'stock' => 50,
            'sell_price' => 1000000,
        ]);

        // 1. Portal order ignores divergent/separated category inputs and standardizes on Pengadaan Barang
        $portalRes = $this->postJson('/api/public/orders', [
            'clientId' => $customer->id,
            'contactPerson' => 'Drs. Hendra',
            'phone' => '081234567890',
            'email' => 'adm@sman99.sch.id',
            'projectName' => 'Pengadaan Meja Kelas Portal',
            'category' => 'Material & Konstruksi Renovasi',
            'targetDeliveryDate' => '2027-01-15',
            'fundingSource' => 'BOS',
            'items' => [[
                'sku' => $product->sku,
                'name' => $product->name,
                'unit' => $product->unit,
                'qty' => 2,
                'price' => 1000000,
            ]],
        ])->assertCreated();

        $portalOrder = SalesOrder::where('order_number', $portalRes->json('data.orderNumber'))->firstOrFail();
        $this->assertSame('Pengadaan Barang', $portalOrder->details['kategori'] ?? null);

        // 2. Marketing order upsert also standardizes on Pengadaan Barang
        Sanctum::actingAs($marketing);
        $this->putJson('/api/orders/ORD-REV1-001', [
            'version' => 0,
            'details' => [
                'clientId' => $customer->id,
                'clientName' => $customer->name,
                'projectId' => 'PRJ-REV1-001',
                'projectName' => 'Pengadaan Meja Kelas Marketing',
                'kategori' => 'Jasa Pemborongan/Konstruksi',
                'date' => '2026-12-10',
            ],
            'items' => [[
                'sku' => $product->sku,
                'name' => $product->name,
                'unit' => $product->unit,
                'qty' => 2,
                'price' => 1000000,
            ]],
        ])->assertOk();

        $mktOrder = SalesOrder::where('order_number', 'ORD-REV1-001')->firstOrFail();
        $this->assertSame('Pengadaan Barang', $mktOrder->details['kategori'] ?? null);

        // 3. SPJ project & Dokumen Perencanaan inherit and lock the exact same unified category
        $this->seed(SpjProjectSeeder::class);
        $project = SpjProject::where('project_id', 'PR00001')->firstOrFail();
        $paidOrder = $this->linkPaidSpjOrder($project, $marketing);
        $paidOrder->update([
            'items' => [[
                'sku' => $product->sku,
                'name' => $product->name,
                'qty' => 2,
                'unit' => $product->unit,
                'price' => 1000000,
            ]],
        ]);
        app(SpjProjectFromOrder::class)->sync($paidOrder);
        $project->refresh();

        $this->assertSame('Pengadaan Barang', $project->category);

        Sanctum::actingAs($admin);
        $this->putJson("/api/spj/projects/{$project->project_id}", [
            'category' => 'Jasa Pemeliharaan Berbeda',
        ])->assertOk();
        $project->refresh();
        $this->assertSame('Pengadaan Barang', $project->category);

        $this->putJson("/api/spj/projects/{$project->project_id}/documents/perencanaan", [
            'form_data' => [
                'category' => 'Kategori Salah Ketik Manual',
                'items' => $project->items,
            ],
        ])->assertOk();

        $perencanaanDoc = $project->documents()->where('doc_key', 'perencanaan')->firstOrFail()->fresh();
        $built = app(SpjDocumentContent::class)->build($project->fresh(), $perencanaanDoc, $perencanaanDoc->form_data ?? []);
        $this->assertSame('Pengadaan Barang', $built['category']);
    }

    public function test_public_portal_rejects_unregistered_customer_with_marketing_contact_guidance(): void
    {
        User::factory()->create(['role' => 'MARKETING', 'name' => 'Budi Hartono, S.T.']);
        $product = Product::create([
            'sku' => 'SKU-REV1-02',
            'name' => 'Kursi Guru',
            'category' => 'Mebeler',
            'unit' => 'UNIT',
            'stock' => 20,
            'sell_price' => 500000,
        ]);

        $res = $this->postJson('/api/public/orders', [
            'clientId' => 999999,
            'clientName' => 'SMAN Belum Terdaftar',
            'contactPerson' => 'Ibu Baru',
            'phone' => '081200001111',
            'email' => 'baru@sekolah.sch.id',
            'projectName' => 'Pengadaan Baru',
            'targetDeliveryDate' => '2027-01-15',
            'fundingSource' => 'BOP',
            'items' => [[
                'sku' => $product->sku,
                'name' => $product->name,
                'unit' => $product->unit,
                'qty' => 1,
                'price' => 500000,
            ]],
        ])->assertStatus(422);

        $message = (string) $res->json('message');
        $this->assertStringContainsStringIgnoringCase('belum terdaftar', $message);
        $this->assertStringContainsStringIgnoringCase('Marketing', $message);
    }
}
