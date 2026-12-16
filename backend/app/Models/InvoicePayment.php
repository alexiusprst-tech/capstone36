<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InvoicePayment extends Model
{
    protected $fillable = [
        'sales_order_id',
        'customer_id',
        'created_by',
        'invoice_number',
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
        'confirmation_status',
        'confirmation_claimed_at',
        'confirmation_sent_at',
        'confirmation_failed_at',
        'confirmation_recipient',
        'confirmation_error',
        'raw_charge_response',
        'raw_status_response',
    ];

    protected $hidden = [
        'raw_charge_response',
        'raw_status_response',
    ];

    protected function casts(): array
    {
        return [
            'requires_manual_review' => 'boolean',
            'amount' => 'integer',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
            'verified_at' => 'datetime',
            'confirmation_claimed_at' => 'datetime',
            'confirmation_sent_at' => 'datetime',
            'confirmation_failed_at' => 'datetime',
            'raw_charge_response' => 'array',
            'raw_status_response' => 'array',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class, 'sales_order_id');
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function effectiveStatus(): string
    {
        if ($this->status === 'pending' && $this->expires_at && $this->expires_at->lte(now())) {
            return 'expired';
        }

        return $this->status;
    }

    public function isActivePending(): bool
    {
        return $this->effectiveStatus() === 'pending';
    }
}
