<?php

namespace App\Services;

use App\Models\BusinessSetting;
use App\Support\Currency;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Keeps the automatic "1 USD = X" rate up to date from free, key-less APIs:
 * ExchangeRate-API's open endpoint first, then the fawazahmed0 currency API
 * (two mirrors) if it's down.
 *
 * Safety: a new rate that differs from the last one by more than
 * MAX_JUMP_PERCENT is not applied automatically (an API glitch must never
 * re-price the shop); the old rate stays and the admin is told, with the option
 * to accept it.
 */
class ExchangeRates
{
    public const MAX_JUMP_PERCENT = 20;

    protected const SOURCES = [
        'ExchangeRate-API' => 'https://open.er-api.com/v6/latest/USD',
        'Currency API' => 'https://cdn.jsdelivr.net/npm/@fawazahmed0/currency-api@latest/v1/currencies/usd.json',
        'Currency API (mirror)' => 'https://latest.currency-api.pages.dev/v1/currencies/usd.json',
    ];

    /**
     * Today's market rate for "1 USD = X {currency}" from the first source that
     * answers, or null if none do.
     *
     * @return array{rate: float, source: string}|null
     */
    public function fetch(string $currency): ?array
    {
        $currency = strtoupper($currency);
        foreach (self::SOURCES as $name => $url) {
            try {
                $response = Http::acceptJson()->timeout(10)->connectTimeout(5)->get($url);
            } catch (ConnectionException) {
                continue;
            }
            if (! $response->successful()) {
                continue;
            }
            $rate = $name === 'ExchangeRate-API'
                ? ($response->json('result') === 'success' ? $response->json('rates.'.$currency) : null)
                : $response->json('usd.'.strtolower($currency));

            if (is_numeric($rate) && (float) $rate > 0) {
                return ['rate' => round((float) $rate, 6), 'source' => $name];
            }
        }

        return null;
    }

    /**
     * Fetch and save the automatic rate. $force applies it even after a big
     * jump (the owner pressed "Use this rate"). Returns what happened, for the admin.
     *
     * @return array{ok: bool, message: string}
     */
    public function refresh(?BusinessSetting $s = null, bool $force = false): array
    {
        $s ??= BusinessSetting::current();
        $currency = Currency::quoteCurrency($s);
        if ($currency === 'USD') {
            return ['ok' => false, 'message' => 'Your store currency is already USD.'];
        }

        $fetched = $this->fetch($currency);
        if ($fetched === null) {
            $s->update(['currency_rate_problem' => 'Couldn’t reach the exchange-rate service. The last rate is still being used.']);
            Log::warning('Exchange rate update failed: no source answered', ['currency' => $currency]);

            return ['ok' => false, 'message' => 'Couldn’t reach the exchange-rate service just now. Your current rate is still being used; please try again later.'];
        }

        $old = (float) $s->currency_auto_rate;
        $jump = $old > 0 ? abs($fetched['rate'] - $old) / $old * 100 : 0;
        if (! $force && $jump > self::MAX_JUMP_PERCENT) {
            $s->update(['currency_rate_problem' => sprintf(
                'The latest rate (1 USD = %s %s) is %d%% different from the one in use, so it wasn’t applied automatically.',
                number_format($fetched['rate'], 2), $currency, round($jump)
            )]);
            Log::warning('Exchange rate update held back: large change', ['old' => $old, 'new' => $fetched['rate']]);

            return ['ok' => false, 'message' => 'The new rate is very different from the current one, so it wasn’t applied. Check it, then press “Use this rate” if it’s right.'];
        }

        $s->update([
            'currency_auto_rate' => $fetched['rate'],
            'currency_auto_rate_at' => now(),
            'currency_auto_rate_source' => $fetched['source'],
            'currency_rate_problem' => null,
        ]);

        return ['ok' => true, 'message' => 'Rate updated: 1 USD = '.number_format($fetched['rate'], 2).' '.$currency.'.'];
    }
}
