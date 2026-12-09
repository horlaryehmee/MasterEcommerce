<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BusinessSetting;
use App\Models\Redirect;
use App\Models\ShippingMethod;
use App\Models\ShippingZone;
use App\Models\Product;
use App\Models\SocialLink;
use App\Services\ImageStorage;
use App\Services\Shipping;
use App\Services\Flutterwave;
use App\Services\ExchangeRates;
use App\Support\Currency;
use App\Services\Payments;
use App\Services\Paystack;
use App\Support\Fonts;
use App\Support\MailSettings;
use App\Support\Media;
use App\Support\Money;
use App\Support\Tracking;
use App\Support\WhatsApp;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use RuntimeException;
use Throwable;

class SettingsController extends Controller
{
    public const SECTIONS = ['business', 'branding', 'currency', 'whatsapp', 'shop', 'email', 'shipping', 'social', 'seo', 'tracking', 'launch', 'code', 'redirects'];

    /** Separators offered for page titles ("Product | Store"). */
    public const TITLE_SEPARATORS = ['|', '-', '–', '—', '·', '•', ':'];

    protected const VERIFY_FIELDS = ['verify_google', 'verify_bing', 'verify_yandex', 'verify_pinterest', 'verify_facebook'];

    /** Image fields per section: request field => [column, profile, format]. */
    protected const IMAGES = [
        'business' => [
            'logo' => ['logo_path', 'branding', 'webp'],
            'favicon' => ['favicon_path', 'branding', 'png'],
        ],
        'seo' => [
            'og_image' => ['og_image_path', 'banners', 'jpg'],
        ],
        'launch' => [
            'launch_image' => ['launch_image_path', 'banners', 'webp'],
        ],
    ];

    public function __construct(protected ImageStorage $images) {}

    public function edit(Request $request): Response
    {
        $s = BusinessSetting::current();
        $socials = SocialLink::query()->pluck('url', 'platform');

        return Inertia::render('Admin/Settings/Edit', [
            'tab' => in_array($request->query('tab'), self::SECTIONS, true) ? $request->query('tab') : 'business',
            // Phones show a settings menu until a section is picked.
            'tabChosen' => in_array($request->query('tab'), self::SECTIONS, true),
            'settings' => [
                // Secrets (encrypted tokens, the SMTP password) never go to the browser.
                ...collect($s->getAttributes())->except(['id', 'created_at', 'updated_at', 'update_token', 'mail_password', 'paystack_test_secret_key', 'paystack_live_secret_key', 'flutterwave_test_secret_key', 'flutterwave_live_secret_key', 'flutterwave_webhook_hash', 'vapid_private_key'])->all(),
                'mail_mailer' => $s->mail_mailer ?: 'server',
                'has_mail_password' => filled($s->getAttributes()['mail_password'] ?? null),
                'show_floating_whatsapp' => $s->show_floating_whatsapp,
                'decimal_places' => $s->decimal_places,
                'shop_enabled' => $s->shop_enabled,
                'pay_whatsapp_enabled' => $s->pay_whatsapp_enabled,
                'pay_on_delivery_enabled' => $s->pay_on_delivery_enabled,
                'pay_bank_transfer_enabled' => $s->pay_bank_transfer_enabled,
                'pay_paystack_enabled' => $s->pay_paystack_enabled,
                'pay_flutterwave_enabled' => $s->pay_flutterwave_enabled,
                'email_owner_new_order' => $s->email_owner_new_order,
                'email_customer_new_order' => $s->email_customer_new_order,
                'email_customer_updates' => $s->email_customer_updates,
                'search_engines_visible' => $s->search_engines_visible,
                'track_admins' => $s->track_admins,
                'stats_enabled' => $s->stats_enabled,
                'custom_meta' => $s->custom_meta ?? [],
                'ship_to_countries' => $s->ship_to_countries ?? [],
                'ship_except_countries' => $s->ship_except_countries ?? [],
                'logo_url' => Media::url($s->logo_path),
                'favicon_url' => Media::url($s->favicon_path),
                'og_image_url' => Media::url($s->og_image_path, 'sm'),
            ],
            'socials' => collect(SocialLink::PLATFORMS)->map(fn ($p, $key) => [
                'platform' => $key,
                'label' => $p['label'],
                'url' => $socials[$key] ?? '',
            ])->values(),
            'countries' => collect(Shipping::countries())->map(fn ($name, $code) => ['code' => $code, 'name' => $name])->values(),
            'shipTo' => BusinessSetting::SHIP_TO,
            'titleSeparators' => self::TITLE_SEPARATORS,
            'timezones' => fn () => timezone_identifiers_list(),
            'redirects' => fn () => Redirect::query()->orderByDesc('updated_at')->limit(500)->get()->map(fn (Redirect $r) => [
                'id' => $r->id,
                'from_path' => $r->from_path,
                'to_path' => $r->to_path,
                'status_code' => $r->status_code,
                'is_automatic' => $r->is_automatic,
                'hits' => $r->hits,
                'last_hit' => $r->last_hit_at?->diffForHumans(),
            ]),
            'paystack' => $this->gatewayStatus('paystack', $s),
            'flutterwave' => $this->gatewayStatus('flutterwave', $s),
            'multiCurrency' => $this->multiCurrencyStatus($request, $s),
            'appIsProduction' => app()->isProduction(),
            'mail' => MailSettings::status($s),
            'mailers' => MailSettings::MAILERS,
            'mailEncryptions' => MailSettings::ENCRYPTIONS,
            'serverMailer' => MailSettings::serverMailer(),
            'adminEmail' => $request->user()?->email,
            'shippingZones' => fn () => ShippingZone::query()->ordered()->with(['locations', 'methods'])->get()->map(fn (ShippingZone $z) => [
                'id' => $z->id,
                'name' => $z->is_fallback ? ShippingZone::FALLBACK_NAME : $z->name,
                'is_fallback' => $z->is_fallback,
                'regions' => $z->is_fallback ? 'Used when an address doesn’t match any zone above' : Shipping::describeRegions($z),
                'methods' => $z->methods->map(fn (ShippingMethod $m) => ['title' => $m->title, 'summary' => $m->summary(), 'enabled' => $m->is_enabled])->values(),
            ]),
            'hasWhatsapp' => WhatsApp::normalize($s->whatsapp_number) !== null,
            'fonts' => [
                'default' => Fonts::DEFAULT,
                'families' => Fonts::options(),
                'weights' => collect(Fonts::HEADING_WEIGHTS)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
                'buttonShapes' => collect(Fonts::BUTTON_SHAPES)->map(fn ($label, $value) => ['value' => $value, 'label' => $label])->values(),
            ],
            'cardStyles' => collect(BusinessSetting::CARD_STYLES)->map(fn ($c, $key) => ['value' => $key, 'label' => $c[0], 'description' => $c[1]])->values(),
            'cardShapes' => BusinessSetting::CARD_SHAPES,
            'cardCorners' => BusinessSetting::CARD_CORNERS,
            // A real product for the card previews (a discounted one shows the most).
            'sampleProduct' => fn () => Product::query()->visible()->with(['primaryImage', 'category:id,name'])
                ->orderByRaw('compare_at_price IS NULL')->orderByDesc('is_featured')->first()?->toCard(),
            'currencyPresets' => BusinessSetting::CURRENCY_PRESETS,
            'pricePreview' => Money::format(1234567.5, $s),
            'whatsappPreview' => WhatsApp::generalLink($s),
            'launch' => [
                'modes' => \App\Support\LaunchPage::MODES,
                'timezone' => $s->timezone ?: config('app.timezone'),
                'launch_at_local' => $s->launch_at?->setTimezone($s->timezone ?: config('app.timezone'))->format('Y-m-d\TH:i'),
                'active' => \App\Support\LaunchPage::active($s),
                'opened_automatically' => $s->launch_enabled && ! \App\Support\LaunchPage::active($s),
                'preview_url' => \App\Support\LaunchPage::previewUrl($s),
                'page_preview_url' => url('/').'?launch_preview=1',
                'image_url' => \App\Support\Media::url($s->launch_image_path),
                'default_heading' => \App\Support\LaunchPage::heading($s->replicate()->forceFill(['launch_heading' => null])),
                'default_message' => \App\Support\LaunchPage::message($s->replicate()->forceFill(['launch_message' => null])),
            ],
        ]);
    }

