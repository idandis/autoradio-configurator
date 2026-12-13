<?php

use App\Http\Controllers\Auth\PasswordController;
use App\Http\Controllers\AutogenesiController;
use App\Http\Controllers\BrandsController;
use App\Http\Controllers\ConfigurationStatisticController;
use App\Http\Controllers\ConfigurationStatisticsController;
use App\Http\Controllers\ConfiguratorController;
use App\Http\Controllers\ConfiguratorImportController;
use App\Http\Controllers\ConfiguratorPostalCodeController;
use App\Http\Controllers\CustomersController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\DatabaseMigrationController;
use App\Http\Controllers\DismissPostImportTasksController;
use App\Http\Controllers\ImportedProductsController;
use App\Http\Controllers\InstallationZonesController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\ItalianCheckoutController;
use App\Http\Controllers\ItalianCheckoutMaintenanceController;
use App\Http\Controllers\ItalianOrdersController;
use App\Http\Controllers\ItalianStorePageController;
use App\Http\Controllers\MissingVehicleRequestsController;
use App\Http\Controllers\ModelsController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\QuoteNumberController;
use App\Http\Controllers\Settings\SecurityController;
use App\Http\Controllers\SharedConfigurationController;
use App\Http\Controllers\StockProductsController;
use App\Http\Controllers\StripeWebhookController;
use App\Http\Controllers\VisitorStatisticsController;
use App\Http\Controllers\WhatsAppAssistantController;
use App\Http\Controllers\WhatsAppChatsController;
use Illuminate\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

/*Route::get('/', function () {
    return Inertia::render('Welcome', [
        'canLogin' => Route::has('login'),
        'canRegister' => Route::has('register'),
        'laravelVersion' => Application::VERSION,
        'phpVersion' => PHP_VERSION,
    ]);
});*/

Route::get('/autogenesi/aliexpress/relay', function (Request $request) {
    $headers = ['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer', 'X-Content-Type-Options' => 'nosniff'];
    if (! $request->hasAny(['state', 'code', 'error'])) {
        return response('Ponte AutoGenesi pronto. Avvia l’autorizzazione dal Mac.', 200, $headers);
    }
    $data = $request->only(['state', 'code', 'error']);
    $valid = isset($data['state']) && is_string($data['state']) && preg_match('/^[a-zA-Z0-9]{64}$/D', $data['state']);
    foreach (['code' => 4096, 'error' => 256] as $key => $max) {
        if (isset($data[$key]) && (! is_string($data[$key]) || strlen($data[$key]) > $max)) {
            $valid = false;
        }
    }
    if (! $valid || (empty($data['code']) && empty($data['error']))) {
        return response('Callback non valido. Riavvia l’autorizzazione dal Mac.', 400, $headers);
    }

    return response('', 302, $headers + [
        'Location' => 'http://localhost:8000/autogenesi/aliexpress/callback?'.http_build_query($data, '', '&', PHP_QUERY_RFC3986),
    ]);
})->name('autogenesi.aliexpress.relay');

Route::get('/storage/autogenesi/catalog/{source}/{filename}', function (Request $request, string $source, string $filename) {
    $disk = \Illuminate\Support\Facades\Storage::disk('public');
    $root = realpath($disk->path('autogenesi/catalog'));
    $path = realpath($disk->path('autogenesi/catalog/'.$source.'/'.$filename));
    abort_unless($root && $path && str_starts_with($path, $root.DIRECTORY_SEPARATOR) && is_file($path), 404);
    $info = @getimagesize($path);
    $mime = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'webp' => 'image/webp'][pathinfo($filename, PATHINFO_EXTENSION)] ?? null;
    abort_unless($mime && ($info['mime'] ?? '') === $mime && filesize($path) <= 16 * 1024 * 1024, 404);
    $response = response()->file($path, ['Content-Type' => $mime, 'X-Content-Type-Options' => 'nosniff']);
    $response->setPublic()->setMaxAge(86400)->setEtag(hash_file('sha256', $path));
    $response->isNotModified($request);

    return $response;
})->where(['source' => '(?:[0-9]+|catalog-[0-9]+)', 'filename' => '[\pL\pN._-]+\\.(?:png|jpg|webp)'])->name('autogenesi.public-image');

Route::match(['get', 'post'], '/checkout/italiano/{path?}', function (Request $request, ?string $path = null) {
    $path = strtr($path ?? '', ['preventivo/' => 'quote/', '/conferma' => '/confirmation', '/pagamento' => '/payment']);
    $query = $request->getQueryString();

    return redirect('/checkout'.($path !== '' ? '/'.$path : '').($query ? '?'.$query : ''), 308);
})->where('path', '.*');

Route::prefix('checkout')->name('italian-checkout.')->middleware('throttle:30,1')->group(function () {
    Route::get('/oferta/{variant}', [ItalianCheckoutController::class, 'offer'])->whereNumber('variant')->name('offer');
    Route::post('/', [ItalianCheckoutController::class, 'start'])->name('start');
    Route::get('/quote/{uuid}', [ItalianCheckoutController::class, 'shared'])->whereUuid('uuid')->name('shared');
    Route::get('/{token}', [ItalianCheckoutController::class, 'show'])->whereUuid('token')->name('show');
    Route::post('/{token}', [ItalianCheckoutController::class, 'store'])->whereUuid('token')->name('store');
    Route::get('/{token}/confirmation', [ItalianCheckoutController::class, 'confirmation'])->whereUuid('token')->name('confirmation');
    Route::get('/{token}/payment', [ItalianCheckoutController::class, 'payment'])->whereUuid('token')->name('payment');
    Route::post('/{token}/stripe-session', [ItalianCheckoutController::class, 'stripeSession'])->whereUuid('token')->name('stripe-session');
});

