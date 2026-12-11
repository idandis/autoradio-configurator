<?php

namespace Tests\Feature;

use App\Models\ConfiguratorProduct;
use App\Services\VehicleImageGenerator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class VehicleImageGeneratorTest extends TestCase
{
    use RefreshDatabase;

    public function test_december_images_cover_each_vehicle_and_body_change(): void
    {
        $resolver = app(\App\Services\VehicleImageResolver::class);
        foreach ([
            ['HYUNDAI', 'Tucson IX35', 2018, 2020, 'hyundai-tucson-ix35-2018-2020.webp'],
            ['TOYOTA', 'Land cruiser prado', 2004, 2009, 'toyota-land-cruiser-prado-2004-2009.webp'],
            ['CHEVROLET', 'Aveo 2 sonic T300', 2011, 2015, 'chevrolet-aveo-2-sonic-t300-2011-2015.webp'],
            ['TOYOTA', 'Celica', 2000, 2005, 'toyota-celica-2000-2005.webp'],
            ['BMW', 'Serie 5', 2005, 2010, 'bmw-serie-5-2005-2010.webp'],
            ['BMW', 'Serie 3', 1993, 1999, 'bmw-serie-3-1993-1999.webp'],
            ['BMW', 'Serie 8', 1993, 1999, 'bmw-serie-8-1993-1999.webp'],
            ['BMW', 'Serie Z', 1993, 1999, 'bmw-serie-z-1993-1999.webp'],
            ['FORD', 'Focus 2', 2005, 2011, 'ford-focus-2-2005-2011.webp'],
            ['FORD', 'Galaxy', 2005, 2011, 'ford-galaxy-2005-2011.webp'],
            ['FORD', 'Fusion', 2005, 2011, 'ford-fusion-2005-2011.webp'],
            ['FORD', 'C-max', 2005, 2011, 'ford-c-max-2005-2011.webp'],
            ['FORD', 'Transit connect', 2005, 2011, 'ford-transit-connect-2005-2011.webp'],
            ['FORD', 'Mondeo', 2005, 2011, 'ford-mondeo-2005-2011.webp'],
            ['SEAT', 'Altea', 2004, 2015, 'seat-altea-2004-2015.webp'],
            ['SEAT', 'Toledo', 2004, 2015, 'seat-toledo-2004-2015.webp'],
            ['FORD', 'Tourneo', 2005, 2014, 'ford-tourneo-2005-2014.webp'],
        ] as [$brand, $model, $from, $to, $file]) {
            $this->assertSame(IMAGETYPE_WEBP, exif_imagetype(public_path('images/vehicles-dark/'.$file)));
            foreach (range($from, $to) as $year) {
                $this->assertNotNull($resolver->resolveFilename($brand, $model, $year));
            }
            ConfiguratorProduct::create([
                'handle' => pathinfo($file, PATHINFO_FILENAME), 'category' => 'screen',
                'title' => 'Radio', 'title_it' => 'Radio', 'title_en' => 'Radio',
                'brand' => $brand, 'model' => $model, 'year_from' => $from, 'year_to' => $to,
            ]);
        }
        foreach ([
            ['Galaxy', 2005, 'ford-galaxy-2005-2006.webp'],
            ['Galaxy', 2008, 'ford-galaxy-2005-2011.webp'],
            ['Mondeo', 2005, 'ford-mondeo-2005-2011.webp'],
            ['Mondeo', 2010, 'ford-mondeo-2007-2011.webp'],
            ['C-max', 2007, 'ford-c-max-2005-2011.webp'],
            ['C-max', 2011, 'ford-c-max-2010-2011.webp'],
            ['Tourneo', 2007, 'ford-tourneo-2005-2014.webp'],
            ['Tourneo', 2014, 'ford-tourneo-connect-2013-2014.webp'],
        ] as [$model, $year, $file]) {
            $this->assertSame($file, $resolver->resolveFilename('FORD', $model, $year));
        }
        $this->assertSame('seat-toledo-2004-2015.webp', $resolver->resolveFilename('SEAT', 'Toledo', 2008));
        $this->assertSame('seat-toledo-2012-2015.webp', $resolver->resolveFilename('SEAT', 'Toledo', 2015));
        $this->assertCount(0, app(VehicleImageGenerator::class)->missingVehicles());
        $this->actingAs(\App\Models\User::factory()->create(['is_admin' => true]));
        $this->get(route('dashboard'))->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->where('postImportTasks.imageCount', 0));
    }

    public function test_november_27_vehicle_images_cover_requested_years(): void
    {
        $resolver = app(\App\Services\VehicleImageResolver::class);
        foreach ([
            ['ALFA ROMEO', 'Brera', 2005, 2011, 'alfa-romeo-brera-2005-2011.webp'],
            ['FIAT', 'Doblo', 2011, 2015, 'fiat-doblo-2011-2015.webp'],
            ['CITROEN', 'Jumper', 2006, 2024, 'citroen-jumper-2006-2024.webp'],
            ['RENAULT', 'Symbol', 2012, 2017, 'renault-symbol-2012-2017.webp'],
            ['LADA', 'Xray', 2012, 2017, 'lada-xray-2012-2017.webp'],
            ['FORD', 'Kuga', 2012, 2019, 'ford-kuga-2012-2019.webp'],
            ['CITROEN', 'C4 grand picasso', 2006, 2013, 'citroen-c4-grand-picasso-2006-2013.webp'],
            ['RENAULT', 'Logan', 2012, 2019, 'renault-logan-2012-2019.webp'],
            ['VOLKSWAGEN', 'Polo 5', 2008, 2020, 'volkswagen-polo-5-2008-2020.webp'],
        ] as [$brand, $model, $from, $to, $file]) {
            $this->assertSame(IMAGETYPE_WEBP, exif_imagetype(public_path('images/vehicles-dark/'.$file)));
            foreach (range($from, $to) as $year) {
                $this->assertSame($file, $resolver->resolveFilename($brand, $model, $year, [$file]));
            }
            ConfiguratorProduct::create([
                'handle' => pathinfo($file, PATHINFO_FILENAME), 'category' => 'screen',
                'title' => 'Radio', 'title_it' => 'Radio', 'title_en' => 'Radio',
                'brand' => $brand, 'model' => $model, 'year_from' => $from, 'year_to' => $to,
            ]);
        }
        $this->assertCount(0, app(VehicleImageGenerator::class)->missingVehicles());
        $this->actingAs(\App\Models\User::factory()->create(['is_admin' => true]));
        $this->get(route('dashboard'))->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->where('postImportTasks.imageCount', 0));
    }

    public function test_partner_and_combo_images_clear_multibrand_dashboard_tasks(): void
    {
        \Illuminate\Support\Facades\Http::preventStrayRequests();
        config(['services.openai.api_key' => null]);
        ConfiguratorProduct::create([
            'handle' => 'partner-combo-post-import', 'category' => 'screen',
            'title' => 'Radio original', 'title_it' => 'Radio italiana', 'title_en' => 'English radio',
            'brand' => 'PEUGEOT | OPEL', 'model' => '1:Partner | 2:Combo',
            'year_from' => 2019, 'year_to' => 2024,
        ]);
        $resolver = app(\App\Services\VehicleImageResolver::class);
        foreach (['PEUGEOT' => 'Partner', 'OPEL' => 'Combo'] as $brand => $model) {
            foreach (range(2019, 2024) as $year) {
                $this->assertSame(strtolower($brand.'-'.$model).'-2019-2024.webp', $resolver->resolveFilename($brand, $model, $year));
            }
        }
        $this->assertSame('peugeot-partner-2002-2019.webp', $resolver->resolveFilename('PEUGEOT', 'Partner', 2008));
        $this->assertCount(0, app(VehicleImageGenerator::class)->missingVehicles());
        $this->actingAs(\App\Models\User::factory()->create(['is_admin' => true]))
            ->post(route('dashboard.database.migrate'))->assertRedirect()->assertSessionHasNoErrors();
        $this->get(route('dashboard'))->assertInertia(fn (\Inertia\Testing\AssertableInertia $page) => $page
            ->where('postImportTasks.translationCount', 0)
            ->where('postImportTasks.descriptionTranslationCount', 0)
            ->where('postImportTasks.imageCount', 0)
            ->where('postImportTasks.vehicleDataIssueCount', 0));
    }

    public function test_october_22_volkswagen_images_clear_missing_vehicle_tasks(): void
    {
        $resolver = app(\App\Services\VehicleImageResolver::class);
        foreach (['Golf Plus' => 'golf-plus', 'Eos' => 'eos', 'Transporter T5' => 'transporter-t5'] as $model => $slug) {
            foreach (range(2003, 2013) as $year) {
                $this->assertSame("volkswagen-{$slug}-2003-2013.webp", $resolver->resolveFilename('VOLKSWAGEN', $model, $year));
            }
            ConfiguratorProduct::create([
                'handle' => $slug, 'category' => 'screen', 'title' => 'Radio',
                'brand' => 'VOLKSWAGEN', 'model' => $model, 'year_from' => 2003, 'year_to' => 2013,
            ]);
        }
        $this->assertCount(0, app(VehicleImageGenerator::class)->missingVehicles());
    }

    public function test_mazda_cx5_and_volkswagen_up_images_cover_requested_years(): void
    {
        $resolver = app(\App\Services\VehicleImageResolver::class);
        foreach ([['MAZDA', 'CX-5', 'mazda-cx-5-2017-2023.webp'], ['VOLKSWAGEN', 'Up', 'volkswagen-up-2017-2023.webp']] as [$brand, $model, $image]) {
            foreach (range(2017, 2023) as $year) {
                $this->assertSame($image, $resolver->resolveFilename($brand, $model, $year));
            }
            ConfiguratorProduct::create([
                'handle' => strtolower($brand).'-new-image', 'category' => 'screen', 'title' => 'Radio',
                'brand' => $brand, 'model' => $model, 'year_from' => 2017, 'year_to' => 2023,
            ]);
        }
        $this->assertCount(0, app(VehicleImageGenerator::class)->missingVehicles());
    }

    public function test_post_import_vehicle_images_cover_each_body_generation(): void
    {
        $resolver = app(\App\Services\VehicleImageResolver::class);
        $files = $resolver->imageFilenames();
        foreach (range(2017, 2025) as $year) {
            $this->assertSame($year < 2023 ? 'volkswagen-amarok-2017-2025.webp' : 'volkswagen-amarok-2023-2025.webp',
                $resolver->resolveFilename('VOLKSWAGEN', 'Amarok', $year, $files));
            $this->assertSame('man-van-2017-2025.webp', $resolver->resolveFilename('MAN', 'Van', $year, $files));
        }
        foreach ([['VOLKSWAGEN', 'Amarok'], ['MAN', 'Van']] as [$brand, $model]) {
            ConfiguratorProduct::create([
                'handle' => strtolower($brand).'-image-test', 'category' => 'screen', 'title' => 'Radio',
                'brand' => $brand, 'model' => $model, 'year_from' => 2017, 'year_to' => 2025,
            ]);
        }
        $this->assertCount(0, app(VehicleImageGenerator::class)->missingVehicles());
    }

    public function test_it_reports_each_missing_vehicle_from_a_multibrand_product(): void
    {
        ConfiguratorProduct::create([
            'handle' => 'multibrand-screen',
            'category' => 'screen',
            'title' => 'Multibrand screen',
            'brand' => 'TEST BRAND A | TEST BRAND B',
            'model' => '1:Model A | 2:Model B',
            'year_from' => 2020,
            'year_to' => 2021,
        ]);

        $missing = app(VehicleImageGenerator::class)->missingVehicles();

        $this->assertCount(2, $missing);
        $this->assertEqualsCanonicalizing(
            ['TEST BRAND A', 'TEST BRAND B'],
            $missing->pluck('brand')->all(),
        );
    }

    public function test_it_reports_invalid_indexed_multibrand_data_separately(): void
    {
        ConfiguratorProduct::create([
            'handle' => 'broken-multibrand-screen',
            'category' => 'screen',
            'title' => 'Broken multibrand screen',
            'brand' => 'CITROEN',
            'model' => '1:208 | 2:C4',
            'year_from' => 2014,
            'year_to' => 2018,
        ]);

        $generator = app(VehicleImageGenerator::class);

        $this->assertSame([], $generator->missingVehicles()->all());
        $this->assertSame(
            ['broken-multibrand-screen'],
            $generator->unresolvedVehicleProducts()->pluck('handle')->all(),
        );
    }

    public function test_it_does_not_treat_universal_screens_as_invalid_vehicle_data(): void
    {
        ConfiguratorProduct::create([
            'handle' => 'universal-screen',
            'category' => 'screen',
            'title' => 'Universal screen',
            'brand' => 'TOYOTA',
            'model' => 'Universal',
        ]);

        $this->assertSame([], app(VehicleImageGenerator::class)
            ->unresolvedVehicleProducts()
            ->all());
    }
}
