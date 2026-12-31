<?php

namespace App\Services;

use App\Models\DocumentTemplate;
use App\Models\OrderDocument;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use ZipArchive;

class DocxTemplateService
{
    /**
     * Generate dokumen baru dengan mengisi data ke template master docx.
     *
     * @param  array<string, mixed>  $variables  Data placeholder yang ingin diisi
     * @param  string  $orderNumber  Nomor order terkait
     * @param  string|null  $docNumber  Nomor dokumen resmi (opsional)
     * @param  int|null  $userId  User yang men-generate
     */
    public function generate(
        DocumentTemplate $template,
        array $variables,
        string $orderNumber,
        ?string $docNumber = null,
        ?int $userId = null
    ): OrderDocument {
        if ($template->file_path) {
            OperationalStorage::ensureLocal($template->file_path);
        }
        $sourcePath = $template->master_full_path;

        if (! file_exists($sourcePath)) {
            throw new \RuntimeException("File template master tidak ditemukan: {$sourcePath}");
        }

        // Folder penyimpanan hasil dokumen per order
        $slugOrder = Str::slug($orderNumber) ?: 'order';
        $relativeDir = 'generated_docs/orders/'.$slugOrder;
        $absoluteDir = storage_path('app/'.$relativeDir);

        if (! File::exists($absoluteDir)) {
            File::makeDirectory($absoluteDir, 0755, true);
        }

        $cleanDocType = Str::slug($template->code) ?: 'doc';
        $timestamp = now(config('app.business_timezone', 'Asia/Jakarta'))->format('Ymd_His');
        $fileName = "{$cleanDocType}_{$slugOrder}_{$timestamp}.docx";
        $targetRelativePath = "{$relativeDir}/{$fileName}";
        $targetAbsolutePath = "{$absoluteDir}/{$fileName}";

        // Salin master template ke lokasi tujuan hasil
        File::copy($sourcePath, $targetAbsolutePath);

        // Proses penggantian variabel di dalam file docx XML
        $this->replaceVariablesInDocx($targetAbsolutePath, $variables);
        OperationalStorage::syncToRemote($targetRelativePath);

        $fileSize = file_exists($targetAbsolutePath) ? filesize($targetAbsolutePath) : 0;

        return OrderDocument::create([
            'order_id' => $variables['order_id'] ?? null,
            'order_number' => $orderNumber,
            'template_id' => $template->id,
            'doc_type' => $template->category,
            'doc_number' => $docNumber ?: ($variables['nomor_surat'] ?? $variables['nomor_po'] ?? null),
            'title' => "{$template->name} - {$orderNumber}",
            'file_path' => $targetRelativePath,
            'file_name' => $fileName,
            'file_size' => $fileSize,
            'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'status' => 'FINAL',
            'generated_by' => $userId,
            'metadata' => [
                'variables_used' => $variables,
                'generated_at' => now()->toIso8601String(),
                'template_code' => $template->code,
            ],
            'notes' => $variables['notes'] ?? 'Otomatis di-generate oleh sistem CV Alpharo Artha Jaya.',
        ]);
    }

