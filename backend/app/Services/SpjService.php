<?php

namespace App\Services;

use App\Models\SalesOrder;
use App\Models\SpjDocument;
use App\Models\SpjProject;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class SpjService
{
    /**
     * Peta file master template untuk 15 jenis dokumen SPJ
     */
    protected array $templateMap = [
        'cover_project' => 'templates/master/Cover-SPJ-TEMPLATE.docx',
        'perencanaan' => 'templates/master/Dokumen-Perencanaan-TEMPLATE.docx',
        'hps' => 'templates/master/HPS-HPS20261001133304-TEMPLATE.docx',
        'spph' => 'templates/master/SPPH-PR00001-TEMPLATE.docx',
        'penawaran' => 'templates/master/Penawaran-Alpharo-001-AAJ-SPH-X-2026-TEMPLATE.docx',
        'klarifikasi_nego' => 'templates/master/Klarifikasi-Nego-KN20261001134628-TEMPLATE.docx',
        'permintaan_penawaran' => 'templates/master/Surat-Pesanan-TEMPLATE.docx',
        'spk' => 'templates/master/SPK-TEMPLATE.docx',
        'hasil_pemeriksaan' => 'templates/master/Hasil-Pemeriksaan-TEMPLATE.docx',
        'bast_sekolah' => 'templates/master/BAST-Sekolah-TEMPLATE.docx',
        'bast_company' => 'templates/master/BAST-Company-Alpharo-TEMPLATE.docx',
        'surat_jalan' => 'templates/master/Surat-Jalan-TEMPLATE.docx',
        'faktur' => 'templates/master/Faktur-TEMPLATE.docx',
        'kuitansi' => 'templates/master/Kuitansi-TEMPLATE.docx',
        'bukti_foto' => 'templates/master/Lampiran-Dokumentasi-TEMPLATE.docx',
    ];

    /**
     * Periksa kelengkapan data lintas modul (Marketing, Direktur, Warehouse, Finance)
     * untuk dokumen tertentu pada suatu project.
     *
     * @return array{is_complete: bool, missing: array<string>}
     */
    public function validateDocumentData(SpjProject $project, string $docKey, ?SpjDocument $document = null, ?array $effective = null): array
    {
        $missing = [];

        // 1. Validasi umum data Marketing & Proyek
        if (empty($project->project_name)) {
            $missing[] = 'Nama proyek belum diisi.';
        }
        if (empty($project->customer_name)) {
            $missing[] = 'Instansi pembeli belum tercatat.';
        }
        if (empty($project->items) || count($project->items) === 0) {
            $missing[] = 'Rincian barang atau jasa pesanan belum tersedia.';
        }

        // 2. Validasi per jenis dokumen
        switch ($docKey) {
            case 'penawaran':
                $order = $this->sourceOrder($project);
                if ($order
                    ? ! $order->isApprovedForInvoice()
                    : ((int) ($project->project_value ?? 0) >= SalesOrder::DIRECTOR_APPROVAL_THRESHOLD && ($project->director_approval['status'] ?? '') !== 'Disetujui')) {
                    $missing[] = 'Persetujuan untuk penawaran belum tercatat pada pesanan.';
                }
                break;

            case 'bukti_foto':
                $document ??= $project->documents()->where('doc_key', $docKey)->first();
                $form = $effective ?? $document?->form_data ?? [];
                $source = $document?->source_file_path ?: ($document?->status === 'DOKUMEN_EKSTERNAL' ? $document->file_path : null);
                $hasAttachment = $source && is_file(config('spj.storage_root').'/'.$source);
                try {
                    $photos = $this->hasDocumentationPhoto($form, $project);
                    if (! $photos && ! $hasAttachment) {
                        $missing[] = 'Manual: Unggah foto dokumentasi pekerjaan terlebih dahulu.';
                    }
                } catch (ValidationException $exception) {
                    $missing[] = $exception->errors()['form_data.photos'][0];
                }
                break;

            case 'faktur':
                $order = $this->sourceOrder($project);
                if ($order && ! $order->isApprovedForInvoice()) {
                    $missing[] = 'Pesanan belum mendapat persetujuan valid untuk invoice';
                }
                if (empty($project->project_value) || $project->project_value <= 0) {
                    $missing[] = 'Nilai pesanan dan tagihan belum tersedia.';
                }
                break;

            case 'kuitansi':
                $order = $this->sourceOrder($project);
                $due = $project->invoice_value > 0 ? $project->invoice_value : $project->project_value;
                if (($order && ! $order->isPaid()) || ($project->finance_status ?? '') !== 'LUNAS' || $due <= 0 || $project->invoice_paid < $due) {
                    $missing[] = 'Pembayaran invoice belum lunas.';
                }
                break;

        }

        return [
            'is_complete' => count($missing) === 0,
            'missing' => $missing,
        ];
    }

    /** @var array<string, ?SalesOrder> */
    private array $sourceOrderCache = [];

    public function withSourceOrderCache(SpjProject $project, callable $callback): mixed
    {
        $number = $project->metadata['source_order_number'] ?? null;
        $key = $number ? (string) $number : null;
        if ($key !== null) {
            $this->sourceOrderCache[$key] = SalesOrder::where('order_number', $key)->first();
        }
        try {
            return $callback();
        } finally {
            if ($key !== null) {
                unset($this->sourceOrderCache[$key]);
            }
        }
    }

    private function sourceOrder(SpjProject $project): ?SalesOrder
    {
        $number = $project->metadata['source_order_number'] ?? null;
        if (! $number) {
            return null;
        }
        $key = (string) $number;
        if (array_key_exists($key, $this->sourceOrderCache)) {
            return $this->sourceOrderCache[$key];
        }

        return SalesOrder::where('order_number', $key)->first();
    }

    public function hasDocumentationPhoto(array $form, ?SpjProject $project = null): bool
    {
        $found = false;
        foreach ($form['photos'] ?? [] as $photo) {
            if (is_array($photo) && SpjPhoto::entryBlock($project, $photo) !== null) {
                $found = true;
            }
        }

        return $found;
    }

    /**
     * Generate dokumen Word (.docx) untuk suatu dokumen SPJ berdasarkan data project.
     */
    public function generateDocument(SpjProject $project, string $docKey, array $formData = []): SpjDocument
    {
        abort_unless(isset($this->templateMap[$docKey]), 404);
        $doc = SpjDocument::where('project_id', $project->project_id)->where('doc_key', $docKey)->firstOrFail();
        $effective = self::mergeForm($doc, $formData);
        if ($docKey === 'bukti_foto') {
            $effective = SpjPhoto::persistFormPhotos($project, $effective);
        }
        [$content, $master, $relative] = $this->generationSource($project, $doc, $effective);
        $root = config('spj.storage_root');
        $path = $root.'/'.$relative;
        $pdfPath = preg_replace('/\\.docx$/i', '.pdf', $path);
        File::ensureDirectoryExists(dirname($path));
        $temporary = $path.'.'.Str::uuid().'.tmp';
        try {
            if (! is_file($path)) {
                app(SpjDocxRenderer::class)->render($master, $temporary, $content);
                File::move($temporary, $path);
            }
        } finally {
            if (is_file($temporary)) {
                File::delete($temporary);
            }
        }
        $pdfRelative = (string) preg_replace('/\\.docx$/i', '.pdf', $relative);
        $this->renderPdf($pdfPath, $master, $content);
        OperationalStorage::syncToRemote($relative);
        OperationalStorage::syncToRemote($pdfRelative);
        if ($doc->file_path === $relative && $doc->status === 'FINAL' && ($doc->form_data ?? []) === $effective) {
            return $doc;
        }
        $source = $doc->source_file_path;
        if (! $source && $doc->file_path && str_contains($doc->file_path, '/external/')) {
            $source = $doc->file_path;
        }
        $doc->update([
            'status' => 'FINAL', 'is_data_complete' => true, 'missing_requirements' => null,
            'doc_number' => $content['number'], 'doc_date' => $content['date'],
            'file_path' => $relative, 'file_name' => basename($relative), 'file_type' => 'docx',
            'source_file_path' => $source, 'version' => $doc->version + 1, 'form_data' => $effective,
        ]);

        return $doc->fresh();
    }

    public static function mergeForm(SpjDocument $doc, array $changes): array
    {
        $form = array_replace($doc->form_data ?? [], $changes);
        unset($form['ppn_rate'], $form['pph_rate'], $form['pph'], $form['nilai_setelah_pph']);

        return $form;
    }

    private function generationSource(SpjProject $project, SpjDocument $doc, array $effective): array
    {
        $docKey = $doc->doc_key;
        $validationProject = clone $project;
        $validationProject->fill(collect($effective)->only(['project_name', 'customer_name', 'items', 'budget_ceiling', 'pic_name', 'funding_source'])->all());
        $validation = $this->validateDocumentData($validationProject, $docKey, $doc, $effective);
        if (! $validation['is_complete']) {
            throw ValidationException::withMessages(['document' => implode('; ', $validation['missing'])]);
        }
        $content = app(SpjDocumentContent::class)->build($project, $doc, $effective);
        OperationalStorage::ensureLocal($this->templateMap[$docKey]);
        $master = storage_path('app/'.$this->templateMap[$docKey]);
        if (! is_file($master)) {
            throw new \RuntimeException("Template master tidak ditemukan untuk dokumen {$docKey}.");
        }
        if ($content['school_header']) {
            OperationalStorage::ensureLocal('templates/master/Surat-Pesanan-TEMPLATE.docx');
        }
        $headerHash = $content['school_header'] ? hash_file('sha256', config('spj.letterhead_template')) : '';
        $hash = substr(hash('sha256', 'spj-renderer-v10.3'.$headerHash.hash_file('sha256', $master).json_encode($content, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)), 0, 24);
        $relativeDir = 'generated_docs/spj/'.Str::slug($project->project_id);
        $fileName = $docKey.'_'.Str::slug($project->project_id).'_'.$hash.'.docx';
        $relative = $relativeDir.'/'.$fileName;

        return [$content, $master, $relative];
    }

    public function isCurrentGeneration(SpjProject $project, SpjDocument $doc): bool
    {
        if ($doc->status !== 'FINAL' || ! $doc->file_path) {
            return false;
        }
        OperationalStorage::ensureLocal($doc->file_path);
        OperationalStorage::ensureLocal((string) preg_replace('/\\.docx$/i', '.pdf', $doc->file_path));
        if (! is_file($doc->full_path)) {
            return false;
        }
        try {
            [, , $relative] = $this->generationSource($project, $doc, $doc->form_data ?? []);
        } catch (ValidationException) {
            return false;
        }

        return $doc->file_path === $relative && is_file(preg_replace('/\\.docx$/i', '.pdf', $doc->full_path));
    }

    private function renderPdf(string $target, string $master, array $content): void
    {
        if (is_file($target)) {
            return;
        }
        $cache = storage_path('framework/cache/spj-pdf');
        File::ensureDirectoryExists($cache);
        $options = new Options([
            'isRemoteEnabled' => false, 'isPhpEnabled' => false, 'defaultFont' => 'DejaVu Sans',
            'tempDir' => $cache, 'fontCache' => $cache,
        ]);
        $pdf = new Dompdf($options);
        $pdf->setPaper('A4', 'portrait');

        if (($content['key'] ?? '') === 'kuitansi') {
            $financeDoc = app(FinanceInvoiceDocument::class);
            $assets = $financeDoc->templateAssets($master, $cache);
            $paidAmount = (float) ($content['paid_amount'] ?? $content['gross'] ?? 0);
            $amountFormatted = 'Rp. '.number_format($paidAmount, 0, ',', '.').',-';
            $amountBoxSvg = $financeDoc->amountBoxSvgDataUri($amountFormatted);
            $schoolName = mb_strtoupper(SpjLetterhead::expandSchoolName((string) ($content['customer_name'] ?? '')));
            $picName = trim((string) ($content['pic_name'] ?? ''));
            $clientName = $picName !== '' ? "{$schoolName} ({$picName})" : $schoolName;
            $amountWords = '# '.($content['terbilang'] ?? app(SpjDocumentContent::class)->words($paidAmount)).' #';
            $paymentDescription = ($content['kuitansi_payment_description'] ?? '') !== ''
                ? $content['kuitansi_payment_description']
                : (($content['activity'] ?? '') ?: '-');
            $extraNotes = trim((string) ($content['custom_notes'] ?? ''));
            $printedDate = (string) (($content['printed_date'] ?? '') ?: $financeDoc->formatIndonesianDate((string) ($content['date'] ?? now(config('app.business_timezone', 'Asia/Jakarta'))->format('d/m/Y'))));
            $city = ($content['city'] ?? '') ?: 'Jakarta';
            $title = 'KUITANSI';
            $docDateLine = '';
            $receiptNumber = (string) ($content['number'] ?? '-');
            $directorName = ($content['director_name'] ?? '') ?: 'Franklin Janwar';
            $directorTitle = ($content['director_title'] ?? '') ?: 'Direktur';

            $html = view('invoice.kuitansi', compact(
                'assets',
                'amountBoxSvg',
                'title',
                'docDateLine',
                'receiptNumber',
                'clientName',
                'amountWords',
                'paymentDescription',
                'extraNotes',
                'amountFormatted',
                'city',
                'printedDate',
                'directorName',
                'directorTitle',
            ))->render();
        } else {
            $renderer = app(SpjDocxRenderer::class);
            $letterhead = null;
            $alpharoAssets = null;
            $coverEmblem = null;
            if (($content['key'] ?? '') === 'cover_project') {
                $coverEmblem = $renderer->coverEmblem($content['institutional_header'] ?? []);
            } elseif ($content['school_header']) {
                $letterhead = [
                    'background' => false,
                    'template_logo' => empty($content['institutional_header']['logo']),
                    'url' => $renderer->institutionalLogo($content['institutional_header'], $master),
                ];
            } else {
                $alpharoAssets = app(FinanceInvoiceDocument::class)->templateAssets($master, $cache);
            }
            $html = view('spj.document', compact('content', 'letterhead', 'alpharoAssets', 'coverEmblem'))->render();
        }

        $pdf->loadHtml($html, 'UTF-8');
        $pdf->render();
        $temporary = $target.'.'.Str::uuid().'.tmp';
        try {
            File::put($temporary, $pdf->output());
            File::move($temporary, $target);
        } finally {
            if (is_file($temporary)) {
                File::delete($temporary);
            }
        }
    }

    /**
     * Bulk generate semua dokumen terpilih yang memenuhi prasyarat.
     *
     * @param  array<string>  $docKeys
     * @return array{success_count: int, failed_count: int, results: array<mixed>}
     */
    public function bulkGenerate(SpjProject $project, array $docKeys): array
    {
        $results = [];
        $successCount = 0;
        $failedCount = 0;

        foreach ($docKeys as $docKey) {
            try {
                $doc = $this->generateDocument($project, $docKey);
                $successCount++;
                $results[] = [
                    'doc_key' => $docKey,
                    'status' => 'success',
                    'doc_name' => $doc->doc_name,
                    'file_name' => $doc->file_name,
                ];
            } catch (\Throwable $e) {
                $failedCount++;
                $results[] = [
                    'doc_key' => $docKey,
                    'status' => 'error',
                    'reason' => $e instanceof ValidationException ? implode('; ', array_merge(...array_values($e->errors()))) : $e->getMessage(),
                ];
            }
        }

        return [
            'success_count' => $successCount,
            'failed_count' => $failedCount,
            'results' => $results,
        ];
    }

    /**
     * Unggah dokumen eksternal (scan basah / PDF dari client).
     */
    public function uploadExternalDocument(
        SpjProject $project,
        string $docKey,
        UploadedFile $file,
        array $metadata = []
    ): SpjDocument {
        $doc = SpjDocument::where('project_id', $project->project_id)
            ->where('doc_key', $docKey)
            ->firstOrFail();

        $relativeDir = 'generated_docs/spj/'.Str::slug($project->project_id).'/external';
        $absoluteDir = config('spj.storage_root').'/'.$relativeDir;

        if (! File::exists($absoluteDir)) {
            File::makeDirectory($absoluteDir, 0755, true);
        }

        $extension = strtolower((string) ($file->guessExtension() ?: $file->extension() ?: 'bin'));
        $safeProject = Str::slug($project->project_id);
        $safeName = Str::slug($docKey)."_ext_{$safeProject}_".Str::uuid().".{$extension}";
        $file->move($absoluteDir, $safeName);
        OperationalStorage::syncToRemote("{$relativeDir}/{$safeName}");

        $doc->update([
            'is_external' => true,
            'status' => 'DOKUMEN_EKSTERNAL',
            'is_data_complete' => true,
            'missing_requirements' => null,
            'doc_number' => $metadata['doc_number'] ?? $doc->doc_number,
            'doc_date' => $metadata['doc_date'] ?? now(config('app.business_timezone', 'Asia/Jakarta'))->format('d/m/Y'),
            'file_path' => "{$relativeDir}/{$safeName}",
            'source_file_path' => "{$relativeDir}/{$safeName}",
            'file_name' => $safeName,
            'file_type' => $extension,
            'version' => $doc->version + 1,
            'form_data' => array_merge($doc->form_data ?? [], $metadata),
        ]);

        return $doc->fresh();
    }

    /**
     * Konversi nominal angka ke kalimat terbilang bahasa Indonesia.
     */
    public function terbilang(float|int $nilai): string
    {
        return app(SpjDocumentContent::class)->words($nilai);
    }
}
