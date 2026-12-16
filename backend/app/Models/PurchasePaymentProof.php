<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PurchasePaymentProof extends Model
{
    protected $fillable = [
        'purchase_payment_id',
        'uploaded_by',
        'file_path',
        'mime_type',
        'file_sha256',
        'status',
        'reviewed_by',
        'reviewed_at',
        'reason',
    ];

    protected $hidden = ['file_path', 'file_sha256'];

    protected function casts(): array
    {
        return ['reviewed_at' => 'datetime'];
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(PurchasePayment::class, 'purchase_payment_id');
    }

    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function summary(): array
    {
        return [
            'id' => $this->id,
            'paymentId' => $this->purchase_payment_id,
            'status' => $this->status,
            'submittedAt' => $this->created_at->toIso8601String(),
            'uploadedByName' => $this->relationLoaded('uploader')
                ? $this->uploader?->name
                : ($this->uploaded_by ? User::whereKey($this->uploaded_by)->value('name') : null),
            'reviewedAt' => $this->reviewed_at?->toIso8601String(),
            'reviewedByName' => $this->relationLoaded('reviewer')
                ? $this->reviewer?->name
                : ($this->reviewed_by ? User::whereKey($this->reviewed_by)->value('name') : null),
            'reason' => $this->reason,
        ];
    }
}