Route::post('/stripe/webhook', StripeWebhookController::class)->name('stripe.webhook');

Route::middleware('extra-eu')->group(function () {
    $italianHome = static function (Request $request) {
        app()->setLocale('it');
        $request->session()->put('locale', 'it');

        return Inertia::render('ItalianHome', [
            'locale' => 'it',
            'homeBeta' => true,
            'stockProducts' => \App\Models\StockProduct::publicProducts(),
        ])->withViewData(['preloadHero' => true]);
    };

    Route::get('/', static function (Request $request) use ($italianHome) {
        $host = trim(explode(',', (string) $request->header('X-Forwarded-Host', $request->getHost()))[0]);
        $host = mb_strtolower((string) preg_replace('/:\d+$/', '', $host));
        if (in_array($host, ['autoradioitaliano.it', 'www.autoradioitaliano.it'], true)
            && ! $request->hasAny(['form', 'c', 'summary'])) {
            return $italianHome($request);
        }

        return app()->call([app(ConfiguratorController::class), '__invoke']);
    })->name('home');
    Route::get('/home-beta', $italianHome)->name('home.beta');
    Route::redirect('/marche', '/configurator?lang=it&mode=specific&pick=brand')->name('store.brands');
    Route::get('/{slug}', ItalianStorePageController::class)
        ->whereIn('slug', ['chi-siamo', 'privacy', 'resi-e-rimborsi', 'termini-del-servizio', 'spedizioni', 'contatti', 'note-legali'])
        ->name('store.page');

    Route::get('/configurator', [ConfiguratorController::class, '__invoke'])->name('configurator.show');
    Route::get('/configurator/catalog/specific-screens', [ConfiguratorController::class, 'specificScreens'])
        ->name('configurator.catalog.specific-screens');
    Route::get('/configurator/catalog/universal-screens', [ConfiguratorController::class, 'universalScreens'])
        ->name('configurator.catalog.universal-screens');
    Route::get('/configurator/catalog/cameras', [ConfiguratorController::class, 'cameras'])
        ->name('configurator.catalog.cameras');
    Route::get('/configurator/catalog/speakers', [ConfiguratorController::class, 'speakers'])
        ->name('configurator.catalog.speakers');
    Route::get('/configurator/catalog/products/{product}', [ConfiguratorController::class, 'productDetails'])
        ->whereNumber('product')
        ->name('configurator.catalog.product-details');
    Route::post('/configurator/missing-vehicle', [ConfiguratorController::class, 'missingVehicle'])->name('configurator.missing-vehicle');
    Route::get('/configurator/postal-code/{postalCode}', ConfiguratorPostalCodeController::class)
        ->where('postalCode', '\\d{5}')
        ->name('configurator.postal-code');
    Route::post('/configurator/quote-number', QuoteNumberController::class)
        ->middleware('throttle:20,1')
        ->name('configurator.quote-number');
    Route::post('/configurator/statistics', [ConfigurationStatisticController::class, 'store'])
        ->middleware('throttle:120,1')
        ->name('configurator.statistics.store');
});

