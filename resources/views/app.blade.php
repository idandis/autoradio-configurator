<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" @class(['dark' => ($appearance ?? 'system') == 'dark'])>
    <head>
        <!-- Google Tag Manager -->
        <script>
        (function(w,d,s,l,i){
            w[l]=w[l]||[];
            w[l].push({'gtm.start': new Date().getTime(),event:'gtm.js'});
            var f=d.getElementsByTagName(s)[0],
                j=d.createElement(s),
                dl=l!='dataLayer'?'&l='+l:'';
            j.async=true;
            j.src='https://www.googletagmanager.com/gtm.js?id='+i+dl;
            f.parentNode.insertBefore(j,f);
        })(window,document,'script','dataLayer','GTM-WSBZRRQ3');
        </script>
        <!-- End Google Tag Manager -->
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1">
        <meta name="csrf-token" content="{{ csrf_token() }}">
        @if ($preloadHero ?? false)
            <link rel="preload" as="image" href="/images/home-beta/hero-natale.webp" fetchpriority="high">
        @endif
        <link rel="icon" type="image/png" sizes="64x64" href="/favicon-64.png?v=1">

        <title inertia>{{ config('app.name', 'Laravel') }}</title>

        <script>
            (function() {
                const appearance = '{{ $appearance ?? "system" }}';

                if (appearance === 'system') {
                    const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;

                    if (prefersDark) {
                        document.documentElement.classList.add('dark');
                    }
                }
            })();
        </script>

        @routes
        @if (($page['component'] ?? '') === 'ItalianHome' || (in_array($page['component'] ?? '', ['ItalianCheckout/Checkout', 'ItalianCheckout/Payment', 'ItalianCheckout/Confirmation'], true)
            && in_array($page['props']['checkoutLocale'] ?? '', ['en', 'es', 'it'], true)))
            <style>{!! file_get_contents(resource_path('offer-checkout/checkout.css')) !!}</style>
            <script type="module" data-offer-checkout>{!! file_get_contents(resource_path('offer-checkout/checkout.js')) !!}</script>
        @else
            @vite(['resources/css/app.css', 'resources/js/app.js'])
        @endif
        <link rel="stylesheet" href="{{ asset('css/christmas-garland.css') }}?v=2">
        @inertiaHead
    </head>
    <body class="font-sans antialiased">
        <!-- Google Tag Manager (noscript) -->
        <noscript>
            <iframe
                src="https://www.googletagmanager.com/ns.html?id=GTM-WSBZRRQ3"
                height="0"
                width="0"
                style="display:none;visibility:hidden">
            </iframe>
        </noscript>
        <!-- End Google Tag Manager (noscript) -->
        @include('partials.christmas-garland')
        @inertia
    </body>
</html>
