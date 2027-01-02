<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class SalesOrder extends Model
{
    protected $fillable = ['order_number', 'created_by', 'customer_id', 'details', 'items', 'subtotal', 'tax', 'grand_total', 'history'];

    protected function casts(): array
    {
        return [
            'details' => 'array', 'items' => 'array', 'history' => 'array', 'invoice' => 'array',
            'submitted_at' => 'datetime', 'approved_at' => 'datetime',
            'warehouse_requested_at' => 'datetime', 'warehouse_approved_at' => 'datetime',
            'subtotal' => 'integer', 'tax' => 'integer', 'grand_total' => 'integer',
        ];
    }

    public const DIRECTOR_APPROVAL_THRESHOLD = 5_000_000;

    public function getRouteKeyName(): string
    {
        return 'order_number';
    }

    public function requiresDirectorApproval(): bool
    {
        return (int) $this->grand_total >= self::DIRECTOR_APPROVAL_THRESHOLD;
    }

    public function isApprovedForInvoice(): bool
    {
        $directorSatisfied = ! $this->requiresDirectorApproval()
            || ($this->approved_by !== null && $this->approved_at !== null);

        return $this->submitted_at !== null
            && $directorSatisfied
            && in_array($this->status, ['Siap Invoice', 'Menunggu Pembayaran', 'Lunas', 'Selesai'], true);
    }

    public function isPaid(): bool
    {
        return ($this->invoice['status'] ?? null) === 'Lunas'
            || in_array($this->status, ['Lunas', 'Selesai'], true);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function shipment(): HasOne
    {
        return $this->hasOne(SalesOrderShipment::class)->latestOfMany('id');
    }

    public function shipments(): HasMany
    {
        return $this->hasMany(SalesOrderShipment::class)->orderBy('batch_number')->orderBy('id');
    }
}
