<?php

namespace App\Services;

use App\Models\Driver;
use App\Models\Product;
use App\Models\SalesOrder;
use App\Models\SpjDocument;
use App\Models\SpjProject;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Single source of truth for all 15 SPJ documents, feeding both SpjDocxRenderer (.docx)
 * and resources/views/spj/document.blade.php (.pdf) so Word and PDF stay 1:1 identical.
 */
class SpjDocumentContent
{
    public const TITLES = [
        'cover_project' => 'SURAT PERTANGGUNGJAWABAN',
        'perencanaan' => 'DOKUMEN PERENCANAAN',
        'hps' => 'HARGA PERKIRAAN SENDIRI',
        'spph' => 'Permintaan Penawaran Harga',
        'penawaran' => 'Surat Penawaran Harga',
        'klarifikasi_nego' => 'DOKUMEN HASIL NEGOSIASI',
        'permintaan_penawaran' => 'SURAT PESANAN',
        'spk' => 'SURAT PERINTAH KERJA (SPK)',
        'hasil_pemeriksaan' => 'SURAT HASIL PEMERIKSAAN',
        'bast_sekolah' => 'BERITA ACARA SERAH TERIMA',
        'bast_company' => 'BERITA ACARA SERAH TERIMA BARANG/JASA',
        'surat_jalan' => 'SURAT JALAN',
        'faktur' => 'FAKTUR',
        'kuitansi' => 'KUITANSI',
        'bukti_foto' => 'Dokumentasi Pekerjaan',
    ];

