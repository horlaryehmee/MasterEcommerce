<?php

use App\Http\Middleware\HandleInertiaRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Foundation\Http\Middleware\TrimStrings;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

// Fresh upload, first visit: create .env (new APP_KEY) so the setup wizard at /install can run.
if (PHP_SAPI !== 'cli' && ! is_file(dirname(__DIR__).'/.env')) {
    \App\Support\Installer::prepareEnv(dirname(__DIR__));
}

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Not installed yet → everything goes to the setup wizard (/install).
        $middleware->prepend(\App\Http\Middleware\EnsureInstalled::class);
        // Store set up on https:// → always use it (the login cookie is HTTPS-only).
        // Appended so it runs after TrustProxies: behind a proxy, https must be recognised first.
        $middleware->append(\App\Http\Middleware\RedirectToHttps::class);

        // Which proxies/headers to believe: see App\Http\Middleware\TrustProxies (TRUSTED_PROXIES in .env).
        $middleware->replace(\Illuminate\Http\Middleware\TrustProxies::class, \App\Http\Middleware\TrustProxies::class);

        // Global (runs before routing), so redirects also work for URLs that no longer exist.
        $middleware->append(\App\Http\Middleware\HandleRedirects::class);

        // CSRF cookie named after this app, so another site's domain-wide "XSRF-TOKEN" can't break it.
        $middleware->web(replace: [
            \Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class => \App\Http\Middleware\ValidateCsrfToken::class,
            // Only real pages count as "the previous page" (never /sw.js, downloads, JSON…).
            \Illuminate\Session\Middleware\StartSession::class => \App\Http\Middleware\StartSession::class,
        ]);
        $middleware->web(append: [
            \App\Http\Middleware\SecurityHeaders::class,
            // Coming soon / maintenance page for visitors (Website Settings → Coming soon & maintenance).
            \App\Http\Middleware\ShowLaunchPage::class,
            \App\Http\Middleware\TemplatePreview::class,
            // The shopper's currency (NGN / USD) for storefront pages; the store currency elsewhere.
            \App\Http\Middleware\SetCurrency::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
        ]);

        // During an update the site is in maintenance mode; the admin's update page,
        // its steps and login must keep working so the update can finish.
        $middleware->preventRequestsDuringMaintenance(except: ['admin/updates', 'admin/updates/*', 'admin/login']);

        $middleware->alias(['shop' =>\App\Http\Middleware\EnsureShopEnabled::class]);

        // The CSRF-protected stats beacon uses a JavaScript-readable visitor cookie.
        // Paystack's webhook is authenticated by its HMAC signature (PaystackController::webhook),
        // Flutterwave's by its secret hash (FlutterwaveController::webhook).
        $middleware->validateCsrfTokens(except: ['payments/paystack/webhook', 'payments/flutterwave/webhook']);
        $middleware->encryptCookies(except: ['nx_vid']);

        // A space is a valid thousands separator, so don't trim these fields.
        TrimStrings::except(['thousands_separator', 'decimal_separator', 'password', 'password_confirmation', 'current_password']);

        $middleware->redirectGuestsTo(fn () => route('admin.login'));
        $middleware->redirectUsersTo(fn () => route('admin.dashboard'));
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Never put secrets back into the session when a form has errors.
        $exceptions->dontFlash(['current_password', 'password', 'password_confirmation', 'mail_password', 'paystack_secret_key', 'paystack_test_secret_key', 'paystack_live_secret_key', 'flutterwave_test_secret_key', 'flutterwave_live_secret_key', 'flutterwave_webhook_hash', 'token', 'setup_token', 'code']);

        // Friendly, branded error pages (the debug page is still shown locally for 500s).
        $exceptions->respond(function (Response $response, Throwable $e, Request $request) {
            // Before installation there is no database for the branded error page.
            if (! is_file(base_path(\App\Support\Installer::LOCK)) && ! app()->runningUnitTests()) {
                return $response;
            }
            $status = $response->getStatusCode();
            $friendly = in_array($status, [403, 404, 405, 419, 429, 503], true)
                || ($status === 500 && ! config('app.debug'));

            if (! $friendly || $request->expectsJson() && ! $request->header('X-Inertia')) {
                return $response;
            }

            if ($status === 419) {
                // 303 for PUT/PATCH/DELETE/POST: browsers repeat a 302 with the same method (PUT on a
                // GET-only page = "405 Method Not Allowed"). This runs before HandleInertiaRequests,
                // which would otherwise make that conversion.
                return back()->with('error', 'Your session expired. Please try again.')
                    ->setStatusCode($request->isMethod('GET') ? 302 : 303);
            }

            return Inertia::render('Error', ['status' => $status])
                ->toResponse($request)
                ->setStatusCode($status);
        });
    })->create();
