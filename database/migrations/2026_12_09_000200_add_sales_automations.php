<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sales automations (Admin → Automations), each off until the owner switches it on:
 * - review requests: email buyers a few days after their order is completed;
 * - abandoned checkouts: remember unfinished checkouts and remind the customer;
 * - unpaid order reminders: nudge online-payment orders that weren't paid.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('business_settings', function (Blueprint $table) {
            $table->boolean('review_requests_enabled')->default(false);
            $table->unsignedTinyInteger('review_request_days')->default(3);
            $table->boolean('cart_recovery_enabled')->default(false);
            // Optional code offered in the second (last) reminder.
            $table->foreignId('cart_recovery_coupon_id')->nullable()->constrained('coupons')->nullOnDelete();
            $table->boolean('payment_reminders_enabled')->default(false);
        });

        Schema::table('orders', function (Blueprint $table) {
            // Set when the order is marked Completed (review requests wait from here).
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('review_requested_at')->nullable();
            $table->timestamp('payment_reminded_at')->nullable();
        });

        Schema::create('abandoned_checkouts', function (Blueprint $table) {
            $table->id();
            // Random, unguessable: the recovery link and the browser's own draft.
            $table->string('token', 40)->unique();
            $table->string('customer_name', 120)->nullable();
            $table->string('customer_phone', 40)->nullable();
            $table->string('customer_email', 160)->nullable();
            // Cart lines as the cart stores them: "productId[:variantId]" => quantity.
            $table->json('cart');
            // Name, quantity and price of each line when last seen (for the admin list and emails).
            $table->json('items');
            $table->decimal('subtotal', 14, 2)->default(0);
            $table->string('currency', 3)->nullable();
            $table->string('coupon_code', 40)->nullable();
            // open → recovered (an order was placed) | dismissed (by the admin)
            $table->string('status', 10)->default('open');
            $table->unsignedTinyInteger('reminders_sent')->default(0);
            $table->timestamp('last_reminded_at')->nullable();
            $table->foreignId('order_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('recovered_at')->nullable();
            // When the customer last changed their details or cart.
            $table->timestamp('active_at');
            $table->timestamps();

            $table->index(['status', 'active_at']);
        });

        // Customers who asked for no more reminder or review emails (order emails still go out).
        Schema::create('email_opt_outs', function (Blueprint $table) {
            $table->id();
            $table->string('email', 160)->unique();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_opt_outs');
        Schema::dropIfExists('abandoned_checkouts');
        Schema::table('orders', function (Blueprint $table) {
            $table->dropColumn(['completed_at', 'review_requested_at', 'payment_reminded_at']);
        });
        Schema::table('business_settings', function (Blueprint $table) {
            $table->dropConstrainedForeignId('cart_recovery_coupon_id');
            $table->dropColumn(['review_requests_enabled', 'review_request_days', 'cart_recovery_enabled', 'payment_reminders_enabled']);
        });
    }
};