    public function update(Request $request, string $section): RedirectResponse
    {
        // Redirects have their own controller.
        abort_unless(in_array($section, self::SECTIONS, true) && $section !== 'redirects', 404);
        $settings = BusinessSetting::current();

        if ($section === 'social') {
            return $this->updateSocial($request);
        }

        if ($section === 'shop') {
            return $this->updateShop($request, $settings);
        }

        if ($section === 'shipping') {
            return $this->updateShippingLocations($request, $settings);
        }

        if ($section === 'email') {
            return $this->updateEmail($request, $settings);
        }

        if ($section === 'seo') {
            $request->merge([
                'search_engines_visible' => $request->boolean('search_engines_visible'),
                // Accept a pasted <meta … content="…"> tag and keep just the code.
                ...collect(self::VERIFY_FIELDS)->mapWithKeys(fn ($f) => [$f => self::verificationCode($request->input($f))])->all(),
                'twitter_handle' => $request->filled('twitter_handle') ? ltrim(trim((string) $request->input('twitter_handle')), '@') : null,
                'custom_meta' => collect((array) $request->input('custom_meta', []))
                    ->filter(fn ($m) => filled($m['key'] ?? null) || filled($m['content'] ?? null))->values()->all(),
            ]);
        }

        if ($section === 'tracking') {
            $request->merge([
                'track_admins' => $request->boolean('track_admins'),
                // Only when sent, so a partial save never switches statistics off.
                ...($request->has('stats_enabled') ? ['stats_enabled' => $request->boolean('stats_enabled')] : []),
                ...collect(['ga4_id', 'gtm_id', 'google_ads_id', 'tiktok_pixel_id'])->mapWithKeys(fn ($f) => [$f => $request->filled($f) ? strtoupper(trim((string) $request->input($f))) : null])->all(),
            ]);
        }

        if ($section === 'launch') {
            $request->merge(collect(['launch_enabled', 'launch_countdown', 'launch_auto_open', 'launch_show_contact'])->mapWithKeys(fn ($f) => [$f => $request->boolean($f)])->all());
            $local = trim((string) $request->input('launch_at_local'));
            $tz = $settings->timezone ?: config('app.timezone');
            try {
                $request->merge(['launch_at' => $local === '' ? null : \Illuminate\Support\Carbon::parse($local, $tz)->utc()]);
            } catch (\Throwable) {
                throw ValidationException::withMessages(['launch_at_local' => 'Enter a valid date and time.']);
            }
        }

        if ($section === 'whatsapp') {
            $request->merge([
                'show_floating_whatsapp' => $request->boolean('show_floating_whatsapp'),
                'whatsapp_number' => $request->filled('whatsapp_number') ? preg_replace('/\D+/', '', (string) $request->input('whatsapp_number')) : null,
            ]);
        }

        $data = $request->validate($this->rules($section), $this->messages(), [
            'whatsapp_number' => 'WhatsApp number',
            'seo_title' => 'website title',
            'seo_description' => 'meta description',
            'ga4_id' => 'Google Analytics ID',
            'gtm_id' => 'Tag Manager ID',
            'google_ads_id' => 'Google Ads ID',
            'google_ads_purchase_label' => 'conversion label',
            'meta_pixel_id' => 'Meta Pixel ID',
            'tiktok_pixel_id' => 'TikTok Pixel ID',
        ]);

        $oldFiles = [];
        foreach (self::IMAGES[$section] ?? [] as $field => [$column, $profile, $format]) {
            unset($data[$field], $data['remove_'.$field]);
            if ($request->hasFile($field)) {
                try {
                    $data[$column] = $this->images->store($request->file($field), $profile, $format);
                } catch (RuntimeException $e) {
                    throw ValidationException::withMessages([$field => $e->getMessage()]);
                }
                $oldFiles[] = $settings->{$column};
            } elseif ($request->boolean('remove_'.$field)) {
                $data[$column] = null;
                $oldFiles[] = $settings->{$column};
            }
        }

        if ($section === 'branding') {
            foreach (['primary_color', 'secondary_color', 'accent_color'] as $key) {
                $data[$key] = strtoupper($data[$key]);
            }
            foreach (['heading_font', 'body_font'] as $key) {
                if (array_key_exists($key, $data)) {
                    // Tidy the spacing of a typed name; the built-in font is stored as "none chosen".
                    $name = preg_replace('/\s+/', ' ', trim((string) $data[$key]));
                    $data[$key] = Fonts::isDefault($name) ? null : $name;
                }
            }
        }

        if ($section === 'currency') {
            // "No separator" arrives as null after Laravel's empty-string conversion.
            $data['thousands_separator'] = $data['thousands_separator'] ?? '';
            $data['currency_symbol'] = $data['currency_symbol'] ?? '';
            $data['currency_code'] = strtoupper($data['currency_code']);
        }

        if ($section === 'launch') {
            unset($data['launch_at_local']);
            // First time it's switched on: create the secret preview link.
            if (! empty($data['launch_enabled']) && ! $settings->launch_token) {
                $data['launch_token'] = \Illuminate\Support\Str::random(32);
            }
        }

        $settings->update($data);
        array_map(fn ($p) => $this->images->delete($p), array_filter($oldFiles));

        if ($section === 'launch') {
            \App\Support\StorefrontCache::flush();

            return redirect()->route('admin.settings.edit', ['tab' => 'launch'])->with('success', ! $settings->launch_enabled
                ? 'Saved. Your shop is open to everyone.'
                : (\App\Support\LaunchPage::active($settings) ? 'Saved. Visitors now see the '.($settings->launch_mode === 'maintenance' ? 'maintenance' : 'coming soon').' page; you still see the shop.' : 'Saved. The launch time has passed, so the shop is open.'));
        }

        return redirect()->route('admin.settings.edit', ['tab' => $section])->with('success', $this->savedMessage('Settings saved.'));
    }