    public function build(SpjProject $project, SpjDocument $doc, array $form): array
    {
        $key = $doc->doc_key;
        abort_unless(isset(self::TITLES[$key]), 404);
        $wh = $project->warehouse_data ?? [];
        $finance = $project->finance_data ?? [];
        $meta = $project->metadata ?? [];
        $invoiceOrder = null;
        if (in_array($key, ['faktur', 'kuitansi'], true) && ! empty($meta['source_order_number'])) {
            $invoiceOrder = SalesOrder::where('order_number', $meta['source_order_number'])->first();
            if (! $invoiceOrder?->invoice) {
                throw ValidationException::withMessages(['document' => 'Invoice dari pesanan sumber belum tersedia.']);
            }
            $invoice = $invoiceOrder->invoice;
            $form['customer_name'] = $invoice['clientName'] ?? $invoiceOrder->details['clientName'] ?? $project->customer_name;
            $form['project_name'] = $invoice['projectName'] ?? $invoiceOrder->details['projectName'] ?? $project->project_name;
            $form['items'] = $invoice['items'] ?? $invoiceOrder->items;
            $receipt = $invoice['receipt'] ?? [];
            $rawReceiptDocNo = ($key === 'faktur' ? ($receipt['salesInvoiceNumber'] ?? null) : ($receipt['number'] ?? null)) ?: $invoice['invoiceNumber'];
            $form['doc_number'] = is_string($rawReceiptDocNo)
                ? preg_replace_callback('/^server-(\d+)\//i', static fn (array $m) => str_pad($m[1], 3, '0', STR_PAD_LEFT).'/', trim($rawReceiptDocNo))
                : $rawReceiptDocNo;
            $invoiceDate = $key === 'kuitansi' ? ($invoice['paidAt'] ?? $invoice['invoiceDate'] ?? null) : ($invoice['invoiceDate'] ?? null);
            if ($invoiceDate) {
                $form['doc_date'] = $invoiceDate;
            }
            $form['metode'] = $invoice['paidMethod'] ?? $finance['payment_method'] ?? '';
        }

        $customer = trim((string) ($form['customer_name'] ?? $project->customer_name ?? ''));
        $companyRaw = trim((string) ($project->company_name ?: 'CV. ALPHARO ARTHA JAYA'));
        // Strip internal code suffix like "(CP00001)" on printed legal documents
        $company = trim((string) preg_replace('/\s*\([A-Z]{2}\d+\)\s*$/u', '', $companyRaw)) ?: 'CV. ALPHARO ARTHA JAYA';
        $activity = trim((string) (($form['activity_name'] ?? $form['nama_kegiatan'] ?? $form['pekerjaan'] ?? $form['paket_pekerjaan'] ?? $project->activity_name) ?: $project->project_name));
        $subActivity = trim((string) (($form['activity_detail'] ?? $form['rincian_kegiatan'] ?? $form['sub_kegiatan'] ?? $project->activity_detail) ?: ($form['project_name'] ?? $project->project_name ?: $activity)));
        $isOrderLinked = ! empty($meta['source_order_number']);
        $category = $isOrderLinked
            ? trim((string) ($project->category ?: SpjProjectFromOrder::STANDARD_CATEGORY))
            : trim((string) (($form['category'] ?? $form['kategori'] ?? $project->category) ?: 'Belanja Bahan-Bahan Lainnya'));

        $docsByKey = $project->relationLoaded('documents')
            ? $project->documents->keyBy('doc_key')
            : ($project->exists ? $project->documents()->get()->keyBy('doc_key') : collect());
        $spphDoc = $docsByKey->get('spph');
        $penawaranDoc = $docsByKey->get('penawaran');
        $negoDoc = $docsByKey->get('klarifikasi_nego');
        $orderDoc = $docsByKey->get('permintaan_penawaran') ?? $docsByKey->get('spk');
        $spkDoc = $docsByKey->get('spk');
        $examDoc = $docsByKey->get('hasil_pemeriksaan');
        $fakturDoc = $docsByKey->get('faktur');

        $number = $this->documentNumber($project, $doc, $form);
        $date = $this->documentDate($project, $doc, $form);

        $sourceItems = array_key_exists('items', $form) ? $form['items'] : ($project->items ?? []);
        if (! is_array($sourceItems) || collect($sourceItems)->contains(fn ($line) => ! is_array($line))) {
            throw ValidationException::withMessages(['form_data.items' => 'Rincian barang tidak valid.']);
        }
        $items = [];
        $projectItems = collect($project->items ?? []);
        $catalog = Product::whereIn('sku', array_filter(array_column($sourceItems, 'code')))->get()->keyBy('sku');
        $useNegotiated = in_array($key, ['klarifikasi_nego', 'permintaan_penawaran', 'spk', 'faktur', 'kuitansi'], true);
        foreach ($sourceItems as $line) {
            $reference = $projectItems->first(fn ($item) => ! empty($line['code']) && in_array($line['code'], [$item['code'] ?? null, $item['item_name'] ?? null, $item['component'] ?? null, $item['name'] ?? null], true)) ?? [];
            $product = $catalog->get($line['code'] ?? '');
            $line = array_replace([
                'item_name' => $reference['item_name'] ?? $reference['component'] ?? $reference['name'] ?? $product?->name ?? $line['name'] ?? $line['component'] ?? $line['code'] ?? '',
                'unit' => $line['satuan'] ?? $reference['unit'] ?? $product?->unit ?? '',
            ], $line);
            $name = trim((string) ($line['item_name'] ?? $line['name'] ?? $line['component'] ?? $line['komponen'] ?? $line['code'] ?? ''));
            if ($name === '' && empty($line['quantity']) && empty($line['qty']) && empty($line['qty_sent'])) {
                continue;
            }
            $qty = $this->number($line['quantity'] ?? $line['qty'] ?? $line['volume'] ?? $line['qty_sent'] ?? 0);
            $offer = $this->number($key === 'klarifikasi_nego' ? ($line['original_price'] ?? $line['price_offer'] ?? $line['price'] ?? 0) : ($line['price'] ?? $line['price_offer'] ?? $line['original_price'] ?? $line['harga'] ?? 0));
            $negotiated = $this->number($line['nego_price'] ?? $line['price_nego'] ?? $offer);
            $price = $key === 'faktur' && array_key_exists('price', $line) ? $offer : ($useNegotiated ? $negotiated : $offer);
            if ($name === '' || $qty <= 0 || $price < 0 || ! is_finite($qty * $price) || $qty * $price > 1e12) {
                throw ValidationException::withMessages(['form_data.items' => 'Lengkapi nama, volume, satuan, dan harga rincian barang.']);
            }
            $items[] = [
                'no' => count($items) + 1,
                'name' => $name,
                'quantity' => $qty,
                'quantity_text' => $this->decimal($qty),
                'unit' => trim((string) ($line['unit'] ?? $line['satuan'] ?? 'Unit')),
                'specs' => trim((string) ($line['specs'] ?? $line['description'] ?? '')),
                'price' => $price,
                'offer' => $offer,
                'total' => round($qty * $price, 2),
            ];
        }

        if (! in_array($key, ['cover_project', 'kuitansi', 'bukti_foto'], true) && ! $items) {
            throw ValidationException::withMessages(['form_data.items' => 'Tambahkan minimal satu rincian barang sebelum mengunduh dokumen.']);
        }

        $subtotalCents = (int) round(array_sum(array_column($items, 'total')) * 100);
        $totals = SalesTax::totals($subtotalCents);
        $subtotal = $invoiceOrder ? (int) ($invoice['subtotal'] ?? $invoiceOrder->subtotal) : $totals['subtotal'];
        $vat = $invoiceOrder ? (int) ($invoice['tax'] ?? $invoiceOrder->tax) : $totals['tax'];
        $gross = $invoiceOrder ? (int) ($invoice['totalAmount'] ?? $invoiceOrder->grand_total) : $totals['grand_total'];
        $vatRate = SalesTax::VAT_PERCENT;
        if ($invoiceOrder && $subtotal > 0 && $vat !== $totals['tax']) {
            $vatRate = round(100 * $vat / $subtotal, 2);
        }
        $paidAmount = $this->number($invoice['paidAmount'] ?? $project->invoice_paid ?? $gross);
        $terbilang = $this->words($key === 'kuitansi' ? $paidAmount : $gross);

        $runningCents = $allocatedSubtotal = $allocatedVat = 0;
        foreach ($items as $index => $item) {
            $runningCents += (int) round($item['total'] * 100);
            $share = $subtotalCents > 0 ? $runningCents / $subtotalCents : 0;
            $nextSubtotal = (int) round($subtotal * $share);
            $nextVat = (int) round($vat * $share);
            $lineSubtotal = $nextSubtotal - $allocatedSubtotal;
            $lineVat = $nextVat - $allocatedVat;
            $items[$index] += ['display_total' => $lineSubtotal, 'vat' => $lineVat, 'gross' => $lineSubtotal + $lineVat];
            $allocatedSubtotal = $nextSubtotal;
            $allocatedVat = $nextVat;
        }

        $schoolHeader = in_array($key, ['cover_project', 'perencanaan', 'hps', 'spph', 'klarifikasi_nego', 'permintaan_penawaran', 'spk', 'hasil_pemeriksaan', 'bast_sekolah'], true);
        $instHeader = $schoolHeader ? app(SpjLetterhead::class)->build($project) : null;
        $letterheadProfile = app(SpjLetterhead::class)->profile($project);

        $schoolDisplay = SpjLetterhead::expandSchoolName($customer ?: ($instHeader['name'] ?? ''));
        $schoolOfficial = SpjLetterhead::expandSchoolName(($instHeader['name'] ?? '') ?: $schoolDisplay);
        $schoolAddress = trim((string) (($instHeader['address'] ?? '') ?: ($form['alamat_sekolah'] ?? $meta['customer_address'] ?? ($letterheadProfile['letterheadAddress'] ?? $letterheadProfile['address'] ?? ''))));
        $schoolPhone = trim((string) (($letterheadProfile['orgPhone'] ?? '') ?: ($letterheadProfile['phone'] ?? '')));

        $city = trim((string) (($form['city_signature'] ?? $project->city_signature) ?: ($letterheadProfile['letterheadCity'] ?? $letterheadProfile['city'] ?? 'Jakarta')));
        $dateParts = $this->indonesianDateParts($date);
        $printedDate = $dateParts['full'];
        $cityDate = $city.', '.$printedDate;
        $spelledLegalDate = "Pada hari ini {$dateParts['day_name']} Tanggal ".$this->wordsWithoutCurrency($dateParts['day_int'])." Bulan {$dateParts['month_name']} Tahun ".$this->wordsWithoutCurrency((int) $dateParts['year']);

        $spphDateRaw = $this->optionalDate($form['spph_date'] ?? $this->documentDate($project, $spphDoc));
        $penawaranDateRaw = $this->optionalDate($form['penawaran_date'] ?? $this->documentDate($project, $penawaranDoc));
        $negoDateRaw = $this->optionalDate($form['tanggal_negosiasi'] ?? $form['nego_date'] ?? $this->documentDate($project, $negoDoc));
        $orderDateRaw = $this->optionalDate($form['order_date'] ?? $this->documentDate($project, $orderDoc ?? $spkDoc));
        $startDateRaw = $this->optionalDate($project->start_date);
        $endDateRaw = $this->optionalDate($project->end_date);

        $negoParts = $this->indonesianDateParts($negoDateRaw ?: $date);
        $spphDateLong = $spphDateRaw !== '' ? $this->indonesianDateParts($spphDateRaw)['full'] : $printedDate;
        $penawaranDateLong = $penawaranDateRaw !== '' ? $this->indonesianDateParts($penawaranDateRaw)['full'] : $printedDate;
        $orderDateLong = $orderDateRaw !== '' ? $this->indonesianDateParts($orderDateRaw)['full'] : $printedDate;
        $startDateLong = $startDateRaw !== '' ? $this->indonesianDateParts($startDateRaw)['full'] : $printedDate;
        $endDateLong = $endDateRaw !== '' ? $this->indonesianDateParts($endDateRaw)['full'] : $printedDate;
        $handoverTime = trim((string) ($form['waktu_pelaksanaan'] ?? '')) !== ''
            ? trim((string) $form['waktu_pelaksanaan'])
            : $endDateLong;

        $fundingRaw = trim((string) (($form['funding_source'] ?? $project->funding_source) ?: 'BOP'));
        $expandedFunding = strtoupper($fundingRaw) === 'BOP'
            ? 'Dana Bantuan Operasional Pendidikan (BOP)'
            : (strtoupper($fundingRaw) === 'BOS' ? 'Dana Bantuan Operasional Sekolah (BOS)' : $fundingRaw);
        $fiscalYearVal = (string) (($form['fiscal_year'] ?? $project->fiscal_year) ?: date('Y'));
        $accountCode = trim((string) ($form['account_code'] ?? $project->account_code ?? ''));
        if ($accountCode === '' || $accountCode === '-') {
            $accountCode = $isOrderLinked ? 'Belanja Bahan-Bahan Lainnya' : $category;
        }
        $budgetCeilingVal = $this->number($form['budget_ceiling'] ?? $project->budget_ceiling ?? 0);
        if ($budgetCeilingVal <= 0) {
            $budgetCeilingVal = $project->budget_ceiling > 0 ? $project->budget_ceiling : $project->project_value;
        }
        $paguFormatted = $budgetCeilingVal > 0 ? 'Rp. '.number_format($budgetCeilingVal, 0, ',', '.').',-' : $this->money($gross).',-';

        $fakturRefNumber = trim((string) (($invoiceOrder?->invoice['receipt']['salesInvoiceNumber'] ?? null) ?: ($invoiceOrder?->invoice['invoiceNumber'] ?? null) ?: ($finance['invoice_number'] ?? null) ?: $this->documentNumber($project, $fakturDoc)));
        $activityWithSub = $subActivity !== '' && mb_strtolower($subActivity) !== mb_strtolower($activity)
            ? "{$activity} ({$subActivity})"
            : $activity;
        $defaultKuitansiPaymentDescription = trim('Pembelian Barang/Jasa '.$activityWithSub)
            .($expandedFunding !== '' ? ', yang dibiayai dari '.$expandedFunding : '')
            .($fiscalYearVal !== '' ? ' Tahun Anggaran '.$fiscalYearVal : '')
            .($fakturRefNumber !== '' ? ', sesuai Faktur Penjualan Nomor: '.$fakturRefNumber : '');
        $customUntukPembayaran = trim((string) ($form['untuk_pembayaran'] ?? ''));
        $kuitansiPaymentDescription = $customUntukPembayaran !== ''
            ? $customUntukPembayaran
            : $defaultKuitansiPaymentDescription;

        $directorName = trim((string) (($project->director_approval['name'] ?? '') ?: 'Franklin Janwar'));
        $directorTitle = trim((string) (($project->director_approval['title'] ?? '') ?: 'Direktur'));
        $picName = trim((string) ($form['pic_name'] ?? '')) ?: trim((string) $project->pic_name);
        $rawFormNip = preg_replace('/^NIP\.?\s*:?\s*/iu', '', trim((string) ($form['pic_nip'] ?? '')));
        $rawProjNip = preg_replace('/^NIP\.?\s*:?\s*/iu', '', trim((string) ($project->pic_nip ?? '')));
        $picNip = $rawFormNip !== '' ? $rawFormNip : $rawProjNip;
        $picTitle = trim((string) (($form['pic_title'] ?? $project->pic_title) ?: 'Kepala Sekolah'));

        // Narrative paragraphs with clean official defaults matching the 18-page reference PDF
        $customContent = trim((string) ($form['content'] ?? match ($key) {
            'penawaran' => $form['isi_penawaran'] ?? '',
            'klarifikasi_nego' => $form['isi_undangan'] ?? '',
            'bast_sekolah', 'bast_company' => $form['isi_bast'] ?? '',
            default => '',
        }));

        $defaultSpphAuto = "Sehubungan dengan rencana pelaksanaan kegiatan {$project->project_name}, dengan ini kami meminta penawaran harga untuk pekerjaan pengadaan sebagaimana terlampir.";
        $narasiSpph = ($customContent !== '' && $customContent !== $defaultSpphAuto)
            ? $customContent
            : "Sehubungan dengan adanya kegiatan {$activity} dengan Kode Rekening {$accountCode}".($accountCode !== $category ? " {$category}" : '')." di dalam dana {$fundingRaw} Tahun Anggaran {$fiscalYearVal}. Bersama ini kami {$schoolDisplay} mengajukan kebutuhan barang yang diperlukan sebagai berikut :";

        $narasiPenawaran = ($key === 'penawaran' && $customContent !== '')
            ? $customContent
            : "Menunjuk Surat Permintaan Penawaran Harga tanggal {$spphDateLong}, perihal permintaan penawaran harga {$schoolDisplay} untuk kegiatan {$subActivity} {$fundingRaw} Tahun Anggaran {$fiscalYearVal}, bersama ini kami mengajukan penawaran dengan total harga sebesar:";

        $defaultPesananAuto = 'Sehubungan dengan kegiatan '.($project->project_name ?: 'pengadaan barang').', dengan ini kami mengajukan permintaan pembelian langsung kepada saudara.';
        $narasiPesanan = ($key === 'permintaan_penawaran' && $customContent !== '' && $customContent !== $defaultPesananAuto)
            ? $customContent
            : "Sehubungan dengan kegiatan {$activity}, dengan ini kami mengajukan permintaan pembelian langsung kepada saudara untuk dapat dikirimkan tepat pada waktunya, dengan spesifikasi sebagai berikut :";

        $narasiBastCompany = ($key === 'bast_company' && $customContent !== '')
            ? $customContent
            : 'Barang/jasa tersebut telah diterima dalam keadaan baik, lengkap, dan sesuai dengan spesifikasi serta ketentuan dalam Surat Pesanan. Demikian Berita Acara Serah Terima Barang/Jasa (BAST) ini dibuat dengan sebenarnya dan tanpa paksaan dari pihak manapun untuk digunakan sebagaimana mestinya.';

        $instruksiPenyedia = trim((string) ($form['instruksi_penyedia'] ?? '')) ?: 'Penagihan hanya dapat dilakukan setelah penyelesaian pekerjaan yang diperintahkan dalam SPK ini dan dibuktikan dengan Surat Hasil Pemeriksaan dan Berita Acara Serah Terima.';

        // Collect genuine admin notes (excluding boilerplate or fields already rendered in narratives)
        $rawNotes = trim((string) ($form['keterangan'] ?? $form['notes'] ?? ''));
        if ($rawNotes === '-' || $rawNotes === 'Surat Pertanggungjawaban (SPJ) Pengadaan Barang/Jasa') {
            $rawNotes = '';
        }
        if ($key === 'kuitansi' && in_array($rawNotes, array_filter([$project->project_name ?? '', $activity]), true)) {
            $rawNotes = '';
        }
        if ($key === 'permintaan_penawaran' && $rawNotes === $narasiPesanan) {
            $rawNotes = '';
        }
        $examNotes = trim((string) ($form['catatan'] ?? ''));
        $customNotes = trim(implode("\n", array_filter([$rawNotes, $key === 'hasil_pemeriksaan' ? $examNotes : ''])));

        // Build structured blocks for backward compatibility & photo extraction
        $blocks = [];
        $vatRateText = $this->decimal($vatRate);
        if (! in_array($key, ['cover_project', 'kuitansi', 'bukti_foto'], true)) {
            $quantitiesOnly = in_array($key, ['perencanaan', 'spph', 'hasil_pemeriksaan', 'bast_sekolah', 'bast_company', 'surat_jalan'], true);
            $headers = $quantitiesOnly
                ? ['No.', 'Komponen', 'Volume', 'Satuan']
                : ($key === 'klarifikasi_nego'
                    ? ['No.', 'Nama Barang dan Spesifikasi', 'Volume', 'Satuan', 'Harga Penawaran', 'Harga Negosiasi', 'Keterangan']
                    : ['No.', 'Komponen', 'Volume', 'Satuan', 'Harga Satuan (Rp)', 'Jumlah (Rp)']);
            $rows = [];
            foreach ($items as $item) {
                $row = [(string) $item['no'], $item['name'].($item['specs'] !== '' ? "\n".$item['specs'] : ''), $item['quantity_text'], $item['unit']];
                if (! $quantitiesOnly) {
                    if ($key === 'klarifikasi_nego') {
                        $row[] = $this->money($item['offer']);
                        $row[] = $this->money($item['price']);
                        $row[] = 'Disetujui';
                    } else {
                        $row[] = $this->money($item['price']);
                        $row[] = $this->money($item['display_total']);
                    }
                }
                $rows[] = $row;
            }
            $blocks[] = ['type' => 'table', 'headers' => $headers, 'rows' => $rows];
            if (! $quantitiesOnly) {
                $blocks[] = ['type' => 'totals', 'rows' => [
                    ['Jumlah Total', $this->money($subtotal)],
                    ['PPN '.$vatRateText.'%', $this->money($vat)],
                    ['Total Pembayaran', $this->money($gross)],
                ]];
                $blocks[] = ['type' => 'paragraph', 'text' => 'Terbilang: '.$terbilang];
            }
        } elseif ($key === 'kuitansi') {
            $blocks[] = ['type' => 'totals', 'rows' => [['Jumlah Pembayaran', $this->money($paidAmount)]]];
            $blocks[] = ['type' => 'paragraph', 'text' => 'Terbilang: '.$terbilang];
        } elseif ($key === 'bukti_foto') {
            foreach ($form['photos'] ?? [] as $photo) {
                if (! is_array($photo)) {
                    continue;
                }
                $imgBlock = SpjPhoto::entryBlock($project, $photo);
                if ($imgBlock !== null) {
                    $blocks[] = $imgBlock;
                }
            }
            $source = $doc->source_file_path ?: (str_contains($doc->file_path ?? '', '/external/') ? $doc->file_path : null);
            $root = rtrim(config('spj.storage_root'), '/\\');
            $path = $source ? $root.'/'.$source : null;
            if ($path && is_file($path)) {
                $image = @getimagesize($path);
                if ($image && in_array($image['mime'], ['image/jpeg', 'image/png'], true)) {
                    $blocks[] = ['type' => 'image', 'mime' => $image['mime'], 'width' => $image[0], 'height' => $image[1], 'data' => base64_encode(file_get_contents($path))];
                } else {
                    $blocks[] = ['type' => 'paragraph', 'text' => 'Lampiran dokumentasi terpisah: '.basename($source).'. Berkas asli tersedia pada dokumen proyek.'];
                }
            }
        }

        $directorSigner = ['label' => 'Penyedia', 'name' => $directorName, 'title' => $directorTitle, 'identity' => ''];
        $schoolSigner = ['label' => $picTitle, 'name' => $picName, 'title' => $schoolDisplay, 'identity' => $picNip];

        return [
            'key' => $key,
            'title' => self::TITLES[$key],
            'number' => $number,
            'date' => $date,
            'printed_date' => $printedDate,
            'city' => $city,
            'city_date' => $cityDate,
            'spelled_legal_date' => $spelledLegalDate,
            'school_header' => $schoolHeader,
            'institutional_header' => $instHeader,
            'letterhead' => $schoolHeader ? $schoolDisplay : $company,
            'address' => $schoolHeader ? $schoolAddress : ($meta['company_address'] ?? ''),
            'school_display_name' => $schoolDisplay,
            'school_official_name' => $schoolOfficial,
            'school_upper' => mb_strtoupper($schoolOfficial ?: $schoolDisplay),
            'school_address' => $schoolAddress,
            'school_phone' => $schoolPhone,
            'blocks' => $blocks,
            'signatures' => [$directorSigner, $schoolSigner],
            'director_name' => $directorName,
            'director_title' => $directorTitle,
            'pic_name' => $picName,
            'pic_nip' => $picNip,
            'pic_title' => $picTitle,
            'activity' => $activity,
            'sub_activity' => $subActivity,
            'activity_with_sub' => $activityWithSub,
            'category' => $category,
            'project_name' => $form['project_name'] ?? $project->project_name,
            'customer_name' => $customer,
            'company_name' => $company,
            'funding_source' => $fundingRaw,
            'expanded_funding_source' => $expandedFunding,
            'account_code' => $accountCode,
            'fiscal_year' => $fiscalYearVal,
            'budget_ceiling' => $budgetCeilingVal,
            'pagu_formatted' => $paguFormatted,
            'items' => $items,
            'subtotal' => $subtotal,
            'vat_rate' => $vatRate,
            'vat_rate_text' => $vatRateText,
            'vat' => $vat,
            'gross' => $gross,
            'gross_dash' => 'Rp. '.number_format($gross, 0, ',', '.').',-',
            'terbilang' => $terbilang,
            'paid_amount' => $paidAmount,
            'paid_dash' => 'Rp. '.number_format($paidAmount, 0, ',', '.').',-',
            'payment_method' => $form['metode'] ?? $finance['payment_method'] ?? '',
            'kuitansi_payment_description' => $kuitansiPaymentDescription,
            'narasi_spph' => $narasiSpph,
            'narasi_penawaran' => $narasiPenawaran,
            'narasi_pesanan' => $narasiPesanan,
            'narasi_bast_company' => $narasiBastCompany,
            'instruksi_penyedia' => $instruksiPenyedia,
            'keterangan' => $customNotes,
            'custom_notes' => $customNotes,
            'waktu_pelaksanaan' => $handoverTime,
            'lokasi_pekerjaan' => trim((string) ($form['lokasi_pekerjaan'] ?? $form['lokasi'] ?? '')),
            'jam_negosiasi' => trim((string) (($form['jam_negosiasi'] ?? '') ?: 'Pukul 09.00 WIB - selesai')),
            'tempat_negosiasi' => trim((string) ($form['tempat_negosiasi'] ?? '')),
            'nego_day_name' => $negoParts['day_name'],
            'nego_date' => $negoDateRaw,
            'nego_date_long' => $negoParts['full'],
            'nego_city_date' => $city.', '.$negoParts['full'],
            'nego_result' => trim((string) (($form['nego_result'] ?? '') ?: 'Sepakat')),
            'hasil_pemeriksaan' => trim((string) (($form['hasil_pemeriksaan'] ?? '') ?: 'Sesuai')),
            'spph_number' => trim((string) ($form['spph_number'] ?? $this->documentNumber($project, $spphDoc))),
            'spph_date_long' => $spphDateLong,
            'penawaran_number' => trim((string) ($form['penawaran_number'] ?? $this->documentNumber($project, $penawaranDoc))),
            'penawaran_date_long' => $penawaranDateLong,
            'order_number' => trim((string) ($form['order_number'] ?? $form['nomor_pesanan'] ?? $this->documentNumber($project, $orderDoc ?? $spkDoc))),
            'order_date_long' => $orderDateLong,
            'exam_number' => trim((string) ($form['exam_number'] ?? $form['nomor_pemeriksaan'] ?? $this->documentNumber($project, $examDoc))),
            'faktur_number' => $fakturRefNumber,
            'start_date_long' => $startDateLong,
            'end_date_long' => $endDateLong,
            'driver_name' => $key === 'surat_jalan' ? $this->resolveSuratJalanDriver($form, $wh) : '',
            'vehicle_name' => trim((string) ($form['kendaraan'] ?? '')),
        ];
    }

