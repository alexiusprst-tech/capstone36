<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ProductApiTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->create(['role' => 'WAREHOUSE']));
    }

    public function test_can_list_products_with_pagination(): void
    {
        $response = $this->getJson('/api/products?per_page=10');

        $response->assertStatus(200)
            ->assertJsonStructure([
                'success',
                'data',
                'meta' => [
                    'current_page',
                    'last_page',
                    'per_page',
                    'total',
                    'total_stock',
                ],
            ]);
    }

    public function test_can_filter_products_by_search_or_category(): void
    {
        $response = $this->getJson('/api/products?search=Abate');

        $response->assertStatus(200)
            ->assertJson([
                'success' => true,
            ]);
    }

    public function test_can_get_categories_and_units(): void
    {
        $catRes = $this->getJson('/api/products/categories');
        $catRes->assertStatus(200)
            ->assertJsonStructure(['success', 'data']);

        $unitRes = $this->getJson('/api/products/units');
        $unitRes->assertStatus(200)
            ->assertJsonStructure(['success', 'data']);
    }

    public function test_can_create_update_and_delete_product(): void
    {
        $testSku = 'TEST-SKU-'.time();
        $createRes = $this->postJson('/api/products', [
            'sku' => $testSku,
            'name' => 'Barang Uji Coba',
            'category' => 'Uji Coba Kategori',
            'unit' => 'PCS',
            'stock' => 15,
            'sell_price' => 50000,
            'status' => 'Tersedia',
        ]);

        $createRes->assertStatus(201);
        $productId = $createRes->json('data.id');

        $updateRes = $this->putJson("/api/products/{$productId}", [
            'sku' => $testSku,
            'name' => 'Barang Uji Coba Diubah',
            'category' => 'Uji Coba Kategori',
            'unit' => 'PCS',
            'stock' => 20,
            'sell_price' => 55000,
            'status' => 'Tersedia',
        ]);
        $updateRes->assertStatus(200);

        $deleteRes = $this->deleteJson("/api/products/{$productId}");
        $deleteRes->assertStatus(200);
    }

    public function test_can_import_products(): void
    {
        $payload = [
            'duplicate_mode' => 'update',
            'items' => [
                [
                    'sku' => 'IMP-001',
                    'name' => 'Barang Impor 1',
                    'category' => 'Kategori Impor',
                    'unit' => 'KG',
                    'stock' => 5,
                    'sell_price' => 25000,
                    'status' => 'Tersedia',
                ],
            ],
        ];

        $res = $this->postJson('/api/products/import', $payload);
        $res->assertStatus(200)
            ->assertJsonStructure(['success', 'message', 'data']);

        // Clean up
        Product::where('sku', 'IMP-001')->delete();
    }

    public function test_archived_products_are_hidden_from_active_catalog_and_listed_via_archived_query_until_restored(): void
    {
        $activeId = $this->postJson('/api/products', [
            'sku' => 'ARC-ACTIVE-01',
            'name' => 'Laptop Operasional Aktif',
            'category' => 'Elektronik',
            'unit' => 'UNIT',
            'stock' => 10,
            'sell_price' => 8500000,
        ])->assertCreated()->json('data.id');

        $archivedId = $this->postJson('/api/products', [
            'sku' => 'ARC-TRASH-02',
            'name' => 'Monitor Lama Arsip',
            'category' => 'Elektronik',
            'unit' => 'UNIT',
            'stock' => 4,
            'sell_price' => 1750000,
        ])->assertCreated()->json('data.id');

        $this->deleteJson("/api/products/{$archivedId}")->assertOk();

        // Active catalog excludes archived product and exposes archived_total in meta.
        $activeRes = $this->getJson('/api/products?per_page=5000')
            ->assertOk()
            ->assertJsonPath('meta.archived_total', 1);

        $activeSkus = collect($activeRes->json('data'))->pluck('sku')->all();
        $this->assertContains('ARC-ACTIVE-01', $activeSkus);
        $this->assertNotContains('ARC-TRASH-02', $activeSkus);

        // Archived query lists only archived products and supports search.
        $this->getJson('/api/products?archived=1&per_page=5000')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $archivedId)
            ->assertJsonPath('data.0.sku', 'ARC-TRASH-02')
            ->assertJsonPath('data.0.is_archived', true)
            ->assertJsonPath('meta.archived_total', 1);

        $this->getJson('/api/products?archived=1&search=Laptop')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Non-Warehouse cannot restore archived product.
        Sanctum::actingAs(User::factory()->create(['role' => 'MARKETING']));
        $this->postJson("/api/products/{$archivedId}/restore")->assertForbidden();

        // Warehouse restores archived product back to active catalog.
        Sanctum::actingAs(User::factory()->create(['role' => 'WAREHOUSE']));
        $this->postJson("/api/products/{$archivedId}/restore")->assertOk();

        $this->getJson('/api/products?archived=1&per_page=5000')
            ->assertOk()
            ->assertJsonCount(0, 'data')
            ->assertJsonPath('meta.archived_total', 0);

        $restoredSkus = collect($this->getJson('/api/products?per_page=5000')->assertOk()->json('data'))
            ->pluck('sku')
            ->all();
        $this->assertContains('ARC-ACTIVE-01', $restoredSkus);
        $this->assertContains('ARC-TRASH-02', $restoredSkus);
        $this->assertNotEmpty($activeId);
    }
}
