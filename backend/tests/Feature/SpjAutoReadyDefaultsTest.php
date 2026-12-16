<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\SpjProject;
use App\Models\User;
use App\Services\SpjDocumentContent;
use App\Services\SpjProjectFromOrder;
use Database\Seeders\SpjProjectSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesPaidSpjOrder;
use Tests\TestCase;

class SpjAutoReadyDefaultsTest extends TestCase
{
    use CreatesPaidSpjOrder, RefreshDatabase;

    public function test_portal_order_defaults_and_existing_project_backfill_preserve_administration_edits(): void
    {
        $this->seed(SpjProjectSeeder::class);
        $project = SpjProject::where('project_id', 'PR00001')->firstOrFail();
        $project->update(['pic_name' => null, 'budget_ceiling' => 0, 'warehouse_status' => 'PENDING', 'warehouse_data' => []]);
        $order = $this->linkPaidSpjOrder($project, User::factory()->create());
        Customer::whereKey($order->customer_id)->update(['contact_person' => 'Ibu Master']);
        $order->update(['details' => [...$order->details, 'projectName' => 'Pengadaan kelas', 'contactPerson' => 'Ibu Portal', 'estimasiSelesai' => '2026-12-12'],
            'items' => [['sku' => 'AIR', 'name' => 'Air minum', 'qty' => 1, 'unit' => 'GALON', 'price' => 21999]]]);
        $service = app(SpjProjectFromOrder::class);
        $service->sync($order);
        $project->refresh();
        $this->assertSame('Ibu Portal', $project->pic_name);
        $this->assertEquals($order->grand_total, $project->budget_ceiling);
        $this->assertEquals(21999, $project->items[0]['price_offer']);
        $this->assertEquals(21999, $project->items[0]['price_nego']);

        $project->update(['pic_name' => null, 'budget_ceiling' => 77777, 'description' => 'Catatan Administrasi']);
        $order->update(['details' => [...$order->details, 'contactPerson' => '']]);
        $spk = $project->documents()->where('doc_key', 'spk')->firstOrFail();
        $spk->update(['doc_number' => 'SPK-EDIT', 'form_data' => ['notes' => 'Simpan saya'], 'is_data_complete' => false,
            'missing_requirements' => ['Butuh Gudang']]);
        $version = $spk->version;
        $migration = require database_path('migrations/2026_11_25_233000_backfill_spj_auto_ready_defaults.php');
        $migration->up();
        $project->refresh();
        $this->assertSame('Ibu Master', $project->pic_name);
        $this->assertEquals(77777, $project->budget_ceiling);
        $this->assertSame('Catatan Administrasi', $project->description);
        $spk->refresh();
        $this->assertSame('SPK-EDIT', $spk->doc_number);
        $this->assertSame(['notes' => 'Simpan saya'], $spk->form_data);
        $this->assertSame($version, $spk->version);
        $this->assertTrue($spk->is_data_complete);
        $this->assertEmpty($spk->missing_requirements);

        $bast = $project->documents()->where('doc_key', 'bast_company')->firstOrFail();
        $bast->doc_date = null;
        $content = app(SpjDocumentContent::class);
        $this->assertSame('12/12/2026', $content->build($project, $bast, [])['date']);
        $project->warehouse_data = ['delivery_date' => '2026-12-14'];
        $this->assertSame('14/12/2026', $content->build($project, $bast, [])['date']);
        $manual = $content->build($project, $bast, ['doc_date' => '2026-12-15']);
        $this->assertSame('15/12/2026', $manual['date']);
        $this->assertStringContainsString('Lima Belas Bulan Desember', $manual['spelled_legal_date']);
    }
}