Route::middleware(['auth', 'verified', 'admin'])->group(function () {
    Route::delete('/italian-orders/test-orders', [ItalianOrdersController::class, 'destroyTests'])->name('italian-orders.destroy-tests');
    Route::delete('/italian-orders/{italianOrder}', [ItalianOrdersController::class, 'destroy'])->whereNumber('italianOrder')->name('italian-orders.destroy');
    Route::get('/italian-orders', [ItalianOrdersController::class, 'index'])->name('italian-orders.index');
    Route::get('/italian-orders/{italianOrder}', [ItalianOrdersController::class, 'show'])->whereNumber('italianOrder')->name('italian-orders.show');
    Route::get('/italian-orders/{italianOrder}/purchase-email', [ItalianOrdersController::class, 'purchaseEmail'])->whereNumber('italianOrder')->name('italian-orders.purchase-email');
    Route::post('/italian-orders/{italianOrder}/purchase-email/test', [ItalianOrdersController::class, 'testPurchaseEmail'])->whereNumber('italianOrder')->middleware('throttle:3,10')->name('italian-orders.purchase-email.test');
    Route::post('/italian-orders/{italianOrder}/refund', [ItalianOrdersController::class, 'refund'])->whereNumber('italianOrder')->name('italian-orders.refund');
    Route::post('/italian-orders/{italianOrder}/refunds/sync', [ItalianOrdersController::class, 'syncRefunds'])->whereNumber('italianOrder')->name('italian-orders.refunds-sync');
    Route::post('/italian-orders/{italianOrder}/cancel', [ItalianOrdersController::class, 'cancel'])->whereNumber('italianOrder')->name('italian-orders.cancel');
    Route::patch('/italian-orders/{italianOrder}', [ItalianOrdersController::class, 'update'])->whereNumber('italianOrder')->name('italian-orders.update');
    Route::get('/configuration-statistics', ConfigurationStatisticsController::class)
        ->name('configuration-statistics.index');
    Route::get('/visitor-statistics', VisitorStatisticsController::class)
        ->name('visitor-statistics.index');
    Route::delete('/visitor-statistics/selected', [VisitorStatisticsController::class, 'destroySelected'])
        ->name('visitor-statistics.destroy-selected');
    Route::delete('/visitor-statistics/{visitor}', [VisitorStatisticsController::class, 'destroy'])
        ->whereNumber('visitor')
        ->name('visitor-statistics.destroy');
    Route::get('/configuration-statistics/export/{format}', [ConfigurationStatisticsController::class, 'export'])
        ->whereIn('format', ['csv', 'xlsx', 'pdf'])
        ->name('configuration-statistics.export');
    Route::delete('/configuration-statistics/selected', [ConfigurationStatisticsController::class, 'destroySelected'])
        ->name('configuration-statistics.destroy-selected');
    Route::delete('/configuration-statistics/all', [ConfigurationStatisticsController::class, 'destroyAll'])
        ->name('configuration-statistics.destroy-all');
    Route::delete('/configuration-statistics/{configurationStatistic}', [ConfigurationStatisticsController::class, 'destroy'])
        ->whereNumber('configurationStatistic')
        ->name('configuration-statistics.destroy');
    Route::post('/configurator/shared-configurations', [SharedConfigurationController::class, 'store'])
        ->middleware('throttle:30,1')
        ->name('configurator.shared-configurations.store');
    Route::get('/dashboard', DashboardController::class)->name('dashboard');
    Route::get('/dashboard/whatsapp', [WhatsAppAssistantController::class, 'index'])->name('whatsapp-assistant.index');
    Route::put('/dashboard/whatsapp', [WhatsAppAssistantController::class, 'update'])->name('whatsapp-assistant.update');
    Route::get('/dashboard/whatsapp/chats', [WhatsAppChatsController::class, 'index'])->name('whatsapp-chats.index');
    Route::get('/dashboard/whatsapp/chats/labels', [WhatsAppChatsController::class, 'labels'])->name('whatsapp-chats.labels');
    Route::post('/dashboard/whatsapp/chats/sync', [WhatsAppChatsController::class, 'sync'])->middleware('throttle:60,1')->name('whatsapp-chats.sync');
    Route::delete('/dashboard/whatsapp/chats', [WhatsAppChatsController::class, 'destroyAll'])->name('whatsapp-chats.destroy-all');
    Route::post('/dashboard/whatsapp/chats/{chat}/history', [WhatsAppChatsController::class, 'syncHistory'])->whereNumber('chat')->middleware('throttle:3,1')->name('whatsapp-chats.history');
    Route::post('/dashboard/whatsapp/chats/{chat}/recontact', [WhatsAppChatsController::class, 'recontact'])->whereNumber('chat')->middleware('throttle:5,1')->name('whatsapp-chats.recontact');
    Route::post('/dashboard/whatsapp/chats/{chat}/recontact/rewrite', [WhatsAppChatsController::class, 'rewriteRecontact'])->whereNumber('chat')->middleware('throttle:5,1')->name('whatsapp-chats.recontact-rewrite');
    Route::post('/dashboard/whatsapp/chats/{chat}/recontact/manual', [WhatsAppChatsController::class, 'manualRecontact'])->whereNumber('chat')->middleware('throttle:5,1')->name('whatsapp-chats.recontact-manual');
    Route::post('/dashboard/whatsapp/chats/{chat}/lessons', [WhatsAppChatsController::class, 'saveLesson'])->whereNumber('chat')->name('whatsapp-chats.lessons-save');
    Route::delete('/dashboard/whatsapp/chats/{chat}/lessons/{lesson}', [WhatsAppChatsController::class, 'deleteLesson'])->whereNumber(['chat', 'lesson'])->name('whatsapp-chats.lessons-delete');
    Route::delete('/dashboard/whatsapp/chats/{chat}', [WhatsAppChatsController::class, 'destroy'])->whereNumber('chat')->name('whatsapp-chats.destroy');
    Route::patch('/dashboard/whatsapp/chats/{chat}', [WhatsAppChatsController::class, 'update'])->whereNumber('chat')->name('whatsapp-chats.update');
    Route::get('/dashboard/whatsapp/status', [WhatsAppAssistantController::class, 'status'])->name('whatsapp-assistant.status');
    Route::get('/dashboard/utility', fn () => \Inertia\Inertia::render('Utility', ['local' => app()->environment('local')]))->name('utility.index');
    Route::post('/dashboard/utility/translate-voice', [WhatsAppAssistantController::class, 'translateVoice'])->middleware('throttle:10,1')->name('utility.translate-voice');
    Route::post('/dashboard/whatsapp/preview', [WhatsAppAssistantController::class, 'preview'])->middleware('throttle:10,1')->name('whatsapp-assistant.preview');
    Route::get('/dashboard/whatsapp/quotes/{id}/pdf', [WhatsAppAssistantController::class, 'quotePdf'])->whereUuid('id')->name('whatsapp-assistant.quote-pdf');
    Route::post('/dashboard/whatsapp/preview/photo-email', [WhatsAppAssistantController::class, 'sendPreviewPhotoEmail'])->middleware('throttle:3,1')->name('whatsapp-assistant.preview-photo-email');
    Route::post('/dashboard/whatsapp/preview/reset', [WhatsAppAssistantController::class, 'resetPreview'])->name('whatsapp-assistant.preview-reset');
    Route::post('/dashboard/whatsapp/reset', [WhatsAppAssistantController::class, 'reset'])->name('whatsapp-assistant.reset');
    Route::post('/dashboard/whatsapp/start', [WhatsAppAssistantController::class, 'start'])->middleware('throttle:2,1')->name('whatsapp-assistant.start');
    Route::post('/dashboard/whatsapp/restart', [WhatsAppAssistantController::class, 'restart'])->middleware('throttle:2,1')->name('whatsapp-assistant.restart');
    Route::post('/dashboard/whatsapp/recover-unanswered', [WhatsAppAssistantController::class, 'recoverUnanswered'])->middleware('throttle:2,1')->name('whatsapp-assistant.recover-unanswered');
    Route::get('/dashboard/in-stock', [StockProductsController::class, 'index'])->name('stock-products.index');
    Route::post('/dashboard/in-stock', [StockProductsController::class, 'store'])->name('stock-products.store');
    Route::patch('/dashboard/in-stock/{stockProduct}', [StockProductsController::class, 'update'])->name('stock-products.update');
    Route::delete('/dashboard/in-stock/{stockProduct}', [StockProductsController::class, 'destroy'])->name('stock-products.destroy');
    Route::get('/configurator/catalog/custom-products', [ConfiguratorController::class, 'customProducts'])
        ->name('configurator.catalog.custom-products');
    Route::post('/dashboard/database/migrate', DatabaseMigrationController::class)
        ->middleware('throttle:30,1')
        ->name('dashboard.database.migrate');
    Route::post('/dashboard/checkout-italia/update', ItalianCheckoutMaintenanceController::class)
        ->middleware('throttle:3,10')
        ->name('dashboard.italian-checkout.update');
    Route::post('/dashboard/import-csv', [ConfiguratorImportController::class, 'store'])->name('dashboard.import');
    Route::post('/dashboard/post-import-tasks/dismiss', DismissPostImportTasksController::class)
        ->name('dashboard.post-import-tasks.dismiss');
    Route::get('/brands', BrandsController::class)->name('brands.index');
    Route::get('/models', ModelsController::class)->name('models.index');
    Route::get('/models/edit', [ModelsController::class, 'edit'])->name('models.edit');
    Route::put('/models', [ModelsController::class, 'update'])->name('models.update');
    Route::get('/imported-products', ImportedProductsController::class)->name('imported-products.index');
    Route::post('/imported-products/new-from-aliexpress', [ImportedProductsController::class, 'createFromAliExpress'])->middleware('throttle:autogenesi')->name('imported-products.new-from-aliexpress');
    Route::get('/imported-products/{product}/variant-matcher', [ImportedProductsController::class, 'variantMatcher'])->name('imported-products.variant-matcher');
    Route::post('/imported-products/{product}/find-with-autogenesi', [\App\Http\Controllers\CatalogVariantMatchController::class, 'findWithAutogenesi'])->middleware('throttle:3,1')->name('imported-products.find-with-autogenesi');
    Route::get('/autogenesi', [AutogenesiController::class, 'index'])->name('autogenesi.index');
    Route::get('/autogenesi/{product}/variant-matcher', [\App\Http\Controllers\AutogenesiVariantMatchController::class, 'page'])->whereNumber('product')->name('autogenesi.variant-matcher');
    Route::match(['get', 'post'], '/autogenesi/{product}/supplier-variants', [\App\Http\Controllers\AutogenesiVariantMatchController::class, 'show'])->whereNumber('product')->middleware('throttle:10,1');
    Route::post('/autogenesi/{product}/supplier-variants/{action}', [\App\Http\Controllers\AutogenesiVariantMatchController::class, 'mutate'])->whereNumber('product')->where('action', 'add|add-manual|attempt|recreate|recreate-same|create-version')->middleware('throttle:10,1');
    Route::post('/autogenesi/{product}/variants/{variant}/supplier-match', [\App\Http\Controllers\AutogenesiVariantMatchController::class, 'mutate'])->defaults('action', 'match')->whereNumber(['product', 'variant'])->middleware('throttle:10,1');
    Route::patch('/autogenesi/{product}/variants/{variant}/supplier-match', [\App\Http\Controllers\AutogenesiVariantMatchController::class, 'mutate'])->defaults('action', 'rename')->whereNumber(['product', 'variant']);
    Route::delete('/autogenesi/{product}/variants/{variant}/supplier-match', [\App\Http\Controllers\AutogenesiVariantMatchController::class, 'mutate'])->defaults('action', 'delete')->whereNumber(['product', 'variant']);
    Route::post('/autogenesi/{product}/variants/{variant}/reprice', [\App\Http\Controllers\AutogenesiVariantMatchController::class, 'mutate'])->defaults('action', 'reprice')->whereNumber(['product', 'variant']);
    Route::patch('/autogenesi/{product}/variants', [\App\Http\Controllers\AutogenesiVariantMatchController::class, 'mutate'])->defaults('action', 'price')->whereNumber('product');
    Route::post('/autogenesi/sync-shopify-ids', [AutogenesiController::class, 'syncShopifyIds'])->name('autogenesi.sync-shopify-ids');
    Route::get('/autogenesi/aliexpress/callback', [\App\Http\Controllers\AutogenesiAliExpressController::class, 'callback'])->name('autogenesi.aliexpress.callback');
    Route::get('/autogenesi/aliexpress/status', [\App\Http\Controllers\AutogenesiAliExpressController::class, 'status'])->name('autogenesi.aliexpress.status');
    Route::post('/autogenesi/aliexpress/authorize', [\App\Http\Controllers\AutogenesiAliExpressController::class, 'authorize'])->middleware('throttle:aliexpress-authorization')->name('autogenesi.aliexpress.authorize');
    Route::post('/autogenesi/aliexpress/exchange', [\App\Http\Controllers\AutogenesiAliExpressController::class, 'exchange'])->middleware('throttle:aliexpress-authorization')->name('autogenesi.aliexpress.exchange');
    Route::post('/autogenesi/aliexpress/search', [\App\Http\Controllers\AutogenesiAliExpressController::class, 'search'])->middleware('throttle:10,1')->name('autogenesi.aliexpress.search');
    Route::post('/autogenesi/aliexpress/product', [\App\Http\Controllers\AutogenesiAliExpressController::class, 'product'])->middleware('throttle:10,1')->name('autogenesi.aliexpress.product');
    Route::get('/autogenesi/import-log', [AutogenesiController::class, 'importLog'])->name('autogenesi.import-log');
    Route::get('/autogenesi/chrome-extension', [AutogenesiController::class, 'chromeExtension'])->name('autogenesi.chrome-extension');
    Route::get('/autogenesi/export-all', [AutogenesiController::class, 'exportAll'])->name('autogenesi.export-all');
    Route::post('/autogenesi/import-all-configurator', [AutogenesiController::class, 'importAllConfigurator'])->name('autogenesi.import-all-configurator');
    Route::post('/autogenesi/{product}/import-configurator', [AutogenesiController::class, 'importConfigurator'])->whereNumber('product')->name('autogenesi.import-configurator');
    Route::post('/autogenesi/import-chrome', [AutogenesiController::class, 'importChrome'])->middleware('throttle:autogenesi')->name('autogenesi.import-chrome');
    Route::post('/autogenesi/stop', [AutogenesiController::class, 'stopAll'])->name('autogenesi.stop');
    Route::post('/autogenesi/detect-missing', [AutogenesiController::class, 'detectMissing'])->middleware('throttle:autogenesi')->name('autogenesi.detect-missing');
    Route::post('/autogenesi/search', [AutogenesiController::class, 'search'])->middleware('throttle:autogenesi')->name('autogenesi.search');
    Route::delete('/autogenesi/search', [AutogenesiController::class, 'clearSearch'])->name('autogenesi.clear-search');
    Route::post('/autogenesi/batches', [AutogenesiController::class, 'importList'])->middleware('throttle:autogenesi')->name('autogenesi.import-list');
    Route::post('/autogenesi/browser', [AutogenesiController::class, 'openBrowser'])->name('autogenesi.open-browser');
    Route::delete('/autogenesi/batches/{batch}/items/{item}', [AutogenesiController::class, 'deleteBatchItems'])->whereNumber(['batch', 'item'])->name('autogenesi.delete-batch-item');
    Route::delete('/autogenesi/batches/{batch}/completed', [AutogenesiController::class, 'deleteBatchItems'])->whereNumber('batch')->name('autogenesi.delete-completed-items');
    Route::post('/autogenesi/batches/{batch}/items/{item}/retry', [AutogenesiController::class, 'retryItem'])->whereNumber(['batch', 'item'])->name('autogenesi.retry-item');
    Route::post('/autogenesi/batches/{batch}/retry', [AutogenesiController::class, 'retryList'])->whereNumber('batch')->name('autogenesi.retry-list');
    Route::delete('/autogenesi/{product}', [AutogenesiController::class, 'destroy'])->whereNumber('product')->name('autogenesi.destroy');
    Route::post('/autogenesi/import', [AutogenesiController::class, 'store'])->middleware('throttle:autogenesi')->name('autogenesi.import');
    Route::post('/autogenesi/variant-price', [AutogenesiController::class, 'variantPrice'])->middleware('throttle:60,1')->name('autogenesi.variant-price');
    Route::patch('/autogenesi/{product}', [AutogenesiController::class, 'update'])->whereNumber('product')->name('autogenesi.update');
    Route::post('/autogenesi/{product}/description', [AutogenesiController::class, 'regenerate'])->whereNumber('product')->middleware('throttle:autogenesi')->name('autogenesi.description');
    Route::post('/autogenesi/{product}/variants', [AutogenesiController::class, 'storeVariant'])->whereNumber('product')->name('autogenesi.store-variant');
    Route::delete('/autogenesi/{product}/variants', [AutogenesiController::class, 'destroyVariant'])->whereNumber('product')->name('autogenesi.destroy-variant');
    Route::post('/autogenesi/{product}/dashboard-image', [AutogenesiController::class, 'generateDashboard'])->whereNumber('product')->middleware('throttle:autogenesi')->name('autogenesi.dashboard-image');
    Route::post('/autogenesi/{product}/standard-accessories', [AutogenesiController::class, 'generateStandardAccessories'])->whereNumber('product')->middleware('throttle:autogenesi')->name('autogenesi.standard-accessories');
    Route::patch('/autogenesi/{product}/images/layout', [AutogenesiController::class, 'imageLayout'])->whereNumber('product')->name('autogenesi.image-layout');
    Route::get('/autogenesi/{product}/images/{index}', [AutogenesiController::class, 'image'])->whereNumber(['product', 'index'])->name('autogenesi.image');
    Route::delete('/autogenesi/{product}/images/{index}', [AutogenesiController::class, 'removeImage'])->whereNumber(['product', 'index'])->name('autogenesi.remove-image');
    Route::post('/autogenesi/{product}/images/{index}/ai', [AutogenesiController::class, 'editImage'])->whereNumber(['product', 'index'])->middleware('throttle:autogenesi')->name('autogenesi.edit-image');
    Route::post('/autogenesi/{product}/stop-processing', [AutogenesiController::class, 'stopProcessing'])->whereNumber('product')->name('autogenesi.stop-processing');
    Route::post('/autogenesi/{product}/description-link', [AutogenesiController::class, 'descriptionFromLink'])->whereNumber('product')->middleware('throttle:10,1')->name('autogenesi.description-link');
    Route::post('/autogenesi/{product}/reimport-images', [AutogenesiController::class, 'reimportImages'])->whereNumber('product')->middleware('throttle:10,1')->name('autogenesi.reimport-images');
    Route::post('/autogenesi/{product}/images', [AutogenesiController::class, 'uploadImages'])->whereNumber('product')->name('autogenesi.upload-images');
    Route::post('/autogenesi/{product}/images/{index}/cleanup-text', [AutogenesiController::class, 'cleanupText'])->whereNumber(['product', 'index'])->middleware('throttle:autogenesi')->name('autogenesi.cleanup-text');
    Route::post('/autogenesi/{product}/images/{index}/paint', [AutogenesiController::class, 'paintImage'])->whereNumber(['product', 'index'])->name('autogenesi.paint-image');
    Route::post('/autogenesi/{product}/images/{index}/crop', [AutogenesiController::class, 'cropImage'])->whereNumber(['product', 'index'])->name('autogenesi.crop-image');
    Route::post('/autogenesi/{product}/images/{index}/clean', [AutogenesiController::class, 'cleanupText'])->whereNumber(['product', 'index'])->middleware('throttle:autogenesi')->name('autogenesi.clean-image');
    Route::post('/autogenesi/{product}/images/{index}/clean-ai', [AutogenesiController::class, 'editImage'])->whereNumber(['product', 'index'])->middleware('throttle:autogenesi')->name('autogenesi.clean-ai-image');
    Route::post('/autogenesi/{product}/images/{index}/white', [AutogenesiController::class, 'editImage'])->whereNumber(['product', 'index'])->middleware('throttle:autogenesi')->name('autogenesi.white-image');
    Route::post('/autogenesi/{product}/images/{index}/upscale', [AutogenesiController::class, 'editImage'])->whereNumber(['product', 'index'])->name('autogenesi.upscale-image');
    Route::post('/autogenesi/{product}/images/{index}/restore', [AutogenesiController::class, 'editImage'])->whereNumber(['product', 'index'])->name('autogenesi.restore-image');
    Route::get('/autogenesi/{product}/export', [AutogenesiController::class, 'export'])->whereNumber('product')->name('autogenesi.export');
    Route::get('/customers/invoices', [InvoiceController::class, 'index'])->name('customers.invoices.index');
    Route::post('/customers/invoices/preview', [InvoiceController::class, 'preview'])->middleware('throttle:30,1')->name('customers.invoices.preview');
    Route::post('/customers/invoices', [InvoiceController::class, 'store'])->middleware('throttle:20,1')->name('customers.invoices.store');
    Route::get('/customers/invoices/{invoice}/edit', [InvoiceController::class, 'edit'])->whereNumber('invoice')->name('customers.invoices.edit');
    Route::put('/customers/invoices/{invoice}', [InvoiceController::class, 'update'])->whereNumber('invoice')->name('customers.invoices.update');
    Route::get('/customers/invoices/{invoice}', [InvoiceController::class, 'show'])->whereNumber('invoice')->name('customers.invoices.show');
    Route::delete('/customers/invoices/{invoice}', [InvoiceController::class, 'destroy'])->whereNumber('invoice')->name('customers.invoices.destroy');
    Route::get('/customers', [CustomersController::class, 'index'])->name('customers.index');
    Route::post('/customers/import', [CustomersController::class, 'import'])->name('customers.import');
    Route::post('/customers/import-orders', [CustomersController::class, 'importOrders'])->name('customers.import-orders');
    Route::patch('/customers/column-order', [CustomersController::class, 'updateColumnOrder'])->name('customers.column-order');
    Route::patch('/customers/{customer}/note', [CustomersController::class, 'updateNote'])->name('customers.note');
    Route::post('/customers/{customer}/contacts', [CustomersController::class, 'storeContact'])->name('customers.contacts.store');
    Route::patch('/customers/{customer}/contacts/{contact}', [CustomersController::class, 'updateContact'])->name('customers.contacts.update');
    Route::delete('/customers/{customer}/contacts/{contact}', [CustomersController::class, 'destroyContact'])->name('customers.contacts.destroy');
    Route::patch('/customers/{customer}/attention-color', [CustomersController::class, 'updateAttentionColor'])->name('customers.attention-color');
    Route::post('/customers/{customer}/costs', [CustomersController::class, 'storeCost'])->name('customers.costs.store');
    Route::patch('/customers/{customer}/costs/{cost}', [CustomersController::class, 'updateCost'])->name('customers.costs.update');
    Route::delete('/customers/{customer}/costs/{cost}', [CustomersController::class, 'destroyCost'])->name('customers.costs.destroy');
    Route::post('/customers/{customer}/supplier-refunds', [CustomersController::class, 'storeSupplierRefund'])->name('customers.supplier-refunds.store');
    Route::patch('/customers/{customer}/supplier-refunds/{supplierRefund}', [CustomersController::class, 'updateSupplierRefund'])->name('customers.supplier-refunds.update');
    Route::delete('/customers/{customer}/supplier-refunds/{supplierRefund}', [CustomersController::class, 'destroySupplierRefund'])->name('customers.supplier-refunds.destroy');
    Route::get('/missing-vehicle-requests', MissingVehicleRequestsController::class)->name('missing-vehicle-requests.index');
    Route::get('/missing-vehicle-requests/{missingVehicleRequest}/photo', [MissingVehicleRequestsController::class, 'photo'])->name('missing-vehicle-requests.photo');
    Route::delete('/missing-vehicle-requests/{missingVehicleRequest}', [MissingVehicleRequestsController::class, 'destroy'])->name('missing-vehicle-requests.destroy');
    Route::get('/imported-products/export-shopify', [ImportedProductsController::class, 'exportShopify'])->name('imported-products.export-shopify');
    Route::get('/imported-products/export-all-radios', [ImportedProductsController::class, 'exportAllRadios'])->name('imported-products.export-all-radios');
    Route::get('/imported-products/export-blue', [ImportedProductsController::class, 'exportBlue'])->name('imported-products.export-blue');
    Route::get('/imported-products/{product}/supplier-variants', [\App\Http\Controllers\CatalogVariantMatchController::class, 'show'])->middleware('throttle:10,1')->name('supplier-variants.show');
    Route::post('/imported-products/{product}/supplier-variants', [\App\Http\Controllers\CatalogVariantMatchController::class, 'show'])->middleware('throttle:10,1')->name('supplier-variants.preview');
    Route::post('/imported-products/{product}/supplier-variants/add', [\App\Http\Controllers\CatalogVariantMatchController::class, 'create'])->middleware('throttle:10,1')->name('supplier-variants.create');
    Route::post('/imported-products/{product}/supplier-variants/add-manual', [\App\Http\Controllers\CatalogVariantMatchController::class, 'createManual'])->name('supplier-variants.create-manual');
    Route::post('/imported-products/{product}/supplier-variants/create-version', [\App\Http\Controllers\CatalogVariantMatchController::class, 'createVersion'])->name('supplier-variants.create-version');
    Route::post('/imported-products/{product}/supplier-variants/attempt', [\App\Http\Controllers\CatalogVariantMatchController::class, 'attempt'])->middleware('throttle:10,1')->name('supplier-variants.attempt');
    Route::post('/imported-products/{product}/supplier-variants/recreate', [\App\Http\Controllers\CatalogVariantMatchController::class, 'recreate'])->middleware('throttle:10,1')->name('supplier-variants.recreate');
    Route::post('/imported-products/{product}/supplier-variants/recreate-same', [\App\Http\Controllers\CatalogVariantMatchController::class, 'recreateSame'])->middleware('throttle:10,1')->name('supplier-variants.recreate-same');
    Route::post('/imported-products/{product}/variants/{variant}/supplier-match', [\App\Http\Controllers\CatalogVariantMatchController::class, 'store'])->middleware('throttle:10,1')->name('supplier-variants.match');
    Route::post('/imported-products/{product}/variants/{variant}/reprice', [\App\Http\Controllers\CatalogVariantMatchController::class, 'reprice'])->name('supplier-variants.reprice');
    Route::delete('/imported-products/{product}/variants/{variant}/supplier-match', [\App\Http\Controllers\CatalogVariantMatchController::class, 'destroy'])->name('supplier-variants.destroy');
    Route::patch('/imported-products/{product}/variants/{variant}/supplier-match', [\App\Http\Controllers\CatalogVariantMatchController::class, 'rename'])->name('supplier-variants.rename');
    Route::post('/imported-products/recover-dsers', [ImportedProductsController::class, 'recoverDsers'])->middleware('throttle:10,1')->name('imported-products.recover-dsers');
    Route::post('/imported-products/price-update', [\App\Http\Controllers\CatalogPriceUpdateController::class, 'start'])->middleware('throttle:3,1')->name('price-update.start');
    Route::get('/imported-products/price-rules', [\App\Http\Controllers\AutogenesiPriceRulesController::class, 'show'])->name('price-rules.show');
    Route::post('/imported-products/price-rules', [\App\Http\Controllers\AutogenesiPriceRulesController::class, 'save'])->name('price-rules.save');
    Route::post('/imported-products/price-rules/preview', [\App\Http\Controllers\AutogenesiPriceRulesController::class, 'preview'])->name('price-rules.preview');
    Route::post('/imported-products/price-update/{run}/stop', [\App\Http\Controllers\CatalogPriceUpdateController::class, 'stop'])->name('price-update.stop');
    Route::post('/imported-products/price-update/{run}/reset', [\App\Http\Controllers\CatalogPriceUpdateController::class, 'reset'])->name('price-update.reset');
    Route::post('/imported-products/price-update/{run}/resume', [\App\Http\Controllers\CatalogPriceUpdateController::class, 'resume'])->middleware('throttle:3,1')->name('price-update.resume');
    Route::get('/imported-products/{product}/sheet', [\App\Http\Controllers\CatalogProductSheetController::class, 'show'])->whereNumber('product')->name('imported-products.sheet');
    Route::get('/imported-products/{product}/sheet/export', [\App\Http\Controllers\CatalogProductSheetController::class, 'export'])->whereNumber('product')->name('imported-products.sheet.export');
    foreach ([
        ['post', '/stop-processing', 'stop-processing'], ['post', '/description-link', 'description-link'], ['post', '/reimport-images', 'reimport-images'], ['patch', '', 'update'], ['post', '/variants', 'store-variant'], ['delete', '/variants', 'destroy-variant'],
        ['post', '/dashboard-image', 'dashboard-image'], ['post', '/standard-accessories', 'standard-accessories'], ['patch', '/images/layout', 'image-layout'], ['post', '/images', 'upload-images'],
        ['get', '/images/{index}', 'image'], ['delete', '/images/{index}', 'remove-image'],
        ['post', '/images/{index}/ai', 'edit-image'], ['post', '/images/{index}/white', 'white-image'], ['post', '/images/{index}/upscale', 'upscale-image'], ['post', '/images/{index}/clean-ai', 'clean-ai-image'], ['post', '/images/{index}/restore', 'restore-image'],
        ['post', '/images/{index}/paint', 'paint-image'], ['post', '/images/{index}/crop', 'crop-image'],
        ['post', '/images/{index}/cleanup-text', 'cleanup-text'], ['post', '/images/{index}/clean', 'clean-image'],
    ] as [$verb, $path, $name]) {
        $sheetRoute = Route::$verb('/imported-products/{product}/sheet'.$path, [\App\Http\Controllers\CatalogProductSheetController::class, 'action'])->whereNumber(['product', 'index'])->name('imported-products.sheet.'.$name);
        if (in_array($name, ['reimport-images', 'description-link', 'clean-ai-image'], true)) $sheetRoute->middleware('throttle:10,1');
    }
    Route::patch('/imported-products/{product}/price', [ImportedProductsController::class, 'updatePrice'])->name('imported-products.price');
    Route::patch('/imported-products/{product}/variants', [ImportedProductsController::class, 'updateVariants'])->name('imported-products.variants');
    Route::patch('/imported-products/{product}/description', [ImportedProductsController::class, 'updateDescription'])->name('imported-products.description');
    Route::patch('/imported-products/{product}/dashboard-image', [ImportedProductsController::class, 'updateDashboard'])->name('imported-products.dashboard-image');
    Route::patch('/imported-products/{product}/vehicle', [ImportedProductsController::class, 'updateVehicle'])->name('imported-products.vehicle');
    Route::patch('/imported-products/{product}/titles', [ImportedProductsController::class, 'updateTitles'])->name('imported-products.titles');
    Route::delete('/imported-products/{product}', [ImportedProductsController::class, 'destroy'])->name('imported-products.destroy');
    Route::get('/installation-zones', [InstallationZonesController::class, 'index'])->name('installation-zones.index');
    Route::post('/installation-zones', [InstallationZonesController::class, 'store'])->name('installation-zones.store');
    Route::put('/installation-zones/{installationZone}', [InstallationZonesController::class, 'update'])->name('installation-zones.update');
    Route::delete('/installation-zones/{installationZone}', [InstallationZonesController::class, 'destroy'])->name('installation-zones.destroy');
    Route::post('/installation-zones/{installationZone}/postal-codes', [InstallationZonesController::class, 'storePostalCode'])->name('installation-zones.postal-codes.store');
    Route::put('/installation-zones/{installationZone}/postal-codes/{postalCode}', [InstallationZonesController::class, 'updatePostalCode'])->name('installation-zones.postal-codes.update');
    Route::delete('/installation-zones/{installationZone}/postal-codes/{postalCode}', [InstallationZonesController::class, 'destroyPostalCode'])->name('installation-zones.postal-codes.destroy');
    Route::post('/installation-zones/{installationZone}/services', [InstallationZonesController::class, 'storeService'])->name('installation-zones.services.store');
    Route::put('/installation-zones/{installationZone}/services/{service}', [InstallationZonesController::class, 'updateService'])->name('installation-zones.services.update');
    Route::delete('/installation-zones/{installationZone}/services/{service}', [InstallationZonesController::class, 'destroyService'])->name('installation-zones.services.destroy');
});

Route::middleware('auth')->group(function () {
    Route::redirect('/settings', '/settings/profile');
    Route::get('/settings/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/settings/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/settings/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
    Route::get('/settings/security', [SecurityController::class, 'edit'])->name('security.edit');
    Route::put('/settings/password', [PasswordController::class, 'update'])->name('settings.password.update');
    Route::get('/settings/appearance', fn () => Inertia::render('settings/Appearance'))->name('appearance.edit');
});

require __DIR__.'/auth.php';
