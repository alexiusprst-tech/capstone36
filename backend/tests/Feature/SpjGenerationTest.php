<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SpjDocument;
use App\Models\SpjProject;
use App\Models\User;
use App\Services\SpjDocumentContent;
use App\Services\SpjService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use setasign\Fpdi\Fpdi;
use Tests\Concerns\CreatesPaidSpjOrder;
use Tests\TestCase;
use ZipArchive;

class SpjGenerationTest extends TestCase
{
    use CreatesPaidSpjOrder;
    use RefreshDatabase;

    private string $outputRoot;

    private SpjProject $project;

    protected function setUp(): void
    {
        parent::setUp();
        $this->outputRoot = storage_path('framework/testing/spj-'.Str::uuid());
        config(['spj.storage_root' => $this->outputRoot]);
        Sanctum::actingAs(User::factory()->create(['role' => 'ADMINISTRASI']));
        $this->project = SpjProject::create([
            'project_id' => 'SPJ-QA', 'project_name' => 'Pengadaan Peralatan Workshop',
            'customer_name' => 'SMK Contoh Bogor', 'company_name' => 'CV ALPHARO ARTHA JAYA',
            'activity_name' => 'Pengadaan Sarana Workshop 2026', 'fiscal_year' => '2026',
            'funding_source' => 'BOS Kinerja & Afirmasi', 'budget_ceiling' => 1000000,
            'account_code' => '5.02.01', 'project_value' => 98550, 'invoice_paid' => 98550,
            'pic_name' => 'Siti Wulandari', 'pic_title' => 'Kepala Sekolah', 'pic_nip' => '198001012006042001',
            'city_signature' => 'Bogor', 'warehouse_status' => 'TERKIRIM', 'finance_status' => 'LUNAS',
            'warehouse_data' => ['driver_name' => 'Dedi Saputra', 'vehicle_plate' => 'F 1234 AA', 'delivery_date' => '2026-11-07'],
            'director_approval' => ['status' => 'Disetujui', 'name' => 'Budi Santoso', 'title' => 'Direktur'],
            'items' => $this->items(), 'metadata' => ['customer_address' => 'Jalan Pendidikan No. 10, Bogor'],
        ]);
        $order = $this->linkPaidSpjOrder($this->project, auth()->user());
        $order->forceFill(['subtotal' => 90000, 'tax' => 8550, 'invoice' => [
            ...$order->invoice, 'invoiceDate' => '2026-11-07', 'paidAt' => '2026-11-07T10:00:00+07:00',
            'receipt' => ['salesInvoiceNumber' => 'FK/QA/2026', 'number' => 'KUI/QA/2026'],
        ]])->save();
        foreach (array_keys(SpjDocumentContent::TITLES) as $index => $key) {
            SpjDocument::create(['project_id' => 'SPJ-QA', 'doc_key' => $key, 'doc_order' => $index + 1,
                'doc_name' => SpjDocumentContent::TITLES[$key], 'status' => 'DRAFT', 'doc_number' => 'QA/'.$key.'/2026', 'doc_date' => '07/11/2026']);
        }
    }

    protected function tearDown(): void
    {
        // Only remove the unique directory this test owns, never project uploads.
        if (is_dir($this->outputRoot) && str_starts_with(realpath($this->outputRoot), realpath(storage_path('framework/testing')).DIRECTORY_SEPARATOR.'spj-')) {
            File::deleteDirectory($this->outputRoot);
        }
        parent::tearDown();
    }

    private function items(): array
    {
        return [
            ['item_name' => 'Gelas & Tutup <Kaca>', 'quantity' => 2, 'unit' => 'Buah', 'price' => 15000, 'price_nego' => 15000],
            ['item_name' => 'Piring Makan', 'quantity' => 3, 'unit' => 'Buah', 'price' => 20000, 'price_nego' => 20000],
        ];
    }

    private function url(string $key, string $action = 'download'): string
    {
        return '/api/spj/projects/SPJ-QA/documents/'.$key.'/'.$action;
    }

    private function doc(string $key): SpjDocument
    {
        return $this->project->documents()->where('doc_key', $key)->firstOrFail();
    }

    private function text(string $path): string
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $dom = new \DOMDocument;
        $this->assertTrue($dom->loadXML($zip->getFromName('word/document.xml'), LIBXML_NONET));
        $zip->close();

