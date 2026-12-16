<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoicePaymentProof extends Model
{
    protected $fillable = ['invoice_payment_id', 'file_path', 'mime_type', 'file_sha256', 'status', 'reviewed_by', 'reviewed_at', 'reason'];

    protected $hidden = ['file_path', 'file_sha256'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(InvoicePayment::class, 'invoice_payment_id');
    }

    public function summary(): array
    {
        return [
            'id' => $this->id,
            'paymentId' => $this->invoice_payment_id,
            'status' => $this->status,
            'submittedAt' => $this->created_at->toIso8601String(),
            'reviewedAt' => $this->reviewed_at?->toIso8601String(),
            'reason' => $this->reason,
        ];
    }
}
