<?php

namespace App\Http\Middleware;

use App\Support\Currency;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Picks the currency for storefront pages: the shopper's saved choice, else
 * the owner's default for first-time visitors (store currency, second currency,
 * or by the visitor's country). The admin, setup and order pages (which show
 * each order in its own currency) always use the store currency.
 */
class SetCurrency
{
    public const SESSION_KEY = 'currency';

    public function handle(Request $request, Closure $next): Response
    {
        Currency::use(null);

        if (! $request->is('admin', 'admin/*', 'install', 'install/*')) {
            $codes = Currency::codes();
            if (count($codes) > 1) {
                $chosen = strtoupper((string) $request->session()->get(self::SESSION_KEY, ''));
                Currency::use(in_array($chosen, $codes, true) ? $chosen : Currency::defaultFor($request));
            }
        }

        try {
            return $next($request);
        } finally {
            // Long-running workers (Octane, queues in-process) start the next request clean.
            Currency::use(null);
        }
    }
}
