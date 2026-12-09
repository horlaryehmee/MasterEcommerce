<?php

namespace App\Http\Controllers\Storefront;

use App\Http\Controllers\Controller;
use App\Http\Middleware\SetCurrency;
use App\Support\Currency;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The shopper's currency switcher (header). Remembered for the visit. */
class CurrencyController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $code = strtoupper((string) $request->input('currency'));
        if (in_array($code, Currency::codes(), true)) {
            $request->session()->put(SetCurrency::SESSION_KEY, $code);
        }

        return back();
    }
}
