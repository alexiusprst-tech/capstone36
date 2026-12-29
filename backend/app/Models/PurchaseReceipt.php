<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PurchaseReceipt extends Model
{
    protected $guarded = [];

    protected $hidden = ['payload_hash', 'proof_photo_path', 'proof_photos'];

    protected $casts = [
        'legacy' => 'boolean',
        'proof_photos' => 'array',
    ];

    public function lines(): HasMany
    {
        return $this->hasMany(PurchaseReceiptLine::class);
    }

    public function receiver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'received_by_id')->select(['id', 'name']);
    }

    /**
     * @return array<int, array{path: string, name: ?string, mime: ?string}>
     */
    public function storedProofPhotos(): array
    {
        $items = is_array($this->proof_photos) ? $this->proof_photos : [];
        $normalized = [];
        foreach ($items as $item) {
            if (! is_array($item) || empty($item['path'])) {
                continue;
            }
            $normalized[] = [
                'path' => (string) $item['path'],
                'name' => isset($item['name']) ? (string) $item['name'] : null,
                'mime' => isset($item['mime']) ? (string) $item['mime'] : null,
            ];
        }
        if ($normalized === [] && ! empty($this->proof_photo_path)) {
            $normalized[] = [
                'path' => (string) $this->proof_photo_path,
                'name' => $this->proof_photo_name,
                'mime' => $this->proof_photo_mime,
            ];
        }

        return $normalized;
    }

    public function toArray(): array
    {
        $this->loadMissing('receiver');
        $photos = $this->storedProofPhotos();
        $photoItems = [];
        foreach ($photos as $index => $photo) {
            $photoItems[] = [
                'index' => $index,
                'name' => $photo['name'] ?: 'Bukti Foto '.($index + 1),
                'mime' => $photo['mime'],
                'url' => "/api/purchases/{$this->purchase_transaction_id}/receipts/{$this->id}/photo?index={$index}",
            ];
        }

        return [
            ...parent::toArray(),
            'receiver_name' => $this->receiver?->name,
            'has_proof_photo' => count($photoItems) > 0,
            'proof_photo_url' => $photoItems[0]['url'] ?? null,
            'proof_photo_items' => $photoItems,
        ];
    }
}
