<?php

namespace App\Services;

use App\Models\PaymentWebhookEvent;
use App\Models\PurchasePayment;
use App\Models\PurchasePaymentProof;
use App\Models\PurchaseTransaction;
use App\Models\Supplier;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class PurchasePaymentService
{
    public function __construct(
        private MidtransClient $midtrans,
    ) {}

    public static function manualDemoEnabled(): bool
    {
        return InvoicePaymentService::manualDemoEnabled();
    }

    private function proofQuery(PurchaseTransaction $purchase): Builder
    {
        return PurchasePaymentProof::query()
            ->with(['uploader:id,name', 'reviewer:id,name'])
            ->whereHas('payment', function ($q) use ($purchase) {
                $q->where('purchase_transaction_id', $purchase->id);
                if (filled($purchase->supplier_invoice_number)) {
                    $q->where('supplier_invoice_number', $purchase->supplier_invoice_number);
                }
            });
    }

    public function latestProof(PurchaseTransaction $purchase): ?array
    {
        return $this->latestProofModel($purchase)?->summary();
    }

    public function latestProofModel(PurchaseTransaction $purchase): ?PurchasePaymentProof
    {
        return $this->proofQuery($purchase)->latest('id')->first();
    }

    /**
     * @param  array<string, string>  $extraHeaders
     */
    public function streamProofResponse(PurchasePaymentProof $proof, array $extraHeaders = []): StreamedResponse
    {
        $disk = Storage::disk('local');
        abort_unless($disk->exists($proof->file_path), 404, 'File bukti pembayaran tidak tersedia.');
        $extension = $proof->mime_type === 'image/png' ? 'png' : 'jpg';

        return $disk->response($proof->file_path, 'bukti-po-'.$proof->id.'.'.$extension, [
            'Content-Type' => $proof->mime_type,
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            ...$extraHeaders,
        ]);
    }

    /**
     * Finance uploads payment proof (JPG/PNG <= 2 MB) for an active PO payment instruction.
     */
    public function submitProof(
        PurchaseTransaction $purchase,
        int $paymentId,
        UploadedFile $file,
        User $actor,
    ): PurchasePaymentProof {
        abort_unless(self::manualDemoEnabled() && strtoupper((string) $actor->role) === 'FINANCE', 403);
        Validator::make(['proof' => $file], [
            'proof' => 'bail|required|file|max:2048|mimes:jpeg,png|dimensions:min_width=1,min_height=1',
        ], ['proof.*' => 'Pilih gambar JPG atau PNG yang dapat dibaca, maksimal 2 MB.'])->validate();

        $hash = hash_file('sha256', $file->getRealPath());
        $path = null;

        try {
            return DB::transaction(function () use ($purchase, $paymentId, $file, $actor, $hash, &$path) {
                $locked = PurchaseTransaction::whereKey($purchase->id)->lockForUpdate()->firstOrFail();
                abort_unless(
                    $locked->supplier_invoice_sent_at !== null && filled($locked->supplier_invoice_number),
                    409,
                    'Supplier belum mengirimkan invoice tagihan untuk PO ini.'
                );

                $payment = PurchasePayment::whereKey($paymentId)
                    ->where('purchase_transaction_id', $locked->id)
                    ->where('supplier_invoice_number', $locked->supplier_invoice_number)
                    ->lockForUpdate()
                    ->firstOrFail();

                $last = $this->proofQuery($locked)->latest('id')->lockForUpdate()->first();
                if ($last && $last->status !== 'rejected') {
                    abort_unless(
                        (int) $last->purchase_payment_id === (int) $payment->id && hash_equals($last->file_sha256, $hash),
                        409,
                        'Bukti pembayaran sudah dikirim. Muat ulang untuk melihat status pemeriksaan Supplier.'
                    );

                    return $last;
                }

                $expectedAmount = (int) round((float) $locked->total_price);
                abort_unless(
                    ! $locked->isPaid()
                    && $locked->status !== 'DIBATALKAN'
                    && $payment->isActivePending()
                    && $payment->provider === 'midtrans'
                    && ($payment->va_number || $payment->qris_url || $payment->qris_string)
                    && (int) $payment->amount === $expectedAmount,
                    409,
                    'Instruksi pembayaran sudah tidak aktif atau tagihan berubah. Muat ulang halaman invoice.'
                );

                $stored = $file->store('purchase-payment-proofs', 'local');
                abort_unless(is_string($stored) && $stored !== '', 503, 'Penyimpanan bukti pembayaran gagal. Silakan coba lagi.');
                $path = $stored;

                $payment->update(['requires_manual_review' => true]);

                $created = PurchasePaymentProof::create([
                    'purchase_payment_id' => $payment->id,
                    'uploaded_by' => $actor->id,
                    'file_path' => $stored,
                    'file_sha256' => $hash,
                    'mime_type' => $file->getMimeType(),
                    'status' => 'pending',
                ]);

                $locked->progress_history = [...($locked->progress_history ?? []), [
                    'action' => 'finance_payment_proof_submitted',
                    'version' => $locked->progress_version,
                    'user_id' => $actor->id,
                    'user' => $actor->name,
                    'role' => 'FINANCE',
                    'timestamp' => now()->toIso8601String(),
                    'proof_id' => $created->id,
                    'payment_id' => $payment->id,
                    'amount' => $payment->amount,
                ]];
                $locked->save();

                return $created->load(['uploader:id,name', 'reviewer:id,name']);
            }, 5);
        } catch (Throwable $error) {
            if ($path !== null) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }
    }

    /**
     * Supplier rejects Finance's uploaded payment proof with a correction reason.
     */
    public function rejectProof(
        PurchaseTransaction $purchase,
        PurchasePaymentProof $proof,
        User $actor,
        string $reason,
    ): PurchasePaymentProof {
        abort_unless(self::manualDemoEnabled() && strtoupper((string) $actor->role) === 'SUPPLIER', 403);

        return DB::transaction(function () use ($purchase, $proof, $actor, $reason) {
            $locked = PurchaseTransaction::whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            $current = $this->proofQuery($locked)->whereKey($proof->id)->lockForUpdate()->firstOrFail();

            if ($current->status === 'rejected' && $current->reason === $reason) {
                return $current;
            }

            abort_unless(! $locked->isPaid() && $current->status === 'pending', 409, 'Bukti pembayaran ini sudah diperiksa.');

            $current->update([
                'status' => 'rejected',
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'reason' => $reason,
            ]);

            $locked->progress_history = [...($locked->progress_history ?? []), [
                'action' => 'supplier_payment_proof_rejected',
                'version' => $locked->progress_version,
                'user_id' => $actor->id,
                'user' => $actor->name,
                'role' => 'SUPPLIER',
                'timestamp' => now()->toIso8601String(),
                'proof_id' => $current->id,
                'reason' => $reason,
            ]];
            $locked->save();

            return $current->load(['uploader:id,name', 'reviewer:id,name']);
        }, 5);
    }

    /**
     * Supplier approves Finance's payment proof and settles the Purchase Order as PAID.
     */
    public function approveProof(
        PurchaseTransaction $purchase,
        PurchasePaymentProof $proof,
        User $actor,
        string $confirmedInvoice,
        int $confirmedAmount,
    ): PurchasePayment {
        abort_unless(self::manualDemoEnabled() && strtoupper((string) $actor->role) === 'SUPPLIER', 403);

        return DB::transaction(function () use ($purchase, $proof, $actor, $confirmedInvoice, $confirmedAmount) {
            $locked = PurchaseTransaction::whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            $invoiceNumber = (string) ($locked->supplier_invoice_number ?? '');
            $total = (int) round((float) $locked->total_price);

            abort_unless(
                $invoiceNumber !== '' && $invoiceNumber === $confirmedInvoice && $total > 0 && $total === $confirmedAmount,
                409,
                'Nomor atau nominal invoice Supplier berubah. Muat ulang sebelum konfirmasi.'
            );

            $currentProof = $this->proofQuery($locked)->whereKey($proof->id)->lockForUpdate()->firstOrFail();
            $payment = $currentProof->payment()->lockForUpdate()->firstOrFail();

            if ($locked->isPaid()) {
                abort_unless($currentProof->status === 'approved' && $payment->status === 'paid', 409, 'Tagihan PO ini sudah berstatus Lunas.');

                return $payment;
            }

            abort_if($locked->status === 'DIBATALKAN', 409, 'PO yang dibatalkan tidak dapat dilunasi.');
            abort_unless(
                $currentProof->status === 'pending' && $payment->requires_manual_review && (int) $payment->amount === $total,
                409,
                'Konfirmasi memerlukan bukti pembayaran yang masih menunggu pemeriksaan.'
            );

            $now = now();
            $currentProof->update([
                'status' => 'approved',
                'reviewed_by' => $actor->id,
                'reviewed_at' => $now,
                'reason' => null,
            ]);

            $payment->update([
                'status' => 'paid',
                'provider' => 'manual_demo',
                'paid_at' => $now,
                'verified_at' => $now,
            ]);

            PurchasePayment::where('purchase_transaction_id', $locked->id)
                ->where('id', '!=', $payment->id)
                ->where('status', 'pending')
                ->update(['status' => 'cancelled']);

            $locked->payment_status = 'PAID';
            $locked->paid_at = $now;
            $locked->progress_history = [...($locked->progress_history ?? []), [
                'action' => 'supplier_payment_verified',
                'version' => $locked->progress_version,
                'user_id' => $actor->id,
                'user' => $actor->name,
                'role' => 'SUPPLIER',
                'timestamp' => $now->toIso8601String(),
                'provider_order_id' => $payment->provider_order_id,
                'payment_method' => $payment->payment_method,
                'payment_channel' => strtoupper($payment->payment_channel),
                'amount' => $payment->amount,
                'proof_id' => $currentProof->id,
            ]];
            $locked->save();

            return $payment->fresh();
        }, 5);
    }

    /**
     * Supplier sends an invoice for a confirmed Purchase Order so Finance can pay it via Midtrans.
     *
     * @param  array{invoice_number: string, invoice_date: string, due_date: string, notes?: ?string}  $data
     */
    public function sendSupplierInvoice(
        PurchaseTransaction $purchase,
        array $data,
        int $actorId,
        string $actorName,
    ): PurchaseTransaction {
        return DB::transaction(function () use ($purchase, $data, $actorId, $actorName) {
            $locked = PurchaseTransaction::whereKey($purchase->id)->lockForUpdate()->firstOrFail();

            abort_if($locked->status === 'DIBATALKAN', 409, 'PO yang dibatalkan tidak dapat ditagihkan.');
            abort_if($locked->isPaid(), 409, 'Tagihan PO ini sudah berstatus Lunas.');
            abort_if($locked->supplier_invoice_sent_at !== null, 409, 'Invoice Supplier untuk PO ini sudah dikirim ke Finance.');

            $supplierStatus = $locked->status === 'DITERIMA_GUDANG'
                ? 'Diterima Gudang (Lengkap & Sesuai)'
                : (string) ($locked->supplier_progress['supplier_status'] ?? 'Menunggu Konfirmasi');
            abort_if(
                in_array($supplierStatus, ['', 'Menunggu Konfirmasi', 'Ditolak Supplier'], true),
                409,
                'Konfirmasi PO terlebih dahulu sebelum mengirim invoice ke Finance.'
            );

            $amount = (int) round((float) $locked->total_price);
            abort_unless($amount > 0, 422, 'Nilai total PO Rp0 tidak dapat ditagihkan melalui gateway pembayaran.');

            $invoiceNumber = trim((string) $data['invoice_number']);
            $locked->supplier_invoice_number = $invoiceNumber;
            $locked->supplier_invoice_date = $data['invoice_date'];
            $locked->supplier_invoice_due_date = $data['due_date'];
            $locked->supplier_invoice_notes = isset($data['notes']) ? trim((string) $data['notes']) : null;
            $locked->supplier_invoice_sent_at = now();
            $locked->supplier_invoice_sent_by = $actorId;
            $locked->payment_status = 'UNPAID';
            if (empty($locked->invoice_number)) {
                $locked->invoice_number = $invoiceNumber;
            }
            $locked->progress_history = [...($locked->progress_history ?? []), [
                'action' => 'supplier_invoice_sent',
                'version' => $locked->progress_version,
                'user_id' => $actorId,
                'user' => $actorName,
                'role' => 'SUPPLIER',
                'timestamp' => now()->toIso8601String(),
                'invoice_number' => $invoiceNumber,
                'due_date' => $data['due_date'],
                'amount' => $amount,
            ]];
            $locked->save();

            return $locked->fresh('receipts.lines');
        }, 5);
    }

    /**
     * Finance creates (or reuses active pending) Midtrans VA/QRIS payment instruction for a Supplier PO invoice.
     */
    public function createInstruction(
        PurchaseTransaction $purchase,
        string $method,
        ?string $bank = null,
        ?int $actorId = null,
        bool $forceNew = false,
    ): PurchasePayment {
        $normalizedMethod = match (strtolower(trim($method))) {
            'va', 'virtual account', 'virtual_account', 'bank_transfer' => 'Virtual Account',
            'qris' => 'QRIS',
            default => '',
        };
        abort_unless($normalizedMethod !== '', 422, 'Metode pembayaran harus Virtual Account atau QRIS.');
        $channel = $normalizedMethod === 'QRIS' ? 'qris' : strtolower(trim((string) ($bank ?: 'bca')));
        if ($normalizedMethod === 'Virtual Account') {
            abort_unless(in_array($channel, MidtransClient::SUPPORTED_VA_BANKS, true), 422, 'Bank Virtual Account tidak didukung.');
        }

        [$attempt, $needsCharge, $payer] = DB::transaction(function () use ($purchase, $normalizedMethod, $channel, $actorId, $forceNew) {
            $locked = PurchaseTransaction::whereKey($purchase->id)->lockForUpdate()->firstOrFail();
            abort_if($locked->status === 'DIBATALKAN', 409, 'PO dibatalkan tidak dapat dibayar.');
            abort_unless($locked->supplier_invoice_sent_at !== null && filled($locked->supplier_invoice_number), 409, 'Supplier belum mengirimkan invoice tagihan untuk PO ini.');
            abort_if($locked->isPaid(), 409, 'Tagihan PO Supplier ini sudah berstatus Lunas.');
            abort_if($this->proofQuery($locked)->where('status', 'pending')->exists(), 409, 'Bukti pembayaran sedang diperiksa oleh Supplier.');

            $amount = (int) round((float) $locked->total_price);
            abort_unless($amount > 0, 422, 'Nominal PO Rp0 tidak dapat diproses melalui Midtrans.');

            $attempt = PurchasePayment::where('purchase_transaction_id', $locked->id)
                ->where('supplier_invoice_number', $locked->supplier_invoice_number)
                ->where('payment_channel', $channel)
                ->where('requires_manual_review', self::manualDemoEnabled())
                ->where('status', 'pending')
                ->latest('id')
                ->lockForUpdate()
                ->first();

            if ($attempt && ! $attempt->isActivePending()) {
                $attempt->update(['status' => 'expired']);
                $attempt = null;
            }
            if ($attempt && ($attempt->va_number || $attempt->qris_url || $attempt->qris_string)) {
                abort_if($forceNew, 409, 'Instruksi pembayaran PO ini masih aktif. Gunakan instruksi yang tersedia.');

                return [$attempt, false, []];
            }

            abort_unless($this->midtrans->isConfigured(), 503, 'Integrasi Midtrans belum dikonfigurasi. Lengkapi MIDTRANS_SERVER_KEY di server.');

            if ($attempt) {
                abort_if($attempt->provider_status === 'creating' && $attempt->updated_at->gt(now()->subSeconds(45)),
                    409, 'Instruksi pembayaran sedang dibuat. Periksa kembali sebentar lagi.');
                $attempt->forceFill(['provider_status' => 'creating', 'updated_at' => now()])->save();
            } else {
                $attempt = PurchasePayment::create([
                    'purchase_transaction_id' => $locked->id,
                    'supplier_id' => $locked->supplier_id,
                    'created_by' => $actorId,
                    'purchase_code' => $locked->purchase_code,
                    'supplier_invoice_number' => $locked->supplier_invoice_number,
                    'provider' => 'midtrans',
                    'requires_manual_review' => self::manualDemoEnabled(),
                    'provider_order_id' => $this->generateProviderOrderId($locked->purchase_code),
                    'payment_method' => $normalizedMethod,
                    'payment_channel' => $channel,
                    'amount' => $amount,
                    'currency' => 'IDR',
                    'status' => 'pending',
                    'provider_status' => 'creating',
                ]);
            }

            $supplier = $locked->supplier_id ? Supplier::find($locked->supplier_id) : null;

            return [$attempt, true, [
                'name' => 'CV Alpharo Artha Jaya (PO '.$locked->purchase_code.')',
                'email' => $supplier?->email ?: config('mail.from.address'),
                'phone' => $supplier?->phone,
            ]];
        }, 5);

        if (! $needsCharge) {
            return $attempt;
        }

        try {
            $charge = $normalizedMethod === 'QRIS'
                ? $this->midtrans->chargeQris($attempt->provider_order_id, $attempt->amount, $payer)
                : $this->midtrans->chargeVirtualAccount($attempt->provider_order_id, $attempt->amount, $channel, $payer);
        } catch (RuntimeException|ConnectionException $error) {
            if (in_array($error->getCode(), [401, 403], true)) {
                PurchasePayment::whereKey($attempt->id)->where('provider_status', 'creating')->update(['provider_status' => 'access_denied', 'status' => 'failed']);
                abort(503, $error->getMessage());
            }
            try {
                $charge = $this->midtrans->status($attempt->provider_order_id);
                if (($charge['order_id'] ?? null) !== $attempt->provider_order_id || empty($charge['transaction_status'])) {
                    throw new RuntimeException('Status belum tersedia.');
                }
            } catch (RuntimeException|ConnectionException) {
                PurchasePayment::whereKey($attempt->id)->where('provider_status', 'creating')->update(['provider_status' => 'unconfirmed']);
                abort(503, 'Instruksi pembayaran belum dapat dikonfirmasi oleh Midtrans. Coba lagi dengan metode yang sama.');
            }
        }

        abort_if(isset($charge['order_id']) && $charge['order_id'] !== $attempt->provider_order_id, 502, 'Referensi transaksi Midtrans tidak sesuai.');
        abort_if(isset($charge['gross_amount']) && ! preg_match('/^'.preg_quote((string) $attempt->amount, '/').'(?:\.0+)?$/D', (string) $charge['gross_amount']),
            502, 'Nominal transaksi Midtrans tidak sesuai.');
        abort_if(strtoupper((string) ($charge['currency'] ?? 'IDR')) !== 'IDR', 502, 'Mata uang transaksi Midtrans tidak sesuai.');

        $remoteStatus = $charge['transaction_status'] ?? 'pending';
        if ($remoteStatus !== 'pending' && ! $attempt->requires_manual_review) {
            return $this->syncStatus($attempt);
        }
        if ($attempt->requires_manual_review && ! in_array($remoteStatus, ['pending', 'settlement', 'capture'], true)) {
            PurchasePayment::whereKey($attempt->id)->where('status', 'pending')->update([
                'status' => $remoteStatus === 'expire' ? 'expired' : 'failed',
                'provider_status' => $remoteStatus,
            ]);
            abort(409, 'Instruksi Sandbox sudah tidak aktif. Buat instruksi baru.');
        }

        $parsed = $this->extractChargeDetails($charge, $normalizedMethod, $channel);
        if ($normalizedMethod === 'QRIS' && ! $parsed['qris_url'] && ! $parsed['qris_string'] && ! empty($charge['transaction_id'])) {
            $parsed['qris_url'] = $this->midtrans->baseUrl().'/v2/qris/'.rawurlencode($charge['transaction_id']).'/qr-code';
        }
        abort_unless($parsed['va_number'] || $parsed['qris_url'] || $parsed['qris_string'], 503, 'Instruksi pembayaran belum tersedia dari Midtrans.');

        return DB::transaction(function () use ($attempt, $charge, $parsed, $remoteStatus) {
            $current = PurchasePayment::whereKey($attempt->id)->lockForUpdate()->firstOrFail();
            if ($current->status !== 'pending') {
                return $current;
            }
            $current->update([
                ...$parsed,
                'provider_transaction_id' => $charge['transaction_id'] ?? $current->provider_transaction_id,
                'provider_status' => $remoteStatus,
                'raw_charge_response' => $charge,
            ]);

            return $current;
        }, 5);
    }

    /**
     * Handle verified Midtrans webhook payload targeting a PurchasePayment.
     *
     * @param  array<string, mixed>  $payload
     * @return array{http_status: int, decision: string, message: string, payment: ?PurchasePayment}
     */
    public function handleVerifiedWebhook(PurchasePayment $payment, array $payload): array
    {
        if (self::manualDemoEnabled() || $payment->requires_manual_review || $payment->provider === 'manual_demo') {
            return [
                'http_status' => 200,
                'decision' => 'ignored_manual_demo',
                'message' => 'Pembayaran demo dikelola melalui pemeriksaan bukti oleh Supplier.',
                'payment' => $payment,
            ];
        }

        $providerOrderId = (string) ($payload['order_id'] ?? '');
        $eventKey = $this->eventKey($payload, true, 'po_webhook');

        if (! $this->matchesAmount($payment, $payload)) {
            PaymentWebhookEvent::firstOrCreate(
                ['event_key' => $eventKey],
                [
                    'provider' => 'midtrans',
                    'provider_order_id' => $providerOrderId,
                    'signature_valid' => true,
                    'decision' => 'rejected_mismatch',
                    'payload' => $payload,
                    'processed_at' => now(),
                ]
            );

            return ['http_status' => 409, 'decision' => 'rejected_mismatch', 'message' => 'Nominal atau mata uang berbeda.', 'payment' => $payment];
        }

        $remote = $this->providerStatus($payment);

        return $this->applyProviderState($remote, $this->eventKey($remote, true, 'po_webhook'), true);
    }

    public function syncStatus(PurchasePayment $payment): PurchasePayment
    {
        abort_if(
            self::manualDemoEnabled() || $payment->requires_manual_review || $payment->provider === 'manual_demo',
            409,
            'Pembayaran demo dikelola melalui pemeriksaan bukti oleh Supplier.'
        );
        abort_unless($this->midtrans->isConfigured(), 503, 'Integrasi Midtrans belum dikonfigurasi.');

        $remote = $this->providerStatus($payment);
        $result = $this->applyProviderState($remote, $this->eventKey($remote, true, 'po_sync'), true);
        abort_if($result['http_status'] >= 400, $result['http_status'], $result['message']);

        return $payment->fresh();
    }

    public function syncPurchasePending(PurchaseTransaction $purchase): ?PurchasePayment
    {
        abort_if(self::manualDemoEnabled(), 409, 'Pembayaran demo dikelola melalui pemeriksaan bukti oleh Supplier.');
        abort_unless($this->midtrans->isConfigured(), 503, 'Integrasi Midtrans belum dikonfigurasi.');

        if ($purchase->isPaid()) {
            return $this->latestForPurchase($purchase);
        }

        $candidates = PurchasePayment::where('purchase_transaction_id', $purchase->id)
            ->where('status', 'pending')
            ->latest('id')
            ->get();

        if ($candidates->isEmpty()) {
            $latest = $this->latestForPurchase($purchase);

            return $latest ? $this->syncStatus($latest) : null;
        }

        $lastSynced = null;
        $lastError = null;
        foreach ($candidates as $candidate) {
            try {
                $updated = $this->syncStatus($candidate);
                $lastSynced = $updated;
                if ($updated->status === 'paid') {
                    return $updated;
                }
            } catch (Throwable $error) {
                $lastError = $error;
            }
        }

        if ($lastSynced) {
            return $lastSynced;
        }
        if ($lastError) {
            throw $lastError;
        }

        return $this->latestForPurchase($purchase);
    }

    public function latestForPurchase(PurchaseTransaction $purchase): ?PurchasePayment
    {
        PurchasePayment::where('purchase_transaction_id', $purchase->id)
            ->where('status', 'pending')
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->update(['status' => 'expired']);

        $paid = PurchasePayment::where('purchase_transaction_id', $purchase->id)
            ->where('status', 'paid')
            ->latest('id')
            ->first();
        if ($paid) {
            return $paid;
        }

        $activeInstruction = PurchasePayment::where('purchase_transaction_id', $purchase->id)
            ->where('status', 'pending')
            ->where(function ($q) {
                $q->whereNotNull('va_number')
                    ->orWhereNotNull('qris_url')
                    ->orWhereNotNull('qris_string');
            })
            ->latest('id')
            ->first();

        return $activeInstruction ?? PurchasePayment::where('purchase_transaction_id', $purchase->id)->latest('id')->first();
    }

    /**
     * @return array<string, mixed>
     */
    public function present(PurchasePayment $payment): array
    {
        $purchase = $payment->relationLoaded('purchase') ? $payment->purchase : $payment->purchase()->first();
        $status = $payment->effectiveStatus();
        $recordedBy = null;
        if ($payment->provider === 'manual_demo') {
            $approvedProof = $payment->relationLoaded('proofs')
                ? $payment->proofs->where('status', 'approved')->sortByDesc('id')->first()
                : $payment->proofs()->with('reviewer:id,name')->where('status', 'approved')->latest('id')->first();
            $recordedBy = $approvedProof?->reviewer?->name;
        }

        return [
            'id' => $payment->id,
            'purchaseId' => $payment->purchase_transaction_id,
            'purchaseCode' => $payment->purchase_code,
            'supplierInvoiceNumber' => $payment->supplier_invoice_number,
            'supplierName' => $purchase?->default_supplier ?? '-',
            'projectName' => $purchase?->project_name ?? '-',
            'provider' => $payment->provider,
            'recordedBy' => $recordedBy,
            'providerOrderId' => $payment->provider_order_id,
            'providerTransactionId' => $payment->provider_transaction_id,
            'paymentMethod' => $payment->payment_method,
            'paymentChannel' => strtoupper($payment->payment_channel),
            'amount' => $payment->amount,
            'currency' => $payment->currency,
            'status' => $status,
            'statusLabel' => match ($status) {
                'paid' => 'Lunas',
                'pending' => 'Menunggu Pembayaran',
                'expired' => 'Kedaluwarsa',
                'cancelled' => 'Dibatalkan',
                default => 'Gagal',
            },
            'providerStatus' => $payment->provider_status,
            'simulatorUrl' => self::manualDemoEnabled() && $status === 'pending' ? match (strtolower($payment->payment_channel)) {
                'qris' => 'https://simulator.sandbox.midtrans.com/v2/qris/index',
                'bca', 'bni' => 'https://simulator.sandbox.midtrans.com/'.$payment->payment_channel.'/va/index',
                'bri', 'permata' => 'https://simulator.sandbox.midtrans.com/openapi/va/index?bank='.$payment->payment_channel,
                default => null,
            } : null,
            'vaNumber' => $payment->va_number,
            'vaBank' => $payment->va_bank ? strtoupper($payment->va_bank) : null,
            'qrisUrl' => $payment->qris_url,
            'qrisString' => $payment->qris_string,
            'expiresAt' => $payment->expires_at?->toIso8601String(),
            'paidAt' => $payment->paid_at?->toIso8601String(),
            'verifiedAt' => $payment->verified_at?->toIso8601String(),
            'createdAt' => $payment->created_at?->toIso8601String(),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array{http_status: int, decision: string, message: string, payment: ?PurchasePayment}
     */
    private function applyProviderState(array $payload, string $eventKey, bool $signatureValid): array
    {
        return DB::transaction(function () use ($payload, $eventKey, $signatureValid) {
            $existingEvent = PaymentWebhookEvent::where('event_key', $eventKey)->lockForUpdate()->first();
            if ($existingEvent) {
                $existingPayment = PurchasePayment::where('provider_order_id', (string) ($payload['order_id'] ?? ''))->first();

                return [
                    'http_status' => 200,
                    'decision' => 'ignored_duplicate',
                    'message' => 'Notifikasi duplikat diabaikan.',
                    'payment' => $existingPayment,
                ];
            }

            $providerOrderId = (string) ($payload['order_id'] ?? '');
            $payment = PurchasePayment::where('provider_order_id', $providerOrderId)->lockForUpdate()->first();
            if (! $payment) {
                return [
                    'http_status' => 404,
                    'decision' => 'not_found',
                    'message' => 'Transaksi pembayaran PO tidak ditemukan.',
                    'payment' => null,
                ];
            }

            $purchase = PurchaseTransaction::whereKey($payment->purchase_transaction_id)->lockForUpdate()->firstOrFail();

            if ($payment->requires_manual_review || $payment->provider === 'manual_demo' || self::manualDemoEnabled()) {
                return [
                    'http_status' => 200,
                    'decision' => 'ignored_manual_demo',
                    'message' => 'Bukti pembayaran diperiksa oleh Supplier.',
                    'payment' => $payment,
                ];
            }

            if (! $this->matchesAmount($payment, $payload)) {
                PaymentWebhookEvent::create([
                    'provider' => 'midtrans',
                    'event_key' => $eventKey,
                    'provider_order_id' => $providerOrderId,
                    'signature_valid' => $signatureValid,
                    'decision' => 'rejected_mismatch',
                    'payload' => $payload,
                    'processed_at' => now(),
                ]);

                return [
                    'http_status' => 409,
                    'decision' => 'rejected_mismatch',
                    'message' => 'Nominal atau mata uang tidak sesuai dengan tagihan PO.',
                    'payment' => $payment,
                ];
            }

            $txStatus = strtolower((string) ($payload['transaction_status'] ?? ''));
            $fraudStatus = strtolower((string) ($payload['fraud_status'] ?? ''));
            $mapped = match (true) {
                $txStatus === 'settlement' => 'paid',
                $txStatus === 'capture' && ($fraudStatus === '' || $fraudStatus === 'accept') => 'paid',
                $txStatus === 'pending' => 'pending',
                $txStatus === 'expire' => 'expired',
                $txStatus === 'cancel' => 'cancelled',
                in_array($txStatus, ['deny', 'failure'], true) => 'failed',
                default => null,
            };

            if ($mapped === null) {
                PaymentWebhookEvent::create([
                    'provider' => 'midtrans',
                    'event_key' => $eventKey,
                    'provider_order_id' => $providerOrderId,
                    'signature_valid' => $signatureValid,
                    'decision' => 'ignored_unknown_status',
                    'payload' => $payload,
                    'processed_at' => now(),
                ]);

                return [
                    'http_status' => 200,
                    'decision' => 'ignored_unknown_status',
                    'message' => 'Status penyedia tidak memerlukan perubahan.',
                    'payment' => $payment,
                ];
            }

            if ($payment->status === 'paid' || $purchase->isPaid()) {
                PaymentWebhookEvent::create([
                    'provider' => 'midtrans',
                    'event_key' => $eventKey,
                    'provider_order_id' => $providerOrderId,
                    'signature_valid' => $signatureValid,
                    'decision' => 'ignored_already_paid',
                    'payload' => $payload,
                    'processed_at' => now(),
                ]);

                return [
                    'http_status' => 200,
                    'decision' => 'ignored_already_paid',
                    'message' => 'Tagihan PO sudah berstatus Lunas.',
                    'payment' => $payment,
                ];
            }

            $payment->provider_status = $txStatus;
            $payment->provider_transaction_id = $payload['transaction_id'] ?? $payment->provider_transaction_id;
            $payment->raw_status_response = $payload;
            $payment->status = $mapped;

            if ($mapped === 'paid') {
                $paidAt = $this->parseMidtransTime($payload['settlement_time'] ?? $payload['transaction_time'] ?? null) ?? now();
                $payment->paid_at = $paidAt;
                $payment->verified_at = now();
                $payment->save();

                PurchasePayment::where('purchase_transaction_id', $purchase->id)
                    ->where('id', '!=', $payment->id)
                    ->where('status', 'pending')
                    ->update(['status' => 'cancelled']);

                $providerActor = config('services.midtrans.is_production') ? 'Midtrans' : 'Midtrans Sandbox';
                $purchase->payment_status = 'PAID';
                $purchase->paid_at = $paidAt;
                $purchase->progress_history = [...($purchase->progress_history ?? []), [
                    'action' => 'supplier_payment_verified',
                    'version' => $purchase->progress_version,
                    'user_id' => null,
                    'user' => $providerActor,
                    'role' => 'SYSTEM',
                    'timestamp' => now()->toIso8601String(),
                    'provider_order_id' => $payment->provider_order_id,
                    'payment_method' => $payment->payment_method,
                    'payment_channel' => strtoupper($payment->payment_channel),
                    'amount' => $payment->amount,
                ]];
                $purchase->save();
            } else {
                $payment->save();
            }

            PaymentWebhookEvent::create([
                'provider' => 'midtrans',
                'event_key' => $eventKey,
                'provider_order_id' => $providerOrderId,
                'signature_valid' => $signatureValid,
                'decision' => 'applied_'.$mapped,
                'payload' => $payload,
                'processed_at' => now(),
            ]);

            return [
                'http_status' => 200,
                'decision' => 'applied_'.$mapped,
                'message' => $mapped === 'paid' ? 'Pembayaran ke Supplier terverifikasi LUNAS.' : 'Status pembayaran PO diperbarui.',
                'payment' => $payment,
            ];
        }, 5);
    }

    private function providerStatus(PurchasePayment $payment): array
    {
        try {
            $remote = $this->midtrans->status($payment->provider_order_id);
        } catch (RuntimeException|ConnectionException) {
            abort(503, 'Status Midtrans belum tersedia. Coba sinkronkan kembali.');
        }

        abort_unless($this->matchesAmount($payment, $remote)
            && filled($remote['transaction_id'] ?? null)
            && (! $payment->provider_transaction_id || $payment->provider_transaction_id === $remote['transaction_id']),
            409, 'Identitas atau nilai transaksi Midtrans tidak cocok.');
        unset($remote['signature_key']);

        return $remote;
    }

    private function matchesAmount(PurchasePayment $payment, array $data): bool
    {
        return preg_match('/^'.(int) $payment->amount.'(?:\.0+)?$/D', (string) ($data['gross_amount'] ?? '')) === 1
            && strtoupper((string) ($data['currency'] ?? 'IDR')) === $payment->currency;
    }

    /**
     * @param  array<string, mixed>  $charge
     * @return array{va_number: ?string, va_bank: ?string, qris_url: ?string, qris_string: ?string, expires_at: Carbon}
     */
    private function extractChargeDetails(array $charge, string $method, string $channel): array
    {
        $vaNumber = null;
        $vaBank = null;
        $qrisUrl = null;
        $qrisString = null;

        if ($method === 'Virtual Account') {
            if (! empty($charge['permata_va_number'])) {
                $vaNumber = (string) $charge['permata_va_number'];
                $vaBank = 'permata';
            } elseif (! empty($charge['va_numbers'][0]['va_number'])) {
                $vaNumber = (string) $charge['va_numbers'][0]['va_number'];
                $vaBank = strtolower((string) ($charge['va_numbers'][0]['bank'] ?? $channel));
            } else {
                $vaBank = $channel;
            }
        } else {
            $qrisString = isset($charge['qr_string']) ? (string) $charge['qr_string'] : null;
            foreach (($charge['actions'] ?? []) as $action) {
                if (($action['name'] ?? '') === 'generate-qr-code' && ! empty($action['url'])) {
                    $qrisUrl = (string) $action['url'];
                    break;
                }
            }
        }

        $fallbackMinutes = $method === 'QRIS'
            ? (int) config('services.midtrans.qris_expiry_minutes', 30)
            : (int) config('services.midtrans.va_expiry_minutes', 1440);
        $expiresAt = $this->parseMidtransTime($charge['expiry_time'] ?? null) ?? now()->addMinutes($fallbackMinutes);

        return [
            'va_number' => $vaNumber,
            'va_bank' => $vaBank,
            'qris_url' => $qrisUrl,
            'qris_string' => $qrisString,
            'expires_at' => $expiresAt,
        ];
    }

    private function parseMidtransTime(?string $value): ?Carbon
    {
        if (! filled($value)) {
            return null;
        }
        try {
            return Carbon::parse($value, config('app.business_timezone', 'Asia/Jakarta'))->utc();
        } catch (Throwable) {
            return null;
        }
    }

    private function generateProviderOrderId(string $purchaseCode): string
    {
        return DocumentNumberGenerator::purchasePaymentReference($purchaseCode);
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function eventKey(array $payload, bool $signatureValid, string $source): string
    {
        $parts = [
            $source,
            $signatureValid ? '1' : '0',
            (string) ($payload['order_id'] ?? ''),
            (string) ($payload['transaction_id'] ?? ''),
            strtolower((string) ($payload['transaction_status'] ?? '')),
            strtolower((string) ($payload['fraud_status'] ?? '')),
            (string) ($payload['status_code'] ?? ''),
            (string) ($payload['gross_amount'] ?? ''),
        ];

        return hash('sha256', implode('|', $parts));
    }
}
