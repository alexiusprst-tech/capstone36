<?php

namespace Tests\Feature;

use App\Models\Driver;
use App\Models\SpjDocument;
use App\Models\SpjProject;
use App\Models\User;
use App\Services\SpjDocumentContent;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DriverManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_driver_crud_enforces_rbac_uniqueness_and_active_filtering(): void
    {
        $warehouse = User::factory()->create(['role' => 'WAREHOUSE']);
        $admin = User::factory()->create(['role' => 'ADMINISTRASI']);
        $marketing = User::factory()->create(['role' => 'MARKETING']);
        $supplier = User::factory()->create(['role' => 'SUPPLIER']);

        // Unauthenticated and non-internal roles blocked
        $this->getJson('/api/drivers')->assertUnauthorized();
        $this->actingAs($supplier, 'sanctum')->getJson('/api/drivers')->assertForbidden();

        // Marketing can read but cannot create
        $this->actingAs($marketing, 'sanctum')->getJson('/api/drivers')->assertOk();
        $this->actingAs($marketing, 'sanctum')->postJson('/api/drivers', ['name' => 'Pak Joko'])->assertForbidden();

        // Warehouse creates driver
        $created = $this->actingAs($warehouse, 'sanctum')
            ->postJson('/api/drivers', [
                'name' => 'Agus Setiawan',
                'phone' => '0812-1111-2222',
            ])
            ->assertCreated()
            ->assertJsonPath('data.name', 'Agus Setiawan')
            ->assertJsonPath('data.phone', '0812-1111-2222')
            ->assertJsonPath('data.is_active', true)
            ->assertJsonMissingPath('data.vehicle_plate');

        $driverId = (int) $created->json('data.id');

        // Case-insensitive duplicate name rejected with 422
        $this->actingAs($warehouse, 'sanctum')
            ->postJson('/api/drivers', ['name' => 'agus setiawan'])
            ->assertUnprocessable();

        // Second driver created by Administrasi
        $second = $this->actingAs($admin, 'sanctum')
            ->postJson('/api/drivers', [
                'name' => 'Budi Santoso',
            ])
            ->assertCreated();

        // Deactivate first driver -> excluded from default GET, included with include_inactive=1
        $this->actingAs($warehouse, 'sanctum')
            ->putJson("/api/drivers/{$driverId}", [
                'name' => 'Agus Setiawan',
                'phone' => '0812-1111-2222',
                'is_active' => false,
            ])
            ->assertOk()
            ->assertJsonPath('data.is_active', false);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/drivers')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.name', 'Budi Santoso');

        $this->actingAs($warehouse, 'sanctum')
            ->getJson('/api/drivers?include_inactive=1')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        // Delete second driver cleanly
        $secondId = (int) $second->json('data.id');
        $this->actingAs($warehouse, 'sanctum')
            ->deleteJson("/api/drivers/{$secondId}")
            ->assertOk();

        $this->assertDatabaseMissing('drivers', ['id' => $secondId]);
    }

    public function test_surat_jalan_spj_resolves_default_active_driver_when_empty_and_prefers_explicit_choice(): void
    {
        Driver::create(['name' => 'Hendra Wijaya', 'is_active' => true]);
        Driver::create(['name' => 'Agus Setiawan', 'is_active' => true]);
        Driver::create(['name' => 'Asep Nonaktif', 'is_active' => false]);

        $project = SpjProject::create([
            'project_id' => 'PRJ-DRV-001',
            'project_name' => 'Pengadaan Proyektor Kelas',
            'customer_name' => 'SMAN 5 Jakarta',
            'items' => [['item_name' => 'Proyektor', 'quantity' => 2, 'unit' => 'UNIT', 'price' => 3000000]],
            'warehouse_data' => [],
            'finance_data' => [],
            'metadata' => [],
            'status' => 'DIPROSES',
        ]);

        $doc = SpjDocument::create([
            'project_id' => $project->project_id,
            'doc_key' => 'surat_jalan',
            'doc_name' => 'Surat Jalan',
            'doc_order' => 12,
            'doc_number' => 'SJ-001/AAJ/XII/2026',
            'doc_date' => '08/12/2026',
            'form_data' => ['nama_supir' => ''],
            'status' => 'DRAFT',
        ]);

        $contentService = app(SpjDocumentContent::class);

        // Falls back to first active driver alphabetically ('Agus Setiawan'), skipping inactive 'Asep Nonaktif'
        $autoContent = $contentService->build($project, $doc, $doc->form_data ?? []);
        $this->assertSame('Agus Setiawan', $autoContent['driver_name']);

        // Explicit choice on Surat Jalan overrides default
        $doc->update(['form_data' => ['nama_supir' => 'Hendra Wijaya']]);
        $freshDoc = $doc->fresh();
        $explicitContent = $contentService->build($project, $freshDoc, $freshDoc->form_data ?? []);
        $this->assertSame('Hendra Wijaya', $explicitContent['driver_name']);
    }
}