    /** Online ordering switch, payment options and order emails. */
    protected function updateShop(Request $request, BusinessSetting $settings): RedirectResponse
    {
        $flags = ['shop_enabled', 'pay_whatsapp_enabled', 'pay_on_delivery_enabled', 'pay_bank_transfer_enabled', 'pay_paystack_enabled', 'pay_flutterwave_enabled', 'email_owner_new_order', 'email_customer_new_order', 'email_customer_updates'];
        $request->merge(collect($flags)->mapWithKeys(fn ($f) => [$f => $request->boolean($f)])->all());

        $data = $request->validate([
            ...array_fill_keys($flags, ['boolean']),
            'bank_name' => ['nullable', 'string', 'max:120', 'required_if:pay_bank_transfer_enabled,true'],
            'bank_account_name' => ['nullable', 'string', 'max:120', 'required_if:pay_bank_transfer_enabled,true'],
            'bank_account_number' => ['nullable', 'string', 'max:40', 'required_if:pay_bank_transfer_enabled,true'],
            'order_notification_email' => ['nullable', 'email', 'max:160'],
            'paystack_mode' => ['nullable', Rule::in(array_keys(Paystack::MODES))],
            // Blank = keep the saved key. Only ever written, never read back to the browser.
            'paystack_test_secret_key' => ['nullable', 'string', 'max:200'],
            'paystack_live_secret_key' => ['nullable', 'string', 'max:200'],
            'paystack_test_public_key' => ['nullable', 'string', 'max:200'],
            'paystack_live_public_key' => ['nullable', 'string', 'max:200'],
            'flutterwave_mode' => ['nullable', Rule::in(array_keys(Flutterwave::MODES))],
            'flutterwave_test_secret_key' => ['nullable', 'string', 'max:200'],
            'flutterwave_live_secret_key' => ['nullable', 'string', 'max:200'],
            'flutterwave_test_public_key' => ['nullable', 'string', 'max:200'],
            'flutterwave_live_public_key' => ['nullable', 'string', 'max:200'],
            // Blank = keep the saved hash. Write-only, like the secret keys.
            'flutterwave_webhook_hash' => ['nullable', 'string', 'min:16', 'max:100', 'regex:/^\S+$/'],
        ], [
            '*.required_if' => 'Required when this option is switched on.',
            'flutterwave_webhook_hash.min' => 'Use at least 16 characters (press Generate for a strong one).',
            'flutterwave_webhook_hash.regex' => 'The secret hash can’t contain spaces.',
        ]);

        $data = $this->validateGateway('paystack', $data, $settings);
        $data = $this->validateGateway('flutterwave', $data, $settings);

        $methods = $data['pay_whatsapp_enabled'] || $data['pay_on_delivery_enabled'] || $data['pay_bank_transfer_enabled'] || $data['pay_paystack_enabled'] || $data['pay_flutterwave_enabled'];
        if ($data['shop_enabled'] && ! $methods) {
            throw ValidationException::withMessages(['pay_on_delivery_enabled' => 'Switch on at least one payment option.']);
        }

        $settings->update($data);

        return redirect()->route('admin.settings.edit', ['tab' => 'shop'])->with('success', 'Shop settings saved.');
    }

