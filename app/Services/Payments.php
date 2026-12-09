<?php

namespace App\Services;

/**
 * The online payment gateways. Each order's payment_method (and each payment
 * row's provider) names one of them.
 */
class Payments
{
    /** payment_method / provider => gateway service. */
    public const GATEWAYS = [
        'paystack' => Paystack::class,
        'flutterwave' => Flutterwave::class,
    ];

    /** The gateway for a payment method or provider, or null when it isn't an online one. */
    public static function gateway(?string $method): Paystack|Flutterwave|null
    {
        $class = self::GATEWAYS[$method] ?? null;

        return $class ? app($class) : null;
    }

    public static function isOnline(?string $method): bool
    {
        return isset(self::GATEWAYS[$method]);
    }

    /** Gateways switched on but still on test keys (no real money), by name. */
    public static function inTestMode(): array
    {
        return collect(self::GATEWAYS)
            ->filter(fn ($class) => app($class)->inTestMode())
            ->map(fn ($class) => app($class)->name())
            ->values()
            ->all();
    }
}
