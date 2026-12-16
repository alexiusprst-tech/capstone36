<?php

namespace App\Services;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

/**
 * Renders SPJ Word (.docx) documents cleanly from the 15 reference-aligned master
 * templates using explicit {{TOKEN}} substitution, multi-page school letterhead updates,
 * item-row cloning, and proportional photo embedding.
 */
class SpjDocxRenderer
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private static array $cachedLetterheads = [];

    public function letterhead(string $master): ?array
    {
        if (array_key_exists($master, self::$cachedLetterheads)) {
            return self::$cachedLetterheads[$master];
        }

        $zip = new ZipArchive;
        if ($zip->open($master) !== true) {
            return self::$cachedLetterheads[$master] = null;
        }
        try {
            $header = $zip->locateName('word/header1.xml') !== false;
            $part = $header ? 'header1.xml' : 'document.xml';
            $dom = new DOMDocument;
            $dom->loadXML($zip->getFromName('word/'.$part), LIBXML_NONET);
            $xpath = new DOMXPath($dom);
            $image = $xpath->query('//*[local-name()="blip" or local-name()="imagedata"]')->item(0);
            if (! $image) {
                return self::$cachedLetterheads[$master] = null;
            }
            $id = $image->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'embed')
                ?: $image->getAttributeNS('http://schemas.openxmlformats.org/officeDocument/2006/relationships', 'id');
            $rels = new DOMDocument;
            $rels->loadXML($zip->getFromName('word/_rels/'.$part.'.rels'), LIBXML_NONET);
            foreach ($rels->documentElement->childNodes as $relation) {
                if ($relation instanceof DOMElement && $relation->getAttribute('Id') === $id) {
                    $bytes = $zip->getFromName('word/'.$relation->getAttribute('Target'));
                    $info = $bytes ? @getimagesizefromstring($bytes) : false;
                    if ($info && in_array($info['mime'], ['image/jpeg', 'image/png'], true)) {
                        $isBackground = $header && $info[1] > $info[0];
                        $url = $this->encodeLetterheadDataUri($bytes, $info, $isBackground);

                        return self::$cachedLetterheads[$master] = ['background' => $isBackground, 'url' => $url];
                    }
                }
            }

            return self::$cachedLetterheads[$master] = null;
        } finally {
            $zip->close();
        }
    }

    private function encodeLetterheadDataUri(string $bytes, array $info, bool $isBackground): string
    {
        if (! $isBackground || ! function_exists('imagecreatefromstring')) {
            return 'data:'.$info['mime'].';base64,'.base64_encode($bytes);
        }

        $src = @imagecreatefromstring($bytes);
        if ($src === false) {
            return 'data:'.$info['mime'].';base64,'.base64_encode($bytes);
        }

        $srcW = imagesx($src);
        $srcH = imagesy($src);
        $scale = min(1.0, 1044 / max(1, max($srcW, $srcH)));
        $dstW = max(1, (int) round($srcW * $scale));
        $dstH = max(1, (int) round($srcH * $scale));

        $dst = imagecreatetruecolor($dstW, $dstH);
        $white = imagecolorallocate($dst, 255, 255, 255);
        imagefilledrectangle($dst, 0, 0, $dstW, $dstH, $white);
        imagealphablending($dst, true);
        imagecopyresampled($dst, $src, 0, 0, 0, 0, $dstW, $dstH, $srcW, $srcH);

        ob_start();
        imagejpeg($dst, null, 92);
        $encoded = (string) ob_get_clean();

        return $encoded !== ''
            ? 'data:image/jpeg;base64,'.base64_encode($encoded)
            : 'data:'.$info['mime'].';base64,'.base64_encode($bytes);
    }

    public function institutionalLogo(array $header, string $master): string
    {
        if (! empty($header['logo'])) {
            return $header['logo'];
        }

        return $this->letterhead(config('spj.letterhead_template'))['url'] ?? '';
    }

    public function coverEmblem(array $header): string
    {
        if (! empty($header['logo'])) {
            return $header['logo'];
        }
        $colorLogo = resource_path('views/spj/jaya-raya-color.jpg');
        if (is_file($colorLogo)) {
            return 'data:image/jpeg;base64,'.base64_encode((string) file_get_contents($colorLogo));
        }

        return $this->institutionalLogo($header, config('spj.letterhead_template'));
    }

    public function render(string $master, string $target, array $content): void
    {
        if (! copy($master, $target)) {
            throw new RuntimeException('Template dokumen tidak dapat disalin.');
        }
        $zip = new ZipArchive;
        if ($zip->open($target) !== true) {
            throw new RuntimeException('Template Word tidak dapat dibuka.');
        }

        try {
            $xml = $zip->getFromName('word/document.xml');
            $dom = new DOMDocument;
            if (! $xml || ! $dom->loadXML($xml, LIBXML_NONET)) {
                throw new RuntimeException('Struktur template Word tidak valid.');
            }
            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('w', self::W);
            $xpath->registerNamespace('wp', 'http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing');
            $xpath->registerNamespace('a', 'http://schemas.openxmlformats.org/drawingml/2006/main');
            $xpath->registerNamespace('pic', 'http://schemas.openxmlformats.org/drawingml/2006/picture');

            $key = (string) ($content['key'] ?? '');

            // 1. Update school letterhead(s) or cover emblem
            if ($key === 'cover_project') {
                $this->updateCoverEmblem($zip, $content['institutional_header'] ?? []);
            } elseif (! empty($content['school_header']) && ! empty($content['institutional_header'])) {
                $this->updateSchoolLetterheads($dom, $xpath, $zip, $content['institutional_header'], $master);
            }

            // 2. Clone item rows before global placeholder replacement
            if (! empty($content['items']) && ! in_array($key, ['cover_project', 'bast_company', 'kuitansi', 'bukti_foto'], true)) {
                $this->populateItemTables($dom, $xpath, $content);
            }

            // 3. Replace all {{TOKEN}} placeholders across paragraphs and shapes
            $tokens = $this->buildPlaceholderMap($content);
            $this->replacePlaceholders($dom, $xpath, $tokens);

            // 4. Embed documentation photos on Lampiran Dokumentasi
            if ($key === 'bukti_foto') {
                $this->processPhotoAttachments($dom, $xpath, $zip, $content);
            }

            // 5. Append genuine custom admin notes if present
            $this->appendAdminNotes($dom, $xpath, $content);

            if (! $zip->addFromString('word/document.xml', $dom->saveXML())) {
                throw new RuntimeException('Isi dokumen Word tidak dapat disimpan.');
            }
        } finally {
            $zip->close();
        }
    }

    private function updateCoverEmblem(ZipArchive $zip, array $header): void
    {
        if (empty($header['logo']) || ! str_contains($header['logo'], ',')) {
            return;
        }
        $parts = explode(',', $header['logo'], 2);
        $bytes = base64_decode($parts[1], true);
        $info = $bytes ? @getimagesizefromstring($bytes) : false;
        if (! $bytes || ! $info || ! in_array($info['mime'], ['image/png', 'image/jpeg'], true)) {
            return;
        }
        $ext = $info['mime'] === 'image/png' ? 'png' : 'jpg';
        $mediaName = 'custom-cover-logo.'.$ext;
        $zip->addFromString('word/media/'.$mediaName, $bytes);

        $rels = new DOMDocument;
        if ($rels->loadXML((string) $zip->getFromName('word/_rels/document.xml.rels'), LIBXML_NONET)) {
            foreach ($rels->documentElement->childNodes as $rel) {
                if ($rel instanceof DOMElement && $rel->getAttribute('Id') === 'rIdCoverLogo') {
                    $rel->setAttribute('Target', 'media/'.$mediaName);
                }
            }
            $zip->addFromString('word/_rels/document.xml.rels', $rels->saveXML());
        }
    }

    private function updateSchoolLetterheads(DOMDocument $dom, DOMXPath $xpath, ZipArchive $zip, array $header, string $master): void
    {
        $kopXml = $this->institutionalHeader($zip, $header, $master);
        $frag = new DOMDocument;
        if (! $frag->loadXML('<w:body xmlns:w="'.self::W.'">'.$kopXml.'</w:body>', LIBXML_NONET)) {
            return;
        }
        $protoTable = null;
        $protoPostal = null;
        foreach ($frag->documentElement->childNodes as $node) {
            if ($node->localName === 'tbl' && ! $protoTable) {
                $protoTable = $node;
            } elseif ($node->localName === 'p' && ! $protoPostal) {
                $protoPostal = $node;
            }
        }
        $body = $xpath->query('/w:document/w:body')->item(0);
        if (! $body || ! $protoTable || ! $protoPostal) {
            return;
        }

        // Replace every school kop table (Page 1 and Page 2 on multi-page Perencanaan / Klarifikasi-Nego)
        $kopTables = iterator_to_array($xpath->query('w:tbl[w:tblGrid/w:gridCol[1][@w:w="1300"] and w:tblGrid/w:gridCol[2][@w:w="8340"]]', $body));
        if (empty($kopTables)) {
            $firstTbl = $xpath->query('w:tbl[1]', $body)->item(0);
            if ($firstTbl) {
                $kopTables = [$firstTbl];
            }
        }

        foreach ($kopTables as $existingTbl) {
            $newTbl = $dom->importNode($protoTable, true);
            $newPostal = $dom->importNode($protoPostal, true);
            $nextP = $xpath->query('following-sibling::w:p[1]', $existingTbl)->item(0);
            $body->insertBefore($newTbl, $existingTbl);
            $body->insertBefore($newPostal, $existingTbl);
            $body->removeChild($existingTbl);
            if ($nextP && str_starts_with(trim($nextP->textContent), 'Kode Pos')) {
                $body->removeChild($nextP);
            }
        }
    }

    private function populateItemTables(DOMDocument $dom, DOMXPath $xpath, array $content): void
    {
        $items = $content['items'] ?? [];
        $contentHelper = app(SpjDocumentContent::class);
        $rate = $content['vat_rate_text'] ?? $contentHelper->decimal((float) ($content['vat_rate'] ?? SalesTax::VAT_PERCENT));

        foreach ($xpath->query('//w:tbl') as $tbl) {
            // Update "PPN" header cell to "PPN 11%" (or recorded invoice VAT rate)
            foreach ($xpath->query('.//w:tc', $tbl) as $cell) {
                if (strcasecmp(trim($cell->textContent), 'PPN') === 0) {
                    $this->setCellText($cell, "PPN {$rate}%", $xpath, $dom);
                }
            }

            $templateRow = null;
            foreach ($xpath->query('w:tr', $tbl) as $row) {
                if (str_contains($row->textContent, '{{ITEM_NAME}}')) {
                    $templateRow = $row;
                    break;
                }
            }
            if (! $templateRow) {
                continue;
            }

            foreach ($items as $item) {
                $clone = $templateRow->cloneNode(true);
                $qtyText = $item['quantity_text'] ?? $contentHelper->decimal((float) ($item['quantity'] ?? 0));
                $unit = trim((string) ($item['unit'] ?? 'Unit'));
                $specs = trim((string) ($item['specs'] ?? ''));
                $name = trim((string) ($item['name'] ?? ''));
                $nameWithSpecs = ($specs !== '' && ($content['key'] ?? '') !== 'spk') ? "{$name}\n{$specs}" : $name;

                $rowTokens = [
                    '{{ITEM_NAME}}' => $nameWithSpecs,
                    '{{ITEM_QTY}}' => $qtyText,
                    '{{ITEM_UNIT}}' => $unit,
                    '{{ITEM_QTY_UNIT}}' => trim("{$qtyText} {$unit}"),
                    '{{ITEM_SPECS}}' => $specs !== '' ? $specs : '',
                    '{{ITEM_OFFER}}' => $contentHelper->money((float) ($item['offer'] ?? $item['price'] ?? 0)),
                    '{{ITEM_PRICE}}' => $contentHelper->money((float) ($item['price'] ?? 0)),
                    '{{ITEM_NETTO}}' => $contentHelper->money((float) ($item['display_total'] ?? $item['total'] ?? 0)),
                    '{{ITEM_PPN}}' => $contentHelper->money((float) ($item['vat'] ?? 0)),
                    '{{ITEM_BRUTO}}' => $contentHelper->money((float) ($item['gross'] ?? 0)),
                ];

                $firstCell = $xpath->query('w:tc[1]', $clone)->item(0);
                if ($firstCell && trim($firstCell->textContent) === '1') {
                    $this->setCellText($firstCell, (string) ($item['no'] ?? 1), $xpath, $dom);
                }

                foreach ($xpath->query('.//w:p', $clone) as $p) {
                    $this->replaceInParagraph($p, $rowTokens, $xpath, $dom);
                }

                $templateRow->parentNode->insertBefore($clone, $templateRow);
            }

            $templateRow->parentNode->removeChild($templateRow);
        }
    }

    private function buildPlaceholderMap(array $content): array
    {
        $helper = app(SpjDocumentContent::class);
        $dateStr = (string) ($content['date'] ?? now(config('app.business_timezone', 'Asia/Jakarta'))->format('d/m/Y'));
        $dateParts = $helper->indonesianDateParts($dateStr);
        $city = trim((string) (($content['city'] ?? '') ?: 'Jakarta'));
        $printedDate = (string) (($content['printed_date'] ?? '') ?: $dateParts['full']);
        $cityDate = (string) (($content['city_date'] ?? '') ?: "{$city}, {$printedDate}");

        $schoolRaw = (string) ($content['customer_name'] ?? ($content['institutional_header']['name'] ?? ''));
        $schoolDisplay = (string) (($content['school_display_name'] ?? '') ?: SpjLetterhead::expandSchoolName($schoolRaw));
        $schoolOfficial = (string) (($content['school_official_name'] ?? '') ?: SpjLetterhead::expandSchoolName(($content['institutional_header']['name'] ?? '') ?: $schoolDisplay));
        $schoolUpper = mb_strtoupper($schoolOfficial ?: $schoolDisplay);

        $head = $content['institutional_header'] ?? [];
        $govLine = trim((string) (($head['government'] ?? '') ?: 'PEMERINTAH PROVINSI DAERAH KHUSUS IBUKOTA JAKARTA'));
        $deptLine = trim((string) (($head['department'] ?? '') ?: 'DINAS PENDIDIKAN'));
        $schoolAddress = trim((string) (($content['school_address'] ?? '') ?: ($head['address'] ?? ($content['address'] ?? ''))));
        $schoolContacts = trim(implode(' ', array_filter([
            $head['contacts'] ?? '',
            $head['online'] ?? '',
            ! empty($head['postal_code']) ? 'Kode Pos : '.$head['postal_code'] : '',
        ])));
        $schoolPhone = trim((string) ($content['school_phone'] ?? ''));
        if ($schoolPhone === '' && ! empty($head['contacts'])) {
            $schoolPhone = trim((string) preg_replace('/^Telepon:\s*/i', '', explode('|', $head['contacts'])[0]));
        }

        $cityChars = preg_split('//u', mb_strtoupper(preg_replace('/\s+.*$/u', '', $city)), -1, PREG_SPLIT_NO_EMPTY);
        $spacedCity = $cityChars ? implode(' ', $cityChars) : mb_strtoupper($city);

        $activity = trim((string) ($content['activity'] ?? ($content['project_name'] ?? '')));
        $subActivity = trim((string) (($content['sub_activity'] ?? '') ?: $activity));
        $activityWithSub = trim((string) (($content['activity_with_sub'] ?? '') ?: ($subActivity !== '' && mb_strtolower($subActivity) !== mb_strtolower($activity) ? "{$activity} ({$subActivity})" : $activity)));
        $category = trim((string) (($content['category'] ?? '') ?: 'Belanja Bahan-Bahan Lainnya'));
        $accountCode = trim((string) (($content['account_code'] ?? '') ?: $category));
        $fiscalYear = (string) (($content['fiscal_year'] ?? '') ?: now(config('app.business_timezone', 'Asia/Jakarta'))->format('Y'));
        $funding = trim((string) (($content['funding_source'] ?? '') ?: 'BOP'));
        $expandedFunding = trim((string) (($content['expanded_funding_source'] ?? '') ?: ($funding === 'BOP' ? 'Bantuan Operasional Pendidikan (BOP)' : $funding)));
        $company = trim((string) (($content['company_name'] ?? '') ?: 'CV. ALPHARO ARTHA JAYA'));

        $directorName = trim((string) (($content['director_name'] ?? '') ?: ($content['signatures'][0]['name'] ?? 'Franklin Janwar')));
        $directorTitle = trim((string) (($content['director_title'] ?? '') ?: ($content['signatures'][0]['title'] ?? 'Direktur')));
        $picName = trim((string) ($content['pic_name'] ?? ''));
        $picNip = trim((string) ($content['pic_nip'] ?? ''));
        $picTitle = trim((string) (($content['pic_title'] ?? '') ?: 'Kepala Sekolah'));
        if ($picName === '' && ! empty($content['signatures'])) {
            foreach ($content['signatures'] as $sig) {
                if (($sig['label'] ?? '') !== 'Penyedia' && ! empty($sig['name'])) {
                    $picName = $sig['name'];
                    $picNip = $picNip ?: (string) ($sig['identity'] ?? '');
                }
            }
        }

        $subtotal = (float) ($content['subtotal'] ?? 0);
        $vat = (float) ($content['vat'] ?? 0);
        $gross = (float) ($content['gross'] ?? 0);
        $paidAmount = (float) ($content['paid_amount'] ?? $gross);
        $vatRateText = (string) (($content['vat_rate_text'] ?? '') ?: $helper->decimal((float) ($content['vat_rate'] ?? SalesTax::VAT_PERCENT)));
        $terbilang = trim((string) (($content['terbilang'] ?? '') ?: $helper->words(($content['key'] ?? '') === 'kuitansi' ? $paidAmount : $gross)));
        $budgetCeiling = (float) ($content['budget_ceiling'] ?? 0);
        $paguFormatted = trim((string) (($content['pagu_formatted'] ?? '') ?: ($budgetCeiling > 0 ? 'Rp. '.number_format($budgetCeiling, 0, ',', '.').',-' : $helper->money($gross).',-')));

        $spelledLegalDate = (string) (($content['spelled_legal_date'] ?? '') ?: "Pada hari ini {$dateParts['day_name']} Tanggal ".$helper->wordsWithoutCurrency($dateParts['day_int'])." Bulan {$dateParts['month_name']} Tahun ".$helper->wordsWithoutCurrency((int) $dateParts['year']));

        $negoDateRaw = (string) ($content['nego_date'] ?? '');
        $negoParts = $negoDateRaw !== '' ? $helper->indonesianDateParts($negoDateRaw) : $dateParts;
        $negoDateLong = (string) (($content['nego_date_long'] ?? '') ?: $negoParts['full']);
        $negoDayName = (string) (($content['nego_day_name'] ?? '') ?: $negoParts['day_name']);
        $negoCityDate = (string) (($content['nego_city_date'] ?? '') ?: "{$city}, {$negoDateLong}");
        $tempatNego = trim((string) ($content['tempat_negosiasi'] ?? ''));
        if ($tempatNego === '') {
            $tempatNego = trim($schoolDisplay.($schoolAddress !== '' ? "\n".$schoolAddress : ''));
        }

        $penawaranDateRaw = (string) ($content['penawaran_date'] ?? '');
        $penawaranDateLong = (string) (($content['penawaran_date_long'] ?? '') ?: ($penawaranDateRaw !== '' ? $helper->indonesianDateParts($penawaranDateRaw)['full'] : $printedDate));
        $spphDateLong = (string) (($content['spph_date_long'] ?? '') ?: $printedDate);
        $orderDateLong = (string) (($content['order_date_long'] ?? '') ?: $printedDate);
        $startDateLong = (string) (($content['start_date_long'] ?? '') ?: $printedDate);
        $endDateLong = (string) (($content['end_date_long'] ?? '') ?: $printedDate);
        $waktuSerahTerima = trim((string) ($content['waktu_pelaksanaan'] ?? '')) ?: $endDateLong;
        $lokasiRaw = trim((string) ($content['lokasi_pekerjaan'] ?? ''));
        $lokasiSerahTerima = $lokasiRaw !== '' ? $lokasiRaw : $schoolDisplay;
        $lokasiDokumentasi = ($lokasiRaw !== '' && ! str_contains(mb_strtolower($lokasiRaw), mb_strtolower($schoolDisplay)))
            ? "{$schoolDisplay} — {$lokasiRaw}"
            : ($lokasiRaw !== '' ? $lokasiRaw : $schoolDisplay);

        $driverName = trim((string) ($content['driver_name'] ?? ''));
        $pengirimSuratJalan = ($driverName ?: '........................')."\nDriver";
        $penerimaSuratJalan = $picName !== '' ? $picName : '..................................';

        $organisasiCover = $schoolOfficial !== '' && mb_strtolower($schoolOfficial) !== mb_strtolower($schoolDisplay) && $schoolDisplay !== ''
            ? "{$schoolOfficial} ({$schoolDisplay})"
            : ($schoolOfficial ?: $schoolDisplay);

        $narasiSpph = (string) (($content['narasi_spph'] ?? '') ?: "Sehubungan dengan adanya kegiatan {$activity} dengan Kode Rekening {$accountCode} di dalam dana {$funding} Tahun Anggaran {$fiscalYear}. Bersama ini kami {$schoolDisplay} mengajukan kebutuhan barang yang diperlukan sebagai berikut :");
        $narasiPenawaran = (string) (($content['narasi_penawaran'] ?? '') ?: "Menunjuk Surat Permintaan Penawaran Harga tanggal {$spphDateLong}, perihal permintaan penawaran harga {$schoolDisplay} untuk kegiatan {$subActivity} {$funding} Tahun Anggaran {$fiscalYear}, bersama ini kami mengajukan penawaran dengan total harga sebesar:");
        $narasiPesanan = (string) (($content['narasi_pesanan'] ?? '') ?: "Sehubungan dengan kegiatan {$activity}, dengan ini kami mengajukan permintaan pembelian langsung kepada saudara untuk dapat dikirimkan tepat pada waktunya, dengan spesifikasi sebagai berikut :");
        $narasiBastCompany = (string) (($content['narasi_bast_company'] ?? '') ?: 'Barang/jasa tersebut telah diterima dalam keadaan baik, lengkap, dan sesuai dengan spesifikasi serta ketentuan dalam Surat Pesanan. Demikian Berita Acara Serah Terima Barang/Jasa (BAST) ini dibuat dengan sebenarnya dan tanpa paksaan dari pihak manapun untuk digunakan sebagaimana mestinya.');
        $instruksiPenyedia = (string) (($content['instruksi_penyedia'] ?? '') ?: 'Penagihan hanya dapat dilakukan setelah penyelesaian pekerjaan yang diperintahkan dalam SPK ini dan dibuktikan dengan Surat Hasil Pemeriksaan dan Berita Acara Serah Terima.');

        $kuitansiDesc = trim((string) (($content['kuitansi_payment_description'] ?? '') ?: "Pembelian Barang/Jasa {$activityWithSub}, yang dibiayai dari {$expandedFunding} Tahun Anggaran {$fiscalYear}"));
        $sudahTerimaDari = $picName !== '' ? mb_strtoupper($schoolDisplay)." ({$picName})" : mb_strtoupper($schoolDisplay);

        return [
            '{{NOMOR_DOKUMEN}}' => (string) ($content['number'] ?? ''),
            '{{TANGGAL_PANJANG}}' => $printedDate,
            '{{KOTA_TANGGAL}}' => $cityDate,
            '{{KALIMAT_HARI_TANGGAL}}' => $spelledLegalDate,
            '{{ORGANISASI_SKPD}}' => $organisasiCover,
            '{{NAMA_SATUAN_PENDIDIKAN}}' => $schoolDisplay ?: $schoolOfficial,
            '{{NAMA_SEKOLAH_UPPER}}' => $schoolUpper,
            '{{ALAMAT_SATUAN_PENDIDIKAN}}' => $schoolAddress !== '' ? $schoolAddress : '-',
            '{{ALAMAT_SEKOLAH}}' => $schoolAddress,
            '{{KONTAK_SEKOLAH}}' => $schoolContacts,
            '{{TELEPON_SEKOLAH}}' => $schoolPhone !== '' ? $schoolPhone : '-',
            '{{PEMERINTAH_PROVINSI}}' => $govLine,
            '{{DINAS_INSTANSI}}' => $deptLine,
            '{{KOTA_SPASI}}' => $spacedCity,
            '{{NAMA_KEGIATAN}}' => $activity,
            '{{RINCIAN_KEGIATAN}}' => $subActivity,
            '{{PAKET_PEKERJAAN}}' => $subActivity ?: $activity,
            '{{KEGIATAN_DENGAN_SUB}}' => $activityWithSub,
            '{{SUB_KEGIATAN_UPPER}}' => mb_strtoupper($subActivity ?: $activity),
            '{{KATEGORI_BARANG_JASA}}' => $category,
            '{{KODE_REKENING}}' => $accountCode,
            '{{TAHUN_ANGGARAN}}' => $fiscalYear,
            '{{SUMBER_DANA}}' => $funding,
            '{{SUMBER_DANA_LENGKAP}}' => $expandedFunding,
            '{{PAGU_ANGGARAN}}' => $paguFormatted,
            '{{NAMA_PELAKSANA}}' => $company,
            '{{WAKTU_SERAH_TERIMA}}' => $waktuSerahTerima,
            '{{LOKASI_SERAH_TERIMA}}' => $lokasiSerahTerima,
            '{{LOKASI_DOKUMENTASI}}' => $lokasiDokumentasi.($picName !== '' ? " ({$picName})" : ''),
            '{{NAMA_KEPALA_SEKOLAH}}' => $picName !== '' ? $picName : '..................................',
            '{{NIP_KEPALA_SEKOLAH}}' => $picNip !== '' ? "NIP. {$picNip}" : 'NIP. ..........................',
            '{{JABATAN_PIC}}' => $picTitle,
            '{{NAMA_DIREKTUR}}' => $directorName,
            '{{JABATAN_DIREKTUR}}' => $directorTitle,
            '{{PPN_RATE}}' => $vatRateText,
            '{{TOTAL_NETTO}}' => $helper->money($subtotal),
            '{{TOTAL_PPN}}' => $helper->money($vat),
            '{{TOTAL_BRUTO}}' => $helper->money($gross),
            '{{GROSS_DASH}}' => 'Rp. '.number_format($gross, 0, ',', '.').',-',
            '{{NOMINAL_KUITANSI}}' => 'Rp. '.number_format($paidAmount, 0, ',', '.').',-',
            '{{TERBILANG}}' => $terbilang,
            '{{SUDAH_TERIMA_DARI}}' => $sudahTerimaDari,
            '{{UNTUK_PEMBAYARAN}}' => $kuitansiDesc,
            '{{NARASI_SPPH}}' => $narasiSpph,
            '{{NARASI_PENAWARAN}}' => $narasiPenawaran,
            '{{NARASI_PESANAN}}' => $narasiPesanan,
            '{{NARASI_BAST_COMPANY}}' => $narasiBastCompany,
            '{{INSTRUKSI_PENYEDIA}}' => $instruksiPenyedia,
            '{{NOMOR_PENAWARAN}}' => (string) (($content['penawaran_number'] ?? '') ?: ($content['number'] ?? '')),
            '{{TANGGAL_PENAWARAN}}' => $penawaranDateLong,
            '{{HARI_NEGO}}' => $negoDayName,
            '{{TANGGAL_NEGO}}' => $negoDateLong,
            '{{KOTA_TANGGAL_NEGO}}' => $negoCityDate,
            '{{JAM_NEGO}}' => (string) (($content['jam_negosiasi'] ?? '') ?: 'Pukul 09.00 WIB - selesai'),
            '{{TEMPAT_NEGO}}' => $tempatNego,
            '{{HASIL_NEGO}}' => (string) (($content['nego_result'] ?? '') ?: 'Sepakat'),
            '{{NOMOR_PESANAN}}' => (string) (($content['order_number'] ?? '') ?: ($content['number'] ?? '')),
            '{{TANGGAL_PESANAN}}' => $orderDateLong,
            '{{TANGGAL_MULAI}}' => $startDateLong,
            '{{TANGGAL_SELESAI}}' => $endDateLong,
            '{{PENERIMA_SURAT_JALAN}}' => $penerimaSuratJalan,
            '{{PENGIRIM_SURAT_JALAN}}' => $pengirimSuratJalan,
        ];
    }

    private function replacePlaceholders(DOMDocument $dom, DOMXPath $xpath, array $tokens): void
    {
        foreach ($xpath->query('//w:p') as $p) {
            if (preg_match('/^PPH\s*:/iu', trim($p->textContent))) {
                $p->parentNode?->removeChild($p);

                continue;
            }
            $this->replaceInParagraph($p, $tokens, $xpath, $dom);
        }
    }

    private function replaceInParagraph(DOMElement $p, array $tokens, DOMXPath $xpath, DOMDocument $dom): void
    {
        $tNodes = iterator_to_array($xpath->query('.//w:t', $p));
        if (empty($tNodes)) {
            return;
        }

        // Replace run-by-run first so mixed-style paragraphs (like SPK bold Total Pembayaran) preserve per-run bold/italic formatting!
        $anyRunChanged = false;
        foreach ($tNodes as $tNode) {
            $orig = $tNode->textContent;
            if (! str_contains($orig, '{{')) {
                continue;
            }
            $replaced = strtr($orig, $tokens);
            if ($replaced !== $orig) {
                $anyRunChanged = true;
                if (str_contains($replaced, "\n")) {
                    $run = $tNode->parentNode;
                    if ($run instanceof DOMElement && $run->localName === 'r') {
                        $rPr = $xpath->query('w:rPr', $run)->item(0)?->cloneNode(true);
                        $lines = explode("\n", $replaced);
                        foreach ($lines as $idx => $ln) {
                            if ($idx > 0) {
                                $brRun = $dom->createElementNS(self::W, 'w:r');
                                $brRun->appendChild($dom->createElementNS(self::W, 'w:br'));
                                $p->insertBefore($brRun, $run);
                            }
                            $newRun = $dom->createElementNS(self::W, 'w:r');
                            if ($rPr) {
                                $newRun->appendChild($rPr->cloneNode(true));
                            }
                            $newT = $dom->createElementNS(self::W, 'w:t');
                            $newT->setAttribute('xml:space', 'preserve');
                            $newT->appendChild($dom->createTextNode($ln));
                            $newRun->appendChild($newT);
                            $p->insertBefore($newRun, $run);
                        }
                        $p->removeChild($run);
                    }
                } else {
                    $tNode->nodeValue = '';
                    $tNode->appendChild($dom->createTextNode($replaced));
                }
            }
        }

        // Fallback if a custom uploaded Word template split a {{TOKEN}} across multiple runs
        if (! $anyRunChanged && str_contains($p->textContent, '{{')) {
            $combined = $p->textContent;
            $updated = strtr($combined, $tokens);
            if ($updated !== $combined) {
                $this->setParagraphText($p, $updated, $xpath, $dom);
            }
        }
    }

    private function setParagraphText(DOMElement $p, string $text, DOMXPath $xpath, DOMDocument $dom): void
    {
        $rPr = $xpath->query('.//w:rPr', $p)->item(0)?->cloneNode(true);
        foreach (iterator_to_array($p->childNodes) as $child) {
            if ($child->localName !== 'pPr') {
                $p->removeChild($child);
            }
        }
        foreach (explode("\n", $text) as $idx => $line) {
            if ($idx > 0) {
                $brRun = $dom->createElementNS(self::W, 'w:r');
                $brRun->appendChild($dom->createElementNS(self::W, 'w:br'));
                $p->appendChild($brRun);
            }
            $r = $dom->createElementNS(self::W, 'w:r');
            if ($rPr) {
                $r->appendChild($rPr->cloneNode(true));
            }
            $t = $dom->createElementNS(self::W, 'w:t');
            $t->setAttribute('xml:space', 'preserve');
            $t->appendChild($dom->createTextNode($line));
            $r->appendChild($t);
            $p->appendChild($r);
        }
    }

    private function setCellText(DOMElement $cell, string $text, DOMXPath $xpath, DOMDocument $dom): void
    {
        $p = $xpath->query('w:p[1]', $cell)->item(0);
        if (! $p) {
            $p = $dom->createElementNS(self::W, 'w:p');
            $cell->appendChild($p);
        }
        $this->setParagraphText($p, $text, $xpath, $dom);
    }

    private function appendAdminNotes(DOMDocument $dom, DOMXPath $xpath, array $content): void
    {
        $notes = trim((string) ($content['custom_notes'] ?? $content['keterangan'] ?? ''));
        if ($notes === '' || $notes === '-') {
            return;
        }
        $body = $xpath->query('/w:document/w:body')->item(0);
        if (! $body || str_contains($body->textContent, $notes)) {
            return;
        }

        $font = ! empty($content['school_header']) ? 'Times New Roman' : 'Calibri';
        $frag = new DOMDocument;
        $xml = $this->paragraph('Catatan: '.$notes, false, 'left', 21, 80, 240, $font);
        if (! $frag->loadXML('<w:body xmlns:w="'.self::W.'">'.$xml.'</w:body>', LIBXML_NONET)) {
            return;
        }
        $imported = $dom->importNode($frag->documentElement->firstChild, true);
        $sectPr = $xpath->query('w:sectPr', $body)->item(0);
        if ($sectPr) {
            $body->insertBefore($imported, $sectPr);
        } else {
            $body->appendChild($imported);
        }
    }

    private function processPhotoAttachments(DOMDocument $dom, DOMXPath $xpath, ZipArchive $zip, array $content): void
    {
        $body = $xpath->query('/w:document/w:body')->item(0);
        if (! $body) {
            return;
        }
        $sectPr = $xpath->query('w:sectPr', $body)->item(0);
        $imageIndex = 0;
        foreach ($content['blocks'] as $block) {
            $xml = '';
            if (($block['type'] ?? '') === 'image') {
                $xml .= $this->image($zip, $block, ++$imageIndex, 5400000, 3600000);
            } elseif (($block['type'] ?? '') === 'paragraph' && ! empty($block['text'])) {
                $xml .= $this->paragraph($block['text'], false, 'left', 21, 80, 240, 'Calibri');
            }
            if ($xml !== '') {
                $this->insertBeforeNode($dom, $body, $sectPr, $xml);
            }
        }
    }

    private function insertBeforeNode(DOMDocument $dom, DOMElement $parent, ?\DOMNode $ref, string $xml): void
    {
        $fragment = new DOMDocument;
        if (! $fragment->loadXML('<w:body xmlns:w="'.self::W.'">'.$xml.'</w:body>', LIBXML_NONET)) {
            throw new RuntimeException('Data dokumen tidak dapat dirender.');
        }
        foreach ($fragment->documentElement->childNodes as $node) {
            $imported = $dom->importNode($node, true);
            if ($ref) {
                $parent->insertBefore($imported, $ref);
            } else {
                $parent->appendChild($imported);
            }
        }
    }

    private function institutionalHeader(ZipArchive $zip, array $header, string $master): string
    {
        $reference = new ZipArchive;
        if ($reference->open(config('spj.letterhead_template')) !== true) {
            throw new RuntimeException('Template acuan kop surat tidak dapat dibuka.');
        }
        try {
            $dom = new DOMDocument;
            if (! $dom->loadXML($reference->getFromName('word/document.xml'), LIBXML_NONET)) {
                throw new RuntimeException('Struktur kop surat acuan tidak valid.');
            }
        } finally {
            $reference->close();
        }
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::W);
        $table = $xpath->query('/w:document/w:body/w:tbl[1]')->item(0);
        $postal = $xpath->query('/w:document/w:body/w:tbl[1]/following-sibling::w:p[1]')->item(0);
        $cells = $xpath->query('w:tr[1]/w:tc', $table);
        if ($cells->length !== 2 || ! $postal) {
            throw new RuntimeException('Template kop surat harus memiliki kolom logo, identitas, dan kode pos.');
        }
        $logo = $this->institutionalLogo($header, $master);
        $left = $cells->item(0);
        $logoParagraph = $xpath->query('w:p[1]/w:pPr', $left)->item(0)?->cloneNode(true);
        foreach (iterator_to_array($left->childNodes) as $child) {
            if ($child->localName !== 'tcPr') {
                $left->removeChild($child);
            }
        }
        if ($logo !== '') {
            $bytes = base64_decode(explode(',', $logo, 2)[1], true);
            $info = getimagesizefromstring($bytes);
            $this->insertBeforeNode($dom, $left, null, $this->image($zip, ['mime' => $info['mime'], 'width' => $info[0], 'height' => $info[1], 'data' => base64_encode($bytes)], 0, 720000, 720000, empty($header['logo'])));
        } else {
            $left->appendChild($dom->createElementNS(self::W, 'w:p'));
        }
        $leftParagraph = $xpath->query('w:p[1]', $left)->item(0);
        if ($logoParagraph) {
            $leftParagraph->insertBefore($logoParagraph, $leftParagraph->firstChild);
        }

        $paragraphs = iterator_to_array($xpath->query('w:p', $cells->item(1)));
        $fields = ['government', 'department', 'name', 'address', 'contacts', 'online'];
        foreach ($paragraphs as $index => $paragraph) {
            $field = $fields[$index] ?? null;
            $value = $field ? ($header[$field] ?? '') : '';
            $this->fillHeaderParagraph($dom, $xpath, $paragraph, $value, $field === 'name' ? 40 : ($field === 'government' ? 24 : 22));
        }
        $this->fillHeaderParagraph($dom, $xpath, $postal, 'Kode Pos : '.($header['postal_code'] ?? ''), 18);
        foreach ([$table, $postal] as $element) {
            foreach ($xpath->query('namespace::*', $dom->documentElement) as $namespace) {
                if ($namespace->nodeName !== 'xmlns:xml') {
                    $element->setAttribute($namespace->nodeName, $namespace->nodeValue);
                }
            }
        }
        $row = $xpath->query('w:tr[1]', $table)->item(0);
        $properties = $xpath->query('w:trPr', $row)->item(0);
        if (! $properties) {
            $properties = $dom->createElementNS(self::W, 'w:trPr');
            $row->insertBefore($properties, $row->firstChild);
        }
        if (! $xpath->query('w:cantSplit', $properties)->length) {
            $properties->appendChild($dom->createElementNS(self::W, 'w:cantSplit'));
        }

        return $dom->saveXML($table).$dom->saveXML($postal);
    }

    private function fillHeaderParagraph(DOMDocument $dom, DOMXPath $xpath, DOMElement $paragraph, string $text, int $size): void
    {
        $properties = $xpath->query('w:r/w:rPr', $paragraph)->item(0)?->cloneNode(true) ?? $dom->createElementNS(self::W, 'w:rPr');
        foreach (iterator_to_array($paragraph->childNodes) as $child) {
            if ($child->localName !== 'pPr') {
                $paragraph->removeChild($child);
            }
        }
        foreach (iterator_to_array($xpath->query('w:sz|w:szCs', $properties)) as $oldSize) {
            $properties->removeChild($oldSize);
        }
        $fontSize = $dom->createElementNS(self::W, 'w:sz');
        $fontSize->setAttributeNS(self::W, 'w:val', (string) $size);
        $properties->appendChild($fontSize);
        $run = $dom->createElementNS(self::W, 'w:r');
        $run->appendChild($properties);
        $value = $dom->createElementNS(self::W, 'w:t');
        $value->setAttribute('xml:space', 'preserve');
        $value->appendChild($dom->createTextNode($text));
        $run->appendChild($value);
        $paragraph->appendChild($run);
    }

    private function paragraph(string $text, bool $bold = false, string $align = 'left', int $size = 22, int $after = 100, int $line = 250, string $font = 'Times New Roman'): string
    {
        $runs = [];
        foreach (preg_split('/\R/u', $text) as $textLine) {
            $runs[] = '<w:r><w:rPr><w:rFonts w:ascii="'.$font.'" w:hAnsi="'.$font.'"/><w:color w:val="000000"/><w:sz w:val="'.$size.'"/>'.($bold ? '<w:b/>' : '').'</w:rPr><w:t xml:space="preserve">'.$this->escape($textLine).'</w:t></w:r>';
        }

        return '<w:p><w:pPr><w:jc w:val="'.$align.'"/><w:spacing w:after="'.$after.'" w:line="'.$line.'" w:lineRule="auto"/></w:pPr>'.implode('<w:r><w:br/></w:r>', $runs).'</w:p>';
    }

    private function escape(string $text): string
    {
        $text = preg_replace('/[^\x09\x0A\x0D\x20-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u', '', $text);

        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function image(ZipArchive $zip, array $block, int $index, int $maxWidth = 6000000, int $maxHeight = 4200000, bool $templateFrame = false): string
    {
        $extension = $block['mime'] === 'image/png' ? 'png' : 'jpg';
        $id = $index === 0 ? '0' : $index.substr(hash('sha256', $block['data']), 0, 12);
        $relId = 'rIdSpjPhoto'.$id;
        $name = 'spj-photo-'.$id.'.'.$extension;
        $zip->addFromString('word/media/'.$name, base64_decode($block['data'], true));

        $rels = new DOMDocument;
        $rels->loadXML($zip->getFromName('word/_rels/document.xml.rels'), LIBXML_NONET);
        $exists = false;
        foreach ($rels->documentElement->childNodes as $node) {
            if ($node instanceof DOMElement && $node->getAttribute('Id') === $relId) {
                $node->setAttribute('Target', 'media/'.$name);
                $exists = true;
            }
        }
        if (! $exists) {
            $relationship = $rels->createElementNS('http://schemas.openxmlformats.org/package/2006/relationships', 'Relationship');
            $relationship->setAttribute('Id', $relId);
            $relationship->setAttribute('Type', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/image');
            $relationship->setAttribute('Target', 'media/'.$name);
            $rels->documentElement->appendChild($relationship);
        }
        $zip->addFromString('word/_rels/document.xml.rels', $rels->saveXML());

        $types = new DOMDocument;
        $types->loadXML($zip->getFromName('[Content_Types].xml'), LIBXML_NONET);
        $partName = '/word/media/'.$name;
        $hasOverride = false;
        foreach ($types->documentElement->childNodes as $node) {
            if ($node instanceof DOMElement && $node->getAttribute('PartName') === $partName) {
                $hasOverride = true;
            }
        }
        if (! $hasOverride) {
            $type = $types->createElementNS('http://schemas.openxmlformats.org/package/2006/content-types', 'Override');
            $type->setAttribute('PartName', $partName);
            $type->setAttribute('ContentType', $block['mime']);
            $types->documentElement->appendChild($type);
            $zip->addFromString('[Content_Types].xml', $types->saveXML());
        }

        $scale = min($maxWidth / max(1, $block['width']), $maxHeight / max(1, $block['height']));
        $width = $templateFrame ? $maxWidth : (int) ($block['width'] * $scale);
        $height = $templateFrame ? $maxHeight : (int) ($block['height'] * $scale);
        $drawingId = (string) max(1, hexdec(substr(md5($relId), 0, 6)));

        return '<w:p><w:pPr><w:jc w:val="center"/></w:pPr><w:r><w:drawing><wp:inline xmlns:wp="http://schemas.openxmlformats.org/drawingml/2006/wordprocessingDrawing"><wp:extent cx="'.$width.'" cy="'.$height.'"/><wp:docPr id="'.$drawingId.'" name="Dokumentasi pekerjaan"/><a:graphic xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:pic xmlns:pic="http://schemas.openxmlformats.org/drawingml/2006/picture"><pic:nvPicPr><pic:cNvPr id="'.$drawingId.'" name="Dokumentasi"/><pic:cNvPicPr/></pic:nvPicPr><pic:blipFill><a:blip xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" r:embed="'.$relId.'"/><a:stretch><a:fillRect/></a:stretch></pic:blipFill><pic:spPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="'.$width.'" cy="'.$height.'"/></a:xfrm><a:prstGeom prst="rect"><a:avLst/></a:prstGeom></pic:spPr></pic:pic></a:graphicData></a:graphic></wp:inline></w:drawing></w:r></w:p>';
    }
}