    /** How emails are sent: SMTP, the server's PHP mail, off, or the server's .env settings. */
    protected function updateEmail(Request $request, BusinessSetting $settings): RedirectResponse
    {
        $request->merge([
            'mail_host' => $request->filled('mail_host') ? strtolower(trim((string) $request->input('mail_host'))) : null,
            'mail_from_address' => $request->filled('mail_from_address') ? strtolower(trim((string) $request->input('mail_from_address'))) : null,
        ]);
        $smtp = $request->input('mail_mailer') === 'smtp';

        $data = $request->validate([
            'mail_mailer' => ['required', Rule::in(array_keys(MailSettings::MAILERS))],
            'mail_host' => [Rule::requiredIf($smtp), 'nullable', 'string', 'max:190', 'regex:/^[a-z0-9]([a-z0-9.\-]*[a-z0-9])?$/'],
            'mail_port' => [Rule::requiredIf($smtp), 'nullable', 'integer', 'between:1,65535'],
            'mail_encryption' => [Rule::requiredIf($smtp), 'nullable', Rule::in(array_keys(MailSettings::ENCRYPTIONS))],
            'mail_username' => ['nullable', 'string', 'max:190'],
            'mail_password' => ['nullable', 'string', 'max:500'],
            'remove_mail_password' => ['boolean'],
            'mail_from_address' => ['nullable', 'email', 'max:160'],
            'mail_from_name' => ['nullable', 'string', 'max:120'],
        ], [
            'mail_host.regex' => 'Enter just the server name, e.g. mail.yourdomain.com (no https:// or slashes).',
            'mail_host.required' => 'Enter your SMTP server, e.g. mail.yourdomain.com.',
            'mail_port.required' => 'Enter the port (usually 465 for SSL or 587 for TLS).',
        ]);

        $values = [
            'mail_mailer' => $data['mail_mailer'] === 'server' ? null : $data['mail_mailer'],
            'mail_host' => $data['mail_host'] ?? null,
            'mail_port' => $data['mail_port'] ?? null,
            'mail_encryption' => $data['mail_encryption'] ?? null,
            'mail_username' => $data['mail_username'] ?? null,
            'mail_from_address' => $data['mail_from_address'] ?? null,
            'mail_from_name' => $data['mail_from_name'] ?? null,
        ];
        // A blank password keeps the saved one; it is only replaced when a new one is typed.
        if (filled($data['mail_password'] ?? null)) {
            $values['mail_password'] = $data['mail_password'];
        } elseif ($request->boolean('remove_mail_password') || blank($values['mail_username'])) {
            $values['mail_password'] = null;
        }

        $settings->update($values);

        return redirect()->route('admin.settings.edit', ['tab' => 'email'])->with('success', 'Email settings saved. Send a test email to check they work.');
    }

    /** Sends a test email with the saved settings, so the owner can check delivery works. */
    public function testEmail(Request $request): RedirectResponse
    {
        $s = BusinessSetting::current();
        $back = redirect()->route('admin.settings.edit', ['tab' => 'email']);
        $data = $request->validate(['to' => ['nullable', 'email', 'max:160']]);
        $to = ($data['to'] ?? null) ?: ($s->orderNotificationAddress() ?: $request->user()?->email);

        if (! $to) {
            return $back->with('error', 'Enter an email address to send the test to.');
        }

        $status = MailSettings::status($s);
        try {
            Mail::raw(
                "This is a test email from {$s->business_name}.

If you can read this, your website can send emails: you'll get an email for every new order, and customers get their order confirmations and updates.",
                fn ($m) => $m->to($to)->subject("Test email from {$s->business_name}"),
            );
        } catch (Throwable $e) {
            Log::warning('Test email failed', ['mailer' => $status['mailer'], 'error' => $e->getMessage()]);

            return $back->with('error', 'The email could not be sent: '.Str::limit($e->getMessage(), 220).' '.self::mailHint($status['mailer'], $e->getMessage()));
        }

        return $back->with('success', $status['delivers']
            ? "Test email sent to {$to}. Check your inbox (and spam folder)."
            : "Test email written to the log file (storage/logs) — email sending is off.");
    }

