<?php

namespace App\Services;

use App\Models\SalesOrder;
use App\Models\SpjDocument;
use App\Models\SpjProject;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SpjReadiness
{
    private const BASIS = ['permintaan_penawaran', 'spk'];

    private const REQUIRED = ['faktur' => 'Faktur', 'kuitansi' => 'Kuitansi', 'surat_jalan' => 'Surat Jalan'];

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
        $state = ['id' => null, 'ready' => false, 'eligible' => ! $missing, 'missing' => $missing, 'version' => null, 'ready_at' => null, 'ready_by' => null];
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
        if ($path) {
            OperationalStorage::ensureLocal($path);
        }
        $absolute = config('spj.storage_root').'/'.$path;
        if (! $path || ! is_file($absolute) || ! ($digest = hash_file('sha256', $absolute))) {
            return null;
        }

        return ['path' => $path, 'version' => $document->version, 'sha256' => $digest];
    }
}
