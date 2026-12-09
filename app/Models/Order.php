<?php

namespace App\Models;

use App\Services\Shipping;
use App\Support\Media;
use App\Support\Money;
use App\Support\WhatsApp;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

class Order extends Model
{
    public const STATUSES = [
        // Online payment started but not completed: not a sale, nothing to ship.
        'awaiting_payment' => 'Awaiting payment',
        'pending' => 'New',
        'confirmed' => 'Confirmed',
        'shipped' => 'Out for delivery',
        'completed' => 'Completed',
        'cancelled' => 'Cancelled',
    ];

    /** Statuses that don't count as sales (revenue, customer spend, analytics). */
    public const NOT_SALES = ['cancelled', 'awaiting_payment'];

    /** Unpaid online orders are cancelled after this many hours (frees any coupon use they hold). */
    public const UNPAID_CANCEL_HOURS = 24;

    public const PAYMENT_METHODS = [
        'whatsapp' => 'Confirm on WhatsApp',
        'delivery' => 'Pay on delivery',
        'bank_transfer' => 'Bank transfer',
        'paystack' => 'Pay online (Paystack)',
        'flutterwave' => 'Pay online (Flutterwave)',
        // Digital products costing nothing (free downloads, or a 100% coupon): no payment step.
        'free' => 'Free order',
    ];

    public const PAYMENT_STATUSES = [
        'unpaid' => 'Unpaid',
        'paid' => 'Paid',
        'refunded' => 'Refunded',
    ];

    public const FULFILMENT = [
        'delivery' => 'Delivery',
        'pickup' => 'Pickup',
        // Only digital products: nothing to ship, downloads open once paid.
        'digital' => 'Digital download',
    ];