    /** A plain-language next step for the most common sending errors. */
    protected static function mailHint(string $mailer, string $error): string
    {
        $e = strtolower($error);

        return match (true) {
            $mailer === 'sendmail' => 'Your host may not allow PHP mail. Choose SMTP and use the email account details from cPanel → Email Accounts → Connect Devices.',
            str_contains($e, 'authenticat') || str_contains($e, '535') => 'The username or password was refused. The username is usually the full email address.',
            str_contains($e, 'connection could not be established') || str_contains($e, 'timed out') || str_contains($e, 'timeout') => 'The server couldn’t be reached. Check the server name and port (465 with SSL, or 587 with TLS). Some hosts block outgoing SMTP to other providers.',
            str_contains($e, 'certificate') || str_contains($e, 'ssl') || str_contains($e, 'tls') => 'A secure connection couldn’t be made. Try the other encryption option (SSL on 465, TLS on 587), and use the mail server name your host gives (often the server’s hostname).',
            str_contains($e, 'sender') || str_contains($e, 'from') || str_contains($e, '553') || str_contains($e, '550') => 'The server refused the sender. Set “From email” to the same address as the SMTP account.',
            default => 'Check the email settings above.',
        };
    }

    /** Selling locations and the store's default country (zones have their own pages). */
    protected function updateShippingLocations(Request $request, BusinessSetting $settings): RedirectResponse
    {
        $codes = array_keys(Shipping::countries());
        $data = $request->validate([
            'default_country' => ['required', Rule::in($codes)],
            'ship_to' => ['required', Rule::in(array_keys(BusinessSetting::SHIP_TO))],
            'ship_to_countries' => ['array', 'required_if:ship_to,specific'],
            'ship_to_countries.*' => [Rule::in($codes)],
            'ship_except_countries' => ['array'],
            'ship_except_countries.*' => [Rule::in($codes)],
        ], ['ship_to_countries.required_if' => 'Choose at least one country.']);

        $settings->update([
            'default_country' => $data['default_country'],
            'ship_to' => $data['ship_to'],
            'ship_to_countries' => array_values(array_unique($data['ship_to_countries'] ?? [])),
            'ship_except_countries' => array_values(array_unique($data['ship_except_countries'] ?? [])),
        ]);

        return redirect()->route('admin.settings.edit', ['tab' => 'shipping'])->with('success', 'Shipping locations saved.');
    }

    protected function updateSocial(Request $request): RedirectResponse
    {
        $rules = [];
        foreach (SocialLink::PLATFORMS as $key => $platform) {
            $rules["links.{$key}"] = ['nullable', 'string', 'max:255', 'url:https,http', function ($attr, $value, $fail) use ($platform) {
                $host = strtolower((string) parse_url($value, PHP_URL_HOST));
                $host = preg_replace('/^(www\.|m\.)/', '', $host);
                $valid = collect($platform['hosts'])->contains(fn ($h) => $host === $h || str_ends_with($host, '.'.$h));
                if (! $valid) {
                    $fail("This doesn't look like a {$platform['label']} link (expected ".$platform['hosts'][0].').');
                }
            }];
        }

        $data = $request->validate($rules, ['links.*.url' => 'Enter a full link starting with https://']);

        DB::transaction(function () use ($data) {
            $order = 0;
            foreach (array_keys(SocialLink::PLATFORMS) as $key) {
                $url = trim((string) ($data['links'][$key] ?? ''));
                if ($url === '') {
                    SocialLink::query()->where('platform', $key)->delete();
                } else {
                    SocialLink::query()->updateOrCreate(['platform' => $key], ['url' => $url, 'sort_order' => $order]);
                }
                $order++;
            }
        });

        return redirect()->route('admin.settings.edit', ['tab' => 'social'])->with('success', 'Social links saved.');
    }

