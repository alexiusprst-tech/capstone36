<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\InvoicePayment;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SpjProject;
use App\Models\User;
use App\Services\InvoicePaymentService;
use App\Services\SpjDocumentContent;
use Database\Seeders\DocumentTemplateSeeder;
use Database\Seeders\SpjProjectSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\Concerns\CreatesPaidSpjOrder;
use Tests\TestCase;

class SpjIntegratedTest extends TestCase
{
    use CreatesPaidSpjOrder, RefreshDatabase;

    protected User $user;

    private string $outputRoot;

    protected function setUp(): void
    {
        parent::setUp();
        $this->outputRoot = storage_path('framework/testing/spj-'.Str::uuid());
        config(['spj.storage_root' => $this->outputRoot]);
        $this->seed(DocumentTemplateSeeder::class);
        $this->seed(SpjProjectSeeder::class);

        $this->user = User::factory()->create(['role' => 'ADMINISTRASI']);
        Sanctum::actingAs($this->user);
        $this->linkPaidSpjOrder(SpjProject::where('project_id', 'PR00001')->firstOrFail(), $this->user);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->outputRoot);
        parent::tearDown();
    }

    public function test_paid_portal_order_generates_fourteen_documents_before_shipping_and_keeps_photos_manual(): void
    {
        config(['services.midtrans.manual_demo' => true, 'services.midtrans.is_production' => false]);
        Storage::fake('local');
        $marketing = User::factory()->create(['role' => 'MARKETING']);
        $finance = User::factory()->create(['role' => 'FINANCE']);
        $customer = Customer::factory()->create(['name' => 'SMK Kasus Air Mineral']);
        $product = Product::create(['sku' => 'GALON19', 'name' => 'Air mineral isi ulang', 'category' => 'Minuman', 'unit' => 'GALON', 'stock' => 8, 'sell_price' => 21999]);
        $portal = $this->postJson('/api/public/orders', [
            'clientId' => $customer->id, 'contactPerson' => 'Ibu Ratih', 'phone' => '08123456789',
            'email' => 'ratih@example.test', 'projectName' => 'Air Minum Sekolah',
            'items' => [['sku' => $product->sku, 'name' => $product->name, 'unit' => 'GALON', 'qty' => 1, 'price' => 21999]],
        ])->assertCreated()->json('data');
        $number = $portal['orderNumber'];
        $order = SalesOrder::where('order_number', $number)->firstOrFail();
        Sanctum::actingAs($marketing);
        $this->postJson('/api/orders/'.$number.'/submit', ['version' => $order->version])->assertOk();
        Sanctum::actingAs(User::factory()->create(['role' => 'DIREKTUR']));
        $this->postJson('/api/orders/'.$number.'/approve')->assertOk();
        Sanctum::actingAs($finance);
        $this->postJson('/api/orders/'.$number.'/invoice', ['invoiceDate' => now()->toDateString(),
            'dueDate' => now()->addWeek()->toDateString(), 'paymentType' => 'Penuh'])->assertOk();
        $order->refresh();
        $payment = InvoicePayment::create(['sales_order_id' => $order->id, 'customer_id' => $order->customer_id,
            'invoice_number' => $order->invoice['invoiceNumber'], 'provider' => 'midtrans', 'provider_order_id' => 'SIM-SPJ-AUTO',
            'payment_method' => 'Virtual Account', 'payment_channel' => 'bca', 'va_number' => '1122334455', 'requires_manual_review' => true,
            'amount' => $order->grand_total, 'currency' => 'IDR', 'status' => 'pending', 'expires_at' => now()->addHour()]);
        $proof = app(InvoicePaymentService::class)->submitProof($order, $payment->id, UploadedFile::fake()->image('transfer.png'));
        $this->postJson('/api/orders/'.$number.'/payments/manual-settlement', ['invoiceNumber' => $payment->invoice_number,
            'amount' => 24419, 'proofId' => $proof->id])->assertOk();

        Sanctum::actingAs($this->user);
        $url = '/api/spj/projects/'.$portal['projectId'];
        $documents = collect($this->getJson($url.'/documents')->assertOk()->json('data'));
        $keys = array_slice(array_keys(SpjDocumentContent::TITLES), 0, 14);
        $this->assertSame($keys, $documents->where('is_data_complete', true)->pluck('doc_key')->values()->all());
        $this->assertFalse($documents->last()['is_data_complete']);
        $this->assertSame('bukti_foto', $documents->last()['doc_key']);
        $this->postJson($url.'/documents/bukti_foto/generate', ['form_data' => ['photos' => [['title' => 'Dokumentasi']]]])->assertUnprocessable();
        $this->postJson($url.'/bulk-generate', ['doc_keys' => $keys])->assertOk()
            ->assertJsonPath('data.success_count', 14)->assertJsonPath('data.failed_count', 0);
        foreach ($keys as $key) {
            $word = $this->get($url.'/documents/'.$key.'/download?format=docx')->assertOk()->baseResponse->getFile();
            $zip = new \ZipArchive;
            $this->assertTrue($zip->open($word->getPathname()), $key);
            $this->assertNotFalse($zip->getFromName('word/document.xml'), $key);
            $zip->close();
            $pdf = $this->get($url.'/documents/'.$key.'/download?format=pdf')->assertOk()->baseResponse->getFile();
            $this->assertSame('%PDF-', file_get_contents($pdf->getPathname(), false, null, 0, 5), $key);
        }
        $project = SpjProject::where('project_id', $portal['projectId'])->firstOrFail();
        $this->assertSame('PENDING', $project->warehouse_status);
        $this->assertEmpty($project->warehouse_data['delivery_date'] ?? null);
        $this->assertEquals(8, $product->fresh()->stock);
        $this->assertDatabaseCount('spj_ready_bundles', 0);
    }

    /**
     * Test fetching list of SPJ projects
     */
    public function test_can_fetch_spj_projects(): void
    {
        $response = $this->getJson('/api/spj/projects');

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonStructure([
                'success',
                'message',
                'data' => [
                    '*' => [
                        'id',
                        'project_id',
                        'project_name',
                        'customer_name',
                    ],
                ],
            ]);
    }

    /**
     * Test fetching exactly 15 documents in fixed vertical sequence
     */
    public function test_project_has_exactly_15_ordered_documents(): void
    {
        $response = $this->getJson('/api/spj/projects/PR00001/documents');

        $response->assertStatus(200)
            ->assertJsonPath('success', true);

        $docs = $response->json('data');
        $this->assertCount(15, $docs);

        $expectedOrder = [
            'cover_project',
            'perencanaan',
            'hps',
            'spph',
            'penawaran',
            'klarifikasi_nego',
            'permintaan_penawaran',
            'spk',
            'hasil_pemeriksaan',
            'bast_sekolah',
            'bast_company',
            'surat_jalan',
            'faktur',
            'kuitansi',
            'bukti_foto',
        ];

        foreach ($expectedOrder as $index => $expectedKey) {
            $this->assertEquals($expectedKey, $docs[$index]['doc_key']);
            $this->assertEquals($index + 1, $docs[$index]['doc_order']);
        }
    }

    /**
     * Test updating project data across 4 quadrants
     */
    public function test_can_update_project_data(): void
    {
        $response = $this->putJson('/api/spj/projects/PR00001', [
            'project_name' => 'pengadaan komputer sekolah update',
            'budget_ceiling' => 120000000,
            'funding_source' => 'BOP',
            'pic_name' => 'Dr. Endang M.Pd',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.project_name', 'pengadaan komputer sekolah update')
            ->assertJsonPath('data.pic_name', 'Dr. Endang M.Pd');
    }

    /**
     * Test generating a document (Penawaran)
     */
    public function test_can_generate_document(): void
    {
        $response = $this->postJson('/api/spj/projects/PR00001/documents/penawaran/generate', [
            'form_data' => [
                'subject' => 'Surat Penawaran Pengadaan Komputer Uji',
            ],
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.doc_key', 'penawaran');

        $this->assertNotEmpty($response->json('download_url'));
    }

    /**
     * Test downloading generated document
     */
    public function test_can_download_document(): void
    {
        // Generate first to ensure file exists in storage
        $this->postJson('/api/spj/projects/PR00001/documents/penawaran/generate', []);

        $response = $this->get('/api/spj/projects/PR00001/documents/penawaran/download');

        $response->assertStatus(200);
        $this->assertTrue(str_contains($response->headers->get('content-type') ?? '', 'wordprocessingml.document'));
    }

    /**
     * Test bulk generating multiple documents
     */
    public function test_can_bulk_generate_documents(): void
    {
        $response = $this->postJson('/api/spj/projects/PR00001/bulk-generate', [
            'doc_keys' => ['hps', 'spph', 'penawaran'],
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.success_count', 3);
    }

    /**
     * Test uploading external document
     */
    public function test_can_upload_external_document(): void
    {
        Storage::fake('local');
        $fakeFile = UploadedFile::fake()->create('bukti_foto_lapangan.jpg', 500, 'image/jpeg');

        $response = $this->postJson('/api/spj/projects/PR00001/documents/bukti_foto/upload-external', [
            'file' => $fakeFile,
            'doc_number' => 'DOK-FOTO-001',
            'doc_date' => '2026-10-09',
            'notes' => 'Dokumentasi serah terima di lab komputer sekolah',
        ]);

        $response->assertStatus(200)
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.status', 'DOKUMEN_EKSTERNAL');
    }
}