        return $dom->textContent;
    }

    private function assertReferenceHeader(string $path, ?string $expectedLogo = null): void
    {
        $zip = new ZipArchive;
        $this->assertTrue($zip->open($path));
        $dom = new \DOMDocument;
        $this->assertTrue($dom->loadXML($zip->getFromName('word/document.xml'), LIBXML_NONET));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $xpath->registerNamespace('wp', 'http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing');
        $xpath->registerNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');
        $table = '/w:document/w:body/w:tbl[1]';
        $value = fn ($query) => $xpath->evaluate('string('.$query.')');
        $this->assertSame(2, $xpath->query($table.'/w:tr[1]/w:tc')->length);
        $this->assertSame('9640', $value($table.'/w:tblPr/w:tblW/@w:w'));
        $this->assertSame('fixed', $value($table.'/w:tblPr/w:tblLayout/@w:type'));
        $this->assertSame('1300', $value($table.'/w:tblGrid/w:gridCol[1]/@w:w'));
        $this->assertSame('8340', $value($table.'/w:tblGrid/w:gridCol[2]/@w:w'));
        $this->assertSame('720000', $value($table.'//wp:extent/@cx'));
        $this->assertSame('720000', $value($table.'//wp:extent/@cy'));
        $this->assertSame('40', $value($table.'/w:tr[1]/w:tc[2]/w:p[3]/w:r/w:rPr/w:sz/@w:val'));
        $this->assertSame('Arial', $value($table.'/w:tr[1]/w:tc[2]/w:p[3]/w:r/w:rPr/w:rFonts/@w:ascii'));
        $this->assertSame('nil', $value($table.'/w:tblPr/w:tblBorders/w:bottom/@w:val'));
        $postal = $table.'/following-sibling::w:p[1]';
        $this->assertStringStartsWith('Kode Pos : ', $value($postal.'/w:r/w:t'));
        $this->assertSame('right', $value($postal.'/w:pPr/w:jc/@w:val'));
        $this->assertSame('18', $value($postal.'/w:pPr/w:pBdr/w:bottom/@w:sz'));
        $this->assertSame('18', $value($postal.'/w:r/w:rPr/w:sz/@w:val'));
        $this->assertStringNotContainsString("\u{FFFD}", $xpath->query($table)->item(0)->textContent);
        $blip = $xpath->query($table.'//a:blip')->item(0);
        $this->assertNotNull($blip);
        $id = $blip->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'embed');
        $rels = new \DOMDocument;
        $rels->loadXML($zip->getFromName('word/_rels/document.xml.rels'));
        $target = null;
        foreach ($rels->documentElement->childNodes as $relation) {
            if ($relation instanceof \DOMElement && $relation->getAttribute('Id') === $id) {
                $target = 'word/'.$relation->getAttribute('Target');
            }
        }
        $this->assertNotNull($target);
        $image = $zip->getFromName($target);
        $this->assertNotFalse($image);
        if ($expectedLogo !== null) {
            $this->assertSame(hash('sha256', $expectedLogo), hash('sha256', $image));
        }
        $zip->close();
    }

    public function test_download_draft_never_generates_documents(): void
    {
        $before = $this->doc('perencanaan');
        foreach (['docx', 'pdf'] as $format) {
            $this->getJson($this->url('perencanaan').'?format='.$format)->assertNotFound();
        }
        $this->assertSame($before->version, $before->fresh()->version);
        $this->assertNull($before->fresh()->file_path);
    }

    public function test_all_fifteen_documents_generate_then_download_filled_word_and_pdf_from_saved_input(): void
    {
        $numberedDocs = ['spph', 'penawaran', 'klarifikasi_nego', 'permintaan_penawaran', 'spk', 'hasil_pemeriksaan', 'bast_sekolah', 'bast_company', 'surat_jalan', 'faktur', 'kuitansi'];
        $datedDocs = ['perencanaan', 'spph', 'penawaran', 'klarifikasi_nego', 'permintaan_penawaran', 'spk', 'hasil_pemeriksaan', 'bast_sekolah', 'bast_company', 'surat_jalan', 'faktur', 'kuitansi'];
        $picSignedDocs = ['perencanaan', 'hps', 'spph', 'klarifikasi_nego', 'permintaan_penawaran', 'spk', 'hasil_pemeriksaan', 'bast_sekolah', 'bast_company', 'surat_jalan', 'kuitansi', 'bukti_foto'];
        $alpharoDocs = ['penawaran', 'bast_company', 'surat_jalan', 'faktur', 'kuitansi', 'bukti_foto'];

        foreach (SpjDocumentContent::TITLES as $key => $title) {
            $form = ['doc_number' => 'INPUT/'.$key.'/2026', 'doc_date' => '07/11/2026', 'items' => $this->items(),
                'keterangan' => 'Catatan admin khusus '.$key, 'waktu_pelaksanaan' => '30 Hari Kalender',
                'hasil_pemeriksaan' => 'Sesuai spesifikasi', 'nego_result' => 'Sepakat',
                'jumlah' => 98550, 'metode' => 'Transfer Bank', 'lokasi' => 'Workshop Sekolah',
                'photos' => [['title' => 'Serah terima peralatan', 'desc' => 'Diterima lengkap oleh sekolah']]];
            if ($key === 'bukti_foto') {
                $photo = UploadedFile::fake()->image('dokumentasi.png', 120, 90);
                $form['photos'][0]['data_url'] = 'data:image/png;base64,'.base64_encode(file_get_contents($photo->getPathname()));
            }
            $this->putJson('/api/spj/projects/SPJ-QA/documents/'.$key, ['form_data' => $form])->assertOk();
            $this->postJson($this->url($key, 'generate'))->assertOk();
            $word = $this->get($this->url($key))->assertOk();
            $word->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
            $text = $this->text($word->baseResponse->getFile()->getPathname());
            $number = match ($key) {
                'faktur' => 'FK/QA/2026', 'kuitansi' => 'KUI/QA/2026', default => 'INPUT/'.$key.'/2026'
            };

            $this->assertStringContainsString($title, $text, $key);
            $this->assertStringContainsString('Catatan admin khusus '.$key, $text, $key);
            $this->assertSame($number, $this->doc($key)->doc_number, $key);
            if ($key === 'kuitansi') {
                $this->assertStringContainsString('SMK CONTOH BOGOR', $text, $key);
            } else {
                $this->assertStringContainsString('SMK Contoh Bogor', $text, $key);
            }
            if (in_array($key, $numberedDocs, true)) {
                $this->assertStringContainsString($number, $text, $key);
            }
            if (in_array($key, $datedDocs, true)) {
                $expectedDate = in_array($key, ['hasil_pemeriksaan', 'bast_sekolah', 'bast_company'], true)
                    ? 'Tanggal Tujuh Bulan November Tahun Dua Ribu Dua Puluh Enam'
                    : '7 November 2026';
                $this->assertStringContainsString($expectedDate, $text, $key);
            }
            if (in_array($key, $picSignedDocs, true)) {
                $this->assertStringContainsString('Siti Wulandari', $text, $key);
            }
            if (! in_array($key, ['cover_project', 'bast_company', 'kuitansi', 'bukti_foto'], true)) {
                $this->assertStringContainsString('Gelas & Tutup <Kaca>', $text, $key);
                $this->assertStringContainsString('Piring Makan', $text, $key);
            }
            if ($key === 'perencanaan') {
                $this->assertStringContainsString('LAMPIRAN DOKUMEN PERENCANAAN', $text);
                $this->assertStringContainsString('30 Hari Kalender', $text);
                $this->assertStringNotContainsString('HARGA PERKIRAAN SENDIRI', $text);
                $this->assertStringNotContainsString('Netto', $text);
                $this->assertStringNotContainsString('Bruto', $text);
            }
            if ($key === 'hps') {
                $this->assertStringContainsString('Rp 99.900', $text);
            }
            if ($key === 'faktur') {
                $this->assertStringContainsString('Rp 98.550', $text);
            }
            if ($key === 'kuitansi') {
                $this->assertStringContainsString('Sembilan Puluh Delapan Ribu Lima Ratus Lima Puluh Rupiah', $text);
            }
            if ($key === 'bukti_foto') {
                $this->assertStringNotContainsString('Serah terima peralatan', $text);
                $this->assertStringNotContainsString('Foto 1:', $text);
            }
            $pdf = $this->get($this->url($key).'?format=pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $pdfPath = $pdf->baseResponse->getFile()->getPathname();
            $pdfBytes = file_get_contents($pdfPath);
            $this->assertStringStartsWith('%PDF-', $pdfBytes);
            $this->assertGreaterThan(5000, filesize($pdfPath));
            if (in_array($key, $alpharoDocs, true)) {
                $this->assertGreaterThanOrEqual(2, substr_count($pdfBytes, '/Subtype /Image'), "Alpharo stationery images missing in {$key} PDF");
            }
            if (in_array($key, ['perencanaan', 'klarifikasi_nego'], true)) {
                preg_match_all('/\/Count\s+(\d+)/', $pdfBytes, $pageCounts);
                $this->assertGreaterThanOrEqual(2, max(array_map('intval', $pageCounts[1] ?: [0])), "{$key} PDF must have at least 2 pages");
            }
            if (in_array($key, ['cover_project', 'bast_company'], true)) {
                preg_match_all('/\/Count\s+(\d+)/', $pdfBytes, $pageCounts);
                $this->assertSame(1, max(array_map('intval', $pageCounts[1] ?: [0])), "{$key} PDF must fit cleanly on 1 single page");
            }
            if ($export = getenv('SPJ_QA_EXPORT')) {
                File::ensureDirectoryExists($export);
                File::copy($word->baseResponse->getFile()->getPathname(), $export.'/'.$key.'.docx');
                File::copy($pdfPath, $export.'/'.$key.'.pdf');
            }
        }
    }

    public function test_only_explicit_generation_creates_a_new_revision_after_input_changes(): void
    {
        $this->postJson($this->url('perencanaan', 'generate'))->assertOk();
        $first = $this->doc('perencanaan');
        $this->get($this->url('perencanaan'))->assertOk();
        $this->assertSame($first->version, $this->doc('perencanaan')->version);
        $this->putJson('/api/spj/projects/SPJ-QA/documents/perencanaan', ['form_data' => ['doc_date' => $first->doc_date]])->assertOk();
        $this->getJson($this->url('perencanaan'))->assertNotFound();
        $this->postJson($this->url('perencanaan', 'generate'))->assertOk();
        $this->assertSame('FINAL', $this->doc('perencanaan')->status);
        $this->project->update(['customer_name' => 'Sekolah Baru']);
        $this->get($this->url('perencanaan'))->assertOk();
        $this->assertSame($first->file_path, $this->doc('perencanaan')->file_path);
        $this->postJson($this->url('perencanaan', 'generate'))->assertOk();
        $this->assertFileExists($first->full_path);
        $this->assertNotSame($first->file_path, $this->doc('perencanaan')->file_path);
        $this->assertStringContainsString('Sekolah Baru', $this->text($this->doc('perencanaan')->full_path));
        $this->putJson('/api/spj/projects/SPJ-QA/documents/perencanaan', ['form_data' => ['items' => [['item_name' => 'Kursi Lipat', 'quantity' => 4, 'price' => 25000, 'unit' => 'Buah']]]])->assertOk()->assertJsonPath('data.status', 'DRAFT');
        $this->getJson($this->url('perencanaan').'?format=pdf')->assertNotFound();
        $this->postJson($this->url('perencanaan', 'generate'))->assertOk();
        $this->get($this->url('perencanaan').'?format=pdf')->assertOk();
        $text = $this->text($this->doc('perencanaan')->full_path);
        $this->assertStringContainsString('Kursi Lipat', $text);
        $this->assertStringNotContainsString('Rp 100.000', $text);
        $this->assertStringNotContainsString('Piring Makan', $text);
        $this->assertNull($this->doc('hps')->file_path);
    }

    public function test_spk_and_other_priced_documents_use_the_same_tax_and_amount_in_words(): void
    {
        $form = [
            'items' => [['item_name' => 'Air Mineral (Isi Ulang 19 Ltr)', 'quantity' => 1, 'unit' => 'GALON', 'price' => 21999]],
            'ppn_rate' => 0, 'pph_rate' => 1.5, 'nilai_setelah_pph' => 10,
        ];
        foreach (['spk', 'hps', 'penawaran', 'permintaan_penawaran', 'klarifikasi_nego'] as $key) {
            $content = app(SpjDocumentContent::class)->build($this->project, $this->doc($key), $form);
            $this->assertEquals([21999, 2420, 24419], [$content['subtotal'], $content['vat'], $content['gross']], $key);
            $this->assertSame('Dua Puluh Empat Ribu Empat Ratus Sembilan Belas Rupiah', $content['terbilang']);
            $blocks = json_encode($content['blocks'], JSON_THROW_ON_ERROR);
            $this->assertStringContainsString('PPN 11%', $blocks);
            $this->assertStringContainsString('Rp 24.419', $blocks);
            $this->assertStringNotContainsString('PPH', strtoupper($blocks));
        }
        // At half a rupiah, VAT is the difference between the displayed inclusive and base amounts.
        $form['items'] = array_fill(0, 2, ['item_name' => 'Kertas', 'quantity' => 1, 'price' => 100.25, 'unit' => 'PCS']);
        $content = app(SpjDocumentContent::class)->build($this->project, $this->doc('spk'), $form);
        $this->assertEquals([201, 22, 223], [$content['subtotal'], $content['vat'], $content['gross']]);
        foreach (['display_total' => 201, 'vat' => 22, 'gross' => 223] as $column => $total) {
            $this->assertEquals($total, array_sum(array_column($content['items'], $column)));
        }
    }

    public function test_negotiated_price_uses_fixed_vat_despite_legacy_form_rate(): void
    {
        $items = [['item_name' => 'Meja', 'quantity' => 2.5, 'unit' => 'M', 'original_price' => 20000, 'price_nego' => 19000, 'nego_price' => 18000]];
        $this->postJson($this->url('klarifikasi_nego', 'generate'), ['form_data' => ['items' => $items, 'ppn_rate' => 0]])->assertOk();
        $text = $this->text($this->doc('klarifikasi_nego')->full_path);
        $this->assertStringContainsString('Rp 20.000', $text);
        $this->assertStringContainsString('Rp 18.000', $text);
        $this->assertStringContainsString('2,5', $text);
        $this->assertStringContainsString('Disetujui', $text);
        $this->assertStringNotContainsString('Rp 19.000', $text);

        // Surat Pesanan applies the negotiated price with fixed 11% PPN (45.000 + 4.950 = 49.950)
        $this->postJson($this->url('permintaan_penawaran', 'generate'), ['form_data' => ['items' => $items, 'ppn_rate' => 0]])->assertOk();
        $poText = $this->text($this->doc('permintaan_penawaran')->full_path);
        $this->assertStringContainsString('Rp 45.000', $poText);
        $this->assertStringContainsString('PPN 11%', $poText);
        $this->assertStringContainsString('Rp 49.950', $poText);
    }

    public function test_missing_or_invalid_input_and_unmet_business_requirements_never_return_blank_masters(): void
    {
        foreach ([['items' => []], ['items' => 'invalid'], ['items' => ['invalid']], ['items' => [['item_name' => 'Meja', 'quantity' => -1]]], ['doc_date' => '31/02/2026']] as $form) {
            $this->postJson($this->url('perencanaan', 'generate'), ['form_data' => $form])->assertUnprocessable();
        }
        $this->assertNull($this->doc('perencanaan')->file_path);
        $this->project->update(['director_approval' => ['status' => 'Menunggu']]);
        $order = SalesOrder::where('order_number', 'ORD-SPJ-QA')->firstOrFail();
        $order->forceFill(['grand_total' => 5000000, 'approved_by' => null, 'approved_at' => null])->save();
        $service = app(SpjService::class);
        $this->assertFalse($service->validateDocumentData($this->project, 'penawaran')['is_complete']);
        $order->forceFill(['approved_by' => User::factory()->create(['role' => 'DIREKTUR'])->id, 'approved_at' => now()])->save();
        $this->assertTrue($service->validateDocumentData($this->project, 'penawaran')['is_complete']);
    }

    public function test_single_kuitansi_requires_full_payment_and_leaves_other_documents_in_draft(): void
    {
        $this->project->update(['finance_status' => 'BELUM LUNAS', 'invoice_paid' => 0]);
        $this->postJson($this->url('kuitansi', 'generate'))->assertUnprocessable();
        $this->assertNull($this->doc('kuitansi')->file_path);
        $this->project->update(['finance_status' => 'LUNAS', 'invoice_paid' => $this->project->project_value]);
        $this->postJson($this->url('kuitansi', 'generate'))->assertOk();
        $this->assertSame(['kuitansi'], $this->project->documents()->whereNotNull('file_path')->pluck('doc_key')->all());
        $this->assertSame(14, $this->project->documents()->where('status', 'DRAFT')->count());
        $pdfRes = $this->get($this->url('kuitansi').'?format=pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $pdfBytes = file_get_contents($pdfRes->baseResponse->getFile()->getPathname());
        $this->assertStringStartsWith('%PDF-', $pdfBytes);
        // Official Alpharo Kuitansi stationery embeds the A4 background + logo + yellow nominal box images.
        $this->assertGreaterThanOrEqual(2, substr_count($pdfBytes, '/Subtype /Image'));

        $this->postJson($this->url('kuitansi', 'generate'), [
            'form_data' => ['untuk_pembayaran' => 'Pembayaran khusus perlengkapan praktik siswa'],
        ])->assertOk();
        $wordRes = $this->get($this->url('kuitansi'))->assertOk();
        $this->assertStringContainsString('Pembayaran khusus perlengkapan praktik siswa', $this->text($wordRes->baseResponse->getFile()->getPathname()));

        $this->postJson($this->url('bast_sekolah', 'generate'), [
            'form_data' => ['pic_nip' => 'NIP. 19820415 200901 1 003'],
        ])->assertOk();
        $bastWord = $this->text($this->get($this->url('bast_sekolah'))->assertOk()->baseResponse->getFile()->getPathname());
        $this->assertStringContainsString('NIP. 19820415 200901 1 003', $bastWord);
        $this->assertStringNotContainsString('NIP. NIP.', $bastWord);
    }

    public function test_original_photo_survives_generation_and_is_embedded_in_both_formats(): void
    {
        $this->project->update(['warehouse_status' => 'PENDING', 'warehouse_data' => []]);
        $this->postJson($this->url('bukti_foto', 'generate'))->assertUnprocessable();
        $upload = UploadedFile::fake()->image('serah-terima.png', 240, 160);
        $png = file_get_contents($upload->getPathname());
        $this->postJson($this->url('bukti_foto', 'upload-external'), ['file' => $upload])->assertOk();
        $source = $this->doc('bukti_foto')->source_file_path;
        $this->postJson($this->url('bukti_foto', 'generate'))->assertOk();
        $this->get($this->url('bukti_foto').'?format=pdf')->assertOk();
        $this->assertSame($source, $this->doc('bukti_foto')->source_file_path);
        $original = $this->get($this->url('bukti_foto').'?format=original')->assertOk();
        $this->assertSame($png, file_get_contents($original->baseResponse->getFile()->getPathname()));
        $zip = new ZipArchive;
        $zip->open($this->doc('bukti_foto')->full_path);
        $photoEntries = array_filter(range(0, $zip->numFiles - 1), fn ($index) => str_starts_with($zip->getNameIndex($index), 'word/media/spj-photo-'));
        $this->assertCount(1, $photoEntries);
        $this->assertSame($png, $zip->getFromIndex(array_values($photoEntries)[0]));
        $zip->close();
        $pdf = preg_replace('/\.docx$/', '.pdf', $this->doc('bukti_foto')->full_path);
        $this->assertStringContainsString('/Subtype /Image', file_get_contents($pdf));
    }

    public function test_multiple_form_photos_are_saved_and_embedded_with_unique_word_relationships(): void
    {
        $upload = UploadedFile::fake()->image('foto.png', 600, 400);
        $dataUrl = 'data:image/png;base64,'.base64_encode(file_get_contents($upload->getPathname()));
        $this->project->update(['warehouse_status' => 'PENDING', 'warehouse_data' => []]);
        $this->putJson('/api/spj/projects/SPJ-QA/documents/bukti_foto', ['form_data' => ['photos' => [
            ['title' => 'Foto penerimaan', 'desc' => 'Barang lengkap', 'data_url' => $dataUrl],
            ['title' => 'Foto pemeriksaan', 'desc' => 'Sesuai spesifikasi', 'data_url' => $dataUrl],
        ]]])->assertOk();
        $this->getJson('/api/spj/projects/SPJ-QA/documents')->assertOk()->assertJsonPath('data.14.is_data_complete', true);
        $this->postJson($this->url('bukti_foto', 'generate'), ['format' => 'pdf'])->assertOk();
        $doc = $this->doc('bukti_foto');
        $this->assertArrayNotHasKey('data_url', $doc->form_data['photos'][0]);
        $this->assertNotEmpty($doc->form_data['photos'][0]['file_path'] ?? null);
        $this->assertLessThan(2048, strlen((string) DB::table('spj_documents')->where('id', $doc->id)->value('form_data')));
        $zip = new ZipArchive;
        $zip->open($doc->full_path);
        $images = array_filter(range(0, $zip->numFiles - 1), fn ($index) => str_starts_with($zip->getNameIndex($index), 'word/media/spj-photo-'));
        $this->assertCount(2, $images);
        $rels = new \DOMDocument;
        $rels->loadXML($zip->getFromName('word/_rels/document.xml.rels'));
        $ids = [];
        foreach ($rels->documentElement->childNodes as $node) {
            if ($node instanceof \DOMElement) {
                $ids[] = $node->getAttribute('Id');
            }
        }
        $this->assertSameSize(array_unique($ids), $ids);
        $zip->close();
        $this->postJson($this->url('bukti_foto', 'generate'), ['form_data' => ['photos' => [['data_url' => 'https://invalid.example/foto.png']]]])->assertUnprocessable();
        if ($export = getenv('SPJ_QA_EXPORT')) {
            File::copy($doc->full_path, $export.'/photos.docx');
            File::copy(preg_replace('/\.docx$/', '.pdf', $doc->full_path), $export.'/photos.pdf');
        }
    }

    public function test_three_large_jpeg_photos_persist_on_disk_serve_preview_and_block_traversal(): void
    {
        $photos = [];
        for ($slot = 1; $slot <= 3; $slot++) {
            $img = imagecreatetruecolor(1200, 900);
            for ($y = 0; $y < 900; $y += 10) {
                for ($x = 0; $x < 1200; $x += 10) {
                    $color = imagecolorallocate($img, ($x + $slot * 37) % 255, ($y + $slot * 53) % 255, ($x * $y + $slot) % 255);
                    imagefilledrectangle($img, $x, $y, $x + 9, $y + 9, $color);
                }
            }
            ob_start();
            imagejpeg($img, null, 95);
            $jpegBytes = (string) ob_get_clean();
            imagedestroy($img);
            $photos[] = [
                'id' => $slot,
                'title' => "Foto {$slot}: Dokumentasi",
                'desc' => null,
                'data_url' => 'data:image/jpeg;base64,'.base64_encode($jpegBytes),
            ];
        }

        $res = $this->putJson('/api/spj/projects/SPJ-QA/documents/bukti_foto', [
            'doc_number' => 'DOK-FOTO/2026',
            'doc_date' => '07/11/2026',
            'form_data' => ['photos' => $photos],
        ])->assertOk();

        $rawDbJson = (string) DB::table('spj_documents')
            ->where('project_id', 'SPJ-QA')
            ->where('doc_key', 'bukti_foto')
            ->value('form_data');
        $this->assertLessThan(4096, strlen($rawDbJson));
        $this->assertStringNotContainsString('data:image/', $rawDbJson);

        $savedPhotos = $res->json('data.form_data.photos');
        $this->assertCount(3, $savedPhotos);
        $firstFile = $savedPhotos[0]['file_name'] ?? '';
        $this->assertMatchesRegularExpression('/^photo_[a-f0-9]{32}\.jpg$/', $firstFile);

        // Authenticated preview serves the stored photo binary
        $preview = $this->get('/api/spj/projects/SPJ-QA/documents/bukti_foto/photos/'.$firstFile)->assertOk();
        $preview->assertHeader('Content-Type', 'image/jpeg');

        // Path traversal / unauthorized filenames are strictly rejected
        $this->getJson('/api/spj/projects/SPJ-QA/documents/bukti_foto/photos/..%2Fsecret.jpg')->assertNotFound();
        $this->getJson('/api/spj/projects/SPJ-QA/documents/bukti_foto/photos/photo_'.str_repeat('0', 32).'.jpg')->assertNotFound();

        // Generating without resending base64 embeds all 3 stored photos cleanly
        $this->postJson($this->url('bukti_foto', 'generate'), ['format' => 'pdf'])->assertOk();
        $zip = new ZipArchive;
        $zip->open($this->doc('bukti_foto')->full_path);
        $embedded = array_filter(range(0, $zip->numFiles - 1), fn ($i) => str_starts_with($zip->getNameIndex($i), 'word/media/spj-photo-'));
        $this->assertCount(3, $embedded);
        $zip->close();

        // Resetting slot 1 while keeping slots 2 & 3 preserves slots 2 & 3 on disk and removes slot 1
        $savedPhotos[0] = ['id' => 1, 'title' => 'Foto 1: Dokumentasi', 'desc' => ''];
        $this->putJson('/api/spj/projects/SPJ-QA/documents/bukti_foto', [
            'form_data' => ['photos' => $savedPhotos],
        ])->assertOk();
        $this->getJson('/api/spj/projects/SPJ-QA/documents/bukti_foto/photos/'.$firstFile)->assertNotFound();
        $this->postJson($this->url('bukti_foto', 'generate'))->assertOk();
        $zip->open($this->doc('bukti_foto')->full_path);
        $remaining = array_filter(range(0, $zip->numFiles - 1), fn ($i) => str_starts_with($zip->getNameIndex($i), 'word/media/spj-photo-'));
        $this->assertCount(2, $remaining);
        $zip->close();
    }

    public function test_shipping_without_transport_and_invoice_using_locked_prices(): void
    {
        $this->project->update(['warehouse_data' => [], 'warehouse_status' => 'PENDING']);
        $this->postJson($this->url('surat_jalan', 'generate'), ['form_data' => ['items' => [['code' => 'Piring Makan', 'qty_sent' => 3]]]])->assertOk();
        $shipping = $this->text($this->doc('surat_jalan')->full_path);
        $this->assertStringContainsString('Piring Makan', $shipping);
        $this->assertStringContainsString('Buah', $shipping);
        $this->postJson($this->url('faktur', 'generate'), ['form_data' => ['items' => [['code' => 'Piring Makan', 'quantity' => 3, 'price' => 18000, 'price_nego' => 20000]], 'ppn_rate' => 0, 'pph_rate' => 0]])->assertOk();
        $invoice = $this->text($this->doc('faktur')->full_path);
        $this->assertStringContainsString('Rp 60.000', $invoice);
        $this->assertStringContainsString('Rp 98.550', $invoice);
        $this->assertStringNotContainsString('Rp 54.000', $invoice);
        $this->assertSame('PENDING', $this->project->fresh()->warehouse_status);
    }

    public function test_many_long_item_names_generate_a_valid_multipage_pdf_and_complete_word_table(): void
    {
        $items = array_map(fn ($i) => ['item_name' => 'Komponen '.$i.' untuk kelengkapan sarana laboratorium dan pemeliharaan peralatan sekolah', 'quantity' => 2, 'price' => 15000, 'unit' => 'Buah'], range(1, 45));
        $this->postJson($this->url('perencanaan', 'generate'), ['format' => 'pdf', 'form_data' => ['items' => $items]])->assertOk();
        $doc = $this->doc('perencanaan');
        $text = $this->text($doc->full_path);
        foreach (range(1, 45) as $i) {
            $this->assertStringContainsString('Komponen '.$i.' untuk', $text);
        }
        $this->assertStringNotContainsString('Rp 1.350.000', $text);
        $pdf = file_get_contents(preg_replace('/\.docx$/', '.pdf', $doc->full_path));
        preg_match_all('/\/Count\s+(\d+)/', $pdf, $counts);
        $this->assertGreaterThan(1, max(array_map('intval', $counts[1])));
        if ($export = getenv('SPJ_QA_EXPORT')) {
            File::copy($doc->full_path, $export.'/many-items.docx');
            File::copy(preg_replace('/\.docx$/', '.pdf', $doc->full_path), $export.'/many-items.pdf');
        }
    }

    public function test_school_letterhead_uses_project_identity_in_every_school_document_and_changes_invalidate_files(): void
    {
        $logo = UploadedFile::fake()->image('logo-sekolah.png', 100, 100);
        $profile = ['name' => 'Sekolah A', 'orgFullName' => 'SMK Negeri 1 Bogor', 'province' => 'JAWA BARAT',
            'letterheadAddress' => 'Jalan Pendidikan No. 7, Kota Bogor', 'orgPhone' => '0251-123456', 'fax' => '0251-654321',
            'website' => 'https://sekolah-a.example.test', 'email' => 'admin@sekolah-a.example.test', 'postalCode' => '16111',
            'logoDataUrl' => 'data:image/png;base64,'.base64_encode(file_get_contents($logo->getPathname()))];
        $this->putJson('/api/spj/projects/SPJ-QA', ['metadata' => ['customer_profile' => $profile]])->assertOk();
        $schoolKeys = ['cover_project', 'perencanaan', 'hps', 'spph', 'klarifikasi_nego', 'permintaan_penawaran', 'spk', 'hasil_pemeriksaan', 'bast_sekolah'];
        foreach ($schoolKeys as $key) {
            $this->postJson($this->url($key, 'generate'))->assertOk();
            $word = $this->get($this->url($key))->assertOk();
            $wordPath = $word->baseResponse->getFile()->getPathname();
            $text = $this->text($wordPath);
            if ($key === 'cover_project') {
                $zip = new ZipArchive;
                $this->assertTrue($zip->open($wordPath));
                $this->assertStringContainsString('w:pgBorders', $zip->getFromName('word/document.xml'));
                $this->assertSame(hash('sha256', file_get_contents($logo->getPathname())), hash('sha256', $zip->getFromName('word/media/custom-cover-logo.png')));
                $zip->close();
            } else {
                $this->assertReferenceHeader($wordPath, file_get_contents($logo->getPathname()));
            }
            foreach (['PEMERINTAH PROVINSI JAWA BARAT', 'DINAS PENDIDIKAN', 'SMK NEGERI 1 BOGOR', $profile['letterheadAddress'], '0251-123456', '0251-654321', $profile['website'], $profile['email'], 'Kode Pos : 16111'] as $value) {
                $this->assertStringContainsString($value, $text, $key);
            }
            $this->assertStringNotContainsString('IBUKOTA JAKARTA', $text);
            $this->get($this->url($key).'?format=pdf')->assertOk()->assertHeader('Content-Type', 'application/pdf');
            if ($export = getenv('SPJ_QA_EXPORT')) {
                File::ensureDirectoryExists($export);
                File::copy($this->doc($key)->full_path, $export.'/school-a-'.$key.'.docx');
                File::copy(preg_replace('/\.docx$/', '.pdf', $this->doc($key)->full_path), $export.'/school-a-'.$key.'.pdf');
            }
        }
        $first = $this->doc('perencanaan')->file_path;
        $profile['orgFullName'] = 'SMP Negeri 2 Bandung';
        $profile['letterheadAddress'] = 'Jalan Sekolah No. 20, Bandung';
        $profile['email'] = 'admin@sekolah-b.example.test';
        $this->putJson('/api/spj/projects/SPJ-QA', ['metadata' => ['customer_profile' => $profile]])->assertOk();
        $this->postJson($this->url('perencanaan', 'generate'))->assertOk();
        $this->get($this->url('perencanaan').'?format=pdf')->assertOk();
        $this->assertNotSame($first, $this->doc('perencanaan')->file_path);
        $text = $this->text($this->doc('perencanaan')->full_path);
        $this->assertStringContainsString('SMP NEGERI 2 BANDUNG', $text);
        $this->assertStringNotContainsString('SMK NEGERI 1 BOGOR', $text);
        $this->assertStringNotContainsString('admin@sekolah-a.example.test', $text);
    }

    public function test_default_reference_logo_is_used_for_every_province_without_inventing_contact_data(): void
    {
        $this->postJson($this->url('perencanaan', 'generate'))->assertOk();
        $this->get($this->url('perencanaan'))->assertOk();
        $zip = new ZipArchive;
        $zip->open($this->doc('perencanaan')->full_path);
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        $this->assertStringContainsString('rIdSpjPhoto0', $xml);
        $reference = new ZipArchive;
        $reference->open(config('spj.letterhead_template'));
        $logo = $reference->getFromName('word/media/image1.png');
        $reference->close();
        $this->assertReferenceHeader($this->doc('perencanaan')->full_path, $logo);
        $this->assertStringNotContainsString('IBUKOTA JAKARTA', $xml);
        $this->assertStringNotContainsString('Telepon:', $xml);
        $this->putJson('/api/spj/projects/SPJ-QA', ['metadata' => ['customer_profile' => ['province' => 'JAWA BARAT']]])->assertOk();
        $this->postJson($this->url('perencanaan', 'generate'))->assertOk();
        $this->get($this->url('perencanaan'))->assertOk();
        $zip->open($this->doc('perencanaan')->full_path);
        $this->assertStringContainsString('rIdSpjPhoto0', $zip->getFromName('word/document.xml'));
        $zip->close();
        $this->assertReferenceHeader($this->doc('perencanaan')->full_path, $logo);
        $this->postJson($this->url('perencanaan', 'generate'))->assertOk();
        $this->get($this->url('perencanaan').'?format=pdf')->assertOk();
        if ($export = getenv('SPJ_QA_EXPORT')) {
            File::ensureDirectoryExists($export);
            File::copy($this->doc('perencanaan')->full_path, $export.'/default-jabar.docx');
            File::copy(preg_replace('/\.docx$/', '.pdf', $this->doc('perencanaan')->full_path), $export.'/default-jabar.pdf');
        }
        $this->putJson('/api/spj/projects/SPJ-QA', ['metadata' => ['customer_profile' => ['province' => 'DKI JAKARTA']]])->assertOk();
        $this->postJson($this->url('perencanaan', 'generate'))->assertOk();
        $this->get($this->url('perencanaan'))->assertOk();
        $zip->open($this->doc('perencanaan')->full_path);
        $this->assertStringContainsString('rIdSpjPhoto0', $zip->getFromName('word/document.xml'));
        $zip->close();
        foreach (['data:image/svg+xml;base64,'.base64_encode('<svg/>'), 'https://example.test/logo.png', 'data:image/png;base64,invalid'] as $logo) {
            $this->putJson('/api/spj/projects/SPJ-QA', ['metadata' => ['customer_profile' => ['logoDataUrl' => $logo]]])->assertUnprocessable()->assertJsonValidationErrors('metadata.customer_profile.logoDataUrl');
        }
    }

    public function test_school_profile_is_persisted_from_order_and_visible_to_administration_without_browser_client_data(): void
    {
        Sanctum::actingAs(User::factory()->create(['role' => 'MARKETING']));
        Customer::factory()->create(['id' => 22, 'code' => 'CS-B', 'name' => 'Sekolah B']);
        Product::create(['sku' => 'KOP-ITEM', 'name' => 'Gelas', 'category' => 'Peralatan', 'unit' => 'Buah', 'stock' => 10, 'sell_price' => 15000]);
        $details = ['projectId' => 'KOP-NEW', 'projectName' => 'Pengadaan Sekolah B', 'clientName' => 'Sekolah B', 'clientId' => 22,
            'customerProfile' => ['code' => 'CS-B', 'name' => 'Sekolah B', 'orgFullName' => 'SMA Negeri Contoh B', 'province' => 'JAWA TENGAH', 'letterheadAddress' => 'Jalan Sekolah B', 'orgPhone' => '024-123456']];
        $payload = ['version' => 0, 'details' => $details, 'items' => [['sku' => 'KOP-ITEM', 'name' => 'Gelas', 'unit' => 'Buah', 'qty' => 2, 'price' => 15000]]];
        $saved = $this->putJson('/api/orders/ORD-KOP-NEW', $payload)->assertOk()->assertJsonPath('data.customerProfile.orgFullName', 'SMA Negeri Contoh B')->json('data');
        Sanctum::actingAs(User::factory()->create(['role' => 'ADMINISTRASI']));
        $this->getJson('/api/spj/projects/KOP-NEW/documents')->assertOk()->assertJsonPath('project.customer_profile.orgFullName', 'SMA Negeri Contoh B')->assertJsonCount(15, 'data');
        $project = SpjProject::where('project_id', 'KOP-NEW')->firstOrFail();
        $this->assertSame('PENDING', $project->warehouse_status);
        $this->assertSame('MENUNGGU_PEMBAYARAN', $project->finance_status);
        $this->getJson('/api/spj/projects/KOP-NEW/documents/perencanaan/download')->assertNotFound();
        $this->postJson('/api/spj/projects/KOP-NEW/documents/perencanaan/generate')->assertUnprocessable();
        $this->putJson('/api/spj/projects/KOP-NEW', ['metadata' => ['customer_profile' => ['orgPhone' => '024-999999']]])->assertUnprocessable();
        Sanctum::actingAs(User::factory()->create(['role' => 'MARKETING']));
        $payload['version'] = $saved['version'];
        $this->putJson('/api/orders/ORD-KOP-NEW', $payload)->assertOk();
        $otherPayload = $payload;
        $otherPayload['version'] = 0;
        $otherPayload['details']['clientId'] = Customer::factory()->create(['name' => 'Sekolah C', 'code' => 'CS-C'])->id;
        $otherPayload['details']['clientName'] = 'Sekolah C';
        $otherPayload['details']['customerProfile'] = ['code' => 'CS-C', 'name' => 'Sekolah C', 'orgFullName' => 'SMA Negeri Contoh C'];
        $this->putJson('/api/orders/ORD-KOP-OTHER', $otherPayload)->assertConflict();
        $this->assertDatabaseMissing('sales_orders', ['order_number' => 'ORD-KOP-OTHER']);
        Sanctum::actingAs(User::factory()->create(['role' => 'ADMINISTRASI']));
        $this->getJson('/api/spj/projects/KOP-NEW/documents')->assertJsonPath('project.customer_profile.orgPhone', '024-123456');
        $project->update(['metadata' => []]);
        $this->getJson('/api/spj/projects/KOP-NEW/documents')->assertJsonPath('project.customer_profile.orgPhone', '024-123456');
        $this->putJson('/api/spj/projects/KOP-NEW', ['customer_name' => 'Sekolah C'])->assertUnprocessable();
        $this->getJson('/api/spj/projects/SPJ-QA/documents')->assertJsonPath('project.customer_profile', []);
    }

    public function test_reference_header_keeps_two_columns_for_empty_contacts_and_wraps_long_school_identity(): void
    {
        $name = 'SEKOLAH MENENGAH KEJURUAN NEGERI PUSAT PENGEMBANGAN TEKNOLOGI DAN KETERAMPILAN KOTA BOGOR';
        $address = 'Jalan Pendidikan dan Pengembangan Keterampilan No. 127, Kelurahan Contoh, Kecamatan Pendidikan, Kota Bogor, Jawa Barat';
        $this->putJson('/api/spj/projects/SPJ-QA', ['metadata' => ['customer_profile' => ['orgFullName' => $name, 'province' => 'JAWA BARAT', 'letterheadAddress' => $address]]])->assertOk();
        $this->postJson($this->url('perencanaan', 'generate'))->assertOk();
        $this->get($this->url('perencanaan').'?format=pdf')->assertOk();
        $doc = $this->doc('perencanaan');
        $this->assertReferenceHeader($doc->full_path);
        $text = $this->text($doc->full_path);
        $this->assertStringContainsString($name, $text);
        $this->assertStringContainsString($address, $text);
        $this->assertStringNotContainsString('Telepon:', $text);
        if ($export = getenv('SPJ_QA_EXPORT')) {
            File::ensureDirectoryExists($export);
            File::copy($doc->full_path, $export.'/long-header.docx');
            File::copy(preg_replace('/\.docx$/', '.pdf', $doc->full_path), $export.'/long-header.pdf');
        }
        $this->putJson('/api/spj/projects/SPJ-QA', ['metadata' => ['customer_profile' => []]])->assertOk();
        $this->postJson($this->url('perencanaan', 'generate'))->assertOk();
        $this->get($this->url('perencanaan'))->assertOk();
        $this->assertReferenceHeader($this->doc('perencanaan')->full_path);
    }

    public function test_combined_spj_bundle_auto_generates_and_downloads_ordered_word_and_pdf_with_section_isolation(): void
    {
        // 1. Without manual bukti_foto yet -> auto-generates 1..14 (17 pages in PDF, 14 sections in Word)
        $pdfRes = $this->post('/api/spj/projects/SPJ-QA/bundle', ['format' => 'pdf'])->assertOk();
        $pdfRes->assertHeader('Content-Type', 'application/pdf');
        $pdfBytes = file_get_contents($pdfRes->baseResponse->getFile()->getPathname());
        $this->assertStringStartsWith('%PDF-', $pdfBytes);
        $fpdi = new Fpdi;
        $pageCount14 = $fpdi->setSourceFile($pdfRes->baseResponse->getFile()->getPathname());
        $this->assertSame(17, $pageCount14);

        $wordRes = $this->post('/api/spj/projects/SPJ-QA/bundle', ['format' => 'docx'])->assertOk();
        $wordRes->assertHeader('Content-Type', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document');
        $wordPath = $wordRes->baseResponse->getFile()->getPathname();
        $wordText = $this->text($wordPath);

        $posCover = strpos($wordText, 'SURAT PERTANGGUNGJAWABAN');
        $posPlan = strpos($wordText, 'DOKUMEN PERENCANAAN');
        $posOffer = strpos($wordText, 'Surat Penawaran Harga');
        $posNego = strpos($wordText, 'DOKUMEN HASIL NEGOSIASI');
        $posSpk = strpos($wordText, 'SURAT PERINTAH KERJA');
        $posKuitansi = strpos($wordText, 'KUITANSI');
        $this->assertNotFalse($posCover);
        $this->assertLessThan($posPlan, $posCover);
        $this->assertLessThan($posOffer, $posPlan);
        $this->assertLessThan($posNego, $posOffer);
        $this->assertLessThan($posSpk, $posNego);
        $this->assertLessThan($posKuitansi, $posSpk);

        $zip = new ZipArchive;
        $zip->open($wordPath);
        $dom = new \DOMDocument;
        $dom->loadXML($zip->getFromName('word/document.xml'));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $xpath->registerNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');
        $sections = $xpath->query('//w:sectPr');
        $this->assertSame(14, $sections->length);
        // Every section must carry an explicit default headerReference & footerReference so Alpharo stationery never bleeds
        foreach ($sections as $idx => $sect) {
            $this->assertGreaterThanOrEqual(1, $xpath->query('w:headerReference[@w:type="default"]', $sect)->length, "Section {$idx} missing default headerReference");
            $this->assertGreaterThanOrEqual(1, $xpath->query('w:footerReference[@w:type="default"]', $sect)->length, "Section {$idx} missing default footerReference");
        }
        $zip->close();

        // 2. Once manual bukti_foto is filled -> bundle includes all 15 documents (18 pages in PDF, 15 sections in Word)
        $upload = UploadedFile::fake()->image('serah-terima.jpg', 400, 300);
        $dataUrl = 'data:image/jpeg;base64,'.base64_encode(file_get_contents($upload->getPathname()));
        $this->putJson('/api/spj/projects/SPJ-QA/documents/bukti_foto', [
            'form_data' => ['photos' => [['id' => 1, 'title' => 'Foto Dokumentasi Akhir', 'desc' => 'Selesai', 'data_url' => $dataUrl]]],
        ])->assertOk();

        $pdfFull = $this->post('/api/spj/projects/SPJ-QA/bundle', ['format' => 'pdf'])->assertOk();
        $pageCount15 = (new Fpdi)->setSourceFile($pdfFull->baseResponse->getFile()->getPathname());
        $this->assertSame(18, $pageCount15);

        $wordFull = $this->post('/api/spj/projects/SPJ-QA/bundle', ['format' => 'docx'])->assertOk();
        $fullWordPath = $wordFull->baseResponse->getFile()->getPathname();
        $this->assertStringContainsString('Dokumentasi Pekerjaan', $this->text($fullWordPath));
        $this->assertStringNotContainsString('Foto Dokumentasi Akhir', $this->text($fullWordPath));
        $zip->open($fullWordPath);
        $dom->loadXML($zip->getFromName('word/document.xml'));
        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $this->assertSame(15, $xpath->query('//w:sectPr')->length);
        $zip->close();
    }

    public function test_surat_jalan_accepts_indonesian_month_date_and_syncs_driver_to_project_warehouse_data(): void
    {
        $this->putJson('/api/spj/projects/SPJ-QA/documents/surat_jalan', [
            'doc_number' => 'SJ-QA-2026-1231',
            'doc_date' => '31 Desember 2026',
            'form_data' => [
                'doc_number' => 'SJ-QA-2026-1231',
                'doc_date' => '31 Desember 2026',
                'nama_supir' => 'Budi Santoso',
                'items' => [['code' => 'Piring Makan', 'qty_sent' => 2, 'unit' => 'Buah']],
            ],
        ])->assertOk();

        $this->assertSame('Budi Santoso', $this->project->fresh()->warehouse_data['driver_name'] ?? null);

        $this->postJson($this->url('surat_jalan', 'generate'), [
            'form_data' => [
                'doc_number' => 'SJ-QA-2026-1231',
                'doc_date' => '31 Desember 2026',
                'nama_supir' => 'Budi Santoso',
                'items' => [['code' => 'Piring Makan', 'qty_sent' => 2, 'unit' => 'Buah']],
            ],
        ])->assertOk()->assertJsonPath('data.status', 'FINAL');
    }
}
