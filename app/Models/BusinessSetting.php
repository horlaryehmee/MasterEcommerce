<?php

namespace App\Models;

use App\Support\StorefrontCache;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Single-row settings for this installation (business profile, branding,
 * currency, WhatsApp, footer and SEO defaults).
 */
class BusinessSetting extends Model
{
    public const DEFAULT_GENERAL_MESSAGE = 'Hello {business_name}, I would like to make an enquiry.';

    public const DEFAULT_PRODUCT_MESSAGE = "Hello {business_name}, I am interested in the {product_name} ({product_price}) listed on your website. Please provide more information.\n\n{product_url}";

    /** Common currencies offered as presets in the admin. Any ISO code is accepted. */
    public const CURRENCY_PRESETS = [
        'NGN' => ['symbol' => '₦', 'position' => 'before', 'decimals' => 0, 'thousands' => ',', 'decimal' => '.'],
        'USD' => ['symbol' => '$', 'position' => 'before', 'decimals' => 2, 'thousands' => ',', 'decimal' => '.'],
        'GBP' => ['symbol' => '£', 'position' => 'before', 'decimals' => 2, 'thousands' => ',', 'decimal' => '.'],
        'EUR' => ['symbol' => '€', 'position' => 'after', 'decimals' => 2, 'thousands' => '.', 'decimal' => ','],
        'GHS' => ['symbol' => 'GH₵', 'position' => 'before', 'decimals' => 2, 'thousands' => ',', 'decimal' => '.'],
        'KES' => ['symbol' => 'KSh', 'position' => 'before', 'decimals' => 0, 'thousands' => ',', 'decimal' => '.'],
        'ZAR' => ['symbol' => 'R', 'position' => 'before', 'decimals' => 2, 'thousands' => ' ', 'decimal' => '.'],
    ];

    /** Product card designs: key => [name, description]. */
    public const CARD_STYLES = [
        'modern' => ['Modern', 'Large rounded image. Add to cart sits on the image (a bag button on phones, a bar on hover).'],
        'classic' => ['Classic', 'Image, details, then a full-width Add to cart button under each product.'],
        'boxed' => ['Boxed', 'Each product in a bordered card with the price and a bag button side by side.'],
        'portrait' => ['Portrait', 'Tall, edge-to-edge photos with minimal text — made for clothing and fashion.'],
        'soft' => ['Soft', 'Rounded cards on a soft tint, centred text and a round add button — gentle and friendly.'],
        'digital' => ['Digital', 'A wide cover with the file formats on it and “Instant download” — made for e-books, courses and templates.'],
    ];

    /** Product card image shape, on top of the card design ("auto" = as the design does it). */
    public const CARD_SHAPES = [
        'auto' => 'As designed',
        'square' => 'Square',
        'portrait' => 'Portrait (tall)',
    ];

    /** Product card corners, on top of the card design ("auto" = as the design does it). */
    public const CARD_CORNERS = [
        'auto' => 'As designed',
        'rounded' => 'Rounded',
        'sharp' => 'Sharp',
    ];

    protected $guarded = ['id', 'created_at', 'updated_at'];

    protected $attributes = [
        'business_name' => 'My Business',
        // Same defaults as the columns, so a freshly created settings row has them too.
        'reviews_enabled' => true,
        'reviews_home_enabled' => true,
        'reviews_auto_publish' => 'manual',
        'launch_enabled' => false,
        'launch_mode' => 'coming_soon',
        'launch_countdown' => true,
        'launch_auto_open' => true,
        'launch_show_contact' => true,
        'paystack_mode' => 'test',
        'flutterwave_mode' => 'test',
        'currency_rate_mode' => 'auto',
        'currency_rounding' => 'exact',
        'currency_default' => 'base',
        'currency_markup' => 0,
        'primary_color' => '#111827',
        'secondary_color' => '#F4F1EC',
        'accent_color' => '#C2410C',
        'product_card_style' => 'modern',
        'product_card_shape' => 'auto',
        'product_card_corners' => 'auto',
        'theme' => 'essential',
        'button_shape' => 'pill',
        'currency_code' => 'NGN',
        'currency_symbol' => '₦',
        'currency_position' => 'before',
        'decimal_places' => 0,
        'thousands_separator' => ',',
        'decimal_separator' => '.',
        'show_floating_whatsapp' => true,
        'shop_enabled' => false,
        'pay_whatsapp_enabled' => true,
        'pay_on_delivery_enabled' => true,
        'pay_bank_transfer_enabled' => false,
        'email_owner_new_order' => true,
        'email_customer_new_order' => true,
        'email_customer_updates' => true,
        'search_engines_visible' => true,
        'title_separator' => '|',
        'track_admins' => false,
        'stats_enabled' => true,
        'timezone' => 'Africa/Lagos',
        'default_country' => 'NG',
        'ship_to' => 'specific',
        'ship_to_countries' => '["NG"]',
    ];

    /** Selling locations (WooCommerce "Selling location(s)"). */
    public const SHIP_TO = [
        'specific' => 'Specific countries only',
        'all' => 'All countries',
        'all_except' => 'All countries, except for…',
    ];

