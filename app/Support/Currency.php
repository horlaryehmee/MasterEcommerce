<?php

namespace App\Support;

use App\Models\BusinessSetting;
use Illuminate\Http\Request;

/**
 * The currency shoppers see and pay in.
 *
 * Products, shipping fees and coupons are always set in the store currency
 * ("base", e.g. NGN). When the owner switches on a second currency (USD, or NGN
 * for a USD store), a shopper may pick it: every storefront amount is then
 * converted at the moment it's read, so the cart, coupons, delivery fees and
 * the order are all worked out in the shopper's currency and add up exactly.
 *
 * Outside the storefront (admin, emails, reports) the active currency is the
 * store currency and every conversion here is a no-op.
 *
 * Rates are kept as "1 USD = X" of the other currency, the way people quote them.
 */
class Currency
{
    /** How long an automatic rate is trusted before the admin is warned. */
    public const STALE_AFTER_HOURS = 72;

    public const ROUNDING = [
        'exact' => 'Exact',
        'whole' => 'Whole amounts',
        '99' => 'Ends in .99',
    ];

    public const DEFAULTS = ['base', 'second', 'auto'];

    /** Headers hosts and CDNs use for the visitor's country (Cloudflare, CloudFront, Vercel, Fastly…). */
    public const COUNTRY_HEADERS = ['CF-IPCountry', 'CloudFront-Viewer-Country', 'X-Vercel-IP-Country', 'X-Country-Code', 'Fastly-Geo-Country'];

    protected static ?string $active = null;

    /** The store currency (prices are set in it). */
    public static function base(?BusinessSetting $s = null): string
    {
        return strtoupper((string) ($s ?? BusinessSetting::current())->currency_code);
    }

    /** The other currency shoppers can choose: USD, or NGN when the store itself is in USD. */
    public static function second(?BusinessSetting $s = null): string
    {
        return self::base($s) === 'USD' ? 'NGN' : 'USD';
    }

    /** The non-USD currency of the pair, for "1 USD = ₦X". */
    public static function quoteCurrency(?BusinessSetting $s = null): string
    {
        return self::base($s) === 'USD' ? 'NGN' : self::base($s);
    }

    /** The market rate in use ("1 USD = X"), before any buffer. Null when there's no usable rate yet. */
    public static function usdRate(?BusinessSetting $s = null): ?float
    {
        $s ??= BusinessSetting::current();
        $rate = (float) ($s->currency_rate_mode === 'fixed' ? $s->currency_fixed_rate : $s->currency_auto_rate);

        return $rate > 0 ? $rate : null;
    }

    /** The buffer (%) added to second-currency prices. Automatic rates only: a fixed rate is used as typed. */
    public static function markup(?BusinessSetting $s = null): float
    {
        $s ??= BusinessSetting::current();

        return $s->currency_rate_mode === 'fixed' ? 0.0 : max(0.0, min(50.0, (float) $s->currency_markup));
    }

    /** Switched on with a rate (whether or not shoppers can pay in it yet). */
    public static function configured(?BusinessSetting $s = null): bool
    {
        $s ??= BusinessSetting::current();

        return (bool) $s->multi_currency_enabled && self::usdRate($s) !== null;
    }

    /**
     * Shoppers can switch to the second currency: it's on, has a rate, and (when
     * the cart is on) at least one online payment option accepts it. Otherwise the
     * switcher stays hidden rather than letting people shop in a currency they
     * can't pay in.
     */
    public static function available(?BusinessSetting $s = null): bool
    {
        $s ??= BusinessSetting::current();

        return self::configured($s) && (! $s->shop_enabled || $s->paymentMethods(self::second($s), strict: true) !== []);
    }

    /** @return list<string> The currencies shoppers can pick, store currency first. */
    public static function codes(?BusinessSetting $s = null): array
    {
        return self::available($s) ? [self::base($s), self::second($s)] : [self::base($s)];
    }

    /** The currency of this request: the shopper's choice on the storefront, the store currency elsewhere. */
    public static function active(): string
    {
        return self::$active ?? self::base();
    }

    /** The shopper's chosen currency for this request, or null when it's the store currency by default. */
    public static function chosen(): ?string
    {
        return self::$active;
    }

    public static function use(?string $code): void
    {
        self::$active = $code ? strtoupper($code) : null;
    }

    /** Run something in a given currency (e.g. the store currency for an admin alert), then switch back. */
    public static function in(?string $code, \Closure $callback): mixed
    {
        $previous = self::$active;
        self::use($code);
        try {
            return $callback();
        } finally {
            self::$active = $previous;
        }
    }

    public static function isForeign(?string $code = null): bool
    {
        return ($code ?? self::active()) !== self::base();
    }

