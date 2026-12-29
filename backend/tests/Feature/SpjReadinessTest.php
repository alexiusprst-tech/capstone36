<?php

namespace Tests\Feature;

use App\Models\InvoicePayment;
use App\Models\InvoicePaymentProof;
use App\Models\SpjProject;
use App\Models\User;
use Database\Seeders\SpjProjectSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesPaidSpjOrder;
use Tests\TestCase;

class SpjReadinessTest extends TestCase
{
    use CreatesPaidSpjOrder, RefreshDatabase;

    public function test_only_verified_payments_unlock_the_queue_and_writes(): void
    {
        $this->seed(SpjProjectSeeder::class);
        $actor = User::factory()->create(['role' => 'ADMINISTRASI']);
        Sanctum::actingAs($actor);
        $project = SpjProject::where('project_id', 'PR00001')->firstOrFail();
        $url = '/api/spj/projects/'.$project->project_id;
        $this->getJson('/api/spj/projects')->assertOk()->assertJsonCount(0, 'data');
        $this->putJson($url, ['project_name' => 'Tidak boleh'])->assertUnprocessable();
        $this->postJson($url.'/bulk-generate', ['doc_keys' => ['spk', 'bast_sekolah']])->assertUnprocessable();
        $order = $this->linkPaidSpjOrder($project, $actor);
        $this->putJson($url, ['customer_name' => 'Instansi lain'])->assertForbidden();
        $this->getJson('/api/spj/projects')->assertOk()->assertJsonCount(1, 'data');
        $this->postJson($url.'/mark-ready')->assertUnprocessable();
        InvoicePayment::where('sales_order_id', $order->id)->update(['status' => 'pending']);
        $this->getJson('/api/spj/projects')->assertOk()->assertJsonCount(0, 'data');
        $this->postJson($url.'/mark-ready')->assertUnprocessable();
        Sanctum::actingAs(User::factory()->create(['role' => 'WAREHOUSE']));
        $this->postJson($url.'/mark-ready')->assertForbidden();
    }

    public function test_manual_demo_requires_the_approved_proof_on_this_payment(): void
    {
        $this->seed(SpjProjectSeeder::class);
        $actor = User::factory()->create(['role' => 'FINANCE']);
        Sanctum::actingAs($actor);
        $project = SpjProject::where('project_id', 'PR00001')->firstOrFail();
        $order = $this->linkPaidSpjOrder($project, $actor);
        $payment = InvoicePayment::where('sales_order_id', $order->id)->firstOrFail();
        $payment->update(['provider' => 'manual_demo', 'requires_manual_review' => true, 'verified_at' => null]);
        $this->getJson('/api/spj/projects')->assertOk()->assertJsonCount(0, 'data');
        $proof = InvoicePaymentProof::create(['invoice_payment_id' => $payment->id, 'file_path' => 'proof.png',
            'file_sha256' => str_repeat('a', 64), 'mime_type' => 'image/png', 'status' => 'pending']);
        $proof->update(['status' => 'approved', 'reviewed_by' => $actor->id, 'reviewed_at' => now()]);
        $this->getJson('/api/spj/projects')->assertOk()->assertJsonCount(1, 'data');
        $payment->update(['amount' => $payment->amount - 1]);
        $this->getJson('/api/spj/projects')->assertOk()->assertJsonCount(0, 'data');
    }

    public function test_admin_can_freeze_and_revise_the_pre_dispatch_bundle_before_handover(): void
    {
        $this->seed(SpjProjectSeeder::class);
        $actor = User::factory()->create(['role' => 'ADMINISTRASI']);
        Sanctum::actingAs($actor);
        $project = SpjProject::where('project_id', 'PR00001')->firstOrFail();
        $project->update(['warehouse_data' => [], 'warehouse_status' => 'PENDING', 'project_value' => 5000000,
            'items' => [['item_name' => 'Printer sekolah', 'quantity' => 1, 'unit' => 'unit', 'price' => 5000000]]]);
        $project->documents()->update(['file_path' => null, 'status' => 'DRAFT', 'form_data' => null]);
        $order = $this->linkPaidSpjOrder($project, $actor);
        $url = '/api/spj/projects/'.$project->project_id;
        $root = storage_path('framework/testing/spj-'.Str::uuid());
        config(['spj.storage_root' => $root]);
        try {
            foreach (['spk', 'faktur', 'kuitansi', 'surat_jalan'] as $key) {
                $this->postJson($url.'/documents/'.$key.'/generate')->assertOk();
            }
            $this->getJson($url.'/documents')->assertOk()->assertJsonPath('readiness.eligible', true)->assertJsonPath('readiness.ready', false);
            $this->postJson($url.'/mark-ready')->assertOk()->assertJsonPath('data.ready', true)->assertJsonPath('data.version', 1)
                ->assertJsonPath('data.ready_by', $actor->id);
            $this->postJson($url.'/mark-ready')->assertOk()->assertJsonPath('data.version', 1);
            $sourceItems = $order->items;
            $order->update(['items' => []]);
            $this->postJson($url.'/mark-ready')->assertUnprocessable();
            $order->update(['items' => $sourceItems]);
            $archive = DB::table('spj_ready_bundles')->sole();
            $manifest = json_decode($archive->manifest, true, flags: JSON_THROW_ON_ERROR);
            $this->assertCount(4, $manifest['documents']);
            foreach ($manifest['documents'] as $document) {
                $this->assertSame($document['sha256'], hash_file('sha256', $root.'/'.$document['path']));
            }

            $this->putJson($url.'/documents/spk', ['doc_number' => 'SPK-REVISI', 'form_data' => ['subject' => 'Revisi SPK']])->assertOk();
            $this->postJson($url.'/mark-ready')->assertUnprocessable();
            $this->postJson($url.'/documents/spk/generate')->assertOk();
            $this->postJson($url.'/mark-ready')->assertOk()->assertJsonPath('data.version', 2);
            $this->assertDatabaseCount('spj_ready_bundles', 2);
            $this->assertSame($archive->manifest, DB::table('spj_ready_bundles')->where('id', $archive->id)->value('manifest'));
            $this->assertFileExists($root.'/'.$manifest['documents']['spk']['path']);
        } finally {
            File::deleteDirectory($root);
        }
    }
}
