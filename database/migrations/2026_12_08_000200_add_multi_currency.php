<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * A second currency for shoppers (USD next to the store's NGN, or NGN next to a
 * USD store). Products stay priced in the store currency; the second currency
 * is converted with an automatic (live) or fixed exchange rate.
 *
 * Rates are always stored as "1 USD = X" of the other currency, the way
 * people quote them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->boolean('multi_currency_enabled')->default(false);
            // auto: a live rate fetched from a free exchange-rate API. fixed: the owner's own rate.
            $table->string('currency_rate_mode', 5)->default('auto');
            $table->decimal('currency_fixed_rate', 16, 6)->nullable();
            $table->decimal('currency_auto_rate', 16, 6)->nullable();
            $table->timestamp('currency_auto_rate_at')->nullable();
            $table->string('currency_auto_rate_source', 60)->nullable();
            // The last automatic update that failed or looked wrong (cleared on success).
            $table->string('currency_rate_problem', 255)->nullable();
            // Automatic mode: charge this % more in the second currency (bank fees, rate gaps).
            $table->decimal('currency_markup', 5, 2)->default(0);
            // exact ($15.82) | whole ($16) | 99 ($15.99)
            $table->string('currency_rounding', 5)->default('exact');
            // What first-time visitors see: base | second | auto (by visitor country).
            $table->string('currency_default', 6)->default('base');
            // The owner confirms each gateway can take the second currency (e.g. Paystack USD needs a domiciliary account).
            $table->boolean('paystack_second_currency')->default(false);
            $table->boolean('flutterwave_second_currency')->default(false);
        });

        Schema::table('orders', function (Blueprint $table) {
            // Store-currency units per 1 unit of the order's currency, as charged.
            // Amounts × exchange_rate = the store-currency value (reports, revenue).
            $table->decimal('exchange_rate', 18, 8)->default(1)->after('currency_code');
        });
    }

    public function down(): void
    {
        Schema::table('orders', fn (Blueprint $table) => $table->dropColumn('exchange_rate'));
        Schema::table('business_settings', fn (Blueprint $table) => $table->dropColumn([
            'multi_currency_enabled', 'currency_rate_mode', 'currency_fixed_rate', 'currency_auto_rate', 'currency_auto_rate_at',
            'currency_auto_rate_source', 'currency_rate_problem', 'currency_markup', 'currency_rounding', 'currency_default',
            'paystack_second_currency', 'flutterwave_second_currency',
        ]));
    }
};
