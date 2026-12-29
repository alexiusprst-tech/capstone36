<?php

namespace Tests\Unit;

use App\Models\DocumentTemplate;
use App\Services\FinanceInvoiceDocument;
use App\Services\SpjDocxRenderer;
use Database\Seeders\DocumentTemplateSeeder;
use Database\Seeders\SpjProjectSeeder;
use DOMDocument;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;
use ZipArchive;

class SpjTemplateTotalsTest extends TestCase
{
    use RefreshDatabase;

    public function test_all_fifteen_clean_master_and_blank_templates_exist_and_seeders_have_zero_pph(): void
    {
        $expectedMasters = [
            'cover_project' => 'Cover-SPJ-TEMPLATE.docx',
            'perencanaan' => 'Dokumen-Perencanaan-TEMPLATE.docx',
            'hps' => 'HPS-HPS20261001133304-TEMPLATE.docx',
            'spph' => 'SPPH-PR00001-TEMPLATE.docx',
            'penawaran' => 'Penawaran-Alpharo-001-AAJ-SPH-X-2026-TEMPLATE.docx',
            'klarifikasi_nego' => 'Klarifikasi-Nego-KN20261001134628-TEMPLATE.docx',
            'permintaan_penawaran' => 'Surat-Pesanan-TEMPLATE.docx',
            'spk' => 'SPK-TEMPLATE.docx',
            'hasil_pemeriksaan' => 'Hasil-Pemeriksaan-TEMPLATE.docx',
            'bast_sekolah' => 'BAST-Sekolah-TEMPLATE.docx',
            'bast_company' => 'BAST-Company-Alpharo-TEMPLATE.docx',
            'surat_jalan' => 'Surat-Jalan-TEMPLATE.docx',
            'faktur' => 'Faktur-TEMPLATE.docx',
            'kuitansi' => 'Kuitansi-TEMPLATE.docx',
            'bukti_foto' => 'Lampiran-Dokumentasi-TEMPLATE.docx',
        ];

        foreach ($expectedMasters as $key => $file) {
            $this->assertFileExists(storage_path('app/templates/master/'.$file), "Missing master template for {$key}");
            $this->assertFileExists(storage_path('app/templates/blank/'.$file), "Missing blank template for {$key}");
        }

        // BAST Company template assets must extract background + logo + 3 footer icons cleanly for PDF parity.
        $bastAssets = app(FinanceInvoiceDocument::class)->templateAssets(
            storage_path('app/templates/master/BAST-Company-Alpharo-TEMPLATE.docx')
        );
        $this->assertNotEmpty($bastAssets['background'], 'BAST Company PDF background asset must not be null');
        $this->assertNotEmpty($bastAssets['logo'], 'BAST Company PDF logo asset must not be null');
        $this->assertCount(3, $bastAssets['icons'], 'BAST Company PDF must have 3 footer icons');

        $this->seed(DocumentTemplateSeeder::class);
        $this->seed(SpjProjectSeeder::class);
        $this->assertSame(15, DocumentTemplate::count());
        $this->assertDoesNotMatchRegularExpression('/\bPPH\b/i', json_encode(DocumentTemplate::all()->toArray()));
    }

    public function test_actual_word_templates_print_amounts_and_indonesian_words_in_their_own_fields(): void
    {
        $words = 'Dua Puluh Empat Ribu Empat Ratus Sembilan Belas Rupiah';
        $templates = [
            'spk' => 'SPK-TEMPLATE.docx',
            'faktur' => 'Faktur-TEMPLATE.docx',
            'permintaan_penawaran' => 'Surat-Pesanan-TEMPLATE.docx',
            'hps' => 'HPS-HPS20261001133304-TEMPLATE.docx',
            'penawaran' => 'Penawaran-Alpharo-001-AAJ-SPH-X-2026-TEMPLATE.docx',
            'kuitansi' => 'Kuitansi-TEMPLATE.docx',
        ];
        foreach ($templates as $key => $master) {
            $output = tempnam(sys_get_temp_dir(), 'spj-tax-');
            try {
                app(SpjDocxRenderer::class)->render(storage_path('app/templates/master/'.$master), $output, [
                    'key' => $key, 'city' => 'Jakarta', 'date' => '01/06/2026', 'number' => 'SPK-PR2026013/2026',
                    'customer_name' => 'Sekolah Uji', 'activity' => 'Pengadaan Air Mineral', 'sub_activity' => 'ADYWIYATA',
                    'budget_ceiling' => 25000, 'account_code' => '5.1.02.01', 'funding_source' => 'BOP',
                    'subtotal' => 21999, 'vat_rate' => 11, 'vat' => 2420,
                    'gross' => 24419, 'paid_amount' => 24419, 'terbilang' => $words, 'blocks' => [],
                    'items' => [['no' => 1, 'name' => 'Air Mineral (Isi Ulang 19 Ltr)', 'quantity' => 1,
                        'unit' => 'GALON', 'price' => 21999, 'offer' => 22500, 'display_total' => 21999, 'total' => 21999, 'vat' => 2420, 'gross' => 24419]],
                ]);
                $zip = new ZipArchive;
                $this->assertTrue($zip->open($output));
                $xml = $zip->getFromName('word/document.xml');
                $footerXml = $zip->getFromName('word/footer1.xml') ?: '';
                $zip->close();
                $dom = new DOMDocument;
                $dom->loadXML($xml, LIBXML_NONET);
                $xpath = new DOMXPath($dom);
                $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
                $this->assertStringNotContainsString('PPH', strtoupper($dom->textContent), $key);
                $this->assertStringNotContainsString('SPK-PR2026013/2026.', $dom->textContent, $key);

                if (in_array($key, ['penawaran', 'faktur', 'kuitansi'], true)) {
                    $this->assertStringContainsString('AHU-0076815-AH.01.14 Tahun 2022', $footerXml, $key);
                }

                if ($key === 'kuitansi') {
                    $this->assertStringContainsString('# '.$words.' #', $dom->textContent, $key);
                    $this->assertStringContainsString('24.419', $dom->textContent, $key);

                    continue;
                }

                if ($key === 'penawaran') {
                    $this->assertStringContainsString($words, $dom->textContent, $key);
                } else {
                    $wordLine = $xpath->query('//w:p[starts-with(normalize-space(.),"Terbilang")]')->item(0);
                    $this->assertSame('Terbilang : '.$words, trim((string) $wordLine?->textContent), $key);
                }

                foreach (['21.999', '2.420', '24.419'] as $amount) {
                    $this->assertStringContainsString($amount, $dom->textContent, $key);
                }
                if ($key === 'faktur') {
                    $this->assertStringContainsString('52323628813', $dom->textContent);
                    $this->assertStringContainsString('DKI JAKARTA', $dom->textContent);
                }
            } finally {
                @unlink($output);
            }
        }
    }

