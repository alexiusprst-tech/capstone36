<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchasePayment extends Model
{
    protected $fillable = [
        'purchase_transaction_id',
        'supplier_id',
        'created_by',
        'purchase_code',
        'supplier_invoice_number',
        'provider',
        'requires_manual_review',
        'provider_order_id',
        'provider_transaction_id',
        'payment_method',
        'payment_channel',
        'amount',
        'currency',
        'status',
        'provider_status',
        'va_number',
        'va_bank',
        'qris_url',
        'qris_string',
        'expires_at',
        'paid_at',
        'verified_at',
        'raw_charge_response',
        'raw_status_response',
    ];

    protected $casts = [
        'amount' => 'integer',
        'requires_manual_review' => 'boolean',
        'expires_at' => 'datetime',
        'paid_at' => 'datetime',
        'verified_at' => 'datetime',
        'raw_charge_response' => 'array',
        'raw_status_response' => 'array',
    ];

    public function purchase(): BelongsTo
    {
        return $this->belongsTo(PurchaseTransaction::class, 'purchase_transaction_id');
    }

    public function proofs(): HasMany
    {
        return $this->hasMany(PurchasePaymentProof::class, 'purchase_payment_id');
    }

    public function isActivePending(): bool
    {
        return $this->status === 'pending' && ($this->expires_at === null || $this->expires_at->isFuture());
    }

    public function effectiveStatus(): string
    {
        if ($this->status === 'pending' && $this->expires_at !== null && $this->expires_at->isPast()) {
            return 'expired';
        }

        return $this->status;
    }
}
