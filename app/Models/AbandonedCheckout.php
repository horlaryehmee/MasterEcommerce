<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

/**
 * A checkout the customer started but didn't finish (saved once they typed a
 * phone number or email). Admin → Orders → Abandoned checkouts lists them, and
 * the cart-recovery automation emails reminders with a link that refills the cart.
 */
class AbandonedCheckout extends Model
{
    /** First reminder this long after the customer stopped, the second this long after the first. */
    public const FIRST_REMINDER_MINUTES = 60;

    public const SECOND_REMINDER_HOURS = 24;

    /** Older checkouts are never reminded (and are deleted after PRUNE_DAYS). */
    public const REMIND_WITHIN_DAYS = 7;

    public const PRUNE_DAYS = 60;

    /** Recovery links keep working this long. */
    public const LINK_DAYS = 14;

    public const STATUSES = ['open' => 'Not finished', 'recovered' => 'Recovered', 'dismissed' => 'Dismissed'];

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected function casts(): array
    {
        return [
            'cart' => 'array',
            'items' => 'array',
            'subtotal' => 'decimal:2',
            'reminders_sent' => 'integer',
            'last_reminded_at' => 'datetime',
            'recovered_at' => 'datetime',
            'active_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (AbandonedCheckout $c) {
            $c->token ??= Str::random(40);
            $c->active_at ??= now();
        });
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', 'open');
    }

    /** Long enough ago to count as abandoned (the customer may still be typing before that). */
    public function scopeAbandoned(Builder $query): Builder
    {
        return $query->open()->where('active_at', '<=', now()->subMinutes(self::FIRST_REMINDER_MINUTES));
    }

    /** Signed link that refills the cart (with the coupon, if any) and opens the checkout with the customer's details. */
    public function recoveryUrl(?string $coupon = null): string
    {
        return URL::temporarySignedRoute('checkout.recover', now()->addDays(self::LINK_DAYS), array_filter(['token' => $this->token, 'coupon' => $coupon]));
    }

    public function money(int|float|string|null $amount): ?string
    {
        return Money::format($amount, null, $this->currency ?: null);
    }

    /** One-tap WhatsApp message from the admin, with the recovery link. */
    public function whatsappUrl(): ?string
    {
        $store = BusinessSetting::current()->business_name;
        $first = Str::of((string) $this->customer_name)->before(' ')->trim()->value();
        $text = 'Hi'.($first !== '' ? " {$first}" : '').", this is {$store}. We noticed you didn't finish your order"
            .($this->items ? ' ('.collect($this->items)->pluck('name')->take(2)->join(', ').')' : '')
            .". Can we help with anything? You can complete it here: ".$this->recoveryUrl();

        // Local numbers ("0801…") are read in the store's default country.
        return \App\Support\WhatsApp::chatLink($this->customer_phone, null, $text);
    }

    public function itemCount(): int
    {
        return (int) collect($this->items)->sum('quantity');
    }
}
