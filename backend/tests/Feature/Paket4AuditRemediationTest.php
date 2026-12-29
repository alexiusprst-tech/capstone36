<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class Paket4AuditRemediationTest extends TestCase
{
    use RefreshDatabase;

    public function test_aud015_get_categories_and_units_do_not_mutate_database(): void
    {
        Product::create([
            'sku' => 'AUD015-01',
            'name' => 'Barang Kategori Virtual',
            'category' => 'Kategori Belum Terdaftar',
            'unit' => 'SET-BARU',
            'stock' => 5,
            'sell_price' => 25000,
        ]);

        Sanctum::actingAs(User::factory()->create(['role' => 'WAREHOUSE']));

        $catCountBefore = ProductCategory::count();
        $unitCountBefore = ProductUnit::count();

        $catRes = $this->getJson('/api/products/categories')->assertOk();
        $unitRes = $this->getJson('/api/products/units')->assertOk();

        $this->assertSame($catCountBefore, ProductCategory::count(), 'GET /api/products/categories must not insert rows.');
        $this->assertSame($unitCountBefore, ProductUnit::count(), 'GET /api/products/units must not insert rows.');

        $this->assertTrue(collect($catRes->json('data'))->contains('name', 'Kategori Belum Terdaftar'));
        $this->assertTrue(collect($unitRes->json('data'))->contains('name', 'SET-BARU'));
    }
}
