<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\ProductCategory;
use App\Models\ProductUnit;
use App\Models\User;
use App\Services\JiraService;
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

    public function test_aud015_jira_service_reads_from_config_cache_safe_values(): void
    {
        config([
            'services.jira.host' => 'https://example.atlassian.net/',
            'services.jira.email' => 'bot@example.test',
            'services.jira.token' => 'test-token',
            'services.jira.project_key' => 'CAPS',
        ]);

        $service = new JiraService;
        $ref = new \ReflectionClass($service);

        $hostProp = $ref->getProperty('host');
        $emailProp = $ref->getProperty('email');
        $projectProp = $ref->getProperty('projectKey');

        $this->assertSame('https://example.atlassian.net', $hostProp->getValue($service));
        $this->assertSame('bot@example.test', $emailProp->getValue($service));
        $this->assertSame('CAPS', $projectProp->getValue($service));
    }
}
