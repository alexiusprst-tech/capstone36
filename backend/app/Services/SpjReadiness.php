<?php

namespace App\Services;

use App\Models\SalesOrder;
use App\Models\SalesOrderShipment;
use App\Models\SpjDocument;
use App\Models\SpjProject;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class SpjReadiness
{
    private const BASIS = ['permintaan_penawaran', 'spk'];

    private const REQUIRED = ['faktur' => 'Faktur', 'kuitansi' => 'Kuitansi', 'surat_jalan' => 'Surat Jalan'];

    private const POST_DELIVERY_REQUIRED = [
        'hasil_pemeriksaan' => 'Surat Hasil Pemeriksaan',
        'bast_sekolah' => 'BAST Satuan Pendidikan',
        'bast_company' => 'BAST Perusahaan',
        'bukti_foto' => 'Lampiran Dokumentasi Pekerjaan',
    ];

    public function __construct(private SpjService $documents) {}

    public static function phase(string $key): string
    {
        if (in_array($key, self::BASIS, true) || isset(self::REQUIRED[$key])) {
            return 'pre_dispatch';
        }

        return in_array($key, ['hasil_pemeriksaan', 'bast_sekolah', 'bast_company', 'bukti_foto'], true)
            ? 'post_delivery' : 'supporting';
    }

    public static function paidOrders(): Builder
    {
        $isPgsql = DB::connection()->getDriverName() === 'pgsql';
        $base = SalesOrder::query()->whereNotNull('invoice')->where('invoice->status', 'Lunas')
            ->whereIn('status', ['Lunas', 'Selesai'])->where('grand_total', '>', 0);

        if ($isPgsql) {
            $base->whereRaw("(\"invoice\"::jsonb ->> 'remainingAmount') = '0'")
                ->whereRaw("(\"invoice\"::jsonb ->> 'paidAmount') = CAST(\"sales_orders\".\"grand_total\" AS TEXT)")
                ->where(function ($query) {
                    $query->whereNull('invoice->totalAmount')
                        ->orWhereRaw("(\"invoice\"::jsonb ->> 'totalAmount') = CAST(\"sales_orders\".\"grand_total\" AS TEXT)");
                })->where(function ($query) {
                    $query->whereNull('invoice->orderNumber')
                        ->orWhereRaw("(\"invoice\"::jsonb ->> 'orderNumber') = \"sales_orders\".\"order_number\"");
                })->where(function ($query) {
                    $query->whereNull('invoice->clientId')
                        ->orWhereRaw("(\"invoice\"::jsonb ->> 'clientId') = CAST(\"sales_orders\".\"customer_id\" AS TEXT)");
                });
        } else {
            $base->where('invoice->remainingAmount', 0)->whereColumn('invoice->paidAmount', 'grand_total')
                ->where(function ($query) {
                    $query->whereNull('invoice->totalAmount')->orWhereColumn('invoice->totalAmount', 'grand_total');
                })->where(function ($query) {
                    $query->whereNull('invoice->orderNumber')->orWhereColumn('invoice->orderNumber', 'order_number');
                })->where(function ($query) {
                    $query->whereNull('invoice->clientId')->orWhereColumn('invoice->clientId', 'customer_id');
                });
        }

        return $base->whereExists(function ($query) {
            $query->selectRaw('1')->from('invoice_payments as p')
                ->whereColumn('p.sales_order_id', 'sales_orders.id')->whereColumn('p.customer_id', 'sales_orders.customer_id')
                ->where('p.status', 'paid')->whereNotNull('p.paid_at')->where('p.currency', 'IDR')
                ->where(function ($query) {
                    $query->where(function ($query) {
                        $query->where('p.provider', 'midtrans')->where('p.requires_manual_review', false)->whereNotNull('p.verified_at');
                    })->orWhere(function ($query) {
                        $query->where('p.provider', 'manual_demo')->where('p.requires_manual_review', true)
                            ->whereExists(function ($proof) {
                                $proof->selectRaw('1')->from('invoice_payment_proofs as proof')
                                    ->whereColumn('proof.invoice_payment_id', 'p.id')->where('proof.status', 'approved')
                                    ->whereNotNull('proof.reviewed_by')->whereNotNull('proof.reviewed_at');
                            });
                    });
                })
                ->whereColumn('p.amount', 'sales_orders.grand_total')->where(function ($query) {
                    $query->whereColumn('p.invoice_number', 'sales_orders.invoice->invoiceNumber')
                        ->orWhere(function ($query) {
                            $query->whereNull('sales_orders.invoice->invoiceNumber')->whereColumn('p.invoice_number', 'sales_orders.order_number');
                        });
                });
        });
    }

    public function queue(): Builder
    {
        return SpjProject::whereIn('metadata->source_order_number', self::paidOrders()->select('order_number'));
    }

    public function requirePaid(SpjProject $project): SalesOrder
    {
        $order = self::paidOrders()->where('order_number', $project->metadata['source_order_number'] ?? null)->first();
        if (! $order) {
            throw ValidationException::withMessages(['document' => 'Pelunasan invoice pesanan belum terverifikasi.']);
        }

        return $order;
    }

    public function inspect(SpjProject $project, Collection $documents): array
    {
        $order = self::paidOrders()->where('order_number', $project->metadata['source_order_number'] ?? null)->first();

        return $this->evaluate($project, $order, $documents, null);
    }

    public function inspectForOrder(SpjProject $project, ?SalesOrder $order, Collection $documents): array
    {
        return $this->evaluate($project, $order, $documents, null);
    }

    public function syncIfEligible(SpjProject $project, int $actor): ?array
    {
        $order = self::paidOrders()->where('order_number', $project->metadata['source_order_number'] ?? null)->first();
        if (! $order) {
            return null;
        }
        $check = $this->evaluate($project, $order, $project->documents()->orderBy('id')->get(), null);
        if (! $check['eligible']) {
            return null;
        }

        return $this->markReady($project->project_id, $actor);
    }

    /**
     * Caller already holds locks on $order, $project, and $documents inside a transaction.
     */
    public function sealForOrder(SpjProject $project, SalesOrder $order, Collection $documents, int $actor): array
    {
        return $this->evaluate($project, $order, $documents, $actor);
    }

    public function markReady(string $projectId, int $actor): array
    {
        return DB::transaction(function () use ($projectId, $actor) {
            $source = SpjProject::where('project_id', $projectId)->firstOrFail();
            // Payment reconciliation locks the order before updating the linked project.
            $order = self::paidOrders()->where('order_number', $source->metadata['source_order_number'] ?? null)->lockForUpdate()->first();
            $project = SpjProject::whereKey($source->id)->lockForUpdate()->firstOrFail();
            if (! $order || ($project->metadata['source_order_number'] ?? null) !== $order->order_number) {
                throw ValidationException::withMessages(['document' => 'Pelunasan invoice pesanan belum terverifikasi.']);
            }

            return $this->evaluate($project, $order, $project->documents()->orderBy('id')->lockForUpdate()->get(), $actor);
        }, 3);
    }

    public function verifyRealization(string $projectId, array $payload, User $actor): array
    {
        return DB::transaction(function () use ($projectId, $payload, $actor) {
            $source = SpjProject::where('project_id', $projectId)->firstOrFail();
            $order = self::paidOrders()
                ->where('order_number', $source->metadata['source_order_number'] ?? null)
                ->lockForUpdate()
                ->first();
            $project = SpjProject::whereKey($source->id)->lockForUpdate()->firstOrFail();
            if (! $order || ($project->metadata['source_order_number'] ?? null) !== $order->order_number) {
                throw ValidationException::withMessages(['document' => 'Pelunasan invoice pesanan belum terverifikasi.']);
            }

            $documents = $project->documents()->orderBy('id')->lockForUpdate()->get();
            $inspection = $this->evaluate($project, $order, $documents, null);
            $realization = $inspection['realization'];
            $action = (string) ($payload['action'] ?? 'verify_complete');

            if (! $realization['can_handover_documents']) {
                $missingAll = array_values(array_unique(array_merge(
                    $inspection['missing'] ?? [],
                    array_map(fn (string $lbl) => 'Lengkapi '.$lbl.'.', $realization['documents']['missing_post_delivery_docs'] ?? [])
                )));
                throw ValidationException::withMessages([
                    'documents' => $missingAll ?: ['Dokumen SPJ belum lengkap untuk diserahkan atau diverifikasi.'],
                ]);
            }

            $notes = trim((string) ($payload['doc_verification_notes'] ?? ''));

            if ($action === 'handover') {
                $project->update([
                    'doc_delivery_status' => $project->doc_delivery_status === 'DITERIMA_LENGKAP'
                        ? 'DITERIMA_LENGKAP'
                        : 'DISERAHKAN',
                    'doc_verification_notes' => $notes !== '' ? $notes : $project->doc_verification_notes,
                ]);
            } else {
                if (! $realization['goods']['is_received_complete']) {
                    throw ValidationException::withMessages([
                        'goods' => 'Verifikasi akhir SPJ ditolak: seluruh barang pesanan belum dikonfirmasi diterima lengkap oleh pemesan.',
                    ]);
                }

                $receiver = trim((string) ($payload['doc_received_by'] ?? ''));
                if ($receiver === '') {
                    throw ValidationException::withMessages([
                        'doc_received_by' => 'Nama penerima berkas dokumen SPJ di instansi wajib diisi.',
                    ]);
                }

                $verifiedAt = now();
                $project->update([
                    'status' => 'SELESAI',
                    'doc_delivery_status' => 'DITERIMA_LENGKAP',
                    'doc_received_by' => $receiver,
                    'doc_received_at' => $project->doc_received_at ?? $verifiedAt,
                    'doc_verification_notes' => $notes !== '' ? $notes : $project->doc_verification_notes,
                    'spj_verified_at' => $verifiedAt,
                    'spj_verified_by' => $actor->id,
                ]);

                $order->version++;
                $order->history = [...($order->history ?? []), [
                    'id' => $order->version,
                    'stage' => 'Verifikasi Akhir SPJ & Barang Selesai',
                    'userId' => $actor->id,
                    'user' => $actor->name,
                    'role' => 'ADMINISTRASI',
                    'timestamp' => $verifiedAt->toIso8601String(),
                    'status' => 'completed',
                    'notes' => "Barang & dokumen SPJ telah terverifikasi diterima lengkap oleh {$receiver}."
                        .($notes !== '' ? " Catatan: {$notes}" : ''),
                ]];
                $order->save();
            }

            $freshProject = $project->fresh();
            $freshDocs = $freshProject->documents()->orderBy('id')->get();

            return $this->evaluate($freshProject, $order->fresh(), $freshDocs, null);
        }, 3);
    }

    private function evaluate(SpjProject $project, ?SalesOrder $order, Collection $documents, ?int $actor): array
    {
        $missing = [];
        if (! $order) {
            $missing[] = 'Pelunasan invoice pesanan belum terverifikasi.';
        } elseif (! $order->isApprovedForInvoice()) {
            $missing[] = 'Persetujuan pesanan belum lengkap.';
        }
        if ($order && (empty($order->items) || empty($project->items))) {
            $missing[] = 'Rincian barang pesanan sumber belum lengkap.';
        }
        if ($order && ($project->customer_name !== ($order->details['clientName'] ?? $order->invoice['clientName'] ?? null)
            || (int) $project->invoice_paid !== (int) $order->grand_total)) {
            $missing[] = 'Instansi atau nilai SPJ belum sesuai dengan transaksi lunas.';
        }
        $files = [];
        foreach ($documents->sortBy('doc_order') as $doc) {
            if (self::phase($doc->doc_key) === 'pre_dispatch' && ($file = $this->artifact($project, $doc))) {
                $files[$doc->doc_key] = $file;
            }
        }
        if (! array_intersect(self::BASIS, array_keys($files))) {
            $missing[] = 'Lengkapi Surat Pesanan atau SPK.';
        }
        foreach (self::REQUIRED as $key => $label) {
            if (! isset($files[$key])) {
                $missing[] = 'Lengkapi '.$label.' versi terkini.';
            }
        }
        $preDispatchEligible = ! $missing;
        $realization = $this->buildRealizationSummary($project, $order, $documents, $preDispatchEligible);
        $state = [
            'id' => null,
            'ready' => false,
            'eligible' => $preDispatchEligible,
            'missing' => $missing,
            'version' => null,
            'ready_at' => null,
            'ready_by' => null,
            'realization' => $realization,
        ];
        if ($missing) {
            if ($actor !== null) {
                throw ValidationException::withMessages(['document' => $missing]);
            }

            return $state;
        }
        $manifest = ['order' => $order->order_number, 'invoice' => $order->invoice['invoiceNumber'] ?? $order->order_number,
            'amount' => $order->grand_total, 'documents' => $files];
        $json = json_encode($manifest, JSON_THROW_ON_ERROR);
        $fingerprint = hash('sha256', $json);
        $latest = DB::table('spj_ready_bundles')->where('spj_project_id', $project->id)->orderByDesc('version')->first();
        if (! $latest || $latest->fingerprint !== $fingerprint) {
            if ($actor === null) {
                return $state;
            }
            $id = DB::table('spj_ready_bundles')->insertGetId(['spj_project_id' => $project->id, 'sales_order_id' => $order->id,
                'ready_by' => $actor, 'ready_at' => now(), 'version' => ($latest->version ?? 0) + 1,
                'manifest' => $json, 'fingerprint' => $fingerprint]);
            $latest = DB::table('spj_ready_bundles')->find($id);
        }

        return array_replace($state, ['id' => (int) $latest->id, 'ready' => true, 'version' => (int) $latest->version, 'ready_at' => $latest->ready_at, 'ready_by' => $latest->ready_by]);
    }

    private function artifact(SpjProject $project, SpjDocument $document): ?array
    {
        $external = $document->status === 'DOKUMEN_EKSTERNAL' && in_array($document->doc_key, self::BASIS, true);
        if (! $external && ($document->status !== 'FINAL' || ! $document->file_path || ! $this->documents->isCurrentGeneration($project, $document))) {
            return null;
        }
        $path = $external ? ($document->source_file_path ?: $document->file_path) : $document->file_path;
        $absolute = config('spj.storage_root').'/'.$path;
        if (! $path || ! is_file($absolute) || ! ($digest = hash_file('sha256', $absolute))) {
            return null;
        }

        return ['path' => $path, 'version' => $document->version, 'sha256' => $digest];
    }

    public function buildRealizationSummary(
        SpjProject $project,
        ?SalesOrder $order,
        Collection $documents,
        bool $preDispatchReady,
    ): array {
        $orderedQty = 0;
        if ($order) {
            foreach ($order->items ?? [] as $line) {
                $orderedQty += max(0, (int) ($line['qty'] ?? $line['quantity'] ?? 0));
            }
        } else {
            foreach ($project->items ?? [] as $line) {
                $orderedQty += max(0, (int) ($line['quantity'] ?? $line['qty'] ?? 0));
            }
        }

        $shippedQty = 0;
        $receivedQty = 0;
        $totalBatches = 0;
        $receivedBatches = 0;
        $lastReceivedAt = null;
        $lastReceivedBy = null;

        if ($order && Schema::hasTable('sales_order_shipments')) {
            $shipments = SalesOrderShipment::where('sales_order_id', $order->id)
                ->orderBy('batch_number')
                ->orderBy('id')
                ->get();
            $totalBatches = $shipments->count();
            foreach ($shipments as $batch) {
                $batchQty = 0;
                foreach (is_array($batch->items_snapshot) ? $batch->items_snapshot : [] as $snap) {
                    $batchQty += max(0, (int) ($snap['qty'] ?? $snap['quantity'] ?? 0));
                }
                $shippedQty += $batchQty;
                if ($batch->status === 'Diterima' && $batch->received_at !== null) {
                    $receivedQty += $batchQty;
                    $receivedBatches++;
                    $lastReceivedAt = $batch->received_at->toIso8601String();
                    $lastReceivedBy = $batch->received_by_name ?: $lastReceivedBy;
                }
            }
        } elseif (! $order && strtoupper((string) $project->warehouse_status) === 'TERKIRIM') {
            $shippedQty = $orderedQty;
            $receivedQty = $orderedQty;
            $totalBatches = 1;
            $receivedBatches = 1;
        }

        $shippedQty = min($orderedQty, $shippedQty);
        $receivedQty = min($orderedQty, $receivedQty);
        $remainingToShipQty = max(0, $orderedQty - $shippedQty);

        $isGoodsComplete = $orderedQty > 0
            && $remainingToShipQty === 0
            && $totalBatches > 0
            && $receivedBatches === $totalBatches
            && $receivedQty >= $orderedQty;

        if ($isGoodsComplete) {
            $goodsStatus = 'DITERIMA_LENGKAP';
            $goodsLabel = "Barang Diterima Lengkap ({$receivedQty}/{$orderedQty} unit)";
        } elseif ($receivedQty > 0) {
            $goodsStatus = 'DITERIMA_SEBAGIAN';
            $goodsLabel = "Diterima Bertahap ({$receivedQty}/{$orderedQty} unit)";
        } elseif ($shippedQty > 0) {
            $goodsStatus = 'DALAM_PENGIRIMAN';
            $goodsLabel = $remainingToShipQty > 0
                ? "Dikirim Bertahap ({$shippedQty}/{$orderedQty} unit berangkat)"
                : "Dalam Pengiriman ({$shippedQty} unit)";
        } else {
            $goodsStatus = 'BELUM_DIKIRIM';
            $goodsLabel = 'Barang Belum Dikirim';
        }

        $docsByKey = $documents->keyBy('doc_key');
        $missingPostDelivery = [];
        $completedPostCount = 0;
        foreach (self::POST_DELIVERY_REQUIRED as $docKey => $label) {
            /** @var SpjDocument|null $doc */
            $doc = $docsByKey->get($docKey);
            if ($doc && $this->postDeliveryDocumentReady($project, $doc)) {
                $completedPostCount++;
            } else {
                $missingPostDelivery[] = $label;
            }
        }

        $isPostDeliveryComplete = $missingPostDelivery === [];
        $canHandover = $preDispatchReady && $isPostDeliveryComplete;
        $canVerifyComplete = $canHandover && $isGoodsComplete;

        $deliveryStatus = (string) ($project->doc_delivery_status ?: 'BELUM_DISERAHKAN');
        $isVerifiedComplete = $deliveryStatus === 'DITERIMA_LENGKAP'
            && $project->spj_verified_at !== null
            && $isGoodsComplete;

        $deliveryLabel = match ($deliveryStatus) {
            'DITERIMA_LENGKAP' => 'Dokumen & Barang Terverifikasi Diterima',
            'DISERAHKAN' => 'Dokumen SPJ Diserahkan ke Instansi',
            default => $canHandover ? 'Dokumen Siap Diserahkan' : 'Menunggu Kelengkapan Dokumen',
        };

        $verifierName = $project->spj_verified_by
            ? User::whereKey($project->spj_verified_by)->value('name')
            : null;

        return [
            'goods' => [
                'status' => $goodsStatus,
                'status_label' => $goodsLabel,
                'ordered_qty' => $orderedQty,
                'shipped_qty' => $shippedQty,
                'received_qty' => $receivedQty,
                'remaining_to_ship_qty' => $remainingToShipQty,
                'total_batches' => $totalBatches,
                'received_batches' => $receivedBatches,
                'is_received_complete' => $isGoodsComplete,
                'last_received_at' => $lastReceivedAt,
                'last_received_by' => $lastReceivedBy,
            ],
            'documents' => [
                'pre_dispatch_ready' => $preDispatchReady,
                'completed_post_delivery_count' => $completedPostCount,
                'total_post_delivery_count' => count(self::POST_DELIVERY_REQUIRED),
                'missing_post_delivery_docs' => $missingPostDelivery,
                'is_post_delivery_complete' => $isPostDeliveryComplete,
                'delivery_status' => $deliveryStatus,
                'delivery_status_label' => $deliveryLabel,
                'received_by' => $project->doc_received_by ?: $lastReceivedBy ?: $project->pic_name,
                'received_at' => $project->doc_received_at?->toIso8601String(),
                'verification_notes' => $project->doc_verification_notes,
                'verified_at' => $project->spj_verified_at?->toIso8601String(),
                'verified_by_name' => $verifierName,
            ],
            'can_handover_documents' => $canHandover,
            'can_verify_complete' => $canVerifyComplete,
            'is_verified_complete' => $isVerifiedComplete,
        ];
    }

    private function postDeliveryDocumentReady(SpjProject $project, SpjDocument $document): bool
    {
        if ($document->status === 'DOKUMEN_EKSTERNAL') {
            $path = $document->source_file_path ?: $document->file_path;

            return (bool) ($path && is_file(config('spj.storage_root').'/'.$path));
        }

        if ($document->status !== 'FINAL' || ! $document->file_path) {
            return false;
        }

        if (! is_file(config('spj.storage_root').'/'.$document->file_path)) {
            return false;
        }

        return $this->documents->isCurrentGeneration($project, $document);
    }
}
