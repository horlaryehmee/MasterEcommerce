<?php

namespace App\Support;

use App\Models\BusinessSetting;

/**
 * Formats prices using the currency settings configured in the admin.
 *
 * Amounts are formatted in $currency, or else the request's active currency
 * (App\Support\Currency: the shopper's choice on the storefront, the store
 * currency everywhere else). Formatting never converts: store-currency amounts
 * shown on the storefront go through Currency::price()/amount() first.
 */
class Money
{
    public static function format(int|float|string|null $amount, ?BusinessSetting $settings = null, ?string $currency = null): ?string
    {
        if ($amount === null || $amount === '') {
            return null;
        }

        // Explicit currency, else the shopper's choice, else the store currency (of $settings when given).
        $code = $currency ?? Currency::chosen() ?? ($settings ? Currency::base($settings) : Currency::active());
        $f = Currency::format($code, $settings);
        $number = number_format(
            (float) $amount,
            max(0, min(4, (int) $f['decimals'])),
            $f['decimal'] ?: '.',
            $f['thousands'] ?? ''
        );

        $symbol = (string) $f['symbol'];
        if ($symbol === '') {
            return trim($number.' '.$f['code']);
        }

        // Single-character symbols attach directly ("₦5,000"); longer ones get a space ("KSh 5,000").
        $space = mb_strlen($symbol) > 1 ? ' ' : '';

        return $f['position'] === 'after'
            ? $number.' '.$symbol
            : $symbol.$space.$number;
    }

    /** A store-currency product price, converted to the shopper's currency and formatted. */
    public static function price(int|float|string|null $base): ?string
    {
        return $base === null || $base === '' ? null : self::format(Currency::price($base));
    }

    /** A store-currency fee, threshold or discount, converted exactly and formatted. */
    public static function amount(int|float|string|null $base): ?string
    {
        return $base === null || $base === '' ? null : self::format(Currency::amount($base));
    }
}