    /**
     * @param  array<string, mixed>  $form
     * @param  array<string, mixed>  $wh
     */
    private function resolveSuratJalanDriver(array $form, array $wh): string
    {
        $explicit = trim((string) (($form['nama_supir'] ?? '') ?: ($wh['driver_name'] ?? '')));
        if ($explicit !== '') {
            return $explicit;
        }

        if (! Schema::hasTable('drivers')) {
            return '';
        }

        return trim((string) (Driver::active()->orderBy('name')->value('name') ?? ''));
    }

    public function indonesianDateParts(string $dateStr): array
    {
        $months = [
            1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
            5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
            9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
        ];
        $days = [
            'Sunday' => 'Minggu', 'Monday' => 'Senin', 'Tuesday' => 'Selasa',
            'Wednesday' => 'Rabu', 'Thursday' => 'Kamis', 'Friday' => 'Jumat', 'Saturday' => 'Sabtu',
        ];
        $d = null;
        $trimmed = trim($dateStr);
        if (preg_match('/^(\d{1,2})\s+([A-Za-z]+)\s+(\d{4})$/u', $trimmed, $m)) {
            $monthIdx = array_search(ucfirst(strtolower($m[2])), $months, true);
            if ($monthIdx) {
                $d = \DateTimeImmutable::createFromFormat('!Y-m-d', sprintf('%04d-%02d-%02d', $m[3], $monthIdx, $m[1]));
            }
        } elseif (preg_match('/^(\d{1,2})\/(\d{1,2})\/(\d{4})$/', $trimmed)) {
            $d = \DateTimeImmutable::createFromFormat('!d/m/Y', $trimmed) ?: null;
        } elseif ($trimmed !== '') {
            $ts = strtotime($trimmed);
            if ($ts !== false) {
                $d = (new \DateTimeImmutable)->setTimestamp($ts);
            }
        }
        $d ??= new \DateTimeImmutable;
        $dayInt = (int) $d->format('j');
        $monthName = $months[(int) $d->format('n')] ?? 'Januari';
        $year = $d->format('Y');

        return [
            'day_name' => $days[$d->format('l')] ?? 'Senin',
            'day' => $d->format('d'),
            'day_int' => $dayInt,
            'month_name' => $monthName,
            'year' => $year,
            'full' => "{$dayInt} {$monthName} {$year}",
        ];
    }

