<?php

namespace Tests\Feature;

use App\Http\Middleware\BlockOutsideEurope;
use App\Models\ConfiguratorProduct;
use App\Models\StockProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StockProductsTest extends TestCase
{
    use RefreshDatabase;

    private function product(string $handle = 'radio-stock'): ConfiguratorProduct
    {
        return ConfiguratorProduct::create([
            'handle' => $handle, 'category' => 'screen', 'title' => 'Radio española',
            'title_it' => 'Autoradio italiana', 'price_min' => 199, 'image_url' => '/images/logo-it.png',
        ]);
    }

    public function test_offer_targets_one_variant_and_survives_catalog_reimport(): void
    {
        $product = $this->product();
        $v = $product->variants()->create(['title' => '8GB', 'sku' => 'RADIO-8GB', 'price' => 399]);
        $other = $this->product('other')->variants()->create(['title' => '4GB', 'price' => 199]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->postJson(route('stock-products.store'), [
            'product_handle' => $product->handle, 'quantity' => 2, 'discount_percent' => 30, 'discount_variant_id' => $v->id,
        ])->assertOk();
        $stock = StockProduct::firstOrFail();
        $this->assertSame($v->id, StockProduct::publicProducts()->first()['discountVariantId']);
        $this->assertSame(10000, StockProduct::publicProducts()->first()['christmasDiscountCents']);
        $this->assertSame(399.0, StockProduct::publicProducts()->first()['price']);
        $this->patchJson(route('stock-products.update', $stock), ['discount_variant_id' => $other->id])->assertUnprocessable();
        $v->delete();
        $this->assertSame(-1, StockProduct::publicProducts()->first()['discountVariantId']);
        $v = $product->variants()->create(['title' => '8GB nuova', 'sku' => 'RADIO-8GB', 'price' => 429]);
        $this->assertSame($v->id, StockProduct::publicProducts()->first()['discountVariantId']);
        $this->getJson(route('stock-products.index'))->assertJsonPath('stock.0.discountVariantId', $v->id);
        $this->withoutMiddleware(BlockOutsideEurope::class)->get('/configurator?lang=it&stock='.$product->id)
            ->assertInertia(fn (Assert $page) => $page->where('stockSelection.variantId', $v->id)
                ->where('promotionProducts.0.discountVariantId', $v->id));
        $this->patchJson(route('stock-products.update', $stock), ['discount_variant_id' => null])->assertOk();
        $this->assertNull($stock->fresh()->discount_variant_key);
    }

    public function test_discount_save_upgrades_existing_stock_table(): void
    {
        $product = $this->product();
        $stock = StockProduct::create(['product_handle' => $product->handle, 'quantity' => 2]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        foreach (['update', 'store'] as $action) {
            \Illuminate\Support\Facades\Schema::table('stock_products', fn ($table) => $table->dropColumn('discount_percent'));
            if ($action === 'update') {
                $this->patchJson(route('stock-products.update', $stock), ['discount_percent' => 30])->assertOk();
            } else {
                $this->postJson(route('stock-products.store'), [
                    'product_handle' => $product->handle, 'quantity' => 2, 'discount_percent' => 30,
                ])->assertOk();
            }
            $this->assertSame(30, $stock->fresh()->discount_percent);
            $this->assertSame(2, $stock->fresh()->quantity);
        }
    }

    public function test_discount_is_saved_exposed_and_preserved_when_quantity_changes(): void
    {
        $product = $this->product();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->postJson(route('stock-products.store'), [
            'product_handle' => $product->handle, 'quantity' => 2, 'discount_percent' => 30,
        ])->assertOk();
        $stock = StockProduct::firstOrFail();
        $this->getJson(route('stock-products.index'))->assertJsonPath('stock.0.discountPercent', 30);
        $this->assertSame(30, StockProduct::publicProducts()->first()['discountPercent']);
        $this->patchJson(route('stock-products.update', $stock), ['quantity' => 3])->assertOk();
        $this->assertSame(30, $stock->fresh()->discount_percent);
        $this->patchJson(route('stock-products.update', $stock), ['discount_percent' => 40])->assertOk();
        $this->assertSame(3, $stock->fresh()->quantity);
        $this->assertSame(40, StockProduct::publicProducts()->first()['discountPercent']);
        foreach ([-1, 101, 2.5, null] as $discount) {
            $this->patchJson(route('stock-products.update', $stock), ['discount_percent' => $discount])
                ->assertUnprocessable()->assertJsonValidationErrors('discount_percent');
        }
        $this->postJson(route('stock-products.store'), ['product_handle' => $product->handle, 'quantity' => 1])->assertOk();
        $this->assertSame(40, $stock->fresh()->discount_percent);
        $this->patchJson(route('stock-products.update', $stock), ['discount_percent' => 0])->assertOk();
        $this->assertSame(0, StockProduct::publicProducts()->first()['discountPercent']);
        $this->assertSame(199.0, StockProduct::publicProducts()->first()['price']);
    }

    public function test_italian_domain_opens_home_and_preserves_configurator_and_contact_links(): void
    {
        $this->withoutMiddleware(BlockOutsideEurope::class);
        foreach (['autoradioitaliano.it', 'www.autoradioitaliano.it'] as $host) {
            $this->get('https://'.$host.'/')->assertInertia(fn (Assert $page) => $page
                ->component('ItalianHome')->where('homeBeta', true)->where('locale', 'it')
                ->missing('vehicleCompatibility')->missing('vehicleImageMappings')->missing('installationZones')->missing('translations'))
                ->assertSee('<link rel="preload" as="image" href="/images/home-beta/hero-natale.webp" fetchpriority="high">', false);
            $this->get('https://'.$host.'/configurator')->assertInertia(fn (Assert $page) => $page->missing('homeBeta'));
            $this->get('https://'.$host.'/?form=autoradio')->assertInertia(fn (Assert $page) => $page->missing('homeBeta'));
        }
        $this->get('https://www.autoradiocanario.com/')->assertInertia(fn (Assert $page) => $page->missing('homeBeta'));
    }

    public function test_first_stock_save_initializes_the_missing_table(): void
    {
        $product = $this->product();
        \Illuminate\Support\Facades\Schema::drop('stock_products');
        \Illuminate\Support\Facades\DB::table('migrations')
            ->where('migration', '2026_10_10_120000_create_stock_products_table')->delete();
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->getJson(route('stock-products.index'))->assertOk()
            ->assertJsonPath('ready', false)->assertJsonPath('products.0.handle', $product->handle);
        $this->postJson(route('stock-products.store'), ['product_handle' => $product->handle, 'quantity' => 2])
            ->assertOk()->assertJsonPath('saved', true);
        $this->assertDatabaseHas('stock_products', ['product_handle' => $product->handle, 'quantity' => 2]);
        $this->getJson(route('stock-products.index'))->assertJsonPath('ready', true);
    }

    public function test_stock_link_opens_catalog_with_database_vehicle_and_all_variants(): void
    {
        $this->withoutMiddleware(BlockOutsideEurope::class);
        $product = $this->product();
        $product->update(['brand' => 'DODGE | CHRYSLER', 'model' => '1:Grand Caravan | 2:Town & Country', 'year_from' => 2011, 'year_to' => 2020]);
        $variant = $product->variants()->create(['title' => '4GB 64GB', 'option_value' => '4GB 64GB', 'price' => 199]);
        StockProduct::create(['product_handle' => $product->handle, 'quantity' => 1]);
        $this->get('/configurator?lang=it&stock='.$product->id)->assertInertia(fn (Assert $page) => $page
            ->component('Configurator')->where('stockSelection.brand', 'DODGE')
            ->where('stockSelection.model', 'Grand Caravan')->where('stockSelection.year', 2020)
            ->where('stockSelection.mode', 'specific')->where('vehicles.0.id', $product->id)
            ->where('vehicles.0.variants.0.id', $variant->id)->where('stockSelection.variantId', $variant->id)->missing('homeBeta'));
        StockProduct::query()->update(['quantity' => 0]);
        $this->get('/configurator?stock='.$product->id)->assertNotFound();
    }

    public function test_stock_prefers_the_first_eight_core_variant_over_cheaper_four_core_variants(): void
    {
        $this->withoutMiddleware(BlockOutsideEurope::class);
        $product = $this->product();
        $product->variants()->create(['title' => '4 core 2GB 32GB', 'option_value' => '4 core 2GB 32GB', 'price' => 100]);
        $eight = $product->variants()->create(['title' => '8-Core 4GB 64GB', 'option_value' => '8-Core 4GB 64GB', 'price' => 200]);
        $product->variants()->create(['title' => '8 core 8GB 128GB', 'option_value' => '8 core 8GB 128GB', 'price' => 300]);
        StockProduct::create(['product_handle' => $product->handle, 'quantity' => 1]);
        $this->get('/configurator?stock='.$product->id)->assertInertia(fn (Assert $page) => $page
            ->where('stockSelection.variantId', $eight->id));
    }

    public function test_admin_can_select_update_and_remove_existing_stock_products(): void
    {
        $product = $this->product();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        $this->postJson(route('stock-products.store'), ['product_handle' => $product->handle, 'quantity' => 3])->assertOk();
        $this->postJson(route('stock-products.store'), ['product_handle' => $product->handle, 'quantity' => 2])->assertOk();
        $this->assertSame(1, StockProduct::count());
        $stock = StockProduct::firstOrFail();
        $this->getJson(route('stock-products.index'))->assertJsonPath('stock.0.quantity', 2);
        $this->patchJson(route('stock-products.update', $stock), ['quantity' => 0])->assertOk();
        $this->assertCount(0, StockProduct::publicProducts());
        $this->deleteJson(route('stock-products.destroy', $stock))->assertOk();
        $this->assertModelMissing($stock);
        $this->assertModelExists($product);
    }

    public function test_stock_endpoints_are_admin_only(): void
    {
        $product = $this->product();
        $stock = StockProduct::create(['product_handle' => $product->handle, 'quantity' => 1]);
        $this->getJson(route('stock-products.index'))->assertUnauthorized();
        $this->actingAs(User::factory()->create(['is_admin' => false]));
        $this->getJson(route('stock-products.index'))->assertForbidden();
        $this->postJson(route('stock-products.store'), ['product_handle' => $product->handle, 'quantity' => 2])->assertForbidden();
        $this->patchJson(route('stock-products.update', $stock), ['quantity' => 2])->assertForbidden();
        $this->deleteJson(route('stock-products.destroy', $stock))->assertForbidden();
        $this->assertSame(1, $stock->fresh()->quantity);
    }

    public function test_stock_rejects_unknown_products_installation_and_invalid_quantities(): void
    {
        $product = $this->product();
        ConfiguratorProduct::create(['handle' => 'installation', 'category' => 'installation', 'title' => 'Installazione']);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        foreach ([['missing', 1], ['installation', 1], [$product->handle, -1], [$product->handle, 1.5]] as [$handle, $qty]) {
            $this->postJson(route('stock-products.store'), ['product_handle' => $handle, 'quantity' => $qty])->assertUnprocessable();
        }
        $this->assertSame(0, StockProduct::count());
    }

    public function test_public_beta_shows_only_selected_available_products_in_italian(): void
    {
        $product = $this->product();
        $empty = $this->product('empty-stock');
        $this->product('unselected');
        StockProduct::create(['product_handle' => $product->handle, 'quantity' => 2]);
        StockProduct::create(['product_handle' => $empty->handle, 'quantity' => 0]);
        StockProduct::create(['product_handle' => 'deleted-product', 'quantity' => 4]);
        $this->withoutMiddleware(BlockOutsideEurope::class)->get(route('home.beta'))
            ->assertInertia(fn (Assert $page) => $page->component('ItalianHome')
                ->where('homeBeta', true)->where('locale', 'it')->has('stockProducts', 1)
                ->where('stockProducts.0.id', $product->id)->where('stockProducts.0.title', 'Autoradio italiana')
                ->where('stockProducts.0.price', 199));
        $this->getJson(route('configurator.catalog.product-details', $product))->assertJsonPath('product.title', 'Autoradio italiana');
        $this->get(route('configurator.show'))->assertInertia(fn (Assert $page) => $page->missing('homeBeta'));
    }

    public function test_stock_selection_survives_replacement_of_the_catalog_product(): void
    {
        $product = $this->product();
        StockProduct::create(['product_handle' => $product->handle, 'quantity' => 2]);
        $id = $product->id;
        $product->delete();
        $replacement = $this->product();
        $this->assertNotSame($id, $replacement->id);
        $this->assertSame($replacement->id, StockProduct::publicProducts()->first()['id']);
        $this->assertSame(2, StockProduct::first()->quantity);
    }

    public function test_admin_can_search_catalog_by_variant_sku(): void
    {
        $product = $this->product();
        $product->variants()->create(['title' => '4GB', 'sku' => 'STOCK-4GB', 'price' => 199]);
        $this->product('other-radio');
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->getJson(route('stock-products.index', ['search' => 'STOCK-4GB']))->assertOk()
            ->assertJsonCount(1, 'products')->assertJsonPath('products.0.handle', $product->handle);
    }
}
