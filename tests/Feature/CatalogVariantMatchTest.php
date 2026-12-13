<?php

namespace Tests\Feature;

use App\Models\ConfiguratorProduct;
use App\Models\User;
use App\Services\AutogenesiAliExpressApi;
use App\Services\CatalogSupplierImageMatch;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CatalogVariantMatchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->app['env'] = 'local';
        $this->withoutMiddleware(\Illuminate\Foundation\Http\Middleware\PreventRequestForgery::class);
        \Illuminate\Support\Facades\Storage::fake('local');
        $this->actingAs(User::factory()->create(['is_admin' => true]));
    }

    private function product(): ConfiguratorProduct
    {
        return ConfiguratorProduct::create(['handle' => 'radio', 'category' => 'screen', 'title' => 'Radio', 'price_min' => 50,
            'meta' => ['source_url' => 'https://es.aliexpress.com/item/123.html']]);
    }

    public function test_assisted_matching_prefers_cam_a_and_uses_dvr_b_only_without_cam_b(): void
    {
        $p = $this->product();
        $a = $p->variants()->create(['title' => '4CORE 2G-32G-A', 'price' => 500]);
        $b = $p->variants()->create(['title' => '4CORE 2G-32G-B', 'price' => 500]);
        $result = app(\App\Services\CatalogPriceUpdater::class)->apply($p->id, [
            ['source_id' => '123', 'sku_id' => 'cam-a', 'label' => '2-32G CAM A', 'cost' => '120.00', 'attr' => ''],
            ['source_id' => '123', 'sku_id' => 'dvr-a', 'label' => '2-32G DVR A', 'cost' => '100.00', 'attr' => ''],
            ['source_id' => '123', 'sku_id' => 'dvr-b', 'label' => '2-32G DVR B', 'cost' => '110.00', 'attr' => ''],
        ], null, null, true, true);
        $this->assertSame(0, $result['skipped']);
        $this->assertSame('cam-a', $a->fresh()->meta['source_sku_id']);
        $this->assertSame('dvr-b', $b->fresh()->meta['source_sku_id']);
    }

    public function test_assisted_matching_keeps_low_and_high_separate_with_local_a_b_suffixes(): void
    {
        $p = $this->product();
        $low = $p->variants()->create(['title' => '8Core 8G 128G Low-A', 'price' => 500]);
        $high = $p->variants()->create(['title' => '8Core 8G 128G High-B', 'price' => 500]);
        $profile = \App\Services\RadioVariantConfigurations::PROFILE;
        $result = app(\App\Services\CatalogPriceUpdater::class)->apply($p->id, [
            ['source_id' => '123', 'sku_id' => 'low', 'label' => 'QS8 Low · Francia', 'cost' => '120.00', 'attr' => '', 'configuration_profile' => $profile],
            ['source_id' => '123', 'sku_id' => 'high', 'label' => 'QS8 High · Francia', 'cost' => '130.00', 'attr' => '', 'configuration_profile' => $profile],
        ], null, null, true, true);
        $this->assertSame(0, $result['skipped']);
        $this->assertSame('low', $low->fresh()->meta['source_sku_id']);
        $this->assertSame('high', $high->fresh()->meta['source_sku_id']);
    }

    private function response(): array
    {
        return ['ae_item_sku_info_dtos' => ['ae_item_sku_info_d_t_o' => [
            ['sku_id' => '999', 'sku_attr' => '14:-9', 'sku_price' => '100.00', 'currency_code' => 'EUR',
                'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [['sku_property_id' => 14, 'sku_property_value' => 'PX9 8GB 128GB']]]],
            ['sku_id' => '888', 'sku_price' => '90.00', 'currency_code' => 'EUR', 'sku_available_stock' => 0,
                'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [['sku_property_id' => 14, 'sku_property_value' => 'PX1 2GB 32GB']]]],
        ]]];
    }

    public function test_autogenesi_finds_a_radio_links_it_and_opens_existing_product_sheet(): void
    {
        $p = $this->product();
        $p->update(['title' => 'Radio Android para Ford Fiesta 2002-2008', 'brand' => 'FORD', 'model' => 'Fiesta Mk5-Mk6', 'year_from' => 2002, 'year_to' => 2008,
            'image_url' => 'https://www.autoradioitaliano.it/storage/autogenesi/catalog/radio.webp',
            'meta' => ['source_url' => 'https://es.aliexpress.com/item/123.html',
                'additional_source_urls' => ['https://es.aliexpress.com/item/333.html'],
                'supplier_link_history' => [['source_ids' => ['444'], 'replaced_by' => '555']]]]);
        $p->variants()->create(['title' => '4Core 2GB 32GB', 'price' => 100, 'meta' => []]);
        $api = \Mockery::mock(AutogenesiAliExpressApi::class);
        $api->shouldReceive('search')->once()->withArgs(fn ($user, $query, $sort) => $query === 'radio FORD Fiesta 2002' && $sort === 'best_match')
            ->andReturn(['products' => [
                ['id' => '123', 'title' => 'Radio Android Ford Fiesta 2002-2008'],
                ['id' => '333', 'title' => 'Radio Android Ford Fiesta 2002-2008'],
                ['id' => '444', 'title' => 'Radio Android Ford Fiesta 2002-2008'],
                ['id' => '555', 'title' => 'Radio Android Ford Fiesta 2002-2008'],
                ['id' => '111', 'title' => 'Marco radio Ford Fiesta 2002-2008'],
                ['id' => '222', 'title' => 'Radio Android Ford Fiesta 2002-2008'],
            ]]);
        $api->shouldReceive('product')->once()->withAnyArgs()->andReturn([
            'ae_item_base_info_dto' => ['subject' => 'Radio Android Ford Fiesta 2002-2008'],
            'ae_item_properties' => ['ae_item_property' => [['attr_name' => 'RAM', 'attr_value' => '2GB']]],
            'ae_item_sku_info_dtos' => ['ae_item_sku_info_d_t_o' => [[
                'sku_id' => '333', 'sku_price' => '90.00', 'currency_code' => 'EUR',
                'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [['sku_property_id' => 14, 'sku_property_value' => '4Core 2GB 32GB']]],
            ]]],
        ]);
        $this->app->instance(AutogenesiAliExpressApi::class, $api);
        $this->mock(CatalogSupplierImageMatch::class, fn ($m) => $m->shouldReceive('firstMatchingIndex')->once()
            ->withArgs(fn ($urls, $candidates) => $urls === [$p->image_url] && array_column($candidates, 'id') === ['222'])->andReturn(0));

        $this->post(route('imported-products.find-with-autogenesi', $p))->assertRedirect(route('imported-products.sheet', $p));
        $this->assertSame('https://es.aliexpress.com/item/222.html', $p->fresh()->meta['source_url']);
        $this->assertSame('333', (string) $p->variants()->firstOrFail()->meta['source_sku_id']);
    }

    public function test_autogenesi_retries_with_final_year_when_first_year_has_no_compatible_radio(): void
    {
        $p = $this->product();
        $p->update(['brand' => 'OPEL', 'model' => 'Corsa', 'year_from' => 2007, 'year_to' => 2013,
            'image_url' => 'https://www.autoradioitaliano.it/storage/autogenesi/catalog/radio.webp']);
        $p->variants()->create(['title' => '4Core 2GB 32GB', 'price' => 100, 'meta' => []]);
        $raw = fn ($years) => [
            'ae_item_base_info_dto' => ['subject' => "Radio Android Opel Corsa D {$years}"],
            'ae_item_properties' => ['ae_item_property' => [['attr_name' => 'RAM', 'attr_value' => '2GB']]],
            'ae_item_sku_info_dtos' => ['ae_item_sku_info_d_t_o' => [[
                'sku_id' => '333', 'sku_price' => '90.00', 'currency_code' => 'EUR',
                'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [['sku_property_id' => 14, 'sku_property_value' => '4Core 2GB 32GB']]],
            ]]],
        ];
        $api = \Mockery::mock(AutogenesiAliExpressApi::class);
        $api->shouldReceive('search')->once()->withArgs(fn ($user, $query, $sort) => $query === 'radio OPEL Corsa 2007' && $sort === 'best_match')
            ->andReturn(['products' => [['id' => '111', 'title' => 'Radio Android Opel Corsa D 2007-2010']]]);
        $api->shouldReceive('search')->once()->withArgs(fn ($user, $query, $sort) => $query === 'radio OPEL Corsa 2013' && $sort === 'best_match')
            ->andReturn(['products' => [['id' => '222', 'title' => 'Radio Android Opel Corsa D 2007-2013']]]);
        $api->shouldReceive('product')->twice()->andReturn($raw('2007-2010'), $raw('2007-2013'));
        $this->app->instance(AutogenesiAliExpressApi::class, $api);
        $this->mock(CatalogSupplierImageMatch::class, fn ($m) => $m->shouldReceive('firstMatchingIndex')->once()
            ->withArgs(fn ($url, $candidates) => array_column($candidates, 'id') === ['222'])->andReturn(0));

        $this->post(route('imported-products.find-with-autogenesi', $p))->assertRedirect(route('imported-products.sheet', $p));
        $this->assertSame('https://es.aliexpress.com/item/222.html', $p->fresh()->meta['source_url']);
    }

    public function test_autogenesi_accepts_a_radio_with_a_two_year_difference(): void
    {
        $p = $this->product();
        $p->update(['title' => 'Radio Opel Corsa 2007-2013', 'title_it' => 'Autoradio Opel Corsa 2007-2013',
            'brand' => 'OPEL', 'model' => 'Corsa', 'year_from' => 2007, 'year_to' => 2013,
            'image_url' => 'https://www.autoradioitaliano.it/storage/autogenesi/catalog/radio.webp',
            'meta' => ['source_url' => 'https://es.aliexpress.com/item/123.html',
                'vehicle_compatibilities' => [['brand' => 'OPEL', 'model' => 'Corsa', 'year_from' => 2007, 'year_to' => 2013]]]]);
        $api = \Mockery::mock(AutogenesiAliExpressApi::class);
        $api->shouldReceive('search')->once()->andReturn(['products' => [
            ['id' => '222', 'title' => 'Radio Android Opel Corsa D 2007-2011'],
        ]]);
        $api->shouldReceive('product')->once()->andReturn([
            'ae_item_base_info_dto' => ['subject' => 'Radio Android Opel Corsa D 2007-2011'],
            'ae_item_properties' => ['ae_item_property' => [['attr_name' => 'RAM', 'attr_value' => '2GB']]],
            'ae_item_sku_info_dtos' => ['ae_item_sku_info_d_t_o' => [[
                'sku_id' => '333', 'sku_price' => '90.00', 'currency_code' => 'EUR',
                'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [['sku_property_id' => 14, 'sku_property_value' => '4Core 2GB 32GB']]],
            ]]],
        ]);
        $this->app->instance(AutogenesiAliExpressApi::class, $api);
        $this->mock(CatalogSupplierImageMatch::class, fn ($m) => $m->shouldReceive('firstMatchingIndex')->once()->andReturn(0));

        $this->post(route('imported-products.find-with-autogenesi', $p))
            ->assertRedirect(route('imported-products.sheet', $p))
            ->assertSessionHas('year_range_changed', ['year_from' => 2007, 'year_to' => 2011]);
        $updated = $p->fresh();
        $this->assertSame('https://es.aliexpress.com/item/222.html', $updated->meta['source_url']);
        $this->assertSame(2007, $updated->year_from);
        $this->assertSame(2011, $updated->year_to);
        $this->assertSame('Radio Opel Corsa 2007-2011', $updated->title);
        $this->assertSame('Autoradio Opel Corsa 2007-2011', $updated->title_it);
        $this->assertSame(2011, $updated->meta['vehicle_compatibilities'][0]['year_to']);
        $this->get(route('imported-products.sheet', $p))->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->where('yearRangeChanged', ['year_from' => 2007, 'year_to' => 2011])
            ->where('products.0.vehicle_groups.0.year_to', 2011));
    }

    public function test_autogenesi_skips_an_eligible_radio_when_its_photo_does_not_match(): void
    {
        $p = $this->product();
        $p->update(['brand' => 'FORD', 'model' => 'Fiesta', 'year_from' => 2002, 'year_to' => 2008,
            'image_url' => 'https://www.autoradioitaliano.it/storage/autogenesi/catalog/radio.webp']);
        $raw = ['ae_item_base_info_dto' => ['subject' => 'Radio Android Ford Fiesta 2002-2008'],
            'ae_item_properties' => ['ae_item_property' => [['attr_name' => 'RAM', 'attr_value' => '2GB']]],
            'ae_item_sku_info_dtos' => ['ae_item_sku_info_d_t_o' => [[
                'sku_id' => '333', 'sku_price' => '90.00', 'currency_code' => 'EUR',
                'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [['sku_property_id' => 14, 'sku_property_value' => '4Core 2GB 32GB']]],
            ]]]];
        $api = \Mockery::mock(AutogenesiAliExpressApi::class);
        $api->shouldReceive('search')->once()->andReturn(['products' => [
            ['id' => '111', 'title' => 'Radio Android Ford Fiesta 2002-2008'],
            ['id' => '222', 'title' => 'Radio Android Ford Fiesta 2002-2008'],
        ]]);
        $api->shouldReceive('product')->twice()->andReturn($raw);
        $this->app->instance(AutogenesiAliExpressApi::class, $api);
        $this->mock(CatalogSupplierImageMatch::class, fn ($m) => $m->shouldReceive('firstMatchingIndex')->once()
            ->withArgs(fn ($url, $candidates) => array_column($candidates, 'id') === ['111', '222'])->andReturn(1));

        $this->post(route('imported-products.find-with-autogenesi', $p))->assertRedirect(route('imported-products.sheet', $p));
        $this->assertSame('https://es.aliexpress.com/item/222.html', $p->fresh()->meta['source_url']);
    }

    public function test_autogenesi_preserves_link_when_no_supplier_photo_matches(): void
    {
        $p = $this->product();
        $p->update(['brand' => 'FORD', 'model' => 'Fiesta', 'year_from' => 2002, 'year_to' => 2008,
            'image_url' => 'https://www.autoradioitaliano.it/storage/autogenesi/catalog/radio.webp']);
        $raw = ['ae_item_base_info_dto' => ['subject' => 'Radio Android Ford Fiesta 2002-2008'],
            'ae_multimedia_info_dto' => ['image_urls' => '//ae01.alicdn.com/kf/radio.jpg'],
            'ae_item_properties' => ['ae_item_property' => [['attr_name' => 'RAM', 'attr_value' => '2GB']]],
            'ae_item_sku_info_dtos' => ['ae_item_sku_info_d_t_o' => [[
                'sku_id' => '333', 'sku_price' => '90.00', 'currency_code' => 'EUR',
                'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [['sku_property_id' => 14, 'sku_property_value' => '4Core 2GB 32GB', 'sku_image' => '//ae01.alicdn.com/kf/variant.jpg']]],
            ]]]];
        $api = \Mockery::mock(AutogenesiAliExpressApi::class);
        $api->shouldReceive('search')->once()->andReturn(['products' => array_map(fn ($id) => ['id' => (string) $id, 'title' => 'Radio Android Ford Fiesta 2002-2008'], range(111, 116))]);
        $api->shouldReceive('product')->times(6)->andReturn($raw);
        $this->app->instance(AutogenesiAliExpressApi::class, $api);
        $this->partialMock(CatalogSupplierImageMatch::class, fn ($m) => $m->shouldReceive('firstMatchingIndex')->once()->andReturn(null));

        $this->post(route('imported-products.find-with-autogenesi', $p))->assertSessionHasErrors('autogenesi')
            ->assertSessionHas('autogenesi_candidates', fn ($items) => count($items) === 5
                && $items[0]['url'] === 'https://es.aliexpress.com/item/111.html'
                && $items[0]['image_url'] === 'https://ae01.alicdn.com/kf/variant.jpg'
                && $items[4]['url'] === 'https://es.aliexpress.com/item/115.html');
        $this->assertSame('https://es.aliexpress.com/item/123.html', $p->fresh()->meta['source_url']);
        $this->get(route('imported-products.sheet', $p))->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->has('autogenesiCandidates', 5));
    }

    public function test_reprice_uses_saved_supplier_cost_and_current_radio_rule(): void
    {
        $p = $this->product();
        $v = $p->variants()->create(['title' => '8Core 8GB 128GB', 'price' => '31.00', 'meta' => ['variant_cost' => '100.00']]);
        $this->postJson(route('supplier-variants.reprice', [$p, $v]))->assertOk()->assertJsonPath('price', '213');
        $this->assertSame('213.00', $v->fresh()->price);
        $this->assertSame('213.00', $p->fresh()->price_min);
        $this->assertSame('manual_recalculate', $v->fresh()->meta['price_update']['mode']);

        $v->update(['meta' => []]);
        $this->postJson(route('supplier-variants.reprice', [$p, $v]))->assertUnprocessable();
        $this->assertSame('213.00', $v->fresh()->price);

        $p->update(['category' => 'camera']);
        $this->postJson(route('supplier-variants.reprice', [$p, $v]))->assertUnprocessable();
    }

    public function test_reprice_uses_newly_saved_extra_fixed_costs(): void
    {
        $p = $this->product();
        $v = $p->variants()->create(['title' => '8Core 8GB 128GB', 'price' => '213.00', 'meta' => ['variant_cost' => '100.00']]);
        $ranges = [['min' => '0', 'max' => null, 'percentage' => '0', 'fixed' => '110', 'extra_fixed_costs' => ['30']]];
        $this->postJson(route('price-rules.save'), ['ranges' => $ranges])->assertOk();
        $this->postJson(route('supplier-variants.reprice', [$p, $v]))->assertOk()
            ->assertJsonPath('price', '243')->assertJsonPath('pricing.extra_fixed_costs', '30.00');
        $this->assertSame('243.00', $v->fresh()->price);
        $this->assertSame('30.00', $v->fresh()->meta['price_update']['pricing']['extra_fixed_costs']);
    }

    public function test_can_add_variant_without_supplier_and_match_it_later(): void
    {
        $p = $this->product();
        $p->variants()->create(['title' => 'Base', 'sku' => 'base', 'price' => 400]);
        $this->postJson(route('supplier-variants.create-manual', $p), ['title' => '8Core 8GB 128GB'])
            ->assertOk()->assertJsonPath('app_variant.label', '8Core 8GB 128GB')
            ->assertJsonPath('app_variant.sku_id', null);
        $v = $p->variants()->where('title', '8Core 8GB 128GB')->firstOrFail();
        $this->assertNull($v->price);
        $this->assertNull($v->meta['source_sku_id'] ?? null);
        $this->assertSame('400.00', $p->fresh()->price_min);

        $this->mock(AutogenesiAliExpressApi::class, fn ($m) => $m->shouldReceive('product')->once()->andReturn($this->response()));
        $this->postJson(route('supplier-variants.match', [$p, $v]), ['source_id' => '123', 'sku_id' => '999'])
            ->assertOk();
        $this->assertSame('999', $v->fresh()->meta['source_sku_id']);
        $this->assertSame('213.00', $v->fresh()->price);
    }

    public function test_manual_pairing_uses_selected_sku_even_when_supplier_name_differs(): void
    {
        $p = $this->product();
        $v = $p->variants()->create(['title' => '2G-32G-A', 'price' => '403.82']);
        $data = ['ae_item_sku_info_dtos' => ['ae_item_sku_info_d_t_o' => [[
            'sku_id' => '999', 'sku_price' => '125.99', 'currency_code' => 'EUR',
            'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [['sku_property_id' => 14, 'sku_property_value' => 'P2 CP A · Polonia']]],
        ]]]];
        $this->mock(AutogenesiAliExpressApi::class, fn ($m) => $m->shouldReceive('product')->once()->andReturn($data));
        $this->postJson(route('supplier-variants.match', [$p, $v]), ['source_id' => '123', 'sku_id' => '999'])
            ->assertOk()->assertJsonPath('result.skipped', 0);
        $this->assertSame('125.99', $v->fresh()->meta['variant_cost']);
        $this->assertSame('999', $v->fresh()->meta['source_sku_id']);
        $this->assertSame(app(\App\Services\AutogenesiPrice::class)->quote('125.99')['selling_price'].'.00', $v->fresh()->price);
    }

    public function test_reprice_recovers_cost_from_saved_supplier_sku(): void
    {
        $p = $this->product();
        $v = $p->variants()->create(['title' => '2G-32G-A', 'price' => '403.82', 'meta' => [
            'source_product_id' => '123', 'source_sku_id' => '999',
            'supplier_match_manual' => ['matched_at' => now()->toIso8601String()],
        ]]);
        $this->mock(AutogenesiAliExpressApi::class, fn ($m) => $m->shouldReceive('product')->once()->andReturn($this->response()));
        $this->postJson(route('supplier-variants.reprice', [$p, $v]))->assertOk()->assertJsonPath('price', '213');
        $this->assertSame('100.00', $v->fresh()->meta['variant_cost']);
        $this->assertSame('213.00', $v->fresh()->price);
    }

    public function test_compares_real_names_and_manual_pairing_changes_only_selected_variant(): void
    {
        $p = $this->product();
        $v = $p->variants()->create(['title' => '8Core 8GB 128GB', 'sku' => 'local-1', 'price' => 50]);
        $other = $p->variants()->create(['title' => '2GB 32GB', 'sku' => 'local-2', 'price' => 60]);
        $this->mock(AutogenesiAliExpressApi::class, fn ($m) => $m->shouldReceive('product')->twice()->andReturn($this->response()));
        $this->getJson(route('supplier-variants.show', $p))->assertOk()->assertJsonPath('app.0.label', '8Core 8GB 128GB')
            ->assertJsonPath('aliexpress.0.label', 'PX9 8GB 128GB')->assertJsonPath('aliexpress.1.available', false);
        $this->postJson(route('supplier-variants.match', [$p, $v]), ['source_id' => '123', 'sku_id' => '999'])
            ->assertOk()->assertJsonPath('result.raised', 1);
        $this->assertSame('213.00', $v->fresh()->price);
        $this->assertSame('999', $v->fresh()->meta['source_sku_id']);
        $this->assertSame('100.00', $v->fresh()->meta['variant_cost']);
        $this->assertSame('local-1', $v->fresh()->sku);
        $this->assertSame('8Core 8GB 128GB', $v->fresh()->title);
        $this->assertSame('60.00', $other->fresh()->price);
        $this->assertNull($other->fresh()->meta);
    }

    public function test_unavailable_skus_and_foreign_sources_are_rejected_without_mutation(): void
    {
        $p = $this->product(); $v = $p->variants()->create(['title' => 'Radio', 'price' => 400]);
        $this->mock(AutogenesiAliExpressApi::class, fn ($m) => $m->shouldReceive('product')->once()->andReturn($this->response()));
        $url = route('supplier-variants.match', [$p, $v]);
        $this->postJson($url, ['source_id' => '123', 'sku_id' => '888'])->assertUnprocessable();
        $this->postJson($url, ['source_id' => '456', 'sku_id' => '999'])->assertUnprocessable();
        $this->assertNull($v->fresh()->meta);
        $this->assertSame('400.00', $v->fresh()->price);
    }

    public function test_camera_rule_and_non_admin_manual_pairing_are_blocked(): void
    {
        $p = $this->product(); $p->update(['category' => 'camera']);
        $v = $p->variants()->create(['title' => 'AHD', 'price' => '40.26']);
        $url = route('supplier-variants.match', [$p, $v]);
        $this->postJson($url, ['source_id' => '123', 'sku_id' => '999'])->assertUnprocessable();
        $this->assertSame('40.26', $v->fresh()->price);
        $this->actingAs(User::factory()->create(['is_admin' => false]))->postJson($url, ['source_id' => '123', 'sku_id' => '999'])->assertForbidden();
    }

    public function test_new_link_preview_is_read_only_and_pairing_saves_link_cost_price_atomically(): void
    {
        $p = $this->product();
        $p->update(['handle' => 'radio-ae-123', 'meta' => ['source_url' => 'https://es.aliexpress.com/item/123.html', 'autogenesi' => ['source_url' => 'https://es.aliexpress.com/item/123.html']]]);
        $v = $p->variants()->create(['title' => '8Core 8GB 128GB', 'sku' => 'local-1', 'price' => 50]);
        $other = $p->variants()->create(['title' => '4GB', 'sku' => '14:-9', 'price' => 900]);
        $this->mock(AutogenesiAliExpressApi::class, fn ($m) => $m->shouldReceive('product')->twice()->withArgs(fn ($user, $id) => $id === '456')->andReturn($this->response()));
        $this->postJson(route('supplier-variants.preview', $p), ['source_url' => 'https://www.aliexpress.com/item/456.html?foo=bar'])->assertOk()
            ->assertJsonPath('aliexpress.0.source_id', '456')->assertJsonPath('aliexpress.0.minimum', '213');
        $this->assertSame('https://es.aliexpress.com/item/123.html', $p->fresh()->meta['source_url']);
        $this->postJson(route('supplier-variants.match', [$p, $v]), ['source_id' => '456', 'sku_id' => '999', 'replacement_url' => 'https://es.aliexpress.com/item/456.html'])
            ->assertOk()->assertJsonPath('result.raised', 1);
        $this->assertSame('https://es.aliexpress.com/item/456.html', $p->fresh()->meta['source_url']);
        $this->assertSame('https://es.aliexpress.com/item/456.html', $p->fresh()->meta['autogenesi']['source_url']);
        $this->assertSame(['456'], app(\App\Services\CatalogPriceUpdater::class)->sources($p->fresh()));
        $this->assertSame('213.00', $v->fresh()->price);
        $this->assertSame('456', $v->fresh()->meta['source_product_id']);
        $this->assertSame('999', $v->fresh()->meta['source_sku_id']);
        $this->assertSame('900.00', $other->fresh()->price);
        $this->assertTrue($other->fresh()->meta['supplier_match_required']);
        $s = app(\App\Services\CatalogPriceUpdater::class);
        $this->assertSame(1, $s->apply($p->id, $s->offers($this->response(), '456'))['skipped']);
        $this->assertSame('900.00', $other->fresh()->price);
    }

    public function test_invalid_link_and_unavailable_replacement_do_not_change_product_link_or_price(): void
    {
        $p = $this->product(); $v = $p->variants()->create(['title' => 'Radio', 'price' => 400]);
        $this->mock(AutogenesiAliExpressApi::class, fn ($m) => $m->shouldReceive('product')->once()->andReturn($this->response()));
        $this->postJson(route('supplier-variants.preview', $p), ['source_url' => 'https://aliexpress.com.evil.test/item/456.html'])->assertUnprocessable();
        $this->postJson(route('supplier-variants.match', [$p, $v]), ['source_id' => '456', 'sku_id' => '888', 'replacement_url' => 'https://es.aliexpress.com/item/456.html'])->assertUnprocessable();
        $this->assertSame('https://es.aliexpress.com/item/123.html', $p->fresh()->meta['source_url']);
        $this->assertSame('400.00', $v->fresh()->price);
        $this->assertNull($v->fresh()->meta);
    }

    public function test_saved_manual_match_turns_error_row_blue_after_reload_without_rewriting_the_job(): void
    {
        $p = $this->product();
        $meta = ['source_product_id' => '123', 'source_sku_id' => '999',
            'supplier_match_manual' => ['matched_at' => now()->toIso8601String()],
            'price_update' => ['source_product_id' => '123', 'source_sku_id' => '999']];
        $v = $p->variants()->create(['title' => 'Radio', 'price' => 400, 'meta' => $meta]);
        $items = [['id' => $p->id, 'title' => $p->title, 'status' => 'error', 'error' => 'Errore AliExpress 604']];
        $run = \App\Models\ProductPriceUpdate::create(['user_id' => auth()->id(), 'status' => 'completed', 'items' => $items]);
        $snapshot = app(\App\Http\Controllers\CatalogPriceUpdateController::class)->snapshot(auth()->id());
        $this->assertTrue($snapshot['items'][0]['manual_updated']);
        $this->assertSame('manual_updated', $snapshot['items'][0]['status']);
        $this->assertArrayNotHasKey('error', $snapshot['items'][0]);
        $this->assertSame($items, $run->fresh()->items);
        $meta['supplier_match_manual']['matched_at'] = now()->subDay()->toIso8601String();
        $v->update(['meta' => $meta]);
        $this->assertFalse(app(\App\Http\Controllers\CatalogPriceUpdateController::class)->snapshot(auth()->id())['items'][0]['manual_updated']);
    }

    public function test_saved_sku_without_supplier_cost_replaces_stale_yellow_result(): void
    {
        $p = $this->product();
        $v = $p->variants()->create(['title' => '2G-32G-A', 'price' => '403.82']);
        \App\Models\ProductPriceUpdate::create(['user_id' => auth()->id(), 'status' => 'completed', 'items' => [[
            'id' => $p->id, 'title' => $p->title, 'status' => 'completed', 'result' => ['variants' => [[
                'id' => $v->id, 'title' => '2G-32G', 'status' => 'skipped', 'reason' => 'Nessuna corrispondenza certa tramite SKU; prezzo invariato.',
            ]], 'supplier_variants' => 2, 'raised' => 0, 'unchanged' => 0, 'skipped' => 1],
        ]]]);
        $v->update(['meta' => ['source_product_id' => '123', 'source_sku_id' => '999',
            'supplier_match_manual' => ['matched_at' => now()->addMinute()->toIso8601String()]]]);

        $item = app(\App\Http\Controllers\CatalogPriceUpdateController::class)->snapshot(auth()->id())['items'][0];
        $this->assertTrue($item['manual_updated']);
        $this->assertSame('manual_updated', $item['status']);
        $this->assertSame('linked_unpriced', $item['result']['variants'][0]['status']);
        $this->assertSame('2G-32G-A', $item['result']['variants'][0]['title']);
        $this->assertSame(1, $item['result']['skipped']);
    }

    public function test_older_saved_matches_clear_stale_yellow_result(): void
    {
        $p = $this->product();
        $v = $p->variants()->create(['title' => '4G-WIFI 4GB-64GB', 'price' => '470.00', 'meta' => [
            'source_product_id' => '123', 'source_sku_id' => '999', 'variant_cost' => '188.39',
            'supplier_match_manual' => ['matched_at' => now()->subDay()->toIso8601String()],
            'price_update' => ['source_product_id' => '123', 'source_sku_id' => '999', 'pricing' => ['selling_price' => '505']],
        ]]);
        $run = \App\Models\ProductPriceUpdate::create(['user_id' => auth()->id(), 'status' => 'completed', 'items' => [[
            'id' => $p->id, 'title' => $p->title, 'status' => 'completed', 'result' => ['variants' => [[
                'id' => $v->id, 'title' => $v->title, 'status' => 'skipped', 'reason' => 'Nessuna corrispondenza certa tramite SKU; prezzo invariato.',
            ]], 'supplier_variants' => 1, 'raised' => 0, 'unchanged' => 0, 'skipped' => 1],
        ]]]);
        $item = app(\App\Http\Controllers\CatalogPriceUpdateController::class)->snapshot(auth()->id())['items'][0];
        $this->assertTrue($item['manual_updated']);
        $this->assertSame('manual_updated', $item['status']);
        $this->assertSame(0, $item['result']['skipped']);
        $this->assertSame('manual_matched', $item['result']['variants'][0]['status']);
        $this->post(route('price-update.resume', $run))->assertRedirect();
        $this->assertSame('completed', $run->fresh()->items[0]['status']);
    }

    public function test_can_delete_selected_local_variant_and_refresh_minimum_but_preserves_last_variant(): void
    {
        $p = $this->product();
        $a = $p->variants()->create(['title' => '2GB', 'sku' => 'small', 'price' => 100]);
        $b = $p->variants()->create(['title' => '8GB', 'sku' => 'large', 'price' => 400]);
        $this->deleteJson(route('supplier-variants.destroy', [$p, $a]))->assertOk();
        $this->assertDatabaseMissing('configurator_variants', ['id' => $a->id]);
        $this->assertSame('400.00', $p->fresh()->price_min);
        $this->assertSame('small', $p->fresh()->meta['deleted_variants'][0]['variant']['sku']);
        $this->assertSame(1, $p->variants()->count());
        $this->deleteJson(route('supplier-variants.destroy', [$p, $b]))->assertUnprocessable();
        $this->assertDatabaseHas('configurator_variants', ['id' => $b->id]);
        $other = ConfiguratorProduct::create(['handle' => 'other', 'category' => 'screen', 'title' => 'Other']);
        $this->deleteJson(route('supplier-variants.destroy', [$other, $b]))->assertNotFound();
        $this->actingAs(User::factory()->create(['is_admin' => false]))->deleteJson(route('supplier-variants.destroy', [$p, $b]))->assertForbidden();
    }

    public function test_explicitly_adding_supplier_variant_saves_formula_price_and_prevents_duplicates(): void
    {
        $p = $this->product();
        $old = $p->variants()->create(['title' => 'Old', 'price' => 900]);
        $this->mock(AutogenesiAliExpressApi::class, fn ($m) => $m->shouldReceive('product')->twice()->andReturn($this->response()));
        $url = route('supplier-variants.create', $p);
        $input = ['source_id' => '123', 'sku_id' => '999', 'title' => '8Core 8GB 128GB'];
        $this->postJson($url, $input)->assertOk()->assertJsonPath('app_variant.label', '8Core 8GB 128GB')->assertJsonPath('app_variant.price', '213.00');
        $this->assertSame(2, $p->variants()->count());
        $v = $p->variants()->whereKeyNot($old->id)->firstOrFail();
        $this->assertSame('100.00', $v->meta['variant_cost']);
        $this->assertSame('999', $v->meta['source_sku_id']);
        $this->assertNull($v->shopify_variant_id);
        $this->assertSame('213.00', $p->fresh()->price_min);
        $this->assertSame('900.00', $old->fresh()->price);
        $this->postJson($url, $input)->assertUnprocessable();
        $this->assertSame(2, $p->variants()->count());
    }

    public function test_manual_pairing_resets_higher_or_missing_price_to_the_active_rule(): void
    {
        $p = $this->product();
        $v = $p->variants()->create(['title' => '8GB', 'price' => 900]);
        $other = $p->variants()->create(['title' => 'Other', 'price' => 500]);
        $this->mock(AutogenesiAliExpressApi::class, fn ($m) => $m->shouldReceive('product')->twice()->andReturn($this->response()));
        $url = route('supplier-variants.match', [$p, $v]);
        $data = ['source_id' => '123', 'sku_id' => '999'];
        $this->postJson($url, $data)->assertOk()->assertJsonPath('result.variants.0.status', 'recalculated');
        $this->assertSame('213.00', $v->fresh()->price);
        $this->assertSame('213.00', $p->fresh()->price_min);
        $this->assertSame('reset_to_rule', $v->fresh()->meta['price_update']['mode']);
        $this->assertSame('500.00', $other->fresh()->price);
        $v->update(['price' => null]);
        $this->postJson($url, $data)->assertOk();
        $this->assertSame('213.00', $v->fresh()->price);
    }

    public function test_final_price_can_be_edited_after_pairing_without_changing_cost_or_rule_reference(): void
    {
        $p = $this->product(); $v = $p->variants()->create(['title' => '8GB', 'price' => 900]);
        $this->mock(AutogenesiAliExpressApi::class, fn ($m) => $m->shouldReceive('product')->twice()->andReturn($this->response()));
        $this->postJson(route('supplier-variants.match', [$p, $v]), ['source_id' => '123', 'sku_id' => '999'])->assertOk();
        $this->patch(route('imported-products.variants', $p), ['variants' => [['id' => $v->id, 'price' => '199.50']]])->assertRedirect();
        $this->assertSame('199.50', $v->fresh()->price);
        $this->assertSame('199.50', $p->fresh()->price_min);
        $this->assertSame('100.00', $v->fresh()->meta['variant_cost']);
        $this->assertSame('999', $v->fresh()->meta['source_sku_id']);
        $this->getJson(route('supplier-variants.show', $p))->assertOk()->assertJsonPath('app.0.price', '199.50')->assertJsonPath('app.0.rule_price', '213')
            ->assertJsonPath('app.0.supplier_cost', '100.00')->assertJsonPath('app.0.supplier_label', 'PX9 8GB 128GB')->assertJsonPath('app.0.sku_id', '999');
    }

    public function test_variant_list_reorders_after_final_price_changes(): void
    {
        $p = $this->product();
        $expensive = $p->variants()->create(['title' => '2G 32G 8Core', 'price' => 469]);
        $cheap = $p->variants()->create(['title' => '2G 64G 4Core', 'price' => 285]);
        $this->getJson(route('supplier-variants.show', $p))->assertOk()->assertJsonPath('app.0.id', $cheap->id);
        $this->patch(route('imported-products.variants', $p), ['variants' => [['id' => $expensive->id, 'price' => '250.00']]])->assertRedirect();
        $this->getJson(route('supplier-variants.show', $p))->assertOk()->assertJsonPath('app.0.id', $expensive->id);
    }

    public function test_attempt_with_new_link_saves_unambiguous_name_matches_and_leaves_other_variants(): void
    {
        $p = $this->product();
        $v = $p->variants()->create(['title' => '8Core 8GB 128GB', 'sku' => 'old-sku', 'price' => 900]);
        $other = $p->variants()->create(['title' => '2GB 32GB', 'price' => 300]);
        $this->mock(AutogenesiAliExpressApi::class, fn ($m) => $m->shouldReceive('product')->once()->withArgs(fn ($user, $id) => $id === '456')->andReturn($this->response()));
        $this->postJson(route('supplier-variants.attempt', $p), ['source_url' => 'https://es.aliexpress.com/item/456.html'])
            ->assertOk()->assertJsonPath('result.skipped', 1);
        $this->assertSame('213.00', $v->fresh()->price);
        $this->assertSame('999', $v->fresh()->meta['source_sku_id']);
        $this->assertArrayNotHasKey('supplier_match_required', $v->fresh()->meta);
        $this->assertSame('300.00', $other->fresh()->price);
        $this->assertTrue($other->fresh()->meta['supplier_match_required']);
        $this->assertSame('https://es.aliexpress.com/item/456.html', $p->fresh()->meta['source_url']);
    }

    public function test_name_match_prefers_plain_radio_over_same_memory_with_camera_or_hdt(): void
    {
        $p = $this->product();
        $v = $p->variants()->create(['title' => '2G 32G 8Core', 'price' => 500]);
        $offers = [
            ['source_id' => '123', 'sku_id' => 'cam', 'label' => '2G 32G 8Core CAM · China Mainland · núcleo cuádruple', 'cost' => '204.05', 'attr' => ''],
            ['source_id' => '123', 'sku_id' => 'plain', 'label' => '2G 32G 8Core · China Mainland · núcleo cuádruple', 'cost' => '187.94', 'attr' => ''],
            ['source_id' => '123', 'sku_id' => 'hdt', 'label' => '2G 32G 8Core HDT · China Mainland · núcleo cuádruple', 'cost' => '210.00', 'attr' => ''],
        ];
        $result = app(\App\Services\CatalogPriceUpdater::class)->apply($p->id, $offers, null, null, true, true);
        $this->assertSame(0, $result['skipped']);
        $this->assertSame('plain', $v->fresh()->meta['source_sku_id']);
        $this->assertSame('187.94', $v->fresh()->meta['variant_cost']);
    }

    public function test_name_match_distinguishes_lower_and_high_with_same_memory(): void
    {
        $p = $this->product();
        $lower = $p->variants()->create(['title' => 'Lower-2G 32G', 'price' => 500]);
        $high = $p->variants()->create(['title' => 'High-2G 32G', 'price' => 500]);
        $offers = [
            ['source_id' => '123', 'sku_id' => 'low', 'label' => 'Lower-2G 32G · Germania', 'cost' => '120.00', 'attr' => ''],
            ['source_id' => '123', 'sku_id' => 'high', 'label' => 'High-2G 32G · Germania', 'cost' => '130.00', 'attr' => ''],
            ['source_id' => '123', 'sku_id' => 'larger', 'label' => 'Lower-8G 128G · Germania', 'cost' => '280.00', 'attr' => ''],
        ];
        $result = app(\App\Services\CatalogPriceUpdater::class)->apply($p->id, $offers, null, null, true, true);
        $this->assertSame(0, $result['skipped']);
        $this->assertSame('low', $lower->fresh()->meta['source_sku_id']);
        $this->assertSame('high', $high->fresh()->meta['source_sku_id']);
    }

    public function test_name_match_distinguishes_a_and_b_even_when_letter_precedes_memory(): void
    {
        $p = $this->product();
        $a = $p->variants()->create(['title' => 'Lower-A-2G 32G', 'price' => 500]);
        $b = $p->variants()->create(['title' => 'Lower-B-2G 32G', 'price' => 500]);
        $offers = [
            ['source_id' => '123', 'sku_id' => 'b', 'label' => 'Lower-B-2G 32G · Polonia', 'cost' => '130.00', 'attr' => ''],
            ['source_id' => '123', 'sku_id' => 'a', 'label' => 'Lower-A-2G 32G · Polonia', 'cost' => '120.00', 'attr' => ''],
        ];
        $result = app(\App\Services\CatalogPriceUpdater::class)->apply($p->id, $offers, null, null, true, true);
        $this->assertSame(0, $result['skipped']);
        $this->assertSame('a', $a->fresh()->meta['source_sku_id']);
        $this->assertSame('b', $b->fresh()->meta['source_sku_id']);
    }

    public function test_name_match_chooses_cheapest_offer_only_for_identical_titles(): void
    {
        $p = $this->product();
        $v = $p->variants()->create(['title' => 'Lower-2G 32G-A', 'price' => 500]);
        $offers = [
            ['source_id' => '123', 'sku_id' => 'expensive', 'label' => 'Lower-2G 32G-A · Polonia', 'cost' => '150.00', 'attr' => ''],
            ['source_id' => '123', 'sku_id' => 'cheap', 'label' => 'Lower-2G 32G-A · Polonia', 'cost' => '120.00', 'attr' => ''],
            ['source_id' => '123', 'sku_id' => 'other-version', 'label' => 'Lower-2G 32G-B · Polonia', 'cost' => '90.00', 'attr' => ''],
        ];
        $result = app(\App\Services\CatalogPriceUpdater::class)->apply($p->id, $offers, null, null, true, true);
        $this->assertSame(0, $result['skipped']);
        $this->assertSame('cheap', $v->fresh()->meta['source_sku_id']);
    }

    public function test_name_match_respects_variant_version_letter(): void
    {
        $p = $this->product();
        $a = $p->variants()->create(['title' => '4Core 2G 32G-A', 'price' => 500]);
        $b = $p->variants()->create(['title' => '4Core 2G 32G-B', 'price' => 500]);
        $offers = [
            ['source_id' => '123', 'sku_id' => 'b', 'label' => 'PX1 (2GB 32GB)B · Polonia', 'cost' => '110.00', 'attr' => ''],
            ['source_id' => '123', 'sku_id' => 'a', 'label' => 'PX1 (2GB 32GB)A · Polonia', 'cost' => '100.00', 'attr' => ''],
        ];
        $result = app(\App\Services\CatalogPriceUpdater::class)->apply($p->id, $offers, null, null, true, true);
        $this->assertSame(0, $result['skipped']);
        $this->assertSame('a', $a->fresh()->meta['source_sku_id']);
        $this->assertSame('b', $b->fresh()->meta['source_sku_id']);
    }

    public function test_attempt_matches_prefixed_supplier_versions_and_corrects_existing_wrong_pair(): void
    {
        $p = $this->product();
        $a = $p->variants()->create(['title' => '2G 32G-A', 'price' => 500,
            'meta' => ['source_product_id' => '123', 'source_sku_id' => 'c']]);
        $b = $p->variants()->create(['title' => '2G 32G-B', 'price' => 500]);
        $c = $p->variants()->create(['title' => '2G 32G-C', 'price' => 500]);
        $rows = [];
        foreach (['c', 'b', 'a'] as $id) $rows[] = [
            'sku_id' => $id, 'sku_price' => '100.00', 'currency_code' => 'EUR',
            'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [[
                'sku_property_id' => 14, 'sku_property_value' => strtoupper($id).' 2G 32G',
            ]]],
        ];
        $this->mock(AutogenesiAliExpressApi::class, fn ($m) => $m->shouldReceive('product')->once()
            ->andReturn(['ae_item_sku_info_dtos' => ['ae_item_sku_info_d_t_o' => $rows]]));

        $this->postJson(route('supplier-variants.attempt', $p))->assertOk()->assertJsonPath('result.skipped', 0);
        $this->assertSame('a', $a->fresh()->meta['source_sku_id']);
        $this->assertSame('b', $b->fresh()->meta['source_sku_id']);
        $this->assertSame('c', $c->fresh()->meta['source_sku_id']);
    }

    public function test_create_version_duplicates_all_variants_once_per_letter_without_supplier_mapping(): void
    {
        $p = $this->product();
        $a = $p->variants()->create(['title' => '4Core 2G 32G', 'option_value' => '4Core 2G 32G', 'sku' => 'local-a', 'price' => 250,
            'meta' => ['source_sku_id' => 'supplier-a', 'variant_cost' => '100.00']]);
        $b = $p->variants()->create(['title' => '8Core 4G 64G', 'option_value' => '8Core 4G 64G', 'sku' => 'local-b', 'price' => 350]);

        $this->postJson(route('supplier-variants.create-version', $p))->assertOk()->assertJsonPath('letter', 'B')->assertJsonPath('created', 2);
        $this->assertSame('4Core 2G 32G-A', $a->fresh()->title);
        $this->assertSame('8Core 4G 64G-A', $b->fresh()->title);
        $this->postJson(route('supplier-variants.create-version', $p))->assertOk()->assertJsonPath('letter', 'C')->assertJsonPath('created', 2);
        $this->assertEqualsCanonicalizing([
            '4Core 2G 32G-A', '4Core 2G 32G-B', '4Core 2G 32G-C',
            '8Core 4G 64G-A', '8Core 4G 64G-B', '8Core 4G 64G-C',
        ], $p->variants()->pluck('title')->all());
        $clones = $p->variants()->whereNotIn('id', [$a->id, $b->id])->get();
        $this->assertCount(4, $clones);
        $this->assertCount(4, array_unique($clones->pluck('sku')->all()));
        foreach ($clones as $clone) $this->assertNull($clone->meta['source_sku_id'] ?? null);
        $this->assertSame('supplier-a', $a->fresh()->meta['source_sku_id']);
    }

    public function test_attempt_with_no_name_matches_keeps_original_link_and_prices(): void
    {
        $p = $this->product(); $v = $p->variants()->create(['title' => '4GB 64GB', 'price' => 900]);
        $this->mock(AutogenesiAliExpressApi::class, fn ($m) => $m->shouldReceive('product')->once()->andReturn($this->response()));
        $this->postJson(route('supplier-variants.attempt', $p), ['source_url' => 'https://es.aliexpress.com/item/456.html'])->assertUnprocessable();
        $this->assertSame('900.00', $v->fresh()->price);
        $this->assertNull($v->fresh()->meta);
        $this->assertSame('https://es.aliexpress.com/item/123.html', $p->fresh()->meta['source_url']);
    }

    public function test_can_rename_local_variant_without_changing_price_cost_or_shopify_identity(): void
    {
        $p = $this->product();
        $meta = ['source_sku_id' => '999', 'variant_cost' => '100.00'];
        $v = $p->variants()->create(['title' => 'Old', 'option_value' => 'Old', 'sku' => 'keep-sku', 'shopify_variant_id' => '123456', 'price' => 400, 'meta' => $meta]);
        $url = route('supplier-variants.rename', [$p, $v]);
        $this->patchJson($url, ['title' => '  8Core 8GB 128GB  '])->assertOk()->assertJsonPath('title', '8Core 8GB 128GB');
        $this->assertSame('8Core 8GB 128GB', $v->fresh()->title);
        $this->assertSame('8Core 8GB 128GB', $v->fresh()->option_value);
        $this->assertSame('400.00', $v->fresh()->price);
        $this->assertSame($meta, $v->fresh()->meta);
        $this->assertSame('keep-sku', $v->fresh()->sku);
        $this->assertSame('123456', (string) $v->fresh()->shopify_variant_id);
        $this->patchJson($url, ['title' => ''])->assertUnprocessable();
        $this->actingAs(User::factory()->create(['is_admin' => false]))->patchJson($url, ['title' => 'Changed'])->assertForbidden();
    }

    public function test_recreate_replaces_only_radio_variants_and_recalculates_prices(): void
    {
        $p = $this->product();
        $old = $p->variants()->create(['title' => 'Old', 'sku' => 'old', 'price' => 900]);
        $rows = [
            ['999', 'QS6 8Core 6G 64G', '100.00'], ['998', 'P2 4Core 2G 32G', '90.00'],
            ['997', 'P1 AI AHDC6', '70.00'], ['996', 'QS6 DVR', '110.00'],
            ['995', 'QS8 360', '120.00'], ['994', 'Marco adaptador', '15.00'],
            ['993', 'OBD cable', '10.00'],
        ];
        $raw = ['ae_item_sku_info_dtos' => ['ae_item_sku_info_d_t_o' => array_map(fn ($r) => [
            'sku_id' => $r[0], 'sku_price' => $r[2], 'currency_code' => 'EUR',
            'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [['sku_property_id' => 14, 'sku_property_value' => $r[1]]]],
        ], $rows)]];
        $this->mock(AutogenesiAliExpressApi::class, fn ($m) => $m->shouldReceive('product')->twice()->withArgs(fn ($user, $id) => $id === '123')->andReturn($raw));
        $this->postJson(route('supplier-variants.recreate', $p))->assertOk()->assertJsonPath('created', 2)->assertJsonPath('excluded', 5);
        $this->assertDatabaseMissing('configurator_variants', ['id' => $old->id]);
        $this->assertEqualsCanonicalizing(['999', '998'], $p->variants()->get()->map(fn ($v) => $v->meta['source_sku_id'])->all());
        $this->assertEqualsCanonicalizing(['8Core 6G 64G', '4Core 2G 32G'], $p->variants()->pluck('title')->all());
        $this->assertSame('213.00', $p->variants()->where('sku', 'AE-123-999')->firstOrFail()->price);
        $this->assertSame('203.00', $p->fresh()->price_min);
        $this->assertSame(['203.00', '213.00'], $p->variants()->orderBy('id')->pluck('price')->all());
        $this->getJson(route('supplier-variants.show', $p))->assertOk()->assertJsonPath('app.0.price', '203.00');
        $this->assertSame('old', $p->fresh()->meta['variant_recreation_history'][0]['variants'][0]['sku']);
    }

    public function test_recreate_with_no_eligible_offers_keeps_existing_variants_and_link(): void
    {
        $p = $this->product();
        $old = $p->variants()->create(['title' => 'Old', 'price' => 900]);
        $raw = ['ae_item_sku_info_dtos' => ['ae_item_sku_info_d_t_o' => [[
            'sku_id' => '997', 'sku_price' => '70.00', 'currency_code' => 'EUR',
            'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [['sku_property_id' => 14, 'sku_property_value' => 'P1 AI AHDC6']]],
        ]]]];
        $this->mock(AutogenesiAliExpressApi::class, fn ($m) => $m->shouldReceive('product')->once()->andReturn($raw));
        $this->postJson(route('supplier-variants.recreate', $p), ['source_url' => 'https://es.aliexpress.com/item/456.html'])->assertUnprocessable();
        $this->assertDatabaseHas('configurator_variants', ['id' => $old->id]);
        $this->assertSame('https://es.aliexpress.com/item/123.html', $p->fresh()->meta['source_url']);
    }

    public function test_crea_uguale_keeps_supplier_names_without_china_mainland(): void
    {
        $p = $this->product();
        $old = $p->variants()->create(['title' => 'Old', 'price' => 900]);
        $rows = [
            ['101', 'Q3 RMC version 12.3 · China Mainland', '120.00'],
            ['102', 'Q3 HN mmi 3g 12.3 · China Mainland', '100.00'],
            ['103', 'Q3 RMC version 12.3 · China Mainland', '130.00'],
            ['104', 'QS8 360 · China Mainland', '140.00'],
        ];
        $raw = ['ae_item_sku_info_dtos' => ['ae_item_sku_info_d_t_o' => array_map(fn ($r) => [
            'sku_id' => $r[0], 'sku_price' => $r[2], 'currency_code' => 'EUR',
            'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [['sku_property_id' => 14, 'sku_property_value' => $r[1]]]],
        ], $rows)]];
        $this->mock(AutogenesiAliExpressApi::class, fn ($m) => $m->shouldReceive('product')->once()->andReturn($raw));

        $this->postJson(route('supplier-variants.recreate-same', $p))->assertOk()->assertJsonPath('created', 2)->assertJsonPath('excluded', 2);
        $this->assertDatabaseMissing('configurator_variants', ['id' => $old->id]);
        $this->assertSame(['Q3 HN mmi 3g 12.3', 'Q3 RMC version 12.3'], $p->variants()->orderBy('id')->pluck('title')->all());
        $this->assertSame('101', $p->variants()->where('title', 'Q3 RMC version 12.3')->firstOrFail()->meta['source_sku_id']);
        $this->assertSame('213.00', $p->fresh()->price_min);
    }

    public function test_recreate_keeps_existing_shopify_variant_identity_for_same_supplier_sku(): void
    {
        $p = $this->product();
        $old = $p->variants()->create(['title' => 'Old name', 'sku' => 'old', 'shopify_variant_id' => '98765', 'price' => 900,
            'meta' => ['source_product_id' => '123', 'source_sku_id' => '999']]);
        $raw = $this->response();
        $raw['ae_item_sku_info_dtos']['ae_item_sku_info_d_t_o'][0]['ae_sku_property_dtos']['ae_sku_property_d_t_o'][0]['sku_property_value'] = 'PX9 8Core 8GB 128GB';
        $this->mock(AutogenesiAliExpressApi::class, fn ($m) => $m->shouldReceive('product')->once()->andReturn($raw));
        $this->postJson(route('supplier-variants.recreate', $p))->assertOk()->assertJsonPath('created', 1);
        $new = $p->variants()->firstOrFail();
        $this->assertNotSame($old->id, $new->id);
        $this->assertSame('98765', (string) $new->shopify_variant_id);
        $this->assertSame('213.00', $new->price);
    }

    public function test_recreate_is_blocked_for_cameras(): void
    {
        $p = $this->product(); $p->update(['category' => 'camera']);
        $this->postJson(route('supplier-variants.recreate', $p))->assertUnprocessable();
    }

    public function test_recreate_keeps_cheapest_offer_per_configuration(): void
    {
        $p = $this->product();
        $rows = [
            ['101', 'P1L (4 Núcleos 1G 16G) · Polonia', '90.00'],
            ['102', 'P1L (4 Núcleos 1G 16G) · España', '80.00'],
            ['103', 'QS6 (8 Núcleos 6GB 64GB) · Alemania', '120.00'],
            ['104', 'QS6 (8 Núcleos 6GB 64GB) · Francia', '110.00'],
            ['105', 'PX9 · Italia', '70.00'],
        ];
        $raw = ['ae_item_sku_info_dtos' => ['ae_item_sku_info_d_t_o' => array_map(fn ($r) => [
            'sku_id' => $r[0], 'sku_price' => $r[2], 'currency_code' => 'EUR',
            'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [['sku_property_id' => 14, 'sku_property_value' => $r[1]]]],
        ], $rows)]];
        $this->mock(AutogenesiAliExpressApi::class, fn ($m) => $m->shouldReceive('product')->once()->andReturn($raw));
        $this->postJson(route('supplier-variants.recreate', $p))->assertOk()->assertJsonPath('created', 2)->assertJsonPath('excluded', 3);
        $this->assertEqualsCanonicalizing(['102', '104'], $p->variants()->get()->map(fn ($v) => $v->meta['source_sku_id'])->all());
        $this->assertEqualsCanonicalizing(['4Core 1G 16G', '8Core 6G 64G'], $p->variants()->pluck('title')->all());
        $this->assertSame('193.00', $p->variants()->where('sku', 'AE-123-102')->firstOrFail()->price);
    }

    public function test_recreate_accepts_ram_rom_labels_and_replaces_existing_variants(): void
    {
        $p = $this->product();
        $old = $p->variants()->create(['title' => 'L494 4 pcs Bosch CD', 'price' => 2626.66]);
        $rows = [
            ['101', '8Core 4GB RAM 128GB ROM', '519.18'],
            ['102', '8Core 8GB RAM 128GB ROM', '535.44'],
            ['103', '4Core 2GB RAM 64GB ROM', '486.49'],
            ['104', '4Core 4GB RAM 64GB ROM', '480.00'],
            ['105', '8Core 4GB RAM 128GB ROM DVR', '540.00'],
            ['106', '8Core 4GB RAM 128GB ROM 360', '500.00'],
            ['107', '4GB RAM 128GB ROM', '510.00'],
            ['108', '4GB RAM 128GB ROM · España', '500.00'],
            ['109', 'SYNC2 128GB 8core · China Mainland', '490.00'],
        ];
        $raw = ['ae_item_sku_info_dtos' => ['ae_item_sku_info_d_t_o' => array_map(fn ($r) => [
            'sku_id' => $r[0], 'sku_price' => $r[2], 'currency_code' => 'EUR',
            'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [['sku_property_id' => 14, 'sku_property_value' => $r[1]]]],
        ], $rows)]];
        $this->mock(AutogenesiAliExpressApi::class, fn ($m) => $m->shouldReceive('product')->twice()->andReturn($raw));
        $this->getJson(route('supplier-variants.show', $p))->assertOk()
            ->assertJsonPath('aliexpress.5.recreate_name', '4G 128G')
            ->assertJsonPath('aliexpress.7.recreate_name', null);
        $this->postJson(route('supplier-variants.recreate', $p))->assertOk()->assertJsonPath('created', 5)->assertJsonPath('excluded', 4)->assertJsonCount(5, 'app');
        $this->assertDatabaseMissing('configurator_variants', ['id' => $old->id]);
        $this->assertEqualsCanonicalizing(['8Core 4G 128G', '8Core 8G 128G', '4Core 2G 64G', '4Core 4G 64G', '4G 128G'], $p->variants()->pluck('title')->all());
        $this->assertSame('108', $p->variants()->where('title', '4G 128G')->firstOrFail()->meta['source_sku_id']);
    }

    public function test_recreate_reads_supplier_memory_written_as_2_dash_32g(): void
    {
        $p = $this->product();
        $rows = [
            ['101', '2-32G no carplay', '85.58'],
            ['102', '2-32G carplay', '80.00'],
            ['103', '4-64G CAM 2K', '104.75'],
            ['104', 'SYNC2 128GB 8core', '90.00'],
        ];
        $raw = ['ae_item_sku_info_dtos' => ['ae_item_sku_info_d_t_o' => array_map(fn ($r) => [
            'sku_id' => $r[0], 'sku_price' => $r[2], 'currency_code' => 'EUR',
            'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [['sku_property_id' => 14, 'sku_property_value' => $r[1]]]],
        ], $rows)]];
        $this->mock(AutogenesiAliExpressApi::class, fn ($m) => $m->shouldReceive('product')->twice()->andReturn($raw));
        $this->getJson(route('supplier-variants.show', $p))->assertOk()
            ->assertJsonPath('aliexpress.0.recreate_name', '2G 32G')
            ->assertJsonPath('aliexpress.2.recreate_name', '4G 64G')
            ->assertJsonPath('aliexpress.3.recreate_name', null);
        $this->postJson(route('supplier-variants.recreate', $p))->assertOk()->assertJsonPath('created', 2);
        $this->assertSame('102', $p->variants()->where('title', '2G 32G')->firstOrFail()->meta['source_sku_id']);
        $this->assertNotNull($p->variants()->where('title', '4G 64G')->first());
    }

    public function test_recreate_reads_compact_supplier_memory_labels(): void
    {
        $p = $this->product();
        $rows = [
            ['101', '4G32G', '105.69'],
            ['102', '8G256G CPAA AHD DVR', '239.69'],
            ['103', '8G256G CPAA AHD', '273.69'],
            ['104', '6G128G CPAA AHD', '214.39'],
            ['105', '4G32G 360', '90.00'],
        ];
        $raw = ['ae_item_sku_info_dtos' => ['ae_item_sku_info_d_t_o' => array_map(fn ($r) => [
            'sku_id' => $r[0], 'sku_price' => $r[2], 'currency_code' => 'EUR',
            'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [['sku_property_id' => 14, 'sku_property_value' => $r[1]]]],
        ], $rows)]];
        $this->mock(AutogenesiAliExpressApi::class, fn ($m) => $m->shouldReceive('product')->twice()->andReturn($raw));
        $this->getJson(route('supplier-variants.show', $p))->assertOk()
            ->assertJsonPath('aliexpress.0.recreate_name', '4G 32G')
            ->assertJsonPath('aliexpress.2.recreate_name', '8G 256G')
            ->assertJsonPath('aliexpress.3.recreate_name', '6G 128G');
        $this->postJson(route('supplier-variants.recreate', $p))->assertOk()->assertJsonPath('created', 3);
        $this->assertSame('103', $p->variants()->where('title', '8G 256G')->firstOrFail()->meta['source_sku_id']);
    }

    public function test_recreate_reads_8_dash_256_without_units_and_keeps_versions_separate(): void
    {
        $p = $this->product();
        $rows = [
            ['101', 'B 8-256 2K AHD DVR', '80.00'],
            ['102', 'B 8-256 AHD', '100.00'],
            ['103', 'A 8-256 AHD DVR', '70.00'],
            ['104', 'A 8-256 AHD', '90.00'],
        ];
        $raw = ['ae_item_sku_info_dtos' => ['ae_item_sku_info_d_t_o' => array_map(fn ($r) => [
            'sku_id' => $r[0], 'sku_price' => $r[2], 'currency_code' => 'EUR',
            'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [['sku_property_id' => 14, 'sku_property_value' => $r[1]]]],
        ], $rows)]];
        $this->mock(AutogenesiAliExpressApi::class, fn ($m) => $m->shouldReceive('product')->twice()->andReturn($raw));
        $this->getJson(route('supplier-variants.show', $p))->assertOk()
            ->assertJsonPath('aliexpress.1.recreate_name', '8G 256G-B')
            ->assertJsonPath('aliexpress.3.recreate_name', '8G 256G-A');
        $this->postJson(route('supplier-variants.recreate', $p))->assertOk()->assertJsonPath('created', 2);
        $this->assertSame('102', $p->variants()->where('title', '8G 256G-B')->firstOrFail()->meta['source_sku_id']);
        $this->assertSame('104', $p->variants()->where('title', '8G 256G-A')->firstOrFail()->meta['source_sku_id']);
    }

    public function test_recreate_uses_dvr_only_when_plain_configuration_is_missing(): void
    {
        $p = $this->product();
        $rows = [
            ['101', '8Core 12G 256G DVR', '200.00'],
            ['102', '8Core 12G 256G 360', '180.00'],
            ['103', '8Core 4G 64G DVR', '90.00'],
            ['104', '8Core 4G 64G', '100.00'],
        ];
        $raw = ['ae_item_sku_info_dtos' => ['ae_item_sku_info_d_t_o' => array_map(fn ($r) => [
            'sku_id' => $r[0], 'sku_price' => $r[2], 'currency_code' => 'EUR',
            'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [['sku_property_id' => 14, 'sku_property_value' => $r[1]]]],
        ], $rows)]];
        $this->mock(AutogenesiAliExpressApi::class, fn ($m) => $m->shouldReceive('product')->once()->andReturn($raw));
        $this->postJson(route('supplier-variants.recreate', $p))->assertOk()->assertJsonPath('created', 2);
        $this->assertSame('101', $p->variants()->where('title', '8Core 12G 256G')->firstOrFail()->meta['source_sku_id']);
        $this->assertSame('104', $p->variants()->where('title', '8Core 4G 64G')->firstOrFail()->meta['source_sku_id']);
    }

    public function test_recreate_reads_cores_spelled_in_supplier_language(): void
    {
        $updater = app(\App\Services\CatalogPriceUpdater::class);
        $this->assertSame('8Core 4G 64G', $updater->recreatedVariantName('4GB ram X 64GB rom · Ocho Núcleos'));
        $this->assertSame('4Core 2G 32G', $updater->recreatedVariantName('2GB RAM X 32GB ROM · Cuatro Núcleos'));
        $this->assertSame('8Core 8G 128G-C', $updater->recreatedVariantName('S8 (8G 128)-C · Polonia'));
    }
}