    public function money(float $value): string
    {
        return 'Rp '.number_format($value, 0, ',', '.');
    }

    public function number(mixed $value): float
    {
        if (is_numeric($value)) {
            return (float) $value;
        }
        $text = preg_replace('/[^0-9,.-]/', '', (string) $value);

        return (float) str_replace(',', '.', str_replace('.', '', $text));
    }

    public function decimal(float $value): string
    {
        return rtrim(rtrim(number_format($value, 2, ',', '.'), '0'), ',');
    }

    private function documentNumber(SpjProject $project, ?SpjDocument $doc, ?array $form = null): string
    {
        if (! $doc) {
            return '';
        }
        $form ??= $doc->form_data ?? [];
        $prefix = $doc->doc_key === 'permintaan_penawaran' ? 'SURAT_PESANAN' : strtoupper($doc->doc_key);
        $raw = trim((string) ($form['doc_number'] ?? $form['nomor'] ?? ''))
            ?: trim((string) $doc->doc_number)
            ?: ($prefix.'-'.$project->project_id.'/'.now()->format('Y'));

        return preg_replace_callback('/^server-(\d+)\//i', static fn (array $m) => str_pad($m[1], 3, '0', STR_PAD_LEFT).'/', $raw);
    }

    private function documentDate(SpjProject $project, ?SpjDocument $doc, ?array $form = null): string
    {
        if (! $doc) {
            return '';
        }
        $form ??= $doc->form_data ?? [];
        $date = trim((string) ($form['doc_date'] ?? '')) ?: trim((string) ($form['tanggal'] ?? '')) ?: $doc->doc_date;
        if (blank($date) && in_array($doc->doc_key, ['hasil_pemeriksaan', 'bast_sekolah', 'bast_company'], true)) {
            $date = ($project->warehouse_data['delivery_date'] ?? null) ?: $project->end_date ?: ($project->finance_data['paid_at'] ?? null);
        }

        return $this->date($date ?: now()->format('d/m/Y'));
    }

