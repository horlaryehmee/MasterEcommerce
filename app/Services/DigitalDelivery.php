<?php

namespace App\Services;

use App\Models\Order;
use App\Models\OrderDownload;
use App\Models\OrderItem;
use App\Models\ProductFile;
use Illuminate\Database\QueryException;
use Illuminate\Support\Collection;

/**
 * Delivers digital products: once an order is paid, every digital line gets a
 * private download link per file (with the product's download limit and
 * expiry). Running it again only adds links for files added since, so buyers
 * also receive new files (a new edition, a bonus chapter…).
 *
 * The links stop working when the order is refunded or cancelled
 * (see OrderDownload::problem()).
 */
class DigitalDelivery
{
    public static function deliverable(Order $order): bool
    {
        return $order->payment_status === 'paid' && $order->status !== 'cancelled';
    }

    /** Create any missing download links. Safe to call repeatedly. */
    public function grant(Order $order): void
    {
        if (! self::deliverable($order)) {
            return;
        }

        $items = $order->items()->where('is_digital', true)->with(['product.files', 'downloads'])->get();
        $paidAt = $order->paid_at ?? now();

        foreach ($items as $item) {
            /** @var OrderItem $item */
            $product = $item->product;
            if (! $product) {
                continue;
            }
            $have = $item->downloads->pluck('product_file_id')->filter()->all();
            foreach ($product->files as $file) {
                /** @var ProductFile $file */
                if (in_array($file->id, $have, true)) {
                    continue;
                }
                try {
                    $item->downloads()->create([
                        'order_id' => $order->id,
                        'product_file_id' => $file->id,
                        'name' => $file->name,
                        'download_limit' => $product->download_limit ?: null,
                        'expires_at' => $product->download_expiry_days ? $paidAt->copy()->addDays($product->download_expiry_days) : null,
                    ]);
                } catch (QueryException) {
                    // Created at the same moment by another request (unique per line and file).
                }
            }
        }
    }

    /**
     * The order's download links for the customer, newest files included.
     *
     * @return Collection<int, array>
     */
    public function forCustomer(Order $order): Collection
    {
        if (! $order->items->contains('is_digital', true)) {
            return collect();
        }
        $this->grant($order);

        return $order->downloads()->with(['file', 'item', 'order'])->get()
            ->filter(fn (OrderDownload $d) => $d->file !== null)
            ->map->toCustomer()
            ->values();
    }

    /** Start the downloads again: counts back to zero and a fresh expiry from today. */
    public function reset(Order $order): int
    {
        $downloads = $order->downloads()->with('item.product')->get();
        foreach ($downloads as $d) {
            $days = $d->item?->product?->download_expiry_days;
            $d->update([
                'download_count' => 0,
                'download_limit' => $d->item?->product ? ($d->item->product->download_limit ?: null) : $d->download_limit,
                'expires_at' => $days ? now()->addDays($days) : null,
            ]);
        }

        return $downloads->count();
    }
}
