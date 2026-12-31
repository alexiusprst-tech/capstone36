<?php

namespace App\Services;

use App\Models\SpjDocument;
use App\Models\SpjProject;
use DOMAttr;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use setasign\Fpdi\Fpdi;
use ZipArchive;

/**
 * Builds an ordered 1..15 combined SPJ book in either Word (.docx) or PDF (.pdf),
 * automatically generating any ready draft documents first and isolating per-section
 * headers, footers, and page borders so School and Alpharo pages remain 1:1 faithful.
 */
class SpjBundleService
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private const R = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

    private const PKG_REL = 'http://schemas.openxmlformats.org/package/2006/relationships';

    private const CT = 'http://schemas.openxmlformats.org/package/2006/content-types';

    public function __construct(
        private SpjService $spjService,
    ) {}

    /**
     * @return array{path: string, filename: string, mime: string}
     */
    public function buildBundle(SpjProject $project, string $format): array
    {
        $format = strtolower($format) === 'docx' ? 'docx' : 'pdf';
        $documents = $project->documents()->orderBy('doc_order')->get();
        if ($documents->isEmpty()) {
            throw ValidationException::withMessages(['document' => 'Belum ada daftar dokumen pada proyek SPJ ini.']);
        }

        $sources = [];
        $hashParts = ['spj-bundle-v1', $format];

        $this->spjService->withSourceOrderCache($project, function () use ($project, $documents, $format, &$sources, &$hashParts) {
            foreach ($documents as $doc) {
                $resolved = $this->resolveDocumentArtifact($project, $doc, $format);
                if ($resolved === null) {
                    continue;
                }
                $sources[] = $resolved;
                $hashParts[] = $doc->doc_key.':'.hash_file('sha256', $resolved);
            }
        });

        if (empty($sources)) {
            throw ValidationException::withMessages(['document' => 'Belum ada dokumen SPJ siap yang dapat digabungkan.']);
        }

        $bundleHash = substr(hash('sha256', implode('|', $hashParts)), 0, 20);
        $slug = Str::slug($project->project_id);
        $bundleRel = "generated_docs/spj/{$slug}/bundle/spj_gabungan_{$slug}_{$bundleHash}.{$format}";
        OperationalStorage::ensureLocal($bundleRel);
        $bundleDir = rtrim((string) config('spj.storage_root'), '/\\').'/generated_docs/spj/'.$slug.'/bundle';
        File::ensureDirectoryExists($bundleDir);

        $targetPath = "{$bundleDir}/spj_gabungan_{$slug}_{$bundleHash}.{$format}";
        if (! is_file($targetPath)) {
            $tmp = $targetPath.'.'.Str::uuid().'.tmp';
            try {
                if ($format === 'pdf') {
                    $this->mergePdfFiles($sources, $tmp);
                } else {
                    $this->mergeDocxFiles($sources, $tmp);
                }
                File::move($tmp, $targetPath);
                OperationalStorage::syncToRemote($bundleRel);
            } finally {
                if (is_file($tmp)) {
                    File::delete($tmp);
                }
            }
        }

        $cleanCode = preg_replace('/[^A-Za-z0-9_-]+/', '_', $project->project_id) ?: 'PROJECT';
        $mime = $format === 'pdf'
            ? 'application/pdf'
            : 'application/vnd.openxmlformats-officedocument.wordprocessingml.document';

        return [
            'path' => $targetPath,
            'filename' => "SPJ_GABUNGAN_{$cleanCode}.{$format}",
            'mime' => $mime,
        ];
    }

    private function resolveDocumentArtifact(SpjProject $project, SpjDocument $doc, string $format): ?string
    {
        $root = rtrim((string) config('spj.storage_root'), '/\\');

        // If Administrasi uploaded an external scan/file for this document, honor it when compatible
        if ($doc->status === 'DOKUMEN_EKSTERNAL') {
            $extRel = $doc->source_file_path ?: $doc->file_path;
            if ($extRel) {
                OperationalStorage::ensureLocal($extRel);
            }
            $extAbs = $extRel ? $root.'/'.$extRel : null;
            if ($extAbs && is_file($extAbs)) {
                $ext = strtolower(pathinfo($extAbs, PATHINFO_EXTENSION));
                if ($format === 'pdf') {
                    if ($ext === 'pdf') {
                        return $extAbs;
                    }
                    if (in_array($ext, ['jpg', 'jpeg', 'png'], true)) {
                        return $this->wrapImageAsPdf($extAbs);
                    }
                } elseif ($format === 'docx') {
                    if ($ext === 'docx') {
                        return $extAbs;
                    }
                    if (in_array($ext, ['jpg', 'jpeg', 'png'], true) && $doc->doc_key === 'bukti_foto') {
                        $doc = $this->spjService->generateDocument($project, $doc->doc_key);

                        return $doc->full_path;
                    }
                }
            }
        }

        $validation = $this->spjService->validateDocumentData($project, $doc->doc_key, $doc);
        if (! $validation['is_complete']) {
            if ($doc->doc_key === 'bukti_foto') {
                return null;
            }
            throw ValidationException::withMessages(['document' => implode('; ', $validation['missing'])]);
        }

        if (! $this->spjService->isCurrentGeneration($project, $doc)) {
            $doc = $this->spjService->generateDocument($project, $doc->doc_key);
        }

        $docxPath = $doc->full_path;
        if (! $docxPath || ! is_file($docxPath)) {
            throw new RuntimeException("Berkas hasil generate untuk {$doc->doc_key} tidak ditemukan.");
        }

        return $format === 'pdf'
            ? (string) preg_replace('/\.docx$/i', '.pdf', $docxPath)
            : $docxPath;
    }

    private function wrapImageAsPdf(string $imagePath): string
    {
        $cacheDir = storage_path('framework/cache/spj-pdf');
        File::ensureDirectoryExists($cacheDir);
        $cachedPdf = $cacheDir.'/img_'.substr(hash_file('sha256', $imagePath), 0, 24).'.pdf';
        if (is_file($cachedPdf)) {
            return $cachedPdf;
        }

        $info = @getimagesize($imagePath);
        $pdf = new Fpdi('P', 'mm', 'A4');
        $pdf->SetAutoPageBreak(false);
        $pdf->AddPage();
        if ($info && $info[0] > 0 && $info[1] > 0) {
            $maxW = 180.0;
            $maxH = 267.0;
            $scale = min($maxW / $info[0], $maxH / $info[1]);
            $w = $info[0] * $scale;
            $h = $info[1] * $scale;
            $x = (210.0 - $w) / 2.0;
            $y = (297.0 - $h) / 2.0;
            $type = $info['mime'] === 'image/png' ? 'PNG' : 'JPG';
            $pdf->Image($imagePath, $x, $y, $w, $h, $type);
        }
        $pdf->Output('F', $cachedPdf);

        return $cachedPdf;
    }

    /**
     * @param  array<int, string>  $pdfPaths
     */
    private function mergePdfFiles(array $pdfPaths, string $target): void
    {
        $fpdi = new Fpdi;
        $fpdi->SetAutoPageBreak(false);

        foreach ($pdfPaths as $pdfPath) {
            if (! is_file($pdfPath)) {
                continue;
            }
            try {
                $pageCount = $fpdi->setSourceFile($pdfPath);
                for ($pageNo = 1; $pageNo <= $pageCount; $pageNo++) {
                    $tplId = $fpdi->importPage($pageNo);
                    $size = $fpdi->getTemplateSize($tplId);
                    $orientation = ($size['width'] > $size['height']) ? 'L' : 'P';
                    $fpdi->AddPage($orientation, [$size['width'], $size['height']]);
                    $fpdi->useTemplate($tplId, 0, 0, $size['width'], $size['height'], true);
                }
            } catch (\Throwable $e) {
                $badFile = basename($pdfPath);
                throw ValidationException::withMessages([
                    'document' => "Berkas PDF eksternal ({$badFile}) rusak atau menggunakan kompresi PDF yang tidak dapat digabungkan otomatis. Silakan unggah ulang hasil cetak/scan PDF standar (PDF 1.4) atau format gambar JPG/PNG.",
                ]);
            }
        }

        $fpdi->Output('F', $target);
    }

    /**
     * Combine multiple Word (.docx) files into a single multi-section .docx document,
     * preserving each document's exact page margins, page borders, headers, footers, and media.
     *
     * @param  array<int, string>  $docxPaths
     */
    private function mergeDocxFiles(array $docxPaths, string $target): void
    {
        if (! copy($docxPaths[0], $target)) {
            throw new RuntimeException('Gagal menyiapkan berkas dasar bundel Word.');
        }

        $outZip = new ZipArchive;
        if ($outZip->open($target) !== true) {
            throw new RuntimeException('Gagal membuka berkas bundel Word.');
        }

        try {
            $outDom = new DOMDocument;
            $outDom->loadXML((string) $outZip->getFromName('word/document.xml'), LIBXML_NONET);
            $outXpath = new DOMXPath($outDom);
            $outXpath->registerNamespace('w', self::W);
            $outBody = $outXpath->query('/w:document/w:body')->item(0);
            if (! $outBody instanceof DOMElement) {
                throw new RuntimeException('Struktur w:body pada bundel Word tidak ditemukan.');
            }
            while ($outBody->firstChild) {
                $outBody->removeChild($outBody->firstChild);
            }

            $relsDom = new DOMDocument;
            $relsDom->loadXML((string) $outZip->getFromName('word/_rels/document.xml.rels'), LIBXML_NONET);
            foreach (iterator_to_array($relsDom->documentElement->childNodes) as $relNode) {
                if ($relNode instanceof DOMElement) {
                    $type = $relNode->getAttribute('Type');
                    if (str_ends_with($type, '/image') || str_ends_with($type, '/header') || str_ends_with($type, '/footer')) {
                        $relsDom->documentElement->removeChild($relNode);
                    }
                }
            }

            $typesDom = new DOMDocument;
            $typesDom->loadXML((string) $outZip->getFromName('[Content_Types].xml'), LIBXML_NONET);
            $this->ensureContentTypeDefault($typesDom, 'png', 'image/png');
            $this->ensureContentTypeDefault($typesDom, 'jpg', 'image/jpeg');
            $this->ensureContentTypeDefault($typesDom, 'jpeg', 'image/jpeg');

            // Explicit blank header & footer prevent Word from inheriting Alpharo stationery onto school sections
            $outZip->addFromString('word/header_blank.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:hdr xmlns:w="'.self::W.'"><w:p/></w:hdr>');
            $outZip->addFromString('word/footer_blank.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><w:ftr xmlns:w="'.self::W.'"><w:p/></w:ftr>');
            $this->ensureContentTypeOverride($typesDom, '/word/header_blank.xml', 'application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml');
            $this->ensureContentTypeOverride($typesDom, '/word/footer_blank.xml', 'application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml');
            $this->appendRelationship($relsDom, 'rIdBlankHdr', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/header', 'header_blank.xml');
            $this->appendRelationship($relsDom, 'rIdBlankFtr', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/footer', 'footer_blank.xml');

            $drawingSeq = 1000;
            $totalDocs = count($docxPaths);

            foreach (array_values($docxPaths) as $docIdx => $srcPath) {
                $srcZip = new ZipArchive;
                if ($srcZip->open($srcPath) !== true) {
                    throw new RuntimeException('Gagal membaca dokumen Word bagian ke-'.($docIdx + 1));
                }

                try {
                    $srcDom = new DOMDocument;
                    $srcDom->loadXML((string) $srcZip->getFromName('word/document.xml'), LIBXML_NONET);
                    $srcXpath = new DOMXPath($srcDom);
                    $srcXpath->registerNamespace('w', self::W);
                    $srcXpath->registerNamespace('r', self::R);

                    // Copy all root namespace declarations onto $outDom->documentElement
                    foreach ($srcXpath->query('namespace::*', $srcDom->documentElement) as $ns) {
                        if ($ns->nodeName !== 'xmlns:xml' && ! $outDom->documentElement->hasAttribute($ns->nodeName)) {
                            $outDom->documentElement->setAttribute($ns->nodeName, $ns->nodeValue);
                        }
                    }

                    $idMap = $this->importPartRelationships($srcZip, $outZip, $relsDom, $typesDom, $docIdx);
                    $this->remapRelationshipAttributes($srcDom, $idMap, $drawingSeq);

                    $srcBody = $srcXpath->query('/w:document/w:body')->item(0);
                    if (! $srcBody instanceof DOMElement) {
                        continue;
                    }

                    $srcSectPr = null;
                    foreach (iterator_to_array($srcBody->childNodes) as $child) {
                        if ($child instanceof DOMElement && $child->namespaceURI === self::W && $child->localName === 'sectPr') {
                            $srcSectPr = $child;
                        } else {
                            $outBody->appendChild($outDom->importNode($child, true));
                        }
                    }

                    $importedSectPr = $srcSectPr
                        ? $outDom->importNode($srcSectPr, true)
                        : $outDom->createElementNS(self::W, 'w:sectPr');
                    $this->normalizeSectionProperties($outDom, $importedSectPr);

                    if ($docIdx < $totalDocs - 1) {
                        $breakP = $outDom->createElementNS(self::W, 'w:p');
                        $pPr = $outDom->createElementNS(self::W, 'w:pPr');
                        $pPr->appendChild($importedSectPr);
                        $breakP->appendChild($pPr);
                        $outBody->appendChild($breakP);
                    } else {
                        $outBody->appendChild($importedSectPr);
                    }
                } finally {
                    $srcZip->close();
                }
            }

            $outZip->addFromString('word/document.xml', (string) $outDom->saveXML());
            $outZip->addFromString('word/_rels/document.xml.rels', (string) $relsDom->saveXML());
            $outZip->addFromString('[Content_Types].xml', (string) $typesDom->saveXML());
        } finally {
            $outZip->close();
        }
    }

    /**
     * @return array<string, string>
     */
    private function importPartRelationships(
        ZipArchive $srcZip,
        ZipArchive $outZip,
        DOMDocument $relsDom,
        DOMDocument $typesDom,
        int $docIdx
    ): array {
        $idMap = [];
        $rawRels = $srcZip->getFromName('word/_rels/document.xml.rels');
        if (! $rawRels) {
            return $idMap;
        }

        $srcRels = new DOMDocument;
        $srcRels->loadXML($rawRels, LIBXML_NONET);
        foreach ($srcRels->documentElement->childNodes as $rel) {
            if (! $rel instanceof DOMElement) {
                continue;
            }
            $oldId = $rel->getAttribute('Id');
            $type = $rel->getAttribute('Type');
            $target = ltrim($rel->getAttribute('Target'), '/');
            $srcEntry = str_starts_with($target, 'word/') ? $target : 'word/'.$target;

            if (str_ends_with($type, '/image')) {
                $bytes = $srcZip->getFromName($srcEntry);
                if ($bytes === false) {
                    continue;
                }
                $newMediaName = "bundle_d{$docIdx}_{$oldId}_".basename($target);
                $outZip->addFromString("word/media/{$newMediaName}", $bytes);
                $newId = "rIdB_{$docIdx}_{$oldId}";
                $this->appendRelationship($relsDom, $newId, $type, "media/{$newMediaName}");
                $idMap[$oldId] = $newId;
            } elseif (str_ends_with($type, '/header') || str_ends_with($type, '/footer')) {
                $partXml = $srcZip->getFromName($srcEntry);
                if ($partXml === false) {
                    continue;
                }
                $basePart = basename($target);
                $newPartName = "bundle_d{$docIdx}_{$basePart}";
                $srcPartRelsEntry = 'word/_rels/'.$basePart.'.rels';
                $rawPartRels = $srcZip->getFromName($srcPartRelsEntry);
                if ($rawPartRels !== false) {
                    $partRelsDom = new DOMDocument;
                    $partRelsDom->loadXML($rawPartRels, LIBXML_NONET);
                    foreach ($partRelsDom->documentElement->childNodes as $pRel) {
                        if (! $pRel instanceof DOMElement) {
                            continue;
                        }
                        $pTarget = ltrim($pRel->getAttribute('Target'), '/');
                        $cleanTarget = preg_replace('#^\.\./#', '', $pTarget);
                        $pMediaEntry = str_starts_with($cleanTarget, 'word/') ? $cleanTarget : 'word/'.$cleanTarget;
                        $mBytes = $srcZip->getFromName($pMediaEntry);
                        if ($mBytes !== false) {
                            $hfMedia = "bundle_hf_d{$docIdx}_".$pRel->getAttribute('Id').'_'.basename($cleanTarget);
                            $outZip->addFromString("word/media/{$hfMedia}", $mBytes);
                            $pRel->setAttribute('Target', "media/{$hfMedia}");
                        }
                    }
                    $outZip->addFromString("word/_rels/{$newPartName}.rels", (string) $partRelsDom->saveXML());
                }

                $outZip->addFromString("word/{$newPartName}", $partXml);
                $contentType = str_ends_with($type, '/header')
                    ? 'application/vnd.openxmlformats-officedocument.wordprocessingml.header+xml'
                    : 'application/vnd.openxmlformats-officedocument.wordprocessingml.footer+xml';
                $this->ensureContentTypeOverride($typesDom, "/word/{$newPartName}", $contentType);

                $newId = "rIdB_{$docIdx}_{$oldId}";
                $this->appendRelationship($relsDom, $newId, $type, $newPartName);
                $idMap[$oldId] = $newId;
            }
        }

        return $idMap;
    }

    /**
     * @param  array<string, string>  $idMap
     */
    private function remapRelationshipAttributes(DOMDocument $dom, array $idMap, int &$drawingSeq): void
    {
        $xpath = new DOMXPath($dom);
        foreach ($xpath->query('//*[@*]') as $el) {
            if (! $el instanceof DOMElement) {
                continue;
            }
            if (in_array($el->localName, ['docPr', 'cNvPr'], true) && $el->hasAttribute('id')) {
                $el->setAttribute('id', (string) (++$drawingSeq));
            }
            /** @var DOMAttr $attr */
            foreach (iterator_to_array($el->attributes) as $attr) {
                if ($attr->namespaceURI === self::R && isset($idMap[$attr->value])) {
                    $el->setAttributeNS(self::R, 'r:'.$attr->localName, $idMap[$attr->value]);
                }
            }
        }
    }

    private function normalizeSectionProperties(DOMDocument $dom, DOMElement $sectPr): void
    {
        $xpath = new DOMXPath($dom);
        $xpath->registerNamespace('w', self::W);
        $xpath->registerNamespace('r', self::R);

        // 1. Ensure explicit default headerReference & footerReference at the very start of CT_SectPr
        if ($xpath->query('w:footerReference[@w:type="default"]', $sectPr)->length === 0) {
            $ftrRef = $dom->createElementNS(self::W, 'w:footerReference');
            $ftrRef->setAttributeNS(self::W, 'w:type', 'default');
            $ftrRef->setAttributeNS(self::R, 'r:id', 'rIdBlankFtr');
            $sectPr->insertBefore($ftrRef, $sectPr->firstChild);
        }
        if ($xpath->query('w:headerReference[@w:type="default"]', $sectPr)->length === 0) {
            $hdrRef = $dom->createElementNS(self::W, 'w:headerReference');
            $hdrRef->setAttributeNS(self::W, 'w:type', 'default');
            $hdrRef->setAttributeNS(self::R, 'r:id', 'rIdBlankHdr');
            $sectPr->insertBefore($hdrRef, $sectPr->firstChild);
        }

        // 2. Ensure <w:type w:val="nextPage"/> sits right before <w:pgSz> (or after header/footer refs)
        foreach (iterator_to_array($xpath->query('w:type', $sectPr)) as $existingType) {
            $sectPr->removeChild($existingType);
        }
        $typeEl = $dom->createElementNS(self::W, 'w:type');
        $typeEl->setAttributeNS(self::W, 'w:val', 'nextPage');
        $pgSz = $xpath->query('w:pgSz|w:pgMar|w:pgBorders|w:cols|w:docGrid', $sectPr)->item(0);
        if ($pgSz) {
            $sectPr->insertBefore($typeEl, $pgSz);
        } else {
            $sectPr->appendChild($typeEl);
        }
    }

    private function appendRelationship(DOMDocument $relsDom, string $id, string $type, string $target): void
    {
        foreach ($relsDom->documentElement->childNodes as $node) {
            if ($node instanceof DOMElement && $node->getAttribute('Id') === $id) {
                $node->setAttribute('Target', $target);

                return;
            }
        }
        $rel = $relsDom->createElementNS(self::PKG_REL, 'Relationship');
        $rel->setAttribute('Id', $id);
        $rel->setAttribute('Type', $type);
        $rel->setAttribute('Target', $target);
        $relsDom->documentElement->appendChild($rel);
    }

    private function ensureContentTypeDefault(DOMDocument $typesDom, string $extension, string $contentType): void
    {
        foreach ($typesDom->documentElement->childNodes as $node) {
            if ($node instanceof DOMElement && $node->localName === 'Default' && strtolower($node->getAttribute('Extension')) === $extension) {
                return;
            }
        }
        $el = $typesDom->createElementNS(self::CT, 'Default');
        $el->setAttribute('Extension', $extension);
        $el->setAttribute('ContentType', $contentType);
        $typesDom->documentElement->appendChild($el);
    }

    private function ensureContentTypeOverride(DOMDocument $typesDom, string $partName, string $contentType): void
    {
        foreach ($typesDom->documentElement->childNodes as $node) {
            if ($node instanceof DOMElement && $node->localName === 'Override' && $node->getAttribute('PartName') === $partName) {
                return;
            }
        }
        $el = $typesDom->createElementNS(self::CT, 'Override');
        $el->setAttribute('PartName', $partName);
        $el->setAttribute('ContentType', $contentType);
        $typesDom->documentElement->appendChild($el);
    }
}