    private function optionalDate(?string $date): string
    {
        return $date ? $this->date($date) : '';
    }

    private function date(string $date): string
    {
        $clean = trim($date);
        foreach (['!d/m/Y', '!Y-m-d', '!d-m-Y'] as $format) {
            $parsed = \DateTimeImmutable::createFromFormat($format, substr($clean, 0, 10));
            $errors = \DateTimeImmutable::getLastErrors();
            if ($parsed && (! $errors || (! $errors['warning_count'] && ! $errors['error_count']))) {
                return $parsed->format('d/m/Y');
            }
        }

        if (preg_match('/^(?:[A-Za-zÀ-ÿ]+\s*,\s*)?(\d{1,2})[\s\-\/]+([A-Za-zÀ-ÿ]+)[\s\-\/]+(\d{4})$/u', $clean, $matches)) {
            $monthMap = [
                'januari' => 1, 'jan' => 1, 'january' => 1,
                'februari' => 2, 'feb' => 2, 'pebruari' => 2, 'february' => 2,
                'maret' => 3, 'mar' => 3, 'march' => 3,
                'april' => 4, 'apr' => 4,
                'mei' => 5, 'may' => 5,
                'juni' => 6, 'jun' => 6, 'june' => 6,
                'juli' => 7, 'jul' => 7, 'july' => 7,
                'agustus' => 8, 'agu' => 8, 'ags' => 8, 'agst' => 8, 'august' => 8, 'aug' => 8,
                'september' => 9, 'sep' => 9, 'sept' => 9,
                'oktober' => 10, 'okt' => 10, 'october' => 10, 'oct' => 10,
                'november' => 11, 'nov' => 11, 'nopember' => 11, 'nop' => 11,
                'desember' => 12, 'des' => 12, 'december' => 12, 'dec' => 12,
            ];
            $day = (int) $matches[1];
            $month = $monthMap[strtolower($matches[2])] ?? 0;
            $year = (int) $matches[3];
            if ($month > 0 && checkdate($month, $day, $year)) {
                return sprintf('%02d/%02d/%04d', $day, $month, $year);
            }
        }

        throw ValidationException::withMessages(['doc_date' => 'Tanggal dokumen tidak valid. Gunakan format tanggal/bulan/tahun.']);
    }

