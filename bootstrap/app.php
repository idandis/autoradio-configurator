<?php

$stripeBootstrap = __DIR__.'/../vendor/stripe/stripe-php/init.php';

if (! class_exists(\Stripe\StripeClient::class) && is_file($stripeBootstrap)) {
    require_once $stripeBootstrap;
}

use App\Http\Middleware\BlockOutsideEurope;
use App\Http\Middleware\EnsureUserIsAdmin;
use App\Http\Middleware\HandleAppearance;
use App\Http\Middleware\HandleInertiaRequests;
use App\Http\Middleware\SetLocale;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Middleware\AddLinkHeadersForPreloadedAssets;
use Illuminate\Http\Request;

$cloudflare = require __DIR__.'/../config/cloudflare.php';

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) use ($cloudflare): void {
        $middleware->preventRequestForgery(except: ['stripe/webhook']);
        $middleware->trustProxies(
            at: $cloudflare['proxies'],
            headers: Request::HEADER_X_FORWARDED_FOR
                | Request::HEADER_X_FORWARDED_HOST
                | Request::HEADER_X_FORWARDED_PORT
                | Request::HEADER_X_FORWARDED_PROTO,
        );

        $middleware->alias([
            'admin' => EnsureUserIsAdmin::class,
            'extra-eu' => BlockOutsideEurope::class,
        ]);

        $middleware->web(append: [
            SetLocale::class,
            HandleAppearance::class,
            HandleInertiaRequests::class,
            AddLinkHeadersForPreloadedAssets::class,
            \App\Http\Middleware\ControlProductSheetProcessing::class,
        ]);

        //
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => ($request->is('customers/invoices', 'customers/invoices/preview') && $request->expectsJson())
                || $request->is('api/*', 'autogenesi/variant-price', 'imported-products/price-rules*', 'imported-products/*/sheet/stop-processing', 'autogenesi/*/stop-processing', 'autogenesi/*/description-link', 'imported-products/*/sheet/description-link', 'autogenesi/*/supplier-variants', 'autogenesi/*/supplier-variants/*', 'autogenesi/*/variants/*/supplier-match', 'autogenesi/*/variants/*/reprice', 'imported-products/*/supplier-variants', 'imported-products/*/supplier-variants/*', 'imported-products/*/variants/*/supplier-match', 'dashboard/in-stock', 'dashboard/in-stock/*', 'dashboard/whatsapp/chats', 'dashboard/whatsapp/chats/*', 'dashboard/whatsapp/preview', 'dashboard/whatsapp/preview/photo-email'),
        );
    })->create();
