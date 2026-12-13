<?php

namespace Tests\Feature;

use App\Models\AutogenesiProduct;
use App\Models\ConfiguratorProduct;
use App\Models\User;
use App\Services\AutogenesiAliExpressApi;
use App\Services\AutogenesiPrice;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class AutogenesiVariantMatchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app['env'] = 'local';
        $this->withoutMiddleware(PreventRequestForgery::class);
        Storage::fake('local'); Storage::fake('public'); Http::preventStrayRequests();
        $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    private function draft(): AutogenesiProduct
    {
        $photo = UploadedFile::fake()->image('photo.png', 400, 300);
        $bytes = file_get_contents($photo->getRealPath()); Storage::disk('local')->put('draft/photo.png', $bytes);
        return AutogenesiProduct::create(['source_id' => '123', 'source_url' => 'https://es.aliexpress.com/item/123.html',
            'handle' => 'radio-draft', 'status' => 'draft', 'title' => 'Radio Ford', 'body_html' => '<p>Radio</p>',
            'brand' => 'FORD', 'model' => 'Fiesta', 'year_from' => 2002, 'year_to' => 2008, 'metadata' => [],
            'images' => [['path' => 'draft/photo.png', 'sha256' => hash('sha256', $bytes), 'width' => 400, 'height' => 300, 'role' => 'prodotto', 'source_url' => null]],
            'variants' => [['sku' => 'AE-123-one', 'label' => '8Core 8GB 128GB', 'supplier_price' => '100.00', 'selling_price' => '300.00', 'currency' => 'EUR'],
                ['sku' => 'AE-123-two', 'label' => '4Core 2GB 32GB', 'supplier_price' => '90.00', 'selling_price' => '200.00', 'currency' => 'EUR']]]);
    }

    public function test_assisted_matching_prefers_cam_over_dvr_for_each_a_b_version(): void
    {
        $p = $this->draft(); $vs = $p->variants;
        $vs[0]['label'] = '4CORE 2G-32G-A'; $vs[1]['label'] = '4CORE 2G-32G-B'; $p->update(['variants' => $vs]);
        $raw = ['ae_item_sku_info_dtos' => ['ae_item_sku_info_d_t_o' => array_map(fn ($label, $i) => [
            'sku_id' => (string) ($i + 1), 'sku_price' => $i < 2 ? '120.00' : '100.00', 'currency_code' => 'EUR',
            'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [['sku_property_value' => $label]]],
        ], ['2-32G CAM A', '2-32G CAM B', '2-32G DVR A', '2-32G DVR B'], range(0, 3))]];
        $this->mock(AutogenesiAliExpressApi::class)->shouldReceive('product')->once()->andReturn($raw);
        $this->postJson('/autogenesi/'.$p->id.'/supplier-variants/attempt')->assertOk();
        $this->assertSame('1', $p->fresh()->variants[0]['source_sku_id']);
        $this->assertSame('2', $p->fresh()->variants[1]['source_sku_id']);
        $this->assertSame('120.00', $p->fresh()->variants[0]['supplier_price']);
        $this->assertDatabaseCount('configurator_products', 0);
    }

    public function test_draft_assisted_matching_keeps_low_and_high_separate(): void
    {
        $p = $this->draft(); $vs = $p->variants;
        $vs[0]['label'] = '8Core 8G 128G Low-A'; $vs[1]['label'] = '8Core 8G 128G High-B'; $p->update(['variants' => $vs]);
        $raw = ['ae_item_base_info_dto' => ['subject' => 'HIZPO Android radio'], 'ae_item_sku_info_dtos' => ['ae_item_sku_info_d_t_o' => [
            ['sku_id' => '111', 'sku_price' => '100.00', 'currency_code' => 'EUR', 'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [['sku_property_value' => 'QS8 Low · Francia']]]],
            ['sku_id' => '222', 'sku_price' => '110.00', 'currency_code' => 'EUR', 'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [['sku_property_value' => 'QS8 High · Francia']]]],
        ]]];
        $this->mock(AutogenesiAliExpressApi::class)->shouldReceive('product')->once()->andReturn($raw);
        $this->postJson('/autogenesi/'.$p->id.'/supplier-variants/attempt')->assertOk();
        $this->assertSame('111', $p->fresh()->variants[0]['source_sku_id']);
        $this->assertSame('222', $p->fresh()->variants[1]['source_sku_id']);
        $this->assertDatabaseCount('configurator_products', 0);
    }

    private function id(array $v): int
    {
        return (int) hexdec(substr(hash('sha256', $v['sku']), 0, 12));
    }

    private function api(int $calls = 1): void
    {
        $raw = ['ae_item_sku_info_dtos' => ['ae_item_sku_info_d_t_o' => [
            ['sku_id' => '999', 'sku_price' => '100.00', 'currency_code' => 'EUR',
                'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [['sku_property_value' => '8Core 8GB 128GB']]]],
            ['sku_id' => '888', 'sku_price' => '90.00', 'currency_code' => 'EUR', 'sku_available_stock' => 0,
                'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [['sku_property_value' => '4Core 2GB 32GB']]]],
        ]]];
        $this->mock(AutogenesiAliExpressApi::class)->shouldReceive('product')->times($calls)->andReturn($raw);
    }

    public function test_draft_uses_the_same_matcher_page_and_comparison_without_publishing(): void
    {
        $p = $this->draft(); $this->api();
        $this->get('/autogenesi/'.$p->id.'/variant-matcher')->assertInertia(fn (Assert $page) => $page
            ->component('ImportedProductVariantMatcher')->where('draft', true)->where('product.id', $p->id));
        $response = $this->getJson('/autogenesi/'.$p->id.'/supplier-variants')->assertOk();
        $rows = collect($response->json('app'))->keyBy('sku');
        $this->assertSame($this->id($p->variants[0]), $rows['AE-123-one']['id']);
        $response->assertJsonPath('aliexpress.0.available', true)->assertJsonPath('aliexpress.1.available', false);
        $this->assertDatabaseCount('configurator_products', 0);
        $this->assertSame('draft', $p->fresh()->status); Http::assertNothingSent();
    }

    public function test_matching_updates_the_draft_and_approval_preserves_supplier_mapping(): void
    {
        $p = $this->draft(); $this->api(); $id = $this->id($p->variants[0]);
        $this->postJson('/autogenesi/'.$p->id.'/variants/'.$id.'/supplier-match', ['source_id' => '123', 'sku_id' => '999'])
            ->assertOk()->assertJsonPath('result.variants.0.cost', '100.00');
        $v = $p->fresh()->variants[0];
        $this->assertSame('999', $v['source_sku_id']); $this->assertSame('123', $v['source_product_id']);
        $this->assertSame(app(AutogenesiPrice::class)->quote('100.00')['selling_price'], $v['selling_price']);
        $this->assertDatabaseCount('configurator_products', 0);
        $this->post('/autogenesi/'.$p->id.'/import-configurator')->assertSessionHasNoErrors();
        $catalog = ConfiguratorProduct::firstOrFail();
        $this->assertSame('999', $catalog->variants()->where('sku', $v['sku'])->firstOrFail()->meta['source_sku_id']);
    }

    public function test_rename_prices_reprice_and_delete_use_stable_variant_ids(): void
    {
        $p = $this->draft(); $first = $this->id($p->variants[0]); $second = $this->id($p->variants[1]); $base = '/autogenesi/'.$p->id;
        $this->patchJson($base.'/variants/'.$first.'/supplier-match', ['title' => '8Core 8GB 128GB-A'])->assertOk()->assertJsonPath('title', '8Core 8GB 128GB-A');
        $this->patch($base.'/variants', ['variants' => [['id' => $first, 'price' => '350.50']]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame('350.50', $p->fresh()->variants[0]['selling_price']);
        $this->postJson($base.'/variants/'.$first.'/reprice')->assertOk()->assertJsonPath('pricing.supplier_cost', '100.00');
        $this->deleteJson($base.'/variants/'.$first.'/supplier-match')->assertOk();
        $this->patchJson($base.'/variants/'.$second.'/supplier-match', ['title' => 'Remaining'])->assertOk();
        $this->assertSame('Remaining', $p->fresh()->variants[0]['label']);
        $this->deleteJson($base.'/variants/'.$second.'/supplier-match')->assertUnprocessable();
        $this->patchJson($base.'/variants/'.$first.'/supplier-match', ['title' => 'Wrong'])->assertNotFound();
        $this->assertDatabaseCount('configurator_products', 0);
    }

    public function test_manual_and_supplier_additions_and_version_creation_stay_in_draft(): void
    {
        $p = $this->draft(); $this->api(); $base = '/autogenesi/'.$p->id.'/supplier-variants/';
        $this->postJson($base.'add-manual', ['title' => 'Manual'])->assertOk()->assertJsonPath('app_variant.label', 'Manual');
        $this->postJson($base.'add', ['source_id' => '123', 'sku_id' => '999'])->assertOk()->assertJsonPath('app_variant.sku_id', '999');
        $this->postJson($base.'create-version')->assertOk();
        $this->assertCount(8, $p->fresh()->variants);
        $variants = $p->fresh()->variants;
        $this->patch('/autogenesi/'.$p->id, ['title' => $p->title, 'body_html' => $p->body_html, 'variants' => $variants])->assertSessionHasNoErrors();
        $this->assertSame(collect($variants)->pluck('label', 'sku')->sortKeys()->all(), collect($p->fresh()->variants)->pluck('label', 'sku')->sortKeys()->all());
        $this->assertDatabaseCount('configurator_products', 0);
    }

    public function test_assisted_matching_and_recreation_reuse_catalog_rules(): void
    {
        $p = $this->draft(); $this->api(3); $base = '/autogenesi/'.$p->id.'/supplier-variants/';
        $this->postJson($base.'attempt')->assertOk();
        $this->assertSame('999', $p->fresh()->variants[0]['source_sku_id']);
        $this->assertArrayNotHasKey('source_sku_id', $p->fresh()->variants[1]);
        $this->postJson($base.'recreate')->assertOk(); $this->assertCount(1, $p->fresh()->variants);
        $this->postJson($base.'recreate-same')->assertOk();
        $this->assertSame('8Core 8GB 128GB', $p->fresh()->variants[0]['label']);
        $this->assertCount(2, $p->fresh()->metadata['variant_recreation_history']);
    }

    public function test_failed_replacement_preserves_link_and_variants_and_rejects_foreign_ids(): void
    {
        $p = $this->draft(); $this->api(); $before = $p->variants; $base = '/autogenesi/'.$p->id;
        $this->postJson($base.'/variants/'.$this->id($before[0]).'/supplier-match', ['source_id' => '456', 'sku_id' => '888', 'replacement_url' => 'https://es.aliexpress.com/item/456.html'])->assertUnprocessable();
        $this->assertSame($before, $p->fresh()->variants); $this->assertSame($p->source_url, $p->fresh()->source_url);
        $this->postJson($base.'/variants/'.$this->id($before[0]).'/supplier-match', ['source_id' => '456', 'sku_id' => '999'])->assertUnprocessable();
        $this->postJson($base.'/supplier-variants/recreate', ['source_url' => 'https://evil.test/item/456.html'])->assertUnprocessable();
    }

    public function test_draft_matcher_requires_local_admin_and_pending_product(): void
    {
        $p = $this->draft(); $url = '/autogenesi/'.$p->id.'/variant-matcher';
        $p->update(['status' => 'imported']); $this->get($url)->assertConflict();
        $p->update(['status' => 'draft', 'metadata' => ['category' => 'camera']]); $this->get($url)->assertOk();
        $this->postJson('/autogenesi/'.$p->id.'/variants/'.$this->id($p->variants[0]).'/reprice')->assertUnprocessable();
        $this->app['env'] = 'production'; $this->get($url)->assertForbidden();
        $this->app['env'] = 'local'; $this->actingAs(User::factory()->create(['is_admin' => false])); $this->get($url)->assertForbidden();
    }
}
