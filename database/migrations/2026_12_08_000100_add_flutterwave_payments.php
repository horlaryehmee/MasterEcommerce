<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Online payments through Flutterwave, alongside Paystack. Payment attempts go in
 * the same `payments` table (provider = "flutterwave").
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->boolean('pay_flutterwave_enabled')->default(false);
            // Which pair of keys is used: "test" (no real money) or "live".
            $table->string('flutterwave_mode', 4)->default('test');
            // Secret keys and the webhook secret hash, encrypted with APP_KEY (casts on the model); never sent to the browser.
            $table->text('flutterwave_test_secret_key')->nullable();
            $table->text('flutterwave_live_secret_key')->nullable();
            $table->text('flutterwave_webhook_hash')->nullable();
            // Public keys are public by design.
            $table->string('flutterwave_test_public_key', 120)->nullable();
            $table->string('flutterwave_live_public_key', 120)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('business_settings', fn (Blueprint $table) => $table->dropColumn([
            'pay_flutterwave_enabled', 'flutterwave_mode', 'flutterwave_test_secret_key', 'flutterwave_live_secret_key',
            'flutterwave_webhook_hash', 'flutterwave_test_public_key', 'flutterwave_live_public_key',
        ]));
    }
};
