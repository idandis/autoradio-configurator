<?php

namespace Tests\Feature;

use App\Services\CatalogSupplierImageMatch;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class CatalogSupplierImageMatchTest extends TestCase
{
    public function test_compares_the_reference_with_supplier_variant_images_only(): void
    {
        config(['services.openai.api_key' => 'test']);
        Storage::fake('public');
        $image = imagecreatetruecolor(200, 200);
        ob_start(); imagejpeg($image); $bytes = ob_get_clean(); imagedestroy($image);
        Storage::disk('public')->put('autogenesi/catalog/radio.jpg', $bytes);
        Http::fake(function ($request) use ($bytes) {
            if ($request->url() === 'https://api.openai.com/v1/responses') {
                $content = $request->data()['input'][0]['content'];
                $labels = array_column(array_filter($content, fn ($part) => $part['type'] === 'input_text'), 'text');
                $this->assertContains('Candidate 0', $labels);
                $this->assertContains('Candidate 1', $labels);
                $this->assertCount(3, array_filter($content, fn ($part) => $part['type'] === 'input_image'));
                return Http::response(['status' => 'completed', 'output' => [[
                    'content' => [['type' => 'output_text', 'text' => '{"match":true,"confidence":"high","index":1}']],
                ]]]);
            }
            return Http::response($bytes, 200, ['Content-Type' => 'image/jpeg']);
        });
        $candidates = [['raw' => $this->raw('first')], ['raw' => $this->raw('second')]];

        $this->assertSame(1, app(CatalogSupplierImageMatch::class)->firstMatchingIndex('/storage/autogenesi/catalog/radio.jpg', $candidates));
        Http::assertNotSent(fn ($request) => str_contains($request->url(), '/gallery.jpg'));
    }

    public function test_partial_physical_match_is_accepted(): void
    {
        config(['services.openai.api_key' => 'test']);
        Storage::fake('public');
        $image = imagecreatetruecolor(200, 200);
        ob_start(); imagejpeg($image); $bytes = ob_get_clean(); imagedestroy($image);
        Storage::disk('public')->put('autogenesi/catalog/radio.jpg', $bytes);
        Http::fake(fn ($request) => $request->url() === 'https://api.openai.com/v1/responses'
            ? Http::response(['status' => 'completed', 'output' => [[
                'content' => [['type' => 'output_text', 'text' => '{"match":true,"confidence":"medium","index":0}']],
            ]]]) : Http::response($bytes, 200, ['Content-Type' => 'image/jpeg']));

        $this->assertSame(0, app(CatalogSupplierImageMatch::class)->firstMatchingIndex('/storage/autogenesi/catalog/radio.jpg', [
            ['raw' => $this->raw('first')],
        ]));
    }

    public function test_generic_similarity_is_rejected(): void
    {
        config(['services.openai.api_key' => 'test']);
        Storage::fake('public');
        $image = imagecreatetruecolor(200, 200);
        ob_start(); imagejpeg($image); $bytes = ob_get_clean(); imagedestroy($image);
        Storage::disk('public')->put('autogenesi/catalog/radio.jpg', $bytes);
        Http::fake(fn ($request) => $request->url() === 'https://api.openai.com/v1/responses'
            ? Http::response(['status' => 'completed', 'output' => [[
                'content' => [['type' => 'output_text', 'text' => '{"match":false,"confidence":"low","index":-1}']],
            ]]]) : Http::response($bytes, 200, ['Content-Type' => 'image/jpeg']));

        $this->assertNull(app(CatalogSupplierImageMatch::class)->firstMatchingIndex('/storage/autogenesi/catalog/radio.jpg', [
            ['raw' => $this->raw('first')],
        ]));
    }

    public function test_gallery_image_is_not_used_when_variant_has_no_photo(): void
    {
        config(['services.openai.api_key' => 'test']);
        Storage::fake('public');
        $image = imagecreatetruecolor(200, 200);
        ob_start(); imagejpeg($image); $bytes = ob_get_clean(); imagedestroy($image);
        Storage::disk('public')->put('autogenesi/catalog/radio.jpg', $bytes);
        Http::fake();

        $this->assertNull(app(CatalogSupplierImageMatch::class)->firstMatchingIndex('/storage/autogenesi/catalog/radio.jpg', [
            ['raw' => ['ae_multimedia_info_dto' => ['image_urls' => 'https://ae01.alicdn.com/gallery.jpg']]],
        ]));
        Http::assertNothingSent();
    }

    private function raw(string $name): array
    {
        return ['ae_multimedia_info_dto' => ['image_urls' => 'https://ae01.alicdn.com/gallery.jpg'],
            'ae_item_sku_info_dtos' => ['ae_item_sku_info_d_t_o' => [[
                'sku_id' => $name,
                'ae_sku_property_dtos' => ['ae_sku_property_d_t_o' => [[
                    'sku_property_id' => 1, 'sku_image' => 'https://ae01.alicdn.com/'.$name.'.jpg',
                ]]],
            ]]]];
    }
}