    /**
     * Checks new keys for an online gateway (right kind, right mode, accepted by
     * the gateway) and that the chosen mode has keys. Returns the data to save.
     */
    protected function validateGateway(string $id, array $data, BusinessSetting $settings): array
    {
        /** @var Paystack|Flutterwave $gw */
        $gw = Payments::gateway($id);
        $name = $gw->name();
        $data["{$id}_mode"] = $gw->modeFromEnv() ? $settings->{"{$id}_mode"} : ($data["{$id}_mode"] ?? $settings->{"{$id}_mode"} ?? 'test');
        $errors = [];

        foreach (array_keys($gw::MODES) as $mode) {
            $field = "{$id}_{$mode}_secret_key";
            $key = trim((string) ($data[$field] ?? ''));
            if ($key === '' || $gw->keyFromEnv($mode)) {
                unset($data[$field]);

                continue;
            }
            $problem = $gw::keyProblem($key, $mode) ?? $gw->checkKey($key);
            if ($problem) {
                $errors[$field] = $problem;
            }
            $data[$field] = $key;
        }

        // Public keys: shown in the form, so a blank field clears the saved key.
        foreach (array_keys($gw::MODES) as $mode) {
            $field = "{$id}_{$mode}_public_key";
            if (! array_key_exists($field, $data) || $gw->publicKeyFromEnv($mode)) {
                unset($data[$field]);

                continue;
            }
            $key = trim((string) $data[$field]);
            $data[$field] = $key === '' ? null : $key;
            if ($key !== '' && ($problem = $gw::publicKeyProblem($key, $mode))) {
                $errors[$field] = $problem;
            }
        }

        // Flutterwave's webhook secret hash: blank keeps the saved one.
        if ($gw instanceof Flutterwave) {
            $hash = trim((string) ($data['flutterwave_webhook_hash'] ?? ''));
            if ($hash === '' || $gw->webhookHashFromEnv()) {
                unset($data['flutterwave_webhook_hash']);
            } else {
                $data['flutterwave_webhook_hash'] = $hash;
            }
        }

        if ($data["pay_{$id}_enabled"]) {
            $mode = $gw->modeFromEnv() ? $gw->mode($settings) : $data["{$id}_mode"];
            $hasKey = $gw->keyFromEnv($mode) || filled($data["{$id}_{$mode}_secret_key"] ?? null) || $gw->secretKey($settings, $mode);
            if (! $hasKey && ! isset($errors["{$id}_{$mode}_secret_key"])) {
                $errors["{$id}_{$mode}_secret_key"] = $mode === 'live'
                    ? 'Add your live secret key before switching to live mode.'
                    : 'Add your test secret key, or switch to live mode.';
            }
            $hasPublic = $gw->publicKeyFromEnv($mode) || (array_key_exists("{$id}_{$mode}_public_key", $data) ? filled($data["{$id}_{$mode}_public_key"]) : $gw->publicKey($settings, $mode));
            if (! $hasPublic && ! isset($errors["{$id}_{$mode}_public_key"])) {
                $errors["{$id}_{$mode}_public_key"] = 'Add your '.$mode.' public key (it starts with '.$gw::publicKeyPrefix($mode).').';
            }
            if ($gw instanceof Flutterwave && ! $gw->webhookHashFromEnv() && blank($data['flutterwave_webhook_hash'] ?? null) && ! $gw->webhookHash($settings)) {
                $errors['flutterwave_webhook_hash'] = 'Add a webhook secret hash (press Generate), and paste the same one in Flutterwave’s webhook settings.';
            }
            if (! in_array(strtoupper((string) $settings->currency_code), $gw::CURRENCIES, true)) {
                $errors["pay_{$id}_enabled"] = $name.' can’t charge in '.$settings->currency_code.'. Supported: '.implode(', ', $gw::CURRENCIES).'.';
            }
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $data;
    }

    /** Second currency (USD next to NGN): rate, rounding, default and which payments accept it. */
    public function updateMultiCurrency(Request $request): RedirectResponse
    {
        $settings = BusinessSetting::current();
        $flags = ['multi_currency_enabled', 'paystack_second_currency', 'flutterwave_second_currency'];
        $request->merge(collect($flags)->mapWithKeys(fn ($f) => [$f => $request->boolean($f)])->all());
        $quote = Currency::quoteCurrency($settings);

        $data = $request->validate([
            ...array_fill_keys($flags, ['boolean']),
            'currency_rate_mode' => ['required', Rule::in(['auto', 'fixed'])],
            'currency_fixed_rate' => ['nullable', 'required_if:currency_rate_mode,fixed', 'numeric', 'gt:0', 'max:100000000'],
            'currency_markup' => ['nullable', 'numeric', 'min:0', 'max:50'],
            'currency_rounding' => ['required', Rule::in(array_keys(Currency::ROUNDING))],
            'currency_default' => ['required', Rule::in(Currency::DEFAULTS)],
        ], [
            'currency_fixed_rate.required_if' => 'Enter your rate: how many '.$quote.' make 1 USD.',
            'currency_fixed_rate.gt' => 'Enter a rate above 0.',
            'currency_markup.max' => 'Keep the buffer at 50% or less.',
        ]);
        $data['currency_markup'] = $data['currency_markup'] ?? 0;

        // A fixed rate far from the market rate is almost always a typo (1.5 instead of 1,500).
        $market = (float) $settings->currency_auto_rate;
        if ($data['currency_rate_mode'] === 'fixed' && $market > 0 && abs((float) $data['currency_fixed_rate'] - $market) / $market > 0.5) {
            throw ValidationException::withMessages(['currency_fixed_rate' => 'This is very far from today’s market rate (1 USD = '.number_format($market, 2).' '.$quote.'). Check the number: it’s how many '.$quote.' make 1 USD.']);
        }

        $settings->update($data);

        // Switched on with an automatic rate we don't have yet: get one now.
        $message = 'Currency settings saved.';
        if ($settings->multi_currency_enabled && $settings->currency_rate_mode === 'auto' && ! $settings->currency_auto_rate) {
            $result = app(ExchangeRates::class)->refresh($settings);
            if (! $result['ok']) {
                return redirect()->route('admin.settings.edit', ['tab' => 'currency'])
                    ->with('error', 'Saved, but we couldn’t get today’s exchange rate. USD stays hidden from shoppers until there’s a rate: try “Update now” in a minute, or use a fixed rate.');
            }
            $message = 'Currency settings saved. '.$result['message'];
        }

        return redirect()->route('admin.settings.edit', ['tab' => 'currency'])->with('success', $message);
    }

    /** "Update now" (and "Use this rate" after a big jump) for the automatic rate. */
    public function refreshRate(Request $request): RedirectResponse
    {
        $result = app(ExchangeRates::class)->refresh(force: $request->boolean('force'));

        return redirect()->route('admin.settings.edit', ['tab' => 'currency'])->with($result['ok'] ? 'success' : 'error', $result['message']);
    }

    protected function multiCurrencyStatus(Request $request, BusinessSetting $s): array
    {
        $base = Currency::base($s);
        $second = Currency::second($s);
        $quote = Currency::quoteCurrency($s);
        $usdRate = Currency::usdRate($s);
        $gateways = collect(['paystack' => Paystack::class, 'flutterwave' => Flutterwave::class])->map(fn ($class, $id) => [
            'name' => app($class)->name(),
            'enabled' => (bool) $s->{"pay_{$id}_enabled"},
            'ready' => app($class)->ready($s),
            'accepts' => (bool) $s->{"{$id}_second_currency"},
        ]);
        $sample = Product::query()->published()->where('price', '>', 0)->orderByDesc('is_featured')->latest('id')->first(['id', 'name', 'price']);
        $country = Currency::visitorCountry($request);

        return [
            'base' => $base,
            'second' => $second,
            'quote' => $quote,
            'base_symbol' => Currency::format($base, $s)['symbol'] ?: $base,
            'second_symbol' => Currency::format($second, $s)['symbol'] ?: $second,
            'quote_symbol' => Currency::format($quote, $s)['symbol'] ?: $quote,
            'second_decimals' => Currency::decimals($second, $s),
            'enabled' => (bool) $s->multi_currency_enabled,
            'mode' => $s->currency_rate_mode ?: 'auto',
            'fixed_rate' => $s->currency_fixed_rate !== null ? (float) $s->currency_fixed_rate : null,
            'auto_rate' => $s->currency_auto_rate !== null ? (float) $s->currency_auto_rate : null,
            'auto_rate_at' => $s->currency_auto_rate_at?->diffForHumans(),
            'auto_rate_source' => $s->currency_auto_rate_source,
            'stale' => Currency::autoRateStale($s),
            'problem' => $s->currency_rate_problem,
            'markup' => (float) $s->currency_markup,
            'rounding' => $s->currency_rounding ?: 'exact',
            'roundings' => Currency::ROUNDING,
            'default' => $s->currency_default ?: 'base',
            'rate_in_use' => $usdRate,
            'available' => Currency::available($s),
            'shop_enabled' => (bool) $s->shop_enabled,
            'gateways' => $gateways,
            'sample' => $sample ? ['name' => $sample->name, 'price' => (float) $sample->price] : ['name' => 'Example product', 'price' => $base === 'USD' ? 20 : 25000],
            // Whether the visitor's country reaches this server (needed for "auto by country").
            'country' => $country,
            'store_country' => app(Shipping::class)->defaultCountry($s),
        ];
    }

    protected function gatewayStatus(string $id, BusinessSetting $s): array
    {
        /** @var Paystack|Flutterwave $gw */
        $gw = Payments::gateway($id);
        $hint = fn (?string $key) => $key ? substr($key, 0, $gw instanceof Flutterwave ? 13 : 8).'…'.substr($key, -4) : null;

        return [
            'name' => $gw->name(),
            'mode' => $gw->mode($s),
            'mode_from_env' => $gw->modeFromEnv(),
            // Only a hint of each saved secret key, e.g. "sk_live_…a1b2".
            'keys' => collect($gw::MODES)->map(fn ($label, $mode) => [
                'hint' => $hint($gw->secretKey($s, $mode)),
                'from_env' => $gw->keyFromEnv($mode),
                // Public keys are meant to be public, so the full key is shown.
                'public' => $gw->publicKeyFromEnv($mode) ? $gw->publicKey($s, $mode) : $s->{"{$id}_{$mode}_public_key"},
                'public_from_env' => $gw->publicKeyFromEnv($mode),
                'secret_prefix' => $gw::secretKeyPrefix($mode),
                'public_prefix' => $gw::publicKeyPrefix($mode),
            ]),
            'ready' => $gw->ready($s),
            'currency_supported' => in_array(strtoupper((string) $s->currency_code), $gw::CURRENCIES, true),
            'currency' => $s->currency_code,
            'currencies' => $gw::CURRENCIES,
            'webhook_url' => route("payments.{$id}.webhook"),
            // Flutterwave only: whether a webhook secret hash is saved (never the hash itself).
            'webhook_hash_saved' => $gw instanceof Flutterwave ? $gw->webhookHash($s) !== null : null,
            'webhook_hash_from_env' => $gw instanceof Flutterwave ? $gw->webhookHashFromEnv() : null,
        ];
    }

    protected function rules(string $section): array
    {
        $image = ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.config('catalog.max_upload_kb'), 'dimensions:max_width=8000,max_height=8000'];
        $hex = ['required', 'regex:/^#[0-9a-fA-F]{6}$/'];

        return match ($section) {
            'business' => [
                'business_name' => ['required', 'string', 'max:120'],
                'business_description' => ['nullable', 'string', 'max:1000'],
                'email' => ['nullable', 'email', 'max:160'],
                'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+()\-\s.]{5,40}$/'],
                'address' => ['nullable', 'string', 'max:500'],
                'opening_hours' => ['nullable', 'string', 'max:500'],
                'logo' => $image,
                'favicon' => $image,
                'remove_logo' => ['nullable', 'boolean'],
                'remove_favicon' => ['nullable', 'boolean'],
            ],
            'branding' => [
                'primary_color' => $hex,
                'secondary_color' => $hex,
                'accent_color' => $hex,
                'product_card_style' => ['sometimes', 'required', Rule::in(array_keys(BusinessSetting::CARD_STYLES))],
                'product_card_shape' => ['sometimes', 'required', Rule::in(array_keys(BusinessSetting::CARD_SHAPES))],
                'product_card_corners' => ['sometimes', 'required', Rule::in(array_keys(BusinessSetting::CARD_CORNERS))],
                // Any Google Fonts family; the name goes into CSS and a URL, so only letters, digits and spaces.
                'heading_font' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9][A-Za-z0-9 ]{0,59}$/'],
                'body_font' => ['nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9][A-Za-z0-9 ]{0,59}$/'],
                'heading_weight' => ['nullable', 'integer', Rule::in(array_keys(Fonts::HEADING_WEIGHTS))],
                'button_shape' => ['sometimes', 'required', Rule::in(array_keys(Fonts::BUTTON_SHAPES))],
            ],
            'currency' => [
                'currency_code' => ['required', 'string', 'size:3', 'alpha'],
                'currency_symbol' => ['nullable', 'string', 'max:8'],
                'currency_position' => ['required', Rule::in(['before', 'after'])],
                'decimal_places' => ['required', 'integer', 'min:0', 'max:4'],
                'thousands_separator' => ['nullable', 'string', 'max:1', Rule::in([',', '.', ' ', "'", ''])],
                'decimal_separator' => ['required', 'string', Rule::in(['.', ','])],
            ],
            'whatsapp' => [
                'whatsapp_number' => ['nullable', 'string', function ($attr, $value, $fail) {
                    if ($value && ! WhatsApp::isValid($value)) {
                        $fail('Enter the number in international format with the country code, e.g. 2348012345678 (no leading 0).');
                    }
                }],
                'whatsapp_general_message' => ['nullable', 'string', 'max:1000'],
                'whatsapp_product_message' => ['nullable', 'string', 'max:1000'],
                'show_floating_whatsapp' => ['boolean'],
            ],
            'seo' => [
                'seo_title' => ['nullable', 'string', 'max:160'],
                'seo_description' => ['nullable', 'string', 'max:320'],
                'og_image' => $image,
                'remove_og_image' => ['nullable', 'boolean'],
                'search_engines_visible' => ['boolean'],
                'title_separator' => ['required', Rule::in(self::TITLE_SEPARATORS)],
                'twitter_handle' => ['nullable', 'regex:/^[A-Za-z0-9_]{1,15}$/'],
                'robots_extra' => ['nullable', 'string', 'max:2000'],
                ...array_fill_keys(self::VERIFY_FIELDS, ['nullable', 'string', 'max:200', 'regex:/^[A-Za-z0-9_\-=+\/.:]+$/']),
                'custom_meta' => ['array', 'max:30'],
                'custom_meta.*.attribute' => ['required', Rule::in(['name', 'property', 'http-equiv'])],
                'custom_meta.*.key' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9:._\-]+$/'],
                'custom_meta.*.content' => ['nullable', 'string', 'max:500'],
            ],
            'tracking' => [
                ...collect(Tracking::FORMATS)->map(fn ($pattern) => ['nullable', 'string', 'regex:'.$pattern])->all(),
                'track_admins' => ['boolean'],
                'stats_enabled' => ['boolean'],
                'timezone' => ['sometimes', 'required', Rule::in(timezone_identifiers_list())],
            ],
            'launch' => [
                'launch_enabled' => ['boolean'],
                'launch_mode' => ['required', Rule::in(array_keys(\App\Support\LaunchPage::MODES))],
                'launch_heading' => ['nullable', 'string', 'max:120'],
                'launch_message' => ['nullable', 'string', 'max:1000'],
                'launch_at_local' => ['nullable', 'string', 'max:30'],
                'launch_at' => ['nullable', 'date'],
                'launch_countdown' => ['boolean'],
                'launch_auto_open' => ['boolean'],
                'launch_show_contact' => ['boolean'],
                'launch_image' => $image,
                'remove_launch_image' => ['nullable', 'boolean'],
            ],
            'code' => [
                'head_code' => ['nullable', 'string', 'max:50000'],
                'body_code' => ['nullable', 'string', 'max:50000'],
                'footer_code' => ['nullable', 'string', 'max:50000'],
            ],
        };
    }

    /** A new secret preview link for the coming soon page; the old one stops working. */
    public function newLaunchLink(): RedirectResponse
    {
        BusinessSetting::current()->update(['launch_token' => \Illuminate\Support\Str::random(32)]);

        return redirect()->route('admin.settings.edit', ['tab' => 'launch'])->with('success', 'New preview link created. The old link no longer works.');
    }

    /** '<meta name="google-site-verification" content="abc" />' → 'abc'. */
    protected static function verificationCode(mixed $value): ?string
    {
        $value = trim((string) $value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/content\s*=\s*["\']([^"\']+)["\']/i', $value, $m)) {
            return trim($m[1]);
        }

        return trim($value, " \t\n\r\0\x0B\"'");
    }

    protected function messages(): array
    {
        return [
            'heading_font.regex' => 'Type the font name as it appears on Google Fonts, e.g. Cormorant Garamond.',
            'body_font.regex' => 'Type the font name as it appears on Google Fonts, e.g. Lato.',
            'ga4_id.regex' => 'Use your GA4 Measurement ID, e.g. G-ABC123XYZ.',
            'gtm_id.regex' => 'Use your container ID, e.g. GTM-ABC1234.',
            'google_ads_id.regex' => 'Use your Google Ads tag ID, e.g. AW-123456789.',
            'google_ads_purchase_label.regex' => 'Use the label part of the conversion (after the slash), e.g. AbC-D_efG123.',
            'meta_pixel_id.regex' => 'The Meta Pixel ID is a number, e.g. 123456789012345.',
            'tiktok_pixel_id.regex' => 'Use your TikTok Pixel ID, e.g. C4ABCDEFGH1234567890.',
            'twitter_handle.regex' => 'Up to 15 letters, numbers or underscores, e.g. @mystore.',
            'verify_google.regex' => 'Paste the code (or the whole meta tag) from Google Search Console.',
            'custom_meta.*.key.regex' => 'Letters, numbers and : . _ - only.',
            'custom_meta.*.key.required' => 'Enter the tag name.',
            'phone.regex' => 'The phone number may only contain digits, spaces, +, - and brackets.',
            '*.regex' => 'Choose a valid colour.',
            'decimal_separator.in' => 'The decimal separator must be a dot or a comma.',
        ];
    }
}