    /** Statuses a paid digital-only order skips: it's delivered the moment it's paid. */
    protected const DIGITAL_AUTO_COMPLETE = ['awaiting_payment', 'pending', 'confirmed'];

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected $attributes = [
        'status' => 'pending',
        'payment_status' => 'unpaid',
        'fulfilment' => 'delivery',
        'delivery_fee' => 0,
        'discount_total' => 0,
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
            'discount_total' => 'decimal:2',
            'delivery_fee' => 'decimal:2',
            'total' => 'decimal:2',
            'paid_at' => 'datetime',
            'completed_at' => 'datetime',
            'review_requested_at' => 'datetime',
            'payment_reminded_at' => 'datetime',
            'payment_reported_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (Order $order) {
            $order->token ??= Str::random(40);
        });
        static::saving(function (Order $order) {
            if ($order->isDirty(['customer_phone', 'customer_email']) || ! $order->customer_key) {
                $order->customer_key = self::customerKey($order->customer_phone, $order->customer_email);
            }
            // Digital-only order just paid: the downloads are its delivery, so it's complete.
            if ($order->isDigitalOnly() && $order->isDirty('payment_status') && $order->payment_status === 'paid'
                && in_array($order->status, self::DIGITAL_AUTO_COMPLETE, true)) {
                $order->status = 'completed';
            }
            // When it was completed (review requests count the days from here).
            if ($order->isDirty('status')) {
                $order->completed_at = $order->status === 'completed' ? ($order->completed_at ?? now()) : null;
            }
        });
        // Short, sequential, human-friendly order numbers: #1001, #1002, ...
        static::created(function (Order $order) {
            $order->forceFill(['number' => (string) (1000 + $order->id)])->saveQuietly();
        });
        // Marked paid or cancelled some other way (manually, in bulk, Paystack): settle waiting receipts.
        static::updated(function (Order $order) {
            $settle = match (true) {
                $order->wasChanged('payment_status') && $order->payment_status === 'paid' => ['status' => 'approved', 'note' => null],
                $order->wasChanged('status') && $order->status === 'cancelled' => ['status' => 'rejected', 'note' => 'Order cancelled.'],
                default => null,
            };
            if ($settle) {
                $order->receipts()->where('status', 'pending')->update($settle + ['reviewed_at' => now()]);
            }
            // Paid (by Paystack, a receipt, the admin…): open the digital downloads.
            if ($order->wasChanged('payment_status') && $order->payment_status === 'paid') {
                app(\App\Services\DigitalDelivery::class)->grant($order);
            }
        });
        // Receipt rows go with the order (database cascade); their private files go too.
        static::deleting(function (Order $order) {
            $paths = $order->receipts()->pluck('path')->all();
            if ($paths) {
                \Illuminate\Support\Facades\Storage::disk(PaymentReceipt::DISK)->delete($paths);
            }
        });
    }

    public function receipts(): HasMany
    {
        return $this->hasMany(PaymentReceipt::class)->latest('id');
    }

    /** Bank transfer, and the customer hasn't yet said they've paid: show the payment step. */
    public function needsTransferStep(): bool
    {
        return $this->payment_method === 'bank_transfer'
            && $this->payment_status === 'unpaid'
            && $this->status !== 'cancelled'
            && ! $this->payment_reported_at;
    }

    /** Unpaid orders where the customer says they've paid (pressed the button or uploaded a receipt). */
    public function scopePaymentToCheck(Builder $query): Builder
    {
        return $query->where('payment_status', 'unpaid')->where('status', '!=', 'cancelled')
            ->where(fn ($q) => $q->whereNotNull('payment_reported_at')->orWhereHas('receipts', fn ($r) => $r->where('status', 'pending')));
    }

    /** Bank transfer, not yet paid or cancelled. */
    public function acceptsReceipts(): bool
    {
        return $this->payment_method === 'bank_transfer'
            && $this->payment_status === 'unpaid'
            && $this->status !== 'cancelled';
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class)->orderBy('id');
    }

    public function downloads(): HasMany
    {
        return $this->hasMany(OrderDownload::class)->orderBy('id');
    }

    /** Only digital products: no address, no shipping. */
    public function isDigitalOnly(): bool
    {
        return $this->fulfilment === 'digital';
    }

    /** Download links for the customer (empty until paid, or without digital products). */
    public function downloadLinks(): array
    {
        return app(\App\Services\DigitalDelivery::class)->forCustomer($this->loadMissing('items'))->all();
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class)->latest('id');
    }

    /** Paid through an online gateway (Paystack, Flutterwave). */
    public function isOnlinePayment(): bool
    {
        return \App\Services\Payments::isOnline($this->payment_method);
    }

    /** Online-payment order still waiting for its payment (and still payable). */
    public function awaitsOnlinePayment(): bool
    {
        return $this->isOnlinePayment() && $this->payment_status === 'unpaid' && $this->status !== 'cancelled';
    }

    /**
     * What the customer should be told about an online payment:
     * paid | confirming | not_paid | review | cancelled | null (not an online order).
     */
    public function onlinePaymentState(): ?string
    {
        if (! $this->isOnlinePayment()) {
            return null;
        }
        if ($this->payment_status === 'paid') {
            return 'paid';
        }
        if ($this->status === 'cancelled') {
            return 'cancelled';
        }
        $latest = $this->payments()->first();

        return match (true) {
            // A bank transfer can take a few minutes; after 15 the customer may pay again.
            $latest?->status === 'pending' && $latest->created_at?->gt(now()->subMinutes(15)) => 'confirming',
            $latest?->status === 'flagged' => 'review',
            default => 'not_paid',
        };
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(Coupon::class);
    }

    /**
     * Groups a guest's orders into one customer. Phones match on their last 10
     * digits, so "0801 234 5678" and "+234 801 234 5678" are the same person;
     * without a usable phone, the email is used. URL-safe ("p8012345678").
     */
    public static function customerKey(?string $phone, ?string $email): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) $phone);
        if (strlen($digits) >= 7) {
            return 'p'.substr($digits, -10);
        }
        $email = mb_strtolower(trim((string) $email));

        return $email !== '' ? 'e'.substr(md5($email), 0, 24) : null;
    }

    /** wa.me link to message the customer (their WhatsApp number, else their phone). */
    public function customerWhatsappLink(?string $message = null): ?string
    {
        return WhatsApp::chatLink($this->customer_whatsapp ?: $this->customer_phone, $this->shipping_country, $message);
    }

    public function hasDiscount(): bool
    {
        return (float) $this->discount_total > 0;
    }

    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);
        if ($term === '') {
            return $query;
        }
        // Fast paths that use indexes (instant even with 100,000+ orders):
        // an order number ("#1042", "1042") or a phone number ("0801 234 5678").
        $digits = preg_replace('/[\s()+\-.#]/', '', $term);
        if (ctype_digit($digits) && $digits !== '') {
            return $query->where(fn (Builder $q) => $q
                ->where('number', 'like', $digits.'%')
                ->when(strlen($digits) >= 7, fn ($q) => $q->orWhere('customer_key', 'p'.substr($digits, -10))));
        }

        $like = '%'.addcslashes(ltrim($term, '#'), '%_\\').'%';

        return $query->where(fn (Builder $q) => $q
            ->where('number', 'like', $like)
            ->orWhere('customer_name', 'like', $like)
            ->orWhere('customer_phone', 'like', $like)
            ->orWhere('customer_email', 'like', $like)
            ->orWhere('coupon_code', 'like', $like));
    }

    public function url(): string
    {
        return route('orders.show', $this->token);
    }

    public function isPickup(): bool
    {
        return $this->fulfilment === 'pickup';
    }

    /**
     * One-line address. For delivery: the customer's address. For pickup: the
     * pickup point (stored in `address` when the order is placed).
     */
    public function addressLine(): string
    {
        if ($this->isDigitalOnly()) {
            return '';
        }
        $parts = $this->isPickup()
            ? [$this->address]
            : [$this->address, $this->city, $this->shipping_state, $this->postcode, Shipping::countryName($this->shipping_country)];

        return implode(', ', array_filter($parts));
    }

    /** The order's currency (what the customer saw and paid in). */
    public function currency(): string
    {
        return strtoupper((string) ($this->currency_code ?: \App\Support\Currency::base()));
    }

    /** An amount of this order, formatted in the order's own currency. */
    public function money(int|float|string|null $amount): ?string
    {
        return Money::format($amount, null, $this->currency());
    }

    /** Paid in a currency other than the store's (e.g. USD in a naira shop). */
    public function inForeignCurrency(): bool
    {
        return $this->currency() !== \App\Support\Currency::base();
    }

    /** An order amount in the store currency, at the rate the order was placed at. */
    public function toBase(int|float|string|null $amount): float
    {
        return round((float) $amount * (float) ($this->exchange_rate ?: 1), 2);
    }

    /** "Free", the fee, or "To be confirmed" when no shipping method was set up. */
    public function shippingCostLabel(): string
    {
        if ((float) $this->delivery_fee > 0) {
            return $this->money($this->delivery_fee);
        }
        if ($this->isDigitalOnly()) {
            return 'Not needed';
        }

        return $this->shipping_method ? 'Free' : 'To be confirmed';
    }

    public function itemCount(): int
    {
        return (int) $this->items->sum('quantity');
    }

    /** Shared representation for the customer's order page, the admin and emails. */
    public function toDetail(): array
    {
        return [
            'id' => $this->id,
            'number' => $this->number,
            'status' => $this->status,
            'status_label' => self::STATUSES[$this->status] ?? $this->status,
            'payment_method' => $this->payment_method,
            'payment_method_label' => self::PAYMENT_METHODS[$this->payment_method] ?? $this->payment_method,
            'payment_status' => $this->payment_status,
            'payment_status_label' => self::PAYMENT_STATUSES[$this->payment_status] ?? $this->payment_status,
            'customer_name' => $this->customer_name,
            'customer_phone' => $this->customer_phone,
            'customer_whatsapp' => $this->customer_whatsapp,
            'customer_email' => $this->customer_email,
            'fulfilment' => $this->fulfilment,
            'fulfilment_label' => self::FULFILMENT[$this->fulfilment] ?? $this->fulfilment,
            'shipping_zone' => $this->shipping_zone_name,
            'shipping_method' => $this->shipping_method,
            'shipping_method_type' => $this->shipping_method_type,
            'shipping_cost' => $this->shippingCostLabel(),
            'address' => $this->address,
            'city' => $this->city,
            'state' => $this->shipping_state,
            'postcode' => $this->postcode,
            'country' => Shipping::countryName($this->shipping_country),
            'address_line' => $this->addressLine(),
            'notes' => $this->notes,
            'currency' => $this->currency(),
            'subtotal' => $this->money($this->subtotal),
            'coupon_code' => $this->coupon_code,
            'discount' => $this->hasDiscount() ? $this->money($this->discount_total) : null,
            'delivery_fee' => (float) $this->delivery_fee > 0 ? $this->money($this->delivery_fee) : null,
            'total' => $this->money($this->total),
            // Paid in another currency: what it's worth in the store currency (for the owner).
            'total_in_store_currency' => $this->inForeignCurrency() ? Money::format($this->toBase($this->total), null, \App\Support\Currency::base()) : null,
            'item_count' => $this->itemCount(),
            'has_digital' => $this->items->contains('is_digital', true),
            'created_at' => $this->created_at?->format('j M Y, g:i a'),
            'items' => $this->items->map(fn (OrderItem $i) => [
                'id' => $i->id,
                'name' => $i->product_name,
                'variant' => $i->variant_label,
                'sku' => $i->sku,
                'is_digital' => $i->is_digital,
                'url' => $i->product_slug ? route('products.show', $i->product_slug).($i->product_variant_id ? '?variant='.$i->product_variant_id : '') : null,
                'image' => Media::url($i->image_path, 'sm'),
                'unit_price' => $this->money($i->unit_price),
                'quantity' => $i->quantity,
                'line_total' => $this->money($i->line_total),
            ])->values(),
        ];
    }
}
