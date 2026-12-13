<?php

namespace Tests\Feature;

use App\Models\ConfiguratorProduct;
use App\Services\CatalogPriceUpdater;
use App\Services\RadioVariantConfigurations;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class RadioVariantConfigurationMatchTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp(); Storage::fake('local');
    }

    private function product(): ConfiguratorProduct
    {
        return ConfiguratorProduct::create(['handle' => 'radio-'.bin2hex(random_bytes(4)), 'title' => 'Radio Ford', 'category' => 'screen',
            'meta' => ['source_url' => 'https://es.aliexpress.com/item/123.html']]);
    }

    public function test_cam_and_dvr_letters_match_local_suffixes_without_crossing_versions_or_memory(): void
    {
        $s = app(CatalogPriceUpdater::class);
        $this->assertTrue($s->compatibleNames('4CORE 2G-32G-A', '2-32G CAM A'));
        $this->assertTrue($s->compatibleNames('4CORE 2G-32G-B', '2-32G DVR B'));
        $this->assertFalse($s->compatibleNames('4CORE 2G-32G-A', '2-32G CAM B'));
        $this->assertFalse($s->compatibleNames('4CORE 2G-32G-A', '4-64G CAM A'));
        $this->assertTrue($s->compatibleNames('8CORE 8G 256G-B', '7862 8-256G DVR B'));
    }

    public function test_low_and_high_match_the_same_level_despite_a_local_version_suffix(): void
    {
        $s = app(CatalogPriceUpdater::class); $profile = RadioVariantConfigurations::PROFILE;
        $this->assertTrue($s->compatibleNames('8Core 8G 128G Low-A', 'QS8 Low · Francia', $profile));
        $this->assertTrue($s->compatibleNames('8Core 8G 128G High-B', 'QS8 High · Francia', $profile));
        $this->assertTrue($s->compatibleNames('8Core 8G 128G Low-A', 'QS8 Lower · Francia', $profile));
        $this->assertFalse($s->compatibleNames('8Core 8G 128G Low-A', 'QS8 High · Francia', $profile));
        $this->assertFalse($s->compatibleNames('8Core 8G 128G High-B', 'QS8 Low · Francia', $profile));
        $this->assertFalse($s->compatibleNames('8Core 8G 128G Low-A', 'QS6 Low · Francia', $profile));
        $this->assertFalse($s->compatibleNames('8Core 8G 128G Low-A', '8Core 8G 128G Low-B', $profile));
        $this->assertFalse($s->compatibleNames('8Core 8G 128G Low-A', '8Core 8G 128G Low-B · Francia', $profile));
        $this->assertTrue($s->compatibleNames('8Core 8G 128G Low-A', '8Core 8G 128G Low-A · Francia', $profile));
        $this->assertFalse($s->compatibleNames('8Core 8G 128G-A', 'QS8 · Francia', $profile));
        $this->assertSame('8Core 8G 128G Low', $s->recreatedVariantName('QS8 Low · Francia', $profile));
        $this->assertSame('8Core 8G 128G High', $s->recreatedVariantName('QS8 High · Francia', $profile));
    }

    public function test_spaced_cp_codes_keep_their_verified_memory_configuration(): void
    {
        $s = app(CatalogPriceUpdater::class); $profile = RadioVariantConfigurations::PROFILE;
        $this->assertSame('T2CP', app(RadioVariantConfigurations::class)->code('T2 CP High'));
        $this->assertSame('4Core 2G 32G High', $s->recreatedVariantName('T2 CP High · Francia', $profile));
        $this->assertTrue($s->compatibleNames('4Core 2G 32G High-B', 'T2 CP High · Francia', $profile));
        $this->assertFalse($s->compatibleNames('4Core 4G 64G High-B', 'T2 CP High · Francia', $profile));
    }

    private function raw(string $brand, array $labels, string $cpu = ''): array
    {
        return ['ae_item_base_info_dto' => ['subject' => $brand.' car radio '.$cpu],
            'ae_item_sku_info_dtos' => ['ae_item_sku_info_d_t_o' => array_map(fn ($label, $i) => ['sku_id' => (string) ($i + 1), 'sku_price' => '100.00', 'currency_code' => 'EUR',
                'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [['property_value_definition_name' => $label]]]], $labels, array_keys($labels))]];
    }

    public function test_bmw_variants_match_compact_memory_without_crossing_platform_or_cpu(): void
    {
        $updater = app(\App\Services\CatalogPriceUpdater::class);
        $this->assertTrue($updater->compatibleNames('8G 64G F20 NBT', '8G64 F20 NBT · Polonia'));
        $this->assertTrue($updater->compatibleNames('Qualcomm 8G 64G F20 NBT', 'Q8G64 F20 NBT · Polonia'));
        $this->assertFalse($updater->compatibleNames('8G 64G F20 NBT', '8G64 F30 EVO · China Mainland'));
        $this->assertFalse($updater->compatibleNames('8G 64G F20 NBT', 'Q8G64 F20 NBT · Polonia'));
        $this->assertSame('Qualcomm 8G 64G F20 NBT', $updater->recreatedVariantName('Q8G64 F20 NBT · Polonia'));
    }

    public function test_known_brands_match_table_codes_to_app_memory_and_cpu(): void
    {
        $s = app(CatalogPriceUpdater::class);
        foreach (['OSSURET', 'HIZPO'] as $brand) foreach (['QS1' => '8Core 3GB 32GB', 'QS2' => '8Core 4GB 32GB', 'QS4' => '8Core 4GB 32GB',
            'QS6' => '8Core 6GB 64GB', 'QS8' => '8Core 8GB 128GB', 'T1' => '4Core 1GB 32GB', 'T2CP' => '4Core 2GB 32GB', 'T3CP' => '4Core 2GB 64GB', 'P1' => '4Core 1GB 32GB', 'P2CP' => '4Core 2GB 32GB', 'P3CP' => '4Core 2GB 64GB'] as $code => $name) {
            $p = $this->product(); $v = $p->variants()->create(['title' => $name, 'sku' => 'legacy', 'price' => 100]);
            $result = $s->apply($p->id, $s->offers($this->raw($brand, [$code]), '123'), null, null, true, $brand === 'HIZPO');
            $this->assertSame(0, $result['skipped'], $brand.' '.$code);
            $this->assertSame($code, $v->fresh()->meta['price_update']['configuration_code']);
            $this->assertSame($name, $v->fresh()->title);
        }
    }

    public function test_unknown_brands_do_not_inherit_the_table_without_family_evidence(): void
    {
        $s = app(CatalogPriceUpdater::class); $p = $this->product();
        $p->variants()->create(['title' => '8Core 6GB 64GB', 'price' => 100]);
        $raw = $this->raw('Other brand', ['QS4', 'QS6', 'T3CP']);
        $this->assertNull(app(RadioVariantConfigurations::class)->profile($raw));
        $this->assertSame(1, $s->apply($p->id, $s->offers($raw, '123'), null, null, true, true)['skipped']);
        $raw = $this->raw('Other brand', ['QS4', 'QS6', 'T3CP'], 'Qualcomm 6115');
        $this->assertSame(RadioVariantConfigurations::PROFILE, app(RadioVariantConfigurations::class)->profile($raw));
        $this->assertSame(0, $s->apply($p->id, $s->offers($raw, '123'), null, null, true, true)['skipped']);
    }

    public function test_qs2_and_qs4_are_ambiguous_by_memory_but_exact_code_disambiguates(): void
    {
        $s = app(CatalogPriceUpdater::class); $p = $this->product();
        $v = $p->variants()->create(['title' => '8Core 4GB 32GB', 'price' => 100]);
        $offers = $s->offers($this->raw('HIZPO', ['QS2', 'QS4']), '123');
        $this->assertSame(1, $s->apply($p->id, $offers, null, null, true, true)['skipped']);
        $v->update(['title' => 'QS4']);
        $this->assertSame(0, $s->apply($p->id, $offers, null, null, true, true)['skipped']);
        $this->assertSame('2', $v->fresh()->meta['source_sku_id']);
    }

    public function test_p1l_memory_is_known_but_cpu_is_not_assumed_and_p_is_not_t(): void
    {
        $s = app(CatalogPriceUpdater::class); $p = $this->product();
        $v = $p->variants()->create(['title' => '1GB 16GB', 'price' => 100]);
        $offers = $s->offers($this->raw('HIZPO', ['P1L']), '123');
        $this->assertSame(0, $s->apply($p->id, $offers, null, null, true, true)['skipped']);
        $this->assertSame('P1L', $v->fresh()->meta['price_update']['configuration_code']);
        $v->update(['title' => 'P3CP']);
        $this->assertSame(1, $s->apply($p->id, $s->offers($this->raw('HIZPO', ['T3CP']), '123'), null, null, true, true)['skipped']);
        $this->assertNull(app(RadioVariantConfigurations::class)->profile($this->raw('Other brand', ['P1', 'P2CP', 'P3CP'])));
        $this->assertSame(RadioVariantConfigurations::PROFILE, app(RadioVariantConfigurations::class)->profile($this->raw('Other brand', ['QS4', 'QS6', 'P3CP'], 'Allwinner A100')));
    }

    public function test_s_series_is_an_alias_of_qs_only_in_the_recognized_profile(): void
    {
        $s = app(CatalogPriceUpdater::class);
        foreach (['S1' => '8Core 3GB 32GB', 'S2' => '8Core 4GB 32GB', 'S4' => '8Core 4GB 32GB', 'S6' => '8Core 6GB 64GB', 'S8' => '8Core 8GB 128GB'] as $code => $name) {
            $p = $this->product(); $v = $p->variants()->create(['title' => $name, 'price' => 100]);
            $this->assertSame(0, $s->apply($p->id, $s->offers($this->raw('HIZPO', [$code]), '123'), null, null, true, true)['skipped']);
            $this->assertSame('Q'.$code, $v->fresh()->meta['price_update']['configuration_code']);
            $v->update(['title' => 'Q'.$code]);
            $this->assertSame(0, $s->apply($p->id, $s->offers($this->raw('OSSURET', [$code]), '123'), null, null, true, true)['skipped']);
        }
        $p = $this->product(); $p->variants()->create(['title' => '8Core 6GB 64GB', 'price' => 100]);
        $this->assertSame(1, $s->apply($p->id, $s->offers($this->raw('Other brand', ['S6']), '123'), null, null, true, true)['skipped']);
        $this->assertSame('QS6', app(RadioVariantConfigurations::class)->code('QS6 / S6'));
        $this->assertNull(app(RadioVariantConfigurations::class)->code('S9'));
    }

    public function test_s_and_qs_variants_with_6115_in_the_sku_names_can_be_recreated(): void
    {
        $s = app(CatalogPriceUpdater::class);
        $raw = $this->raw('Other brand', ['P3CP(2G 64G)', 'QS1-6115 System', 'S1-7862 System', 'QS6-6115 System', 'S6-7862 System']);
        $this->assertSame(RadioVariantConfigurations::PROFILE, app(RadioVariantConfigurations::class)->profile($raw));
        $offers = $s->offers($raw, '123');
        $this->assertSame('8Core 3G 32G', $s->recreatedVariantName($offers[1]['label'], $offers[1]['configuration_profile']));
        $this->assertSame('8Core 3G 32G', $s->recreatedVariantName($offers[2]['label'], $offers[2]['configuration_profile']));
        $this->assertSame('8Core 6G 64G', $s->recreatedVariantName($offers[3]['label'], $offers[3]['configuration_profile']));
        $this->assertSame('8Core 6G 64G', $s->recreatedVariantName($offers[4]['label'], $offers[4]['configuration_profile']));
    }

    public function test_conflicting_specifications_unknown_codes_and_t0_cpu_stay_unmatched(): void
    {
        $s = app(CatalogPriceUpdater::class);
        foreach ([['8Core 4GB 64GB', 'QS6 4GB 64GB'], ['4Core 6GB 64GB', 'QS6'], ['4Core 1GB 16GB', 'T0'], ['4Core 1GB 16GB', 'P1L'], ['8Core 8GB 256GB', 'QS9']] as [$name, $label]) {
            $p = $this->product(); $p->variants()->create(['title' => $name, 'price' => 100]);
            $this->assertSame(1, $s->apply($p->id, $s->offers($this->raw('OSSURET', [$label]), '123'), null, null, true, true)['skipped']);
        }
    }

    public function test_v1_pro_and_v1_plus_determine_cores_for_matching_and_recreation(): void
    {
        $s = app(CatalogPriceUpdater::class);
        $p = $this->product();
        $four = $p->variants()->create(['title' => '4Core 2G 32G', 'price' => 100]);
        $eight = $p->variants()->create(['title' => '8Core 2G 32G', 'price' => 100]);
        $offers = $s->offers($this->raw('Other brand', ['V1 Pro (2G 32G)', 'V1 Plus (2G 32G)']), '123');

        $this->assertSame('4Core 2G 32G', $s->recreatedVariantName($offers[0]['label']));
        $this->assertSame('8Core 2G 32G', $s->recreatedVariantName($offers[1]['label']));
        $this->assertSame(0, $s->apply($p->id, $offers, null, null, true, true)['skipped']);
        $this->assertSame('1', $four->fresh()->meta['source_sku_id']);
        $this->assertSame('2', $eight->fresh()->meta['source_sku_id']);
    }

    public function test_junsun_v2_and_later_are_eight_core_only(): void
    {
        $s = app(CatalogPriceUpdater::class);
        $raw = $this->raw('Junsun', ['V2 (2G 32G)', 'V3 (4G 64G)', 'V7 (8G 256G)']);
        $this->assertSame(RadioVariantConfigurations::JUNSUN_PROFILE, app(RadioVariantConfigurations::class)->profile($raw));
        $offers = $s->offers($raw, '123');
        foreach (['8Core 2G 32G', '8Core 4G 64G', '8Core 8G 256G'] as $i => $name) {
            $this->assertSame($name, $s->recreatedVariantName($offers[$i]['label'], $offers[$i]['configuration_profile']));
        }

        $p = $this->product();
        $four = $p->variants()->create(['title' => '4Core 2G 32G', 'price' => 100]);
        $eight = $p->variants()->create(['title' => '8Core 2G 32G', 'price' => 100]);
        $this->assertSame(1, $s->apply($p->id, [$offers[0]], null, null, true, true)['skipped']);
        $this->assertNull($four->fresh()->meta['source_sku_id'] ?? null);
        $this->assertSame('1', $eight->fresh()->meta['source_sku_id']);
        $this->assertSame('2G 32G', $s->recreatedVariantName('V2 (2G 32G)'));
    }

    public function test_srnubi_codes_recreate_and_match_variants_without_confusing_model_letters_with_versions(): void
    {
        $s = app(CatalogPriceUpdater::class);
        $models = [
            'G20-C' => '8Core 4G 64G', 'G20-D' => '8Core 6G 128G',
            'G20-E' => '8Core 8G 128G', 'G20-F' => '8Core 8G 256G',
            'T10' => '8Core 4G 32G', 'TS18' => '8Core 2G 32G',
            'T3L Plus' => '4Core 2G 32G', 'T6C' => '4Core 2G 64G',
            'T3L' => '4Core 1G 32G', 'K3' => '4Core 1G 16G',
        ];

        foreach ($models as $code => $name) {
            $offers = $s->offers($this->raw('Srnubi', [$code]), '123');
            $this->assertSame(RadioVariantConfigurations::SRNUBI_PROFILE, $offers[0]['configuration_profile']);
            $this->assertSame($name, $s->recreatedVariantName($code, $offers[0]['configuration_profile']), $code);
            $p = $this->product();
            $v = $p->variants()->create(['title' => $name, 'price' => 100]);
            $this->assertSame(0, $s->apply($p->id, $offers, null, null, true, true)['skipped'], $code);
            $this->assertSame(app(RadioVariantConfigurations::class)->code($code), $v->fresh()->meta['price_update']['configuration_code']);
        }

        $this->assertNull($s->variantVersion('G20-C'));
        $this->assertNull($s->recreatedVariantName('G20-C'));
        $this->assertNull(app(RadioVariantConfigurations::class)->profile($this->raw('Other brand', ['G20-C'])));
    }
}