    protected function casts(): array
    {
        return [
            'decimal_places' => 'integer',
            'heading_weight' => 'integer',
            'show_floating_whatsapp' => 'boolean',
            'shop_enabled' => 'boolean',
            'pay_whatsapp_enabled' => 'boolean',
            'pay_on_delivery_enabled' => 'boolean',
            'pay_bank_transfer_enabled' => 'boolean',
            'email_owner_new_order' => 'boolean',
            'email_customer_new_order' => 'boolean',
            'email_customer_updates' => 'boolean',
            'review_requests_enabled' => 'boolean',
            'review_request_days' => 'integer',
            'cart_recovery_enabled' => 'boolean',
            'payment_reminders_enabled' => 'boolean',
            'search_engines_visible' => 'boolean',
            'track_admins' => 'boolean',
            'stats_enabled' => 'boolean',
            'custom_meta' => 'array',
            'ship_to_countries' => 'array',
            'ship_except_countries' => 'array',
            'update_token' => 'encrypted',
            'mail_password' => 'encrypted',
            'paystack_test_secret_key' => 'encrypted',
            'paystack_live_secret_key' => 'encrypted',
            'flutterwave_test_secret_key' => 'encrypted',
            'flutterwave_live_secret_key' => 'encrypted',
            'flutterwave_webhook_hash' => 'encrypted',
            'pay_flutterwave_enabled' => 'boolean',
            'multi_currency_enabled' => 'boolean',
            'paystack_second_currency' => 'boolean',
            'flutterwave_second_currency' => 'boolean',
            'currency_auto_rate_at' => 'datetime',
            'vapid_private_key' => 'encrypted',
            'pay_paystack_enabled' => 'boolean',
            'reviews_enabled' => 'boolean',
            'reviews_home_enabled' => 'boolean',
            'launch_enabled' => 'boolean',
            'launch_countdown' => 'boolean',
            'launch_auto_open' => 'boolean',
            'launch_show_contact' => 'boolean',
            'launch_at' => 'datetime',
            'mail_port' => 'integer',
        ];
    }

    /** Never sent to the browser. */
    protected $hidden = ['update_token', 'mail_password', 'paystack_test_secret_key', 'paystack_live_secret_key', 'flutterwave_test_secret_key', 'flutterwave_live_secret_key', 'flutterwave_webhook_hash', 'vapid_private_key'];

    /**
     * Payment methods customers can choose at checkout (key => label). WhatsApp
     * needs a valid number; bank transfer needs an account number. In the store
     * currency it's never empty: falls back to pay on delivery.
     *
     * In the second currency (USD for a naira store) only online gateways the
     * owner has confirmed can take it are offered: bank transfer, pay on delivery
     * and WhatsApp are settled in the store currency. $strict: no fallback.
     */
    public function paymentMethods(?string $currency = null, bool $strict = false): array
    {
        $currency = strtoupper($currency ?? \App\Support\Currency::active());

        if ($currency !== \App\Support\Currency::base($this)) {
            $methods = $this->multi_currency_enabled && $currency === \App\Support\Currency::second($this) ? array_filter([
                'paystack' => $this->pay_paystack_enabled && $this->paystack_second_currency && app(\App\Services\Paystack::class)->ready($this, $currency),
                'flutterwave' => $this->pay_flutterwave_enabled && $this->flutterwave_second_currency && app(\App\Services\Flutterwave::class)->ready($this, $currency),
            ]) : [];

            return array_intersect_key(Order::PAYMENT_METHODS, $methods);
        }

        $methods = array_filter([
            'whatsapp' => $this->pay_whatsapp_enabled && \App\Support\WhatsApp::normalize($this->whatsapp_number),
            'delivery' => $this->pay_on_delivery_enabled,
            'bank_transfer' => $this->pay_bank_transfer_enabled && filled($this->bank_account_number),
            'paystack' => $this->pay_paystack_enabled && app(\App\Services\Paystack::class)->ready($this),
            'flutterwave' => $this->pay_flutterwave_enabled && app(\App\Services\Flutterwave::class)->ready($this),
        ]);

        $keys = array_keys($methods) ?: ($strict ? [] : ['delivery']);

        return array_intersect_key(Order::PAYMENT_METHODS, array_flip($keys));
    }

    /**
     * Where new-order emails go: the order email, else the business email, else
     * the admin's own login email, so a new order is never left unannounced.
     */
    public function orderNotificationAddress(): ?string
    {
        return ($this->order_notification_email ?: $this->email)
            ?: User::query()->orderBy('id')->value('email');
    }

    /** Currency format for client-side totals; mirrors App\Support\Money. */
    public function moneyFormat(): array
    {
        return [
            'code' => $this->currency_code,
            'symbol' => (string) $this->currency_symbol,
            'position' => $this->currency_position,
            'decimals' => (int) $this->decimal_places,
            'thousands' => (string) $this->thousands_separator,
            'decimal' => (string) $this->decimal_separator,
        ];
    }

    protected static ?self $resolved = null;

    protected static function booted(): void
    {
        static::saved(function () {
            static::$resolved = null;
            Cache::forget('settings.business');
            StorefrontCache::flush();
        });
    }

    /** The settings row for this installation (created with defaults if missing). */
    public static function current(): self
    {
        return static::$resolved ??= Cache::rememberForever('settings.business', function () {
            return static::query()->first() ?? static::query()->create([
                'whatsapp_general_message' => self::DEFAULT_GENERAL_MESSAGE,
                'whatsapp_product_message' => self::DEFAULT_PRODUCT_MESSAGE,
            ]);
        });
    }

    public static function forgetResolved(): void
    {
        static::$resolved = null;
    }
}
