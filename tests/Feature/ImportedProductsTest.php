<?php

namespace Tests\Feature;

use App\Models\ConfiguratorProduct;
use App\Models\InstallationZone;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ImportedProductsTest extends TestCase
{
    use RefreshDatabase;

    public function test_new_product_opens_existing_sheet_for_same_aliexpress_link(): void
    {
        $this->app->detectEnvironment(fn () => 'local');
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class);
        $p = ConfiguratorProduct::create(['handle' => 'existing-radio', 'category' => 'screen', 'title' => 'Radio esistente',
            'meta' => ['autogenesi' => ['source_id' => '1005001234567890', 'source_url' => 'https://es.aliexpress.com/item/1005001234567890.html']]]);
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('imported-products.new-from-aliexpress'), ['source_url' => 'https://www.aliexpress.com/item/1005001234567890.html?spm=123'])
            ->assertRedirect(route('imported-products.sheet', $p));
        $this->assertSame(1, ConfiguratorProduct::count());
    }

    public function test_new_product_reports_the_actual_import_error(): void
    {
        $this->app->detectEnvironment(fn () => 'local');
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class);
        $this->mock(\App\Services\AutogenesiApiImport::class)
            ->shouldReceive('importUrl')->once()->andThrow(new \RuntimeException('OpenAI non ha risposto in tempo. Riprova l’importazione.'));

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('imported-products.new-from-aliexpress'), ['source_url' => 'https://es.aliexpress.com/item/1005007712837802.html'])
            ->assertSessionHasErrors(['source_url' => 'OpenAI non ha risposto in tempo. Riprova l’importazione.']);
    }

    public function test_new_product_accepts_manual_vehicle_when_title_does_not_expose_years(): void
    {
        $this->app->detectEnvironment(fn () => 'local');
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class);
        $vehicle = ['brand' => 'NISSAN', 'model' => 'Juke', 'year_from' => 2010, 'year_to' => 2019];
        $this->mock(\App\Services\AutogenesiApiImport::class)->shouldReceive('importUrl')->once()
            ->with(\Mockery::type('int'), 'https://es.aliexpress.com/item/1005012645079689.html', $vehicle)
            ->andThrow(new \RuntimeException('Controllo importazione manuale'));

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('imported-products.new-from-aliexpress'), ['source_url' => 'https://es.aliexpress.com/item/1005012645079689.html', ...$vehicle])
            ->assertSessionHasErrors(['source_url' => 'Controllo importazione manuale']);
    }

    public function test_new_product_identifies_invalid_import_data(): void
    {
        $this->app->detectEnvironment(fn () => 'local');
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class);
        $this->mock(\App\Services\AutogenesiApiImport::class)
            ->shouldReceive('importUrl')->once()->andThrow(\Illuminate\Validation\ValidationException::withMessages([
                'variants.0.selling_price' => 'Prezzo non valido.',
            ]));

        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('imported-products.new-from-aliexpress'), ['source_url' => 'https://es.aliexpress.com/item/1005007712837802.html'])
            ->assertSessionHasErrors(['source_url' => 'Dati del prodotto incompleti (variants.0.selling_price). Riprova o usa l’importazione in AutoGenesi.']);
    }

    public function test_sheet_export_contains_only_selected_product_and_all_its_variants(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $p = ConfiguratorProduct::create(['handle' => 'single-product', 'category' => 'camera', 'title' => 'Dashcam selezionata', 'body_html' => '<p>Descrizione aggiornata</p>']);
        $p->variants()->create(['title' => 'W23S', 'sku' => 'CAM-1', 'price' => 73.66]);
        $p->variants()->create(['title' => 'W25S', 'sku' => 'CAM-2', 'price' => 90]);
        ConfiguratorProduct::create(['handle' => 'excluded-product', 'category' => 'screen', 'title' => 'Non esportare']);
        $url = route('imported-products.sheet.export', $p);
        $this->get($url)->assertRedirect('/login');
        $this->actingAs(User::factory()->create(['is_admin' => false]))->get($url)->assertForbidden();
        $this->actingAs(User::factory()->create(['is_admin' => true]))->get($url)->assertDownload('prodotto-'.$p->id.'-shopify.xlsx');
        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load(\Illuminate\Support\Facades\Storage::disk('local')->path('imported-products/exports/prodotto-'.$p->id.'-shopify.xlsx'));
        $rows = $book->getSheetByName('Products')->toArray();
        $headers = array_shift($rows);
        $rows = array_map(fn ($row) => array_combine($headers, $row), $rows);
        $this->assertSame(['Products'], $book->getSheetNames());
        $this->assertCount(2, $rows);
        $this->assertSame(['single-product', 'single-product'], array_column($rows, 'Handle'));
        $this->assertSame(['CAM-1', 'CAM-2'], array_column($rows, 'Variant SKU'));
        $this->assertSame(['73.66', '90.00'], array_column($rows, 'Variant Price'));
        $this->assertSame([null, null], array_column($rows, 'Variant Inventory Tracker'));
        $this->assertSame(['continue', 'continue'], array_column($rows, 'Variant Inventory Policy'));
        $this->assertSame('<p>Descrizione aggiornata</p>', $rows[0]['Body HTML']);
        $this->assertSame('ARC', $rows[0]['Vendor']);
        $this->assertNull($rows[0]['Category']);
        $this->assertSame('Variantes', $rows[0]['Option1 Name']);
    }

    public function test_sheet_export_distinguishes_variants_with_the_same_name(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $p = ConfiguratorProduct::create(['handle' => 'seat-ateca', 'category' => 'screen', 'title' => 'Radio SEAT Ateca']);
        $p->variants()->create(['title' => '8Core 8GB 128GB', 'sku' => 'AE-6', 'price' => 500]);
        $p->variants()->create(['title' => '8Core 8GB 128GB', 'sku' => 'AE-7', 'price' => 550]);
        $p->variants()->create(['title' => '8Core 8GB 128GB-A', 'sku' => 'AE-8', 'price' => 560]);
        $sheet = \PhpOffice\PhpSpreadsheet\IOFactory::load(app(\App\Services\ImportedProductsExport::class)->writeProduct($p))->getSheetByName('Products');
        $data = $sheet->toArray();
        $headers = array_shift($data);
        $rows = array_map(fn ($row) => array_combine($headers, $row), $data);
        $this->assertSame(['8Core 8GB 128GB-B', '8Core 8GB 128GB-C', '8Core 8GB 128GB-A'], array_column($rows, 'Option1 Value'));
        $this->assertSame(['AE-6', 'AE-7', 'AE-8'], array_column($rows, 'Variant SKU'));
    }

    public function test_existing_product_export_replaces_only_its_variants_and_images(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $p = ConfiguratorProduct::create(['handle' => 'radio-existing', 'category' => 'screen', 'title' => 'Radio',
            'image_url' => 'https://images.example.com/one.jpg',
            'meta' => ['shopify_product_id' => '123', 'gallery_images' => ['https://images.example.com/two.jpg']]]);
        $p->variants()->create(['title' => '4Core', 'sku' => 'ARC-1', 'shopify_variant_id' => '456', 'price' => 299]);
        $p->variants()->create(['title' => '8Core', 'sku' => 'ARC-2', 'shopify_variant_id' => '789', 'price' => 499]);

        $data = \PhpOffice\PhpSpreadsheet\IOFactory::load(app(\App\Services\ImportedProductsExport::class)->writeProduct($p))
            ->getSheetByName('Products')->toArray();
        $headers = array_shift($data);
        $rows = array_map(fn ($row) => array_combine($headers, $row), $data);

        $this->assertSame(['MERGE', 'MERGE'], array_column($rows, 'Command'));
        $this->assertSame(['REPLACE', 'REPLACE'], array_column($rows, 'Variant Command'));
        $this->assertSame(['REPLACE', null], array_column($rows, 'Image Command'));
        $this->assertSame([null, null], array_column($rows, 'Variant ID'));
        $this->assertSame(['ARC-1', 'ARC-2'], array_column($rows, 'Variant SKU'));
        $this->assertSame(['https://images.example.com/one.jpg;https://images.example.com/two.jpg', null], array_column($rows, 'Image Src'));
        $this->assertSame('123', (string) $rows[0]['ID']);
    }

    public function test_export_uses_selected_dashboard_filename_in_images_and_files(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        \Illuminate\Support\Facades\Storage::fake('public');
        $source = 'autogenesi/catalog/catalog-6003/hash.png';
        \Illuminate\Support\Facades\Storage::disk('public')->put($source, 'photo bytes');
        $p = ConfiguratorProduct::create(['handle' => 'radio-navara', 'category' => 'screen', 'title' => 'Radio Navara',
            'image_url' => '/storage/'.$source,
            'meta' => ['product_sheet_images' => [['catalog_url' => '/storage/'.$source, 'dashboard_selected' => true,
                'shopify_file_reference' => 'Navara-A.png']]]]);
        $p->variants()->create(['title' => '4Core 2GB 32GB', 'sku' => 'AE-1', 'price' => 300]);

        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load(app(\App\Services\ImportedProductsExport::class)->writeProduct($p));
        $products = $book->getSheetByName('Products')->toArray();
        $row = array_combine($products[0], $products[1]);
        $files = $book->getSheetByName('Files')->toArray();
        $file = array_combine($files[0], $files[1]);
        $url = config('autogenesi.media_base_url').'/autogenesi/catalog/catalog-6003/Navara-A.png';

        $this->assertSame($url, $row['Image Src']);
        $this->assertSame('["Navara-A.png"]', $row[\App\Services\AutogenesiTemplateExport::DASHBOARD]);
        $this->assertSame('REPLACE', $row['Image Command']);
        $this->assertSame(['File Name' => 'Navara-A.png', 'Command' => 'REPLACE', 'Link' => $url], $file);
        $this->assertSame('photo bytes', \Illuminate\Support\Facades\Storage::disk('public')->get('autogenesi/catalog/catalog-6003/Navara-A.png'));
    }

    public function test_excel_compacts_only_block_whitespace_when_description_exceeds_cell_limit(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $html = str_repeat('<p>Dato tecnico</p>'.str_repeat(' ', 90), 400);
        $p = ConfiguratorProduct::create(['handle' => 'long-html', 'category' => 'screen', 'title' => 'Radio', 'body_html' => $html]);
        $path = app(\App\Services\ImportedProductsExport::class)->writeAllRadios();
        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
        $data = $book->getActiveSheet()->toArray();
        $row = array_combine($data[0], $data[1]);
        $this->assertSame(400, substr_count($row['Body HTML'], '<p>Dato tecnico</p>'));
        $this->assertLessThan(32768, mb_strlen($row['Body HTML']));
        $this->assertSame($html, $p->fresh()->body_html);
    }

    public function test_export_all_radios_ignores_filters_and_uses_current_prices_in_the_existing_template(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        foreach (['a', 'b'] as $handle) {
            $p = ConfiguratorProduct::create(['handle' => $handle, 'category' => 'screen', 'title' => 'Radio '.$handle,
                'body_html' => '<p>Descripción</p>', 'meta' => ['shopify_product_id' => $handle === 'a' ? '123' : '456']]);
            $p->variants()->create(['title' => '8Core 8GB 128GB', 'sku' => $handle.'-8', 'price' => 599]);
            $p->variants()->create(['title' => '4Core 2GB 32GB', 'sku' => $handle.'-2', 'price' => 299]);
        }
        foreach (['camera', 'speaker', 'accessory'] as $category) ConfiguratorProduct::create(['handle' => $category, 'category' => $category, 'title' => 'Other']);
        ConfiguratorProduct::create(['handle' => 'dashcam', 'category' => 'screen', 'title' => 'Camera', 'meta' => ['type' => 'DASHCAM']]);
        $this->actingAs(User::factory()->create(['is_admin' => false]))->get(route('imported-products.export-all-radios'))->assertForbidden();
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get(route('imported-products.export-all-radios', ['category' => 'camera', 'search' => 'nothing', 'date' => '1995-01-01', 'page' => 99]))
            ->assertDownload('tutte-le-radio-shopify.xlsx');
        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load(\Illuminate\Support\Facades\Storage::disk('local')->path('imported-products/exports/tutte-le-radio-shopify.xlsx'));
        $this->assertSame(['Products'], $book->getSheetNames());
        $data = $book->getActiveSheet()->toArray(); $headers = array_shift($data);
        $rows = array_map(fn ($row) => array_combine($headers, $row), $data);
        $this->assertSame(['a', 'a', 'b', 'b'], array_column($rows, 'Handle'));
        $this->assertSame(['299.00', '599.00', '299.00', '599.00'], array_column($rows, 'Variant Price'));
        $this->assertSame(['a-2', 'a-8', 'b-2', 'b-8'], array_column($rows, 'Variant SKU'));
        $this->assertSame('<p>Descripción</p>', $rows[0]['Body HTML']);
        $this->assertNull($rows[1]['Body HTML']);
        $this->assertSame('123', (string) $rows[0]['ID']);
        $this->assertDatabaseCount('configurator_products', 6);
    }

    public function test_export_blue_contains_only_raised_or_manually_updated_radios(): void
    {
        $this->app->detectEnvironment(fn () => 'local');
        \Illuminate\Support\Facades\Storage::fake('local');
        $user = User::factory()->create(['is_admin' => true]);
        $radios = [];
        foreach (['raised', 'manual', 'green', 'yellow', 'red'] as $key) {
            $radios[$key] = ConfiguratorProduct::create(['handle' => $key, 'category' => 'screen', 'title' => 'Radio '.$key]);
            $radios[$key]->variants()->create(['title' => '4Core 2GB 32GB', 'sku' => $key, 'price' => 299]);
        }
        $run = \App\Models\ProductPriceUpdate::create(['user_id' => $user->id, 'status' => 'completed', 'items' => [
            ['id' => $radios['raised']->id, 'status' => 'completed', 'result' => ['variants' => [['id' => $radios['raised']->variants[0]->id, 'status' => 'raised']]]],
            ['id' => $radios['manual']->id, 'status' => 'completed', 'result' => ['variants' => [['id' => $radios['manual']->variants[0]->id, 'status' => 'skipped']]]],
            ['id' => $radios['green']->id, 'status' => 'completed', 'result' => ['variants' => [['status' => 'unchanged']]]],
            ['id' => $radios['yellow']->id, 'status' => 'completed', 'result' => ['variants' => [['status' => 'skipped']]]],
            ['id' => $radios['red']->id, 'status' => 'error'],
        ]]);
        $radios['manual']->variants[0]->update(['meta' => ['source_sku_id' => 'sku-1', 'source_product_id' => 'product-1',
            'supplier_match_manual' => ['matched_at' => $run->created_at->addSecond()->toIso8601String()],
            'price_update' => ['source_sku_id' => 'sku-1', 'source_product_id' => 'product-1']]]);

        $this->actingAs($user)->get(route('imported-products.export-blue', ['date' => '1995-01-01', 'search' => 'none']))
            ->assertDownload('prodotti-blu-shopify.xlsx');
        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load(\Illuminate\Support\Facades\Storage::disk('local')->path('imported-products/exports/prodotti-blu-shopify.xlsx'));
        $rows = $book->getSheetByName('Products')->toArray();
        $headers = array_shift($rows);
        $rows = array_map(fn ($row) => array_combine($headers, $row), $rows);
        $this->assertSame(['raised', 'manual'], array_column($rows, 'Handle'));
    }

    public function test_admin_can_edit_descriptions_without_changing_the_spanish_original(): void
    {
        $product = ConfiguratorProduct::create([
            'handle' => 'description-editor', 'category' => 'accessory', 'title' => 'Adaptador',
            'body_html' => '<p>Descripción original</p>', 'body_html_en' => '<p>English original</p>',
        ]);
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->patch(route('imported-products.description', $product), [
                'body_html_it' => '<p onclick="alert(1)">Nuovo <strong>testo</strong></p><a href="javascript:alert(1)">Link</a>',
                'body_html' => '<p>Changed original</p>',
            ])->assertRedirect()->assertSessionHas('status', 'Descrizione aggiornata.');
        $fresh = $product->fresh();
        $this->assertSame('<p>Descripción original</p>', $fresh->body_html);
        $this->assertSame('<p>English original</p>', $fresh->body_html_en);
        $this->assertStringContainsString('<strong>testo</strong>', $fresh->body_html_it);
        $this->assertStringNotContainsString('onclick', $fresh->body_html_it);
        $this->assertStringNotContainsString('javascript:', $fresh->body_html_it);
        $this->patch(route('imported-products.description', $product), ['body_html_it' => null])->assertRedirect();
        $this->assertNull($product->fresh()->body_html_it);
        $this->get(route('imported-products.index'))->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->where('products.data.0.body_html', '<p>Descripción original</p>')
            ->where('products.data.0.body_html_en', '<p>English original</p>'));
    }

    public function test_description_editor_rejects_invalid_input_and_non_admins(): void
    {
        $product = ConfiguratorProduct::create(['handle' => 'protected-description', 'category' => 'screen', 'title' => 'Radio']);
        $this->actingAs(User::factory()->create(['is_admin' => false]))
            ->patchJson(route('imported-products.description', $product), ['body_html_it' => 'Changed'])->assertForbidden();
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->patch(route('imported-products.description', $product), ['body_html_it' => ['invalid']])
            ->assertRedirect()->assertSessionHasErrors('body_html_it');
    }

    public function test_admin_can_set_variant_prices_and_refresh_the_minimum(): void
    {
        $product = ConfiguratorProduct::create(['handle' => 'prices', 'category' => 'screen', 'title' => 'Radio', 'price_min' => 100]);
        $a = $product->variants()->create(['title' => '2GB', 'price' => 100]);
        $b = $product->variants()->create(['title' => '4GB', 'price' => 200]);
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->patch(route('imported-products.variants', $product), ['variants' => [
                ['id' => $a->id, 'price' => 250.55],
                ['id' => $b->id, 'price' => 150],
            ]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('250.55', $a->fresh()->price);
        $this->assertSame('150.00', $b->fresh()->price);
        $this->assertSame('150.00', $product->fresh()->price_min);
    }

    public function test_variant_prices_reject_foreign_variants_and_invalid_values_atomically(): void
    {
        $product = ConfiguratorProduct::create(['handle' => 'prices', 'category' => 'screen', 'title' => 'Radio', 'price_min' => 100]);
        $a = $product->variants()->create(['title' => '2GB', 'price' => 100]);
        $other = ConfiguratorProduct::create(['handle' => 'other', 'category' => 'screen', 'title' => 'Other']);
        $b = $other->variants()->create(['title' => '4GB', 'price' => 200]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        foreach ([['id' => $b->id, 'price' => 150], ['id' => $a->id, 'price' => -1]] as $bad) {
            $this->patch(route('imported-products.variants', $product), ['variants' => [
                ['id' => $a->id, 'price' => 250], $bad,
            ]])->assertSessionHasErrors();
            $this->assertSame('100.00', $a->fresh()->price);
            $this->assertSame('200.00', $b->fresh()->price);
            $this->assertSame('100.00', $product->fresh()->price_min);
        }
    }

    public function test_non_admin_cannot_change_variant_prices(): void
    {
        $product = ConfiguratorProduct::create(['handle' => 'prices', 'category' => 'screen', 'title' => 'Radio']);
        $variant = $product->variants()->create(['title' => '2GB', 'price' => 100]);
        $this->actingAs(User::factory()->create(['is_admin' => false]))
            ->patch(route('imported-products.variants', $product), ['variants' => [['id' => $variant->id, 'price' => 1]]])
            ->assertForbidden();
        $this->assertSame('100.00', $variant->fresh()->price);
    }

    public function test_admin_can_delete_an_imported_product_and_its_related_records(): void
    {
        $product = ConfiguratorProduct::create([
            'handle' => 'installation-test',
            'category' => 'installation',
            'title' => 'Installazione test',
        ]);
        $variant = $product->variants()->create([
            'title' => 'Default',
            'price' => 99,
        ]);
        $zone = InstallationZone::create([
            'name' => 'Zona test',
            'active' => true,
        ]);
        $zone->products()->create([
            'product_handle' => $product->handle,
        ]);

        $response = $this
            ->actingAs(User::factory()->create(['is_admin' => true]))
            ->delete(route('imported-products.destroy', $product));

        $response
            ->assertRedirect()
            ->assertSessionHas('status', 'Prodotto eliminato.');

        $this->assertModelMissing($product);
        $this->assertDatabaseMissing('configurator_variants', ['id' => $variant->id]);
        $this->assertDatabaseMissing('installation_zone_products', [
            'product_handle' => 'installation-test',
        ]);
    }

    public function test_non_admin_cannot_delete_an_imported_product(): void
    {
        $product = ConfiguratorProduct::create([
            'handle' => 'protected-product',
            'category' => 'screen',
            'title' => 'Prodotto protetto',
        ]);

        $this
            ->actingAs(User::factory()->create(['is_admin' => false]))
            ->delete(route('imported-products.destroy', $product))
            ->assertForbidden();

        $this->assertModelExists($product);
    }
    public function test_admin_can_edit_vehicle_and_multibrand_associations(): void
    {
        $p = ConfiguratorProduct::create(['handle' => 'vehicle-edit', 'category' => 'screen', 'title' => 'Radio', 'brand' => 'KIA', 'model' => 'STONIC', 'year_from' => 2020, 'year_to' => 2020]);
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->patch(route('imported-products.vehicle', $p), ['brand' => ' kia | hyundai ', 'model' => '1:stonic | 2:kona | 1:rio | 1:STONIC', 'year_from' => 2017, 'year_to' => 2026])
            ->assertRedirect()->assertSessionHasNoErrors();
        $fresh = $p->fresh();
        $this->assertSame('KIA | HYUNDAI', $fresh->brand);
        $this->assertSame('1:Stonic | 2:Kona | 1:Rio', $fresh->model);
        $this->assertSame(2026, (int) $fresh->year_to);
        $this->assertSame('Radio', $fresh->title);
        $this->assertSame([
            ['brand' => 'KIA', 'model' => 'Stonic'], ['brand' => 'HYUNDAI', 'model' => 'Kona'], ['brand' => 'KIA', 'model' => 'Rio'],
        ], app(\App\Services\VehicleImageResolver::class)->vehicleEntries($fresh->brand, $fresh->model));
    }

    public function test_vehicle_edit_rejects_invalid_years_and_brand_indices_and_non_admins(): void
    {
        $p = ConfiguratorProduct::create(['handle' => 'vehicle-protected', 'category' => 'screen', 'title' => 'Radio', 'brand' => 'KIA', 'model' => 'STONIC']);
        $data = ['brand' => 'KIA', 'model' => '1:STONIC', 'year_from' => 2020, 'year_to' => 2026];
        $this->actingAs(User::factory()->create(['is_admin' => false]))->patch(route('imported-products.vehicle', $p), $data)->assertForbidden();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->patch(route('imported-products.vehicle', $p), array_replace($data, ['year_to' => 2019]))->assertSessionHasErrors('year_to');
        $this->patch(route('imported-products.vehicle', $p), array_replace($data, ['model' => '2:KONA']))->assertSessionHasErrors('model');
        $this->assertSame('STONIC', $p->fresh()->model);
    }

    public function test_admin_can_choose_change_and_clear_dashboard_from_product_images(): void
    {
        $p = ConfiguratorProduct::create(['handle' => 'dashboard-editor', 'category' => 'screen', 'title' => 'Radio',
            'image_url' => '/storage/main.png', 'meta' => ['din' => '1DIN', 'gallery_images' => ['/storage/main.png', '/storage/dashboard.png']]]);
        $p->variants()->create(['title' => '8GB', 'price' => 200, 'image_url' => '/storage/variant.png']);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->get(route('imported-products.index'))->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->where('products.data.0.dashboard_image_url', null)
            ->where('products.data.0.images', ['/storage/main.png', '/storage/dashboard.png', '/storage/variant.png']));
        $url = route('imported-products.dashboard-image', $p);
        $this->patch($url, ['image_url' => '/storage/dashboard.png'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([['url' => '/storage/dashboard.png', 'variant' => null]], $p->fresh()->meta['original_dashboard_images']);
        $this->assertSame('1DIN', $p->fresh()->meta['din']);
        $this->assertSame('/storage/main.png', $p->fresh()->image_url);
        $this->patch($url, ['image_url' => '/storage/variant.png'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('/storage/variant.png', $p->fresh()->meta['original_dashboard_images'][0]['url']);
        $this->patch($url, ['image_urls' => ['/storage/dashboard.png', '/storage/variant.png']])->assertSessionHasNoErrors();
        $this->assertSame(['/storage/dashboard.png', '/storage/variant.png'], array_column($p->fresh()->meta['original_dashboard_images'], 'url'));
        $this->patch($url, ['image_urls' => ['/storage/main.png', '/storage/foreign.png']])->assertSessionHasErrors('image_urls');
        $this->assertCount(2, $p->fresh()->meta['original_dashboard_images']);
        session()->forget('errors');
        $this->patch($url, ['image_url' => null])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame([], $p->fresh()->meta['original_dashboard_images']);
    }

    public function test_dashboard_selection_rejects_foreign_images_and_non_admins(): void
    {
        $p = ConfiguratorProduct::create(['handle' => 'dashboard-protected', 'category' => 'screen', 'title' => 'Radio', 'image_url' => '/storage/main.png']);
        $url = route('imported-products.dashboard-image', $p);
        $this->actingAs(User::factory()->create(['is_admin' => false]))->patch($url, ['image_url' => '/storage/main.png'])->assertForbidden();
        $this->actingAs(User::factory()->create(['is_admin' => true]))->patch($url, ['image_url' => '/storage/another-product.png'])->assertSessionHasErrors('image_url');
        $this->assertNull($p->fresh()->meta);
    }

    public function test_export_by_import_date_uses_italian_day_and_current_catalog_after_drafts_are_deleted(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $p = ConfiguratorProduct::create(['handle' => 'date-export', 'category' => 'screen', 'title' => 'Radio Kia Stonic', 'body_html' => '<p>Descrizione attuale</p>',
            'brand' => 'KIA', 'model' => '1:STONIC', 'year_from' => 2017, 'year_to' => 2026, 'image_url' => '/storage/autogenesi/catalog/123/main.png',
            'meta' => ['din' => '1DIN', 'original_dashboard_images' => [['url' => '/storage/autogenesi/catalog/123/dashboard.png', 'variant' => null]], 'autogenesi' => ['imported_at' => '2026-11-04T23:30:00+00:00'], 'gallery_images' => ['/storage/autogenesi/catalog/123/main.png', '/storage/autogenesi/catalog/123/dashboard.png']]]);
        $p->variants()->create(['title' => '4GB 64GB', 'option_value' => '4GB 64GB', 'sku' => 'AE-123-1', 'price' => 299]);
        $p->variants()->create(['title' => '8GB 128GB', 'option_value' => '8GB 128GB', 'sku' => 'AE-123-2', 'price' => 399]);
        $p->update(['created_at' => '2025-01-01 12:00:00']);
        ConfiguratorProduct::create(['handle' => 'other-date', 'category' => 'screen', 'title' => 'Other', 'meta' => ['imported_at' => '2026-11-05T23:30:00+00:00']]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->get(route('imported-products.export-shopify', ['date' => '2026-11-05']))->assertDownload('prodotti-importati-2026-11-05-shopify.xlsx');
        $book = \PhpOffice\PhpSpreadsheet\IOFactory::load(\Illuminate\Support\Facades\Storage::disk('local')->path('imported-products/exports/prodotti-importati-2026-11-05-shopify.xlsx'));
        $rows = $book->getSheetByName('Products')->toArray();
        $this->assertSame(['Files', 'Products'], $book->getSheetNames());
        $this->assertSame('Products', $book->getActiveSheet()->getTitle());
        $headers = array_shift($rows);
        $rows = array_map(fn ($row) => array_combine($headers, $row), $rows);
        $this->assertCount(2, $rows);
        $this->assertSame(['date-export', 'date-export'], array_column($rows, 'Handle'));
        $this->assertSame('<p>Descrizione attuale</p>', $rows[0]['Body HTML']);
        $this->assertNull($rows[1]['Body HTML']);
        $this->assertSame(['299.00', '399.00'], array_column($rows, 'Variant Price'));
        $this->assertSame('Stonic', $rows[0][\App\Services\AutogenesiTemplateExport::MODEL]);
        $this->assertSame('["dashboard.png"]', $rows[0][\App\Services\AutogenesiTemplateExport::DASHBOARD]);
        $this->assertNull($rows[1]['Image Src']);
        $this->assertNull($rows[1][\App\Services\AutogenesiTemplateExport::DASHBOARD]);
        $this->assertSame('https://www.autoradioitaliano.it/storage/autogenesi/catalog/123/main.png;https://www.autoradioitaliano.it/storage/autogenesi/catalog/123/dashboard.png', $rows[0]['Image Src']);
        $this->assertNotContains(\App\Services\AutogenesiTemplateExport::SOURCE, $headers);
        $this->assertSame(['Active', 'Active'], array_column($rows, 'Status'));
        $this->assertSame('ARC', $rows[0]['Vendor']);
        $this->assertSame(\App\Services\AutogenesiTemplateExport::RADIO_CATEGORY, $rows[0]['Category']);
        $this->assertSame(['Variantes', 'Variantes'], array_column($rows, 'Option1 Name'));
        foreach (\App\Services\AutogenesiTemplateExport::CHANNELS as $channel => $value) $this->assertSame($value, $rows[0][$channel]);
        $this->assertDatabaseCount('autogenesi_products', 0);
    }

    public function test_date_export_validates_date_empty_results_and_admin_access(): void
    {
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $url = route('imported-products.export-shopify');
        $this->get($url.'?date=2026-02-30')->assertSessionHasErrors('date');
        $this->get($url.'?date=2026-11-05')->assertSessionHasErrors('export_date');
        $this->assertSame([], \Illuminate\Support\Facades\Storage::disk('local')->allFiles());
        $this->actingAs(User::factory()->create(['is_admin' => false]))->get($url.'?date=2026-11-05')->assertForbidden();
    }

    public function test_supplier_link_is_recovered_from_aliexpress_handle_after_excel_import(): void
    {
        ConfiguratorProduct::create(['handle' => 'kia-stonic-ae-1005012798484336', 'category' => 'screen', 'title' => 'Radio', 'meta' => []]);
        ConfiguratorProduct::create(['handle' => 'generic-web-91234', 'category' => 'screen', 'title' => 'Other', 'meta' => ['autogenesi' => ['source_url' => 'https://supplier.example.com/radio']]]);
        ConfiguratorProduct::create(['handle' => 'no-supplier-link', 'category' => 'screen', 'title' => 'No link']);
        $this->actingAs(User::factory()->create(['is_admin' => true]))->get(route('imported-products.index'))
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->where('products.data', function ($rows) {
                $rows = collect($rows)->keyBy('handle');
                return $rows['kia-stonic-ae-1005012798484336']['source_url'] === 'https://es.aliexpress.com/item/1005012798484336.html'
                    && $rows['generic-web-91234']['source_url'] === 'https://supplier.example.com/radio'
                    && $rows['no-supplier-link']['source_url'] === null;
            }));
    }

    public function test_admin_can_edit_spanish_italian_and_english_titles_together(): void
    {
        $p = ConfiguratorProduct::create(['handle' => 'three-languages', 'category' => 'screen', 'title' => 'Título anterior']);
        $this->actingAs(User::factory()->create(['is_admin' => true]))->patch(route('imported-products.titles', $p), [
            'title' => 'Autoradio para Volvo XC40', 'title_it' => 'Autoradio per Volvo XC40', 'title_en' => 'Car radio for Volvo XC40',
        ])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('Autoradio para Volvo XC40', $p->fresh()->title);
        $this->assertSame('Autoradio per Volvo XC40', $p->fresh()->title_it);
        $this->assertSame('Car radio for Volvo XC40', $p->fresh()->title_en);
        $this->patch(route('imported-products.titles', $p), ['title' => '', 'title_it' => '', 'title_en' => ''])->assertSessionHasErrors('title');
        $this->assertSame('Autoradio para Volvo XC40', $p->fresh()->title);
    }

    public function test_import_date_filter_combines_with_search_and_category_using_italian_day(): void
    {
        foreach ([['first', 'screen', 'Radio Kia', '2026-11-05T23:30:00+00:00'], ['second', 'screen', 'Radio Kia', '2026-11-05T10:00:00+00:00'], ['third', 'camera', 'Camera Kia', '2026-11-05T23:30:00+00:00']] as [$handle, $category, $title, $date]) {
            ConfiguratorProduct::create(['handle' => $handle, 'category' => $category, 'title' => $title, 'meta' => ['imported_at' => $date]]);
        }
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->get(route('imported-products.index', ['date' => '2026-11-06', 'category' => 'screen', 'search' => 'Kia']))
            ->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->where('filters.date', '2026-11-06')->has('products.data', 1)->where('products.data.0.handle', 'first')->where('products.total', 1));
        $this->get(route('imported-products.index'))->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page->has('products.data', 3));
        $this->get(route('imported-products.index', ['date' => 'invalid']))->assertSessionHasErrors('date');
    }

}