    public function test_cover_perencanaan_nego_and_inspection_match_18_page_reference_format(): void
    {
        $coverOut = tempnam(sys_get_temp_dir(), 'spj-cover-');
        $planOut = tempnam(sys_get_temp_dir(), 'spj-plan-');
        $negoOut = tempnam(sys_get_temp_dir(), 'spj-nego-');
        $hpOut = tempnam(sys_get_temp_dir(), 'spj-hp-');
        try {
            $schoolHeader = [
                'government' => 'PEMERINTAH PROVINSI DAERAH KHUSUS IBUKOTA JAKARTA',
                'department' => 'DINAS PENDIDIKAN',
                'name' => 'SEKOLAH MENENGAH PERTAMA NEGERI 258 JAKARTA',
                'address' => 'Jalan Cibubur II Blok Duku Kelurahan Cibubur, Kecamatan Ciracas',
                'contacts' => 'Telepon: (021) 8705669',
                'online' => 'Pos-el: smpn258jkt.oke@gmail.com',
                'postal_code' => '13720',
                'logo' => '',
            ];
            app(SpjDocxRenderer::class)->render(storage_path('app/templates/master/Cover-SPJ-TEMPLATE.docx'), $coverOut, [
                'key' => 'cover_project', 'title' => 'SURAT PERTANGGUNGJAWABAN',
                'school_header' => true, 'institutional_header' => $schoolHeader,
                'city' => 'Jakarta', 'date' => '22/06/2026', 'number' => 'CP-258/2026',
                'customer_name' => 'SMPN 258 JAKARTA', 'activity' => 'Pelaksanaan Administrasi Kegiatan Sekolah',
                'sub_activity' => 'ADYWIYATA', 'account_code' => 'Belanja Bahan-Bahan Lainnya',
                'fiscal_year' => '2026', 'funding_source' => 'BOP', 'company_name' => 'CV. ALPHARO ARTHA JAYA',
                'gross' => 6160000, 'terbilang' => 'Enam Juta Seratus Enam Puluh Ribu Rupiah',
                'pic_name' => 'Drs. Hadi Sutrisno', 'pic_nip' => '196807091995121001', 'blocks' => [],
            ]);
            $zip = new ZipArchive;
            $this->assertTrue($zip->open($coverOut));
            $coverXml = $zip->getFromName('word/document.xml');
            $zip->close();
            $this->assertStringContainsString('w:pgBorders', $coverXml);
            foreach (['SURAT PERTANGGUNGJAWABAN', 'Organisasi/SKPD', 'ADYWIYATA', 'Belanja Bahan-Bahan Lainnya', 'CV. ALPHARO ARTHA JAYA'] as $expected) {
                $this->assertStringContainsString($expected, strip_tags($coverXml));
            }

            // Perencanaan: Page 1 (DOKUMEN PERENCANAAN) + Page 2 (LAMPIRAN DOKUMEN PERENCANAAN with Komponen & Volume only, NO prices!)
            app(SpjDocxRenderer::class)->render(storage_path('app/templates/master/Dokumen-Perencanaan-TEMPLATE.docx'), $planOut, [
                'key' => 'perencanaan', 'title' => 'DOKUMEN PERENCANAAN',
                'school_header' => true, 'institutional_header' => $schoolHeader,
                'city' => 'Jakarta', 'date' => '08/06/2026', 'number' => 'REN-258/2026',
                'customer_name' => 'SMPN 258 JAKARTA', 'category' => 'Belanja Bahan-Bahan Lainnya',
                'waktu_pelaksanaan' => '22 Juni 2026', 'lokasi_pekerjaan' => 'SMPN 258 JAKARTA', 'funding_source' => 'BOP',
                'pic_name' => 'Drs. Hadi Sutrisno', 'pic_nip' => '196807091995121001', 'blocks' => [],
                'items' => [['no' => 1, 'name' => 'Bibit Tanaman Mangga 2m', 'quantity' => 5, 'unit' => 'Pohon', 'price' => 600000, 'display_total' => 3000000, 'vat' => 330000, 'gross' => 3330000]],
            ]);
            $this->assertTrue($zip->open($planOut));
            $planXml = $zip->getFromName('word/document.xml');
            $zip->close();
            $planText = strip_tags($planXml);
            $this->assertStringContainsString('DOKUMEN PERENCANAAN', $planText);
            $this->assertStringContainsString('LAMPIRAN DOKUMEN PERENCANAAN', $planText);
            $this->assertStringContainsString('Persyaratan Penyedia', $planText);
            $this->assertStringContainsString('Bibit Tanaman Mangga 2m', $planText);
            $this->assertStringNotContainsString('Netto', $planText);
            $this->assertStringNotContainsString('Bruto', $planText);
            $this->assertStringNotContainsString('3.330.000', $planText);

            // Klarifikasi & Negosiasi: Page 1 (Undangan Klarifikasi) + Page 2 (DOKUMEN HASIL NEGOSIASI)
            app(SpjDocxRenderer::class)->render(storage_path('app/templates/master/Klarifikasi-Nego-KN20261001134628-TEMPLATE.docx'), $negoOut, [
                'key' => 'klarifikasi_nego', 'title' => 'DOKUMEN HASIL NEGOSIASI',
                'school_header' => true, 'institutional_header' => $schoolHeader,
                'city' => 'Jakarta', 'date' => '10/06/2026', 'nego_date' => '11/06/2026', 'number' => 'KN-258/2026',
                'penawaran_number' => '462/AAJ/SPH/VI/2026', 'penawaran_date' => '09/06/2026',
                'customer_name' => 'SMPN 258 JAKARTA', 'nego_result' => 'Sepakat',
                'pic_name' => 'Drs. Hadi Sutrisno', 'pic_nip' => '196807091995121001', 'blocks' => [],
                'items' => [['no' => 1, 'name' => 'Bibit Tanaman Mangga 2m', 'quantity' => 5, 'unit' => 'Pohon', 'offer' => 650000, 'price' => 600000, 'display_total' => 3000000, 'vat' => 330000, 'gross' => 3330000]],
            ]);
            $this->assertTrue($zip->open($negoOut));
            $negoText = strip_tags($zip->getFromName('word/document.xml'));
            $zip->close();
            $this->assertStringContainsString('Undangan Klarifikasi', $negoText);
            $this->assertStringContainsString('DOKUMEN HASIL NEGOSIASI', $negoText);
            $this->assertStringNotContainsString('NEGOISASI', $negoText);
            $this->assertStringContainsString('462/AAJ/SPH/VI/2026', $negoText);

            // Hasil Pemeriksaan
            app(SpjDocxRenderer::class)->render(storage_path('app/templates/master/Hasil-Pemeriksaan-TEMPLATE.docx'), $hpOut, [
                'key' => 'hasil_pemeriksaan', 'school_header' => true, 'institutional_header' => $schoolHeader,
                'city' => 'Jakarta', 'date' => '22/06/2026', 'number' => 'HP-258/2026',
                'order_number' => 'SP-258/2026', 'customer_name' => 'SMPN 258 JAKARTA', 'activity' => 'ADYWIYATA',
                'pic_name' => 'Drs. Hadi Sutrisno', 'pic_nip' => '196807091995121001', 'blocks' => [],
                'items' => [['no' => 1, 'name' => 'Bibit Tanaman Mangga 2m', 'quantity' => 5, 'unit' => 'Pohon', 'price' => 600000, 'display_total' => 3000000, 'vat' => 330000, 'gross' => 3330000]],
            ]);
            $this->assertTrue($zip->open($hpOut));
            $hpText = strip_tags($zip->getFromName('word/document.xml'));
            $zip->close();
            $this->assertStringContainsString('Tanggal Dua Puluh Dua Bulan Juni Tahun Dua Ribu Dua Puluh Enam', $hpText);
            $this->assertStringContainsString('SP-258/2026', $hpText);
            $this->assertStringContainsString('PEMERIKSA BARANG', $hpText);
        } finally {
            foreach ([$coverOut, $planOut, $negoOut, $hpOut] as $tmp) {
                @unlink($tmp);
            }
        }
    }
}