    /**
     * Buka file docx (zip), baca word/document.xml, dan ganti placeholder dengan data.
     *
     * @param  array<string, mixed>  $variables
     */
    protected function replaceVariablesInDocx(string $docxFilePath, array $variables): void
    {
        $zip = new ZipArchive;

        if ($zip->open($docxFilePath) !== true) {
            throw new \RuntimeException("Gagal membuka file docx untuk rendering: {$docxFilePath}");
        }

        unset($variables['pph'], $variables['pph_rate'], $variables['nilai_setelah_pph'], $variables['ppn_rate']);

        $rawSubtotal = null;
        if (isset($variables['subtotal']) && is_numeric($variables['subtotal'])) {
            $rawSubtotal = (float) $variables['subtotal'];
        } elseif (isset($variables['jumlah_total']) && is_numeric($variables['jumlah_total'])) {
            $rawSubtotal = (float) $variables['jumlah_total'];
        } elseif (! empty($variables['items']) && is_array($variables['items'])) {
            $rawSubtotal = array_reduce($variables['items'], static function (float $carry, mixed $item): float {
                if (! is_array($item)) {
                    return $carry;
                }
                $qty = (float) ($item['quantity'] ?? $item['qty'] ?? 0);
                $price = (float) ($item['price'] ?? $item['harga'] ?? 0);

                return $carry + ($qty * $price);
            }, 0.0);
        }

        if ($rawSubtotal !== null) {
            $totals = SalesTax::totals((int) round($rawSubtotal * 100));
            $contentHelper = app(SpjDocumentContent::class);
            $variables['subtotal'] ??= $contentHelper->money($totals['subtotal']);
            $variables['jumlah_total'] ??= $contentHelper->money($totals['subtotal']);
            $variables['ppn'] ??= $contentHelper->money($totals['tax']);
            $variables['total_pembayaran'] ??= $contentHelper->money($totals['grand_total']);
            $variables['grand_total'] ??= $contentHelper->money($totals['grand_total']);
            $variables['terbilang'] ??= $contentHelper->words($totals['grand_total']);
        }

        $documentXml = $zip->getFromName('word/document.xml');

        if ($documentXml !== false) {
            $documentXml = preg_replace('/<w:p\b[^>]*>(?:(?!<\/w:p>).)*?\bPPH\s*:(?:(?!<\/w:p>).)*?<\/w:p>/isu', '', $documentXml) ?? $documentXml;

            $variables['NOMOR_DOKUMEN'] ??= $variables['nomor_surat'] ?? $variables['nomor_po'] ?? $variables['nomor_faktur'] ?? $variables['nomor_spk'] ?? $variables['nomor_surat_jalan'] ?? '';
            $variables['NAMA_SATUAN_PENDIDIKAN'] ??= $variables['nama_sekolah'] ?? $variables['nama_klien'] ?? $variables['nama_client'] ?? $variables['nama_penerima'] ?? '';
            $variables['ALAMAT_SATUAN_PENDIDIKAN'] ??= $variables['alamat_sekolah'] ?? $variables['alamat_klien'] ?? $variables['alamat_client'] ?? $variables['alamat_tujuan'] ?? '';
            $variables['TANGGAL_PANJANG'] ??= $variables['tanggal'] ?? $variables['tanggal_po'] ?? $variables['tanggal_faktur'] ?? $variables['tanggal_spk'] ?? '';
            $variables['KOTA_TANGGAL'] ??= ! empty($variables['TANGGAL_PANJANG']) ? 'Jakarta, '.$variables['TANGGAL_PANJANG'] : '';
            $variables['NAMA_KEPALA_SEKOLAH'] ??= $variables['nama_kepala_sekolah'] ?? $variables['pic_client'] ?? '';
            $variables['NIP_KEPALA_SEKOLAH'] ??= ! empty($variables['nip_kepala_sekolah']) ? 'NIP. '.$variables['nip_kepala_sekolah'] : '';

            foreach ($variables as $key => $val) {
                if (is_array($val) || is_object($val)) {
                    continue;
                }

                $escapedVal = htmlspecialchars((string) $val, ENT_XML1, 'UTF-8');

                $patterns = [
                    '${'.$key.'}',
                    '{{'.$key.'}}',
                    '${'.strtoupper($key).'}',
                    '{{'.strtoupper($key).'}}',
                ];

                foreach ($patterns as $pattern) {
                    $documentXml = str_replace($pattern, $escapedVal, $documentXml);
                }
            }

            // Bersihkan placeholder yang belum terisi agar dokumen arsip tetap bersih
            $documentXml = preg_replace('/\{\{[A-Z0-9_]+\}\}/u', '-', $documentXml) ?? $documentXml;

            $zip->addFromString('word/document.xml', $documentXml);
        }

        $zip->close();
    }

    /**
     * Perbarui file template master (.docx) yang diunggah oleh admin.
     */
    public function updateTemplateFile(DocumentTemplate $template, UploadedFile $file): void
    {
        $targetMasterPath = $template->master_full_path;
        $dir = dirname($targetMasterPath);

        if (! File::exists($dir)) {
            File::makeDirectory($dir, 0755, true);
        }

        $file->move($dir, basename($targetMasterPath));
        if ($template->file_path) {
            OperationalStorage::syncToRemote($template->file_path);
        }

        $template->update([
            'file_size' => file_exists($targetMasterPath) ? filesize($targetMasterPath) : null,
            'updated_at' => now(),
        ]);
    }
}
