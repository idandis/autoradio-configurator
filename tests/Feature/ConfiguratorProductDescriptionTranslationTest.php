<?php

namespace Tests\Feature;

use App\Models\ConfiguratorProduct;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class ConfiguratorProductDescriptionTranslationTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_imports_november_fifth_catalogs_without_external_requests(): void
    {
        Http::preventStrayRequests();
        config(['services.openai.api_key' => null]);
        $handles = [
            'autoradio-android-con-carplay-y-gps-para-opel-zafira-tourer-vauxhall-zafira-2011-2016-multimedia-2-din',
            'autoradio-android-estilo-tesla-con-pantalla-vertical-9-7-para-opel-zafira-c-vauxhall-gps-multimedia-2-din',
            'pantalla-android-10-1-para-nissan-navara-np300-2014-2023-con-carplay-4g-y-soporte-camara-360-original',
            'autoradio-android-10-2-1-din-para-renault-latitude-y-renault-laguna-carplay-5g-wifi-mirror-link',
            'bmw-serie-5-e39-x5-e53-m5-1996-2007-ae-1005010332200179',
            'citroen-c4-grand-picasso-2006-2013-ae-1005012645079689',
            'hyundai-encino-kona-2018-2022-ae-1005007506396999',
            'opel-astra-j-2009-2018-ae-1005007712837802',
            'citroen-saxo-1996-2003-ae-1005013445297851',
            'citroen-xsara-picasso-1999-2010-ae-1005012872013801',
            'ford-mondeo-3-2000-2007-ae-1005013260877939',
            'opel-1astra-h-1zafira-b-2004-2014-ae-1005012748685803',
            'opel-1combo-1corsa-1tigra-2001-2011-ae-1005013261715147',
            'renault-megane-1995-2003-ae-1005012156068818',
            'fiat-tipo-2020-2020-ae-1005013423271459',
            'kia-ceed-2018-2022-ae-1005012763646975',
            'mazda-cx-30-2020-2020-ae-1005013148037456',
            'mercedes-benz-1c-clase-c-1glc-1v-clase-v-1x-x253-2019-2023-ae-1005012977866006',
            'peugeot-13008-14008-15008-2016-2022-ae-1005010193628165',
            'peugeot-2008-2012-2018-ae-1005013053995831',
            'renault-kadjar-2020-2020-ae-1005013230296044',
            'seat-ateca-2016-2021-ae-1005010250614528',
            'skoda-fabia-2020-2020-ae-1005006808795149',
            'skoda-kamiq-2020-2022-ae-1005011841844054',
            'skoda-superb-3-2015-2019-ae-1005012913016913',
            'volkswagen-polo-mk6-vi-2020-2022-ae-1005012527087733',
            '9-7inch-android-for-renault-clio5-clio-5-2019-2021-car-radio-multimedia-navigation-wireless-bt-carplay-multimedia-screen-stereo',
            'citroen-c3-aircross-2020-2020-ae-1005010319633755',
            'citroen-c5-aircross-2020-2020-ae-1005007967046585',
            'fiat-500x-2020-2020-ae-1005012092589765',
            'ford-ecosport-2020-2020-ae-1005013503429812',
            'hyundai-kona-2017-2020-ae-1005009132362965',
            'kia-ceed-2020-2020-ae-1005013496785363',
            'kia-stonic-2020-2020-ae-1005012798484336',
            'opel-crossland-2020-2020-ae-1005012180979983',
            'peugeot-2008-2013-2019-ae-1005008593938688',
            'renault-zoe-2020-2020-ae-1005011682508067',
            'skoda-karoq-2020-2020-ae-1005013101848740',
            'tesla-model-3-2020-2020-ae-1005012567416988',
            'volvo-xc40-2020-2020-ae-1005013211923100',
        ];
        $catalogs = [];
        foreach (['it', 'en'] as $locale) {
            foreach (['titles', 'descriptions'] as $kind) {
                $catalogs[$locale][$kind] = json_decode(file_get_contents(resource_path("data/screen-{$kind}-{$locale}.json")), true, 512, JSON_THROW_ON_ERROR);
            }
        }
        foreach ($handles as $handle) {
            ConfiguratorProduct::create([
                'handle' => $handle, 'category' => 'screen',
                'title' => $catalogs['it']['titles'][$handle]['source'],
                'body_html' => $catalogs['it']['descriptions'][$handle]['source'],
            ]);
        }
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('dashboard.database.migrate'))->assertRedirect()->assertSessionHasNoErrors();
        foreach (ConfiguratorProduct::all() as $product) {
            foreach (['it', 'en'] as $locale) {
                foreach (['titles' => 'title', 'descriptions' => 'body_html'] as $kind => $column) {
                    $entry = $catalogs[$locale][$kind][$product->handle];
                    $this->assertSame($entry['source'], $product->$column);
                    $this->assertSame($entry['translation'], $product->{$column.'_'.$locale});
                }
                preg_match_all('/<[^>]*>/', $product->body_html, $a);
                preg_match_all('/<[^>]*>/', $product->{'body_html_'.$locale}, $b);
                $this->assertSame($a[0], $b[0]);
                preg_match_all('/\d+(?:[.,]\d+)*/', $product->body_html, $a);
                preg_match_all('/\d+(?:[.,]\d+)*/', $product->{'body_html_'.$locale}, $b);
                $this->assertSame($a[0], $b[0]);
            }
        }
        $resolver = app(\App\Services\VehicleImageResolver::class);
        foreach ([
            ['PEUGEOT', '2008', 2013, 'peugeot-2008-2013-2019.webp'],
            ['HYUNDAI', 'KONA', 2017, 'hyundai-kona-2017-2020.webp'],
            ['VOLVO', 'XC40', 2020, 'volvo-xc40-2020-2020.webp'],
            ['OPEL', 'CROSSLAND', 2020, 'opel-crossland-2020-2020.webp'],
            ['RENAULT', 'ZOE', 2020, 'renault-zoe-2020-2020.webp'],
            ['SKODA', 'KAROQ', 2020, 'skoda-karoq-2020-2020.webp'],
            ['CITROEN', 'C3 AIRCROSS', 2020, 'citroen-c3-aircross-2020-2020.webp'],
            ['TESLA', 'MODEL 3', 2020, 'tesla-model-3-2020-2020.webp'],
            ['KIA', 'CEED', 2020, 'kia-ceed-2020-2020.webp'],
            ['CITROEN', 'C5 AIRCROSS', 2020, 'citroen-c5-aircross-2020-2020.webp'],
            ['FIAT', '500X', 2020, 'fiat-500x-2020-2020.webp'],
            ['FORD', 'ECOSPORT', 2020, 'ford-ecosport-2020-2020.webp'],
            ['KIA', 'STONIC', 2020, 'kia-stonic-2020-2020.webp'],
        ] as [$brand, $model, $year, $filename]) {
            $this->assertSame($filename, $resolver->resolveFilename($brand, $model, $year));
        }
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('postImportTasks.translationCount', 0)
            ->where('postImportTasks.descriptionTranslationCount', 0));
    }

    public function test_dashboard_imports_november_catalogs_with_copied_spaces_and_clears_tasks(): void
    {
        Http::preventStrayRequests();
        config(['services.openai.api_key' => null]);
        $handles = [
            'screen' => [
                'autoradio-9-11-5-2din-carplay-para-skoda-octavia-a7-2013-2018',
                'radio-android-9-dacia-duster-2018-2019-mazda-6-2012-2016',
                'pantalla-tesla-9-7-android-15-con-carplay-y-4g-para-renault-scenic-iv-2016-2020-gps-dsp-y-control-volante',
            ],
            'camera' => ['camara-360-ahd-para-navegacion-android-1080p-8k', 'hicamrui-rear-view-camera-for-toyota-rav4-rav-4-v-xa50-2019-2020-2021-oem-radio-back-up-parking-camera-accessories'],
            'speaker' => ['sony-xs-nw1202e-subwoofer-30cm-12-300w'],
        ];
        $catalogs = [];
        foreach ($handles as $category => $items) {
            foreach (['it', 'en'] as $locale) {
                foreach (['titles', 'descriptions'] as $kind) {
                    $catalogs[$category][$locale][$kind] = json_decode(file_get_contents(resource_path("data/{$category}-{$kind}-{$locale}.json")), true);
                }
            }
            foreach ($items as $handle) {
                ConfiguratorProduct::create([
                    'handle' => $handle, 'category' => $category,
                    'title' => $catalogs[$category]['it']['titles'][$handle]['source'],
                    'body_html' => str_replace("\u{00A0}", ' ', $catalogs[$category]['it']['descriptions'][$handle]['source']),
                ]);
            }
        }
        $originals = ConfiguratorProduct::all()->keyBy('handle');
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('dashboard.database.migrate'))->assertRedirect()->assertSessionHasNoErrors();
        foreach (ConfiguratorProduct::all() as $product) {
            $this->assertSame($originals[$product->handle]->title, $product->title);
            $this->assertSame($originals[$product->handle]->body_html, $product->body_html);
            foreach (['it', 'en'] as $locale) {
                $data = $catalogs[$product->category][$locale];
                $this->assertSame($data['titles'][$product->handle]['translation'], $product->{'title_'.$locale});
                $this->assertSame($data['descriptions'][$product->handle]['translation'], $product->{'body_html_'.$locale});
                preg_match_all('/<[^>]*>/', $product->body_html, $a);
                preg_match_all('/<[^>]*>/', $product->{'body_html_'.$locale}, $b);
                $this->assertSame($a[0], $b[0]);
            }
        }
        $resolver = app(\App\Services\VehicleImageResolver::class);
        foreach (range(2016, 2024) as $year) {
            $this->assertSame('renault-scenic-2016-2024.webp', $resolver->resolveFilename('RENAULT', 'Scenic', $year));
        }
        foreach (range(2015, 2020) as $year) {
            $this->assertSame('hyundai-tucson-2015-2018.webp', $resolver->resolveFilename('HYUNDAI', 'Tucson', $year));
        }
        $this->assertSame('hyundai-tucson-2011-2017.webp', $resolver->resolveFilename('HYUNDAI', 'Tucson', 2011));
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('postImportTasks.translationCount', 0)
            ->where('postImportTasks.descriptionTranslationCount', 0)
            ->where('postImportTasks.imageCount', 0));
    }

    public function test_dashboard_imports_lexus_rx_translations_and_clears_tasks(): void
    {
        Http::preventStrayRequests();
        config(['services.openai.api_key' => null]);
        $handle = 'pantalla-12-3-2din-android-para-lexus-rx-2015-2019';
        $catalogs = [];
        foreach (['it', 'en'] as $locale) {
            foreach (['titles', 'descriptions'] as $kind) {
                $catalogs[$locale][$kind] = json_decode(file_get_contents(resource_path("data/screen-{$kind}-{$locale}.json")), true)[$handle];
            }
        }
        $product = ConfiguratorProduct::create([
            'handle' => $handle, 'category' => 'screen',
            'title' => $catalogs['it']['titles']['source'],
            'body_html' => $catalogs['it']['descriptions']['source'],
            'brand' => 'LEXUS', 'model' => 'RX', 'year_from' => 2009, 'year_to' => 2019,
        ]);
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('dashboard.database.migrate'))->assertRedirect()->assertSessionHasNoErrors();
        $product->refresh();
        foreach (['it', 'en'] as $locale) {
            foreach (['titles' => 'title', 'descriptions' => 'body_html'] as $kind => $column) {
                $entry = $catalogs[$locale][$kind];
                $this->assertSame($entry['source'], $product->$column);
                $this->assertSame($entry['translation'], $product->{$column.'_'.$locale});
            }
            preg_match_all('/<[^>]*>/', $product->body_html, $a);
            preg_match_all('/<[^>]*>/', $product->{'body_html_'.$locale}, $b);
            $this->assertSame($a[0], $b[0]);
        }
        foreach (range(2009, 2019) as $year) {
            $image = $year < 2015 ? 'lexus-rx-2009-2019.webp' : 'lexus-rx-2015-2019.webp';
            $this->assertSame($image, app(\App\Services\VehicleImageResolver::class)->resolveFilename('LEXUS', 'RX', $year));
        }
        $this->assertCount(0, app(\App\Services\VehicleImageGenerator::class)->missingVehicles());
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('postImportTasks.translationCount', 0)
            ->where('postImportTasks.descriptionTranslationCount', 0));
    }

    public function test_dashboard_imports_autumn_catalogs_and_clears_tasks(): void
    {
        Http::preventStrayRequests();
        config(['services.openai.api_key' => null]);
        $handles = [
            'camera' => [
                'camara-hd-165-nissan-nv200-evalia-vanette-2010-2021',
                'camara-trasera-ahd-hd-para-mercedes-benz-sl-r230-sl350-sl400-2008-2012-con-vision-nocturna-y-lineas-de-aparcamiento',
            ],
            'screen' => [
                'radio-7-2din-carplay-mercedes-sl-r230-2001-2011',
                'autoradio-android-16-9-carplay-gps-para-mercedes-benz-sl-r230-2001-2007',
                'autoradio-android-15-con-pantalla-qled-9-para-mercedes-benz-sl-r230-sl350-sl500-sl55-sl600-sl65-2001-2007-con-carplay-y-gps',
                'atoto-a5lg211t-s01-android-10-con-carplay-y-camara',
                'autoradio-android-13-7-con-carplay-inalambrico-y-gps-para-seat-ibiza-2002-2008',
                'autoradio-android-14-8-8-128gb-4g-carplay-para-mercedes-w169-w245-w639-w906-2004-2014-y-vw-crafter-2006',
                'radio-7-2din-carplay-para-vw-golf-2003-2013',
                'radio-9-2din-volkswagen-tiguan-golf-plus-2006-2015',
            ],
        ];
        $catalogs = [];
        foreach ($handles as $category => $items) {
            foreach (['it', 'en'] as $locale) {
                foreach (['titles', 'descriptions'] as $kind) {
                    $catalogs[$category][$locale][$kind] = json_decode(file_get_contents(resource_path("data/{$category}-{$kind}-{$locale}.json")), true);
                }
            }
            foreach ($items as $handle) {
                ConfiguratorProduct::create([
                    'handle' => $handle, 'category' => $category,
                    'title' => $catalogs[$category]['it']['titles'][$handle]['source'],
                    'body_html' => $catalogs[$category]['it']['descriptions'][$handle]['source'],
                ]);
            }
        }
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('dashboard.database.migrate'))->assertRedirect()->assertSessionHasNoErrors();
        foreach (ConfiguratorProduct::all() as $product) {
            foreach (['it', 'en'] as $locale) {
                foreach (['titles' => ['title', 'title_'], 'descriptions' => ['body_html', 'body_html_']] as $kind => [$source, $target]) {
                    $entry = $catalogs[$product->category][$locale][$kind][$product->handle];
                    $this->assertSame($entry['source'], $product->$source);
                    $this->assertSame($entry['translation'], $product->{$target.$locale});
                    if ($kind === 'descriptions') {
                        preg_match_all('/<[^>]*>/', $entry['source'], $a);
                        preg_match_all('/<[^>]*>/', $entry['translation'], $b);
                        $this->assertSame($a[0], $b[0]);
                    }
                }
            }
        }
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('postImportTasks.translationCount', 0)
            ->where('postImportTasks.descriptionTranslationCount', 0));
    }

    public function test_dashboard_imports_volkswagen_up_post_import_catalogs(): void
    {
        Http::preventStrayRequests();
        config(['services.openai.api_key' => null]);
        $handle = 'hizpo-9-2din-android-para-volkswagen-up-2017-2023';
        $titles = json_decode(file_get_contents(resource_path('data/screen-titles-it.json')), true);
        $descriptions = json_decode(file_get_contents(resource_path('data/screen-descriptions-it.json')), true);
        $product = ConfiguratorProduct::create([
            'handle' => $handle, 'category' => 'screen', 'title' => $titles[$handle]['source'],
            'body_html' => $descriptions[$handle]['source'], 'brand' => 'VOLKSWAGEN', 'model' => 'Up',
            'year_from' => 2017, 'year_to' => 2023,
        ]);
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('dashboard.database.migrate'))->assertRedirect()->assertSessionHasNoErrors();
        $product->refresh();
        $this->assertSame($titles[$handle]['source'], $product->title);
        $this->assertSame($descriptions[$handle]['source'], $product->body_html);
        foreach (['it', 'en'] as $locale) {
            foreach (['titles' => 'title_', 'descriptions' => 'body_html_'] as $kind => $column) {
                $catalog = json_decode(file_get_contents(resource_path("data/screen-{$kind}-{$locale}.json")), true);
                $this->assertSame($catalog[$handle]['translation'], $product->{$column.$locale});
            }
        }
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('postImportTasks.translationCount', 0)->where('postImportTasks.descriptionTranslationCount', 0));
    }

    public function test_dashboard_imports_juke_and_i20_descriptions_and_preserves_originals(): void
    {
        Http::preventStrayRequests();
        config(['services.openai.api_key' => null]);
        $handles = ['2', 'autoradio-android-13-qled-9-con-carplay-y-android-auto-para-hyundai-i20-2014-2018-navegador-gps-wifi-control-volante-4gb-ram-128gb-rom'];
        $catalogs = [];
        foreach (['it', 'en'] as $locale) {
            $catalogs[$locale] = json_decode(file_get_contents(resource_path("data/screen-descriptions-{$locale}.json")), true);
        }
        foreach ($handles as $handle) {
            ConfiguratorProduct::create([
                'handle' => $handle, 'category' => 'screen', 'title' => 'Original title',
                'title_it' => 'Titolo esistente', 'title_en' => 'Existing title', 'body_html' => $catalogs['it'][$handle]['source'],
            ]);
        }
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('dashboard.database.migrate'))->assertRedirect()->assertSessionHasNoErrors();
        foreach ($handles as $handle) {
            $product = ConfiguratorProduct::where('handle', $handle)->firstOrFail();
            $this->assertSame($catalogs['it'][$handle]['source'], $product->body_html);
            $this->assertSame('Original title', $product->title);
            $this->assertSame('Titolo esistente', $product->title_it);
            foreach (['it', 'en'] as $locale) {
                $translation = $catalogs[$locale][$handle]['translation'];
                $this->assertSame($translation, $product->{'body_html_'.$locale});
                preg_match_all('/<[^>]*>/', $product->body_html, $sourceTags);
                preg_match_all('/<[^>]*>/', $translation, $translatedTags);
                $this->assertSame($sourceTags[0], $translatedTags[0]);
            }
        }
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('postImportTasks.translationCount', 0)
            ->where('postImportTasks.descriptionTranslationCount', 0));
    }

    public function test_dashboard_update_imports_accessory_translations_without_external_requests(): void
    {
        Http::preventStrayRequests();
        config(['services.openai.api_key' => null]);
        $handle = 'adaptador-usb-hdmi-para-autoradios-android-compatibles';
        $titles = json_decode(file_get_contents(resource_path('data/accessory-titles-it.json')), true);
        $descriptions = json_decode(file_get_contents(resource_path('data/accessory-descriptions-it.json')), true);
        $product = ConfiguratorProduct::create([
            'handle' => $handle, 'category' => 'accessory', 'title' => $titles[$handle]['source'],
            'body_html' => $descriptions[$handle]['source'],
        ]);
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
                ->where('postImportTasks.translationCount', 0)
                ->where('postImportTasks.descriptionTranslationCount', 0));
        $this->post(route('dashboard.database.migrate'))->assertRedirect()->assertSessionHasNoErrors();
        $product->refresh();
        $this->assertSame($titles[$handle]['source'], $product->title);
        $this->assertSame($descriptions[$handle]['source'], $product->body_html);
        foreach (['it', 'en'] as $locale) {
            foreach (['titles' => 'title_', 'descriptions' => 'body_html_'] as $kind => $column) {
                $catalog = json_decode(file_get_contents(resource_path("data/accessory-{$kind}-{$locale}.json")), true);
                $this->assertSame($catalog[$handle]['translation'], $product->{$column.$locale});
            }
        }
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('postImportTasks.translationCount', 0)
            ->where('postImportTasks.descriptionTranslationCount', 0));
    }

    public function test_dashboard_update_imports_post_import_catalogs_and_clears_translation_tasks(): void
    {
        Http::preventStrayRequests();
        config(['services.openai.api_key' => null]);
        $titles = json_decode(file_get_contents(resource_path('data/screen-titles-it.json')), true);
        $descriptions = json_decode(file_get_contents(resource_path('data/screen-descriptions-it.json')), true);
        $handles = [
            'autoradio-9-2din-carplay-para-vw-amarok-2017-2021',
            'autoradio-android-9-2-din-volvo-c30-s40-v50-c70-2004-2012',
            'pantalla-tesla-9-7-2-din-android-vw-amarok-crafter-2017-2035',
        ];
        foreach ($handles as $handle) {
            ConfiguratorProduct::create([
                'handle' => $handle, 'category' => 'screen', 'title' => $titles[$handle]['source'],
                'title_it' => '', 'body_html' => $descriptions[$handle]['source'],
            ]);
        }
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->post(route('dashboard.database.migrate'))->assertRedirect()->assertSessionHasNoErrors();
        foreach ($handles as $handle) {
            $product = ConfiguratorProduct::where('handle', $handle)->firstOrFail();
            $this->assertSame($titles[$handle]['source'], $product->title);
            $this->assertSame($descriptions[$handle]['source'], $product->body_html);
            foreach (['it', 'en'] as $locale) {
                foreach (['titles' => 'title_', 'descriptions' => 'body_html_'] as $kind => $column) {
                    $catalog = json_decode(file_get_contents(resource_path("data/screen-{$kind}-{$locale}.json")), true);
                    $this->assertSame($catalog[$handle]['translation'], $product->{$column.$locale});
                }
            }
        }
        $this->get(route('dashboard'))->assertInertia(fn (Assert $page) => $page
            ->where('postImportTasks.translationCount', 0)
            ->where('postImportTasks.descriptionTranslationCount', 0));
    }

    public function test_reimport_preserves_translations_until_the_source_html_changes(): void
    {
        Http::preventStrayRequests();
        $headers = (new \ReflectionClass(\App\Services\ConfiguratorCsvImporter::class))->getConstant('REQUIRED_HEADERS');
        $headers[] = 'Body (HTML)';
        $source = '<p>Descripción <strong>4 GB</strong></p>';
        $product = ConfiguratorProduct::create([
            'handle' => 'html-reimport', 'category' => 'screen', 'title' => 'Radio original',
            'title_it' => 'Radio italiana', 'title_en' => 'English radio',
            'body_html' => $source, 'body_html_it' => '<p>Descrizione <strong>4 GB</strong></p>',
            'body_html_en' => '<p>Description <strong>4 GB</strong></p>',
        ]);
        $this->actingAs(User::factory()->create(['is_admin' => true]));
        foreach ([$source, '<p>Descripción <strong>8 GB</strong></p>'] as $html) {
            $row = array_replace(array_fill_keys($headers, ''), [
                'Handle' => 'html-reimport', 'Title' => 'Radio original', 'Type' => 'Radio AM/FM',
                'Variant ID' => '987654', 'Variant Price' => '49.00', 'Body (HTML)' => $html,
                'Metafield: custom.modello_auto [single_line_text_field]' => 'Universal',
            ]);
            $file = \Illuminate\Http\UploadedFile::fake()->createWithContent('reimport.csv', implode(',', $headers)."\n".implode(',', $row));
            app(\App\Services\ConfiguratorCsvImporter::class)->import($file, replaceExistingDataset: false);
            $product->refresh();
            $this->assertSame($html, $product->body_html);
            $this->assertSame('Radio italiana', $product->title_it);
            $this->assertSame('English radio', $product->title_en);
            if ($html === $source) {
                $this->assertSame('<p>Descrizione <strong>4 GB</strong></p>', $product->body_html_it);
                $this->assertSame('<p>Description <strong>4 GB</strong></p>', $product->body_html_en);
            } else {
                $this->assertNull($product->body_html_it);
                $this->assertNull($product->body_html_en);
            }
        }
    }

    public function test_catalog_import_accepts_boundary_whitespace_and_preserves_original_html(): void
    {
        Http::preventStrayRequests();
        foreach ([
            'camera' => ['camara-ahd-1080p-para-renault-clio-5-2019-2022', 'camara-ahd-170-para-opel-insignia-2008-2019'],
            'screen' => ['pantalla-android-9-para-renault-megane-ii-2002-2009'],
        ] as $category => $handles) {
            foreach ($handles as $handle) {
                $catalog = json_decode(file_get_contents(resource_path("data/{$category}-descriptions-it.json")), true);
                $source = "\n".$catalog[$handle]['source']."\n\n";
                $product = ConfiguratorProduct::create([
                    'handle' => $handle,
                    'category' => $category,
                    'title' => 'Original title',
                    'title_it' => 'Titolo italiano',
                    'title_en' => 'English title',
                    'body_html' => $source,
                ]);
                foreach (['it', 'en'] as $locale) {
                    $this->artisan('configurator:translate-descriptions', [
                        'locale' => $locale,
                        '--category' => $category,
                        '--catalog-only' => true,
                    ])->assertSuccessful();
                    $catalog = json_decode(file_get_contents(resource_path("data/{$category}-descriptions-{$locale}.json")), true);
                    $this->assertSame($catalog[$handle]['translation'], $product->fresh()->{'body_html_'.$locale});
                    $this->assertSame($source, $product->fresh()->body_html);
                }
            }
        }
        $this->actingAs(User::factory()->create(['is_admin' => true]))
            ->get(route('dashboard'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('postImportTasks.translationCount', 0)
                ->where('postImportTasks.descriptionTranslationCount', 0));
    }

    public function test_catalog_import_rejects_changed_specs(): void
    {
        Http::preventStrayRequests();
        $handle = 'camara-ahd-1080p-para-renault-clio-5-2019-2022';
        $catalog = json_decode(file_get_contents(resource_path('data/camera-descriptions-it.json')), true);
        $source = str_replace('170°', '120°', $catalog[$handle]['source']);
        $product = ConfiguratorProduct::create([
            'handle' => $handle,
            'category' => 'camera',
            'title' => 'Original title',
            'body_html' => $source,
        ]);
        foreach (['it', 'en'] as $locale) {
            $this->artisan('configurator:translate-descriptions', [
                'locale' => $locale,
                '--category' => 'camera',
                '--catalog-only' => true,
            ])->assertSuccessful();
            $this->assertNull($product->fresh()->{'body_html_'.$locale});
        }
        $this->assertSame($source, $product->fresh()->body_html);
    }
}