    public function wordsWithoutCurrency(float|int $amount): string
    {
        $convert = function (int $value) use (&$convert): string {
            $ones = ['Nol', 'Satu', 'Dua', 'Tiga', 'Empat', 'Lima', 'Enam', 'Tujuh', 'Delapan', 'Sembilan', 'Sepuluh', 'Sebelas'];

            return match (true) {
                $value < 12 => $ones[$value],
                $value < 20 => $convert($value - 10).' Belas',
                $value < 100 => $convert(intdiv($value, 10)).' Puluh'.($value % 10 ? ' '.$convert($value % 10) : ''),
                $value < 200 => 'Seratus'.($value > 100 ? ' '.$convert($value - 100) : ''),
                $value < 1000 => $convert(intdiv($value, 100)).' Ratus'.($value % 100 ? ' '.$convert($value % 100) : ''),
                $value < 2000 => 'Seribu'.($value > 1000 ? ' '.$convert($value - 1000) : ''),
                default => $this->largeWords($value, $convert),
            };
        };

        return $convert((int) round(abs($amount)));
    }

    public function words(float|int $amount): string
    {
        return $this->wordsWithoutCurrency($amount).' Rupiah';
    }

    private function largeWords(int $value, callable $convert): string
    {
        foreach ([1000000000000 => 'Triliun', 1000000000 => 'Miliar', 1000000 => 'Juta', 1000 => 'Ribu'] as $scale => $name) {
            if ($value >= $scale) {
                return $convert(intdiv($value, $scale)).' '.$name.($value % $scale ? ' '.$convert($value % $scale) : '');
            }
        }

        return '';
    }
}