    /**
     * Store-currency units per 1 unit of $code, as charged (buffer included).
     * Saved on each order, so its amounts × this rate give store-currency figures.
     */
    public static function rate(?string $code = null, ?BusinessSetting $s = null): float
    {
        $s ??= BusinessSetting::current();
        $code = strtoupper($code ?? self::active());
        if ($code === self::base($s)) {
            return 1.0;
        }
        $usd = self::usdRate($s);
        if ($usd === null || $code !== self::second($s)) {
            return 1.0;
        }
        // e.g. NGN store, USD shopper: ₦1,500 per $1; a 3% buffer makes each $1 worth ₦1,500 / 1.03.
        $raw = self::base($s) === 'USD' ? 1 / $usd : $usd;

        return $raw / (1 + self::markup($s) / 100);
    }

    /** Decimal places shown (and charged) for a currency. */
    public static function decimals(string $code, ?BusinessSetting $s = null): int
    {
        $s ??= BusinessSetting::current();

        return $code === self::base($s)
            ? max(0, min(4, (int) $s->decimal_places))
            : (int) (BusinessSetting::CURRENCY_PRESETS[$code]['decimals'] ?? 2);
    }

    /**
     * A store-currency fee, threshold or discount in $code (default: the active
     * currency), converted exactly. Identity in the store currency.
     */
    public static function amount(float|int|string|null $base, ?string $code = null): float
    {
        $base = (float) $base;
        $code = strtoupper($code ?? self::active());
        if ($code === self::base() || $base == 0.0) {
            return $base;
        }

        return round($base / self::rate($code), self::decimals($code));
    }

    /**
     * A store-currency product price in $code (default: the active currency),
     * converted then rounded the way the owner chose (always up, so the shop
     * never earns less). Identity in the store currency.
     */
    public static function price(float|int|string|null $base, ?string $code = null): float
    {
        $code = strtoupper($code ?? self::active());
        $value = self::amount($base, $code);
        if ($code === self::base() || $value <= 0) {
            return $value;
        }
        $rounding = BusinessSetting::current()->currency_rounding;
        $whole = ceil(round($value, 6));

        return match (true) {
            $rounding === 'whole' => (float) $whole,
            // 15.82 → 15.99, 16.00 → 16.99. Currencies without cents just round up.
            $rounding === '99' && self::decimals($code) >= 2 => round(floor(round($value, 6)) + 0.99, 2),
            $rounding === '99' => (float) $whole,
            default => $value,
        };
    }

    /** How to display a currency (mirrors App\Support\Money::format; also used by the browser). */
    public static function format(?string $code = null, ?BusinessSetting $s = null): array
    {
        $s ??= BusinessSetting::current();
        $code = strtoupper($code ?? self::active());
        if ($code === self::base($s)) {
            return $s->moneyFormat();
        }
        $p = BusinessSetting::CURRENCY_PRESETS[$code] ?? ['symbol' => '', 'position' => 'before', 'decimals' => 2, 'thousands' => ',', 'decimal' => '.'];

        return [
            'code' => $code,
            'symbol' => $p['symbol'],
            'position' => $p['position'],
            'decimals' => $p['decimals'],
            'thousands' => $p['thousands'],
            'decimal' => $p['decimal'],
        ];
    }

    /** The visitor's country from the host's header (e.g. Cloudflare's CF-IPCountry), if any. */
    public static function visitorCountry(Request $request): ?string
    {
        foreach (self::COUNTRY_HEADERS as $header) {
            $value = strtoupper(trim((string) $request->header($header)));
            // XX / T1 = unknown / Tor (Cloudflare).
            if (preg_match('/^[A-Z]{2}$/', $value) && ! in_array($value, ['XX', 'T1'], true)) {
                return $value;
            }
        }

        return null;
    }

    /** What a first-time visitor sees, per the owner's choice. */
    public static function defaultFor(Request $request, ?BusinessSetting $s = null): string
    {
        $s ??= BusinessSetting::current();

        return match ($s->currency_default) {
            'second' => self::second($s),
            // Visitors from the store's country see its currency; everyone else the other one.
            // No country header (no Cloudflare etc.): the store currency.
            'auto' => ($country = self::visitorCountry($request)) && $country !== app(\App\Services\Shipping::class)->defaultCountry($s)
                ? self::second($s)
                : self::base($s),
            default => self::base($s),
        };
    }

    /** The automatic rate hasn't updated for a while (the old one is still used). */
    public static function autoRateStale(?BusinessSetting $s = null): bool
    {
        $s ??= BusinessSetting::current();

        return $s->currency_rate_mode === 'auto' && $s->currency_auto_rate_at !== null
            && $s->currency_auto_rate_at->lt(now()->subHours(self::STALE_AFTER_HOURS));
    }
}
