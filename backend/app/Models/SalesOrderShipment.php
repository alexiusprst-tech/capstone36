<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesOrderShipment extends Model
{
    protected $guarded = ['id'];

    protected function casts(): array
    {
        return [
            'batch_number' => 'integer',
            'spj_bundle_version' => 'integer',
            'items_snapshot' => 'array',
            'dispatched_at' => 'datetime',
            'arrived_at' => 'datetime',
            'received_at' => 'datetime',
        ];
    }

    public function salesOrder(): BelongsTo
    {
        return $this->belongsTo(SalesOrder::class);
    }

    public function dispatcher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dispatched_by');
    }
}
