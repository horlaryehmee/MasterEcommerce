<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A buyer's download link for one file of one paid order line. The token is the
 * private part of the link (/download/{token}); the order must still be paid
 * (not refunded or cancelled) for it to work.
 */
class OrderDownload extends Model
{
    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return [
            'download_count' => 'integer',
            'download_limit' => 'integer',
            'expires_at' => 'datetime',
            'last_downloaded_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (OrderDownload $d) {
            $d->token ??= Str::random(48);
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function item(): BelongsTo
    {
        return $this->belongsTo(OrderItem::class, 'order_item_id');
    }

    public function file(): BelongsTo
    {
        return $this->belongsTo(ProductFile::class, 'product_file_id');
    }

    public function isExpired(): bool
    {
        return $this->expires_at !== null && $this->expires_at->isPast();
    }

    public function remaining(): ?int
    {
        return $this->download_limit === null ? null : max(0, $this->download_limit - $this->download_count);
    }

    /** Why this link can't be used right now, or null when it can. */
    public function problem(): ?string
    {
        $order = $this->order;

        return match (true) {
            ! $order || $order->payment_status !== 'paid' => $order?->payment_status === 'refunded' ? 'This order was refunded, so its downloads are closed.' : 'Your downloads open as soon as your payment is confirmed.',
            $order->status === 'cancelled' => 'This order was cancelled, so its downloads are closed.',
            ! $this->file => 'This file is no longer available. Please contact us and we’ll help.',
            $this->isExpired() => 'This download link has expired. Contact us if you need it again.',
            $this->remaining() === 0 => 'You’ve used all the downloads for this file. Contact us if you need it again.',
            default => null,
        };
    }

    public function url(): string
    {
        return route('downloads.show', $this->token);
    }

    /** For the customer's order page and emails. */
    public function toCustomer(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'product' => $this->item?->product_name,
            'format' => $this->file?->format(),
            'size' => $this->file?->sizeLabel(),
            'is_link' => (bool) $this->file?->isLink(),
            'url' => $this->url(),
            'available' => $this->problem() === null,
            'problem' => $this->problem(),
            'remaining' => $this->remaining(),
            'expires' => $this->expires_at?->format('j M Y'),
        ];
    }
}
