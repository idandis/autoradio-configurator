<?php

namespace App\Services;

use App\Models\AutogenesiProduct;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use RuntimeException;

class AutogenesiImport
{
    public function capture(string $url, array $vehicle): AutogenesiProduct
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('Importazione browser disponibile solo in locale.');
        }
        set_time_limit(900);
        $log = app(AutogenesiImportLog::class);
        $attempt = $log->start($url);
        try {
            $control = app(AutogenesiRunControl::class);
            $runId = $control->state()['run_id'];
            $control->assertActive($runId);
            $this->validateSource($url);
            $id = $this->sourceId($url);
            if ($existing = AutogenesiProduct::where('source_id', $id)->first()) {
                $log->write($attempt, 'completata', ['product_id' => $existing->id, 'existing' => true]);
                return $existing;
            }
            $dir = Storage::disk('local')->path('autogenesi/captures/'.Str::uuid());
            $log->write($attempt, 'acquisizione_browser');
            Process::env(['AUTOGENESI_IMPORT_LOG_DIR' => $log->directory(), 'AUTOGENESI_IMPORT_LOG_ID' => $attempt])
                ->timeout(360)->run(['node', base_path('scripts/autogenesi/capture-product.cjs'), $url, $dir])->throw();
            $control->assertActive($runId);
            $log->write($attempt, 'lettura_descrizione_ai_e_salvataggio');
            $product = $this->import($dir.'/manifest.json', $vehicle);
            $log->write($attempt, 'completata', ['product_id' => $product->id, 'images' => count($product->images), 'variants' => count($product->variants),
                'image_warnings' => array_values(array_filter($product->metadata['warnings'] ?? [], fn ($warning) => str_contains($warning, 'Immagine aggiuntiva')))]);
            return $product;
        } catch (\Throwable $e) {
            $log->write($attempt, 'errore', ['type' => get_class($e), 'message' => mb_substr($e->getMessage(), 0, 14000)]);
            throw $e;
        }
    }

    public function regenerate(AutogenesiProduct $product): AutogenesiProduct
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('Generazione disponibile solo in locale.');
        }
        set_time_limit(900);
        $this->validateSource($product->source_url);
        $dir = Storage::disk('local')->path('autogenesi/captures/'.Str::uuid());
        Process::timeout(360)->run(['node', base_path('scripts/autogenesi/capture-product.cjs'), $product->source_url, $dir])->throw();
        $data = json_decode(file_get_contents($dir.'/manifest.json'), true, flags: JSON_THROW_ON_ERROR);
        $vehicle = $product->only(['brand', 'model', 'year_from', 'year_to']);
        $copy = app(AutogenesiDescription::class)->generate($data, $vehicle, $dir);
        $metadata = $product->metadata;
        $metadata['previous_copy'] = ['title' => $product->title, 'body_html' => $product->body_html];
        $metadata['description_source'] = $data['description'];
        $metadata['capture_directory'] = $dir;
        $metadata['description_generation'] = array_diff_key($copy, array_flip(['title', 'body_html', 'notes']));
        $metadata['warnings'] = array_values(array_unique(array_merge($metadata['warnings'] ?? [], $copy['notes'])));
        $product->update(['title' => $copy['title'], 'body_html' => $copy['body_html'], 'metadata' => $metadata]);

        return $product->fresh();
    }

    public static function chromeProductData(array $input): array
    {
        $category = $input['category'] ?? 'screen';
        $radio = $category === 'screen';
        $compatibility = $radio || collect($input)->only(['brand', 'model', 'year_from', 'year_to'])->filter(fn ($value) => filled($value))->isNotEmpty();

        return Validator::make($input, [
            'category' => ['sometimes', \Illuminate\Validation\Rule::in(array_keys(\App\Models\ConfiguratorProduct::CATALOG_TYPES))],
            'product_brand' => ($radio ? 'exclude' : 'required').'|string|max:80',
            'product_model' => ($radio ? 'exclude' : 'required').'|string|max:120',
            'brand' => ($compatibility ? 'required' : 'exclude').'|string|max:80',
            'model' => ($compatibility ? 'required' : 'exclude').'|string|max:120',
            'year_from' => ($compatibility ? 'required' : 'exclude').'|integer|min:1|max:65535',
            'year_to' => ($compatibility ? 'required' : 'exclude').'|integer|gte:year_from|max:65535',
        ])->validate() + ['category' => 'screen'];
    }

    public function import(string $manifest, array $vehicle): AutogenesiProduct
    {
        if (! app()->environment('local')) {
            throw new RuntimeException('Importazione disponibile solo in locale.');
        }
        set_time_limit(600);
        $control = app(AutogenesiRunControl::class);
        $runId = $control->state()['run_id'];
        $control->assertActive($runId);
        $input = self::chromeProductData($vehicle);
        $category = $input['category'];
        $radio = $category === 'screen';
        $vehicle = array_intersect_key($input, array_flip(['brand', 'model', 'year_from', 'year_to']))
            + ['brand' => '', 'model' => '', 'year_from' => null, 'year_to' => null];
        $data = json_decode(file_get_contents($manifest), true, flags: JSON_THROW_ON_ERROR);
        Validator::make($data, ['source_id' => 'required|regex:/^\d+$/', 'source_url' => 'required|url',
            'source_title' => 'required|string|max:2000', 'variants' => 'required|array|min:1|max:20',
            'variants.*.label' => 'required|string|max:500', 'variants.*.supplier_price' => 'required|numeric|gt:0|max:999999',
            'variants.*.currency' => 'required|in:EUR', 'images' => 'required|array|min:3|max:12',
            'images.*.file' => 'required|regex:/^image-\d+\.bin$/', 'images.*.source_url' => 'required|url'])->validate();
        $web = ($data['source_platform'] ?? '') === 'web';
        if ($web) AutogenesiSource::url($data['source_url']);
        else $this->validateSource($data['source_url']);
        if (($web ? AutogenesiSource::id($data['source_url']) : $this->sourceId($data['source_url'])) !== $data['source_id']) {
            throw new RuntimeException($web ? 'ID prodotto e link non corrispondono.' : 'ID prodotto e link AliExpress non corrispondono.');
        }
        if ($existing = AutogenesiProduct::where('source_id', $data['source_id'])->first()) {
            if ($existing->category() !== $category && array_key_exists('category', $input)) {
                throw new RuntimeException('Questo prodotto è già presente in un’altra categoria.');
            }

            return $existing;
        }
        $disk = Storage::disk('local');
        $images = [];
        $written = [];
        $hashes = [];
        try {
            foreach ($data['images'] as $image) {
                AutogenesiSource::url($image['source_url']);
                $path = dirname($manifest).'/'.$image['file'];
                if (is_link($path) || ! is_file($path) || filesize($path) > 8 * 1024 * 1024) {
                    throw new RuntimeException('File immagine non valido.');
                }
                $info = @getimagesize($path);
                $ext = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$info['mime'] ?? ''] ?? null;
                if (! $ext || min($info[0], $info[1]) < 200 || $info[0] * $info[1] > 25000000) {
                    throw new RuntimeException('Formato o dimensioni immagine non validi.');
                }
                $photo = app(AutogenesiSquareImage::class)->original($path);
                $hash = $photo['sha256'];
                if (isset($hashes[$hash])) {
                    continue;
                }
                $hashes[$hash] = true;
                $target = 'autogenesi/products/'.$data['source_id'].'/'.Str::uuid().'.'.$photo['extension'];
                if (! $disk->put($target, $photo['bytes'])) {
                    throw new RuntimeException('Salvataggio immagine non riuscito.');
                }
                $written[] = $target;
                $images[] = ['path' => $target, 'uncropped_path' => null, 'source_url' => $image['source_url'], 'role' => 'da_verificare',
                    'variant' => null, 'width' => $photo['width'], 'height' => $photo['height'], 'sha256' => $hash, 'square_cropped' => $photo['square_cropped']];
            }
            if (count($images) < 3) {
                throw new RuntimeException('Servono almeno tre immagini distinte.');
            }
            if ($radio) {
                $data['variants'] = array_values(array_filter($data['variants'], fn ($v) => ! str_contains($v['label'].' '.json_encode($v['options'] ?? []), '360')));
            }
            if (! $data['variants']) {
                throw new RuntimeException('Nessuna variante senza 360 disponibile.');
            }
            $requestedVehicle = $vehicle;
            if ($radio) {
                $copy = app(AutogenesiDescription::class)->generate($data, $vehicle, dirname($manifest));
                $compatibility = app(AutogenesiCompatibility::class)->resolve($data, $copy, $vehicle);
            } else {
                $description = $data['description'];
                $specs = collect($description['specifications'] ?? [])->map(fn ($spec) => '<li>'.e($spec['name']).': '.e($spec['value']).'</li>')->implode('');
                $copy = ['title' => $input['product_brand'].' '.$input['product_model'],
                    'body_html' => '<p>'.nl2br(e($description['text'])).'</p>'.($specs ? '<ul>'.$specs.'</ul>' : ''), 'notes' => []];
                $compatibility = ['vehicle' => $vehicle, 'warnings' => [],
                    'entries' => $vehicle['year_from'] === null ? [] : [$vehicle + ['origin' => 'manual']]];
                $images = array_map(fn ($image) => array_replace($image, ['role' => 'prodotto']), $images);
            }
            $vehicle = $compatibility['vehicle'];
            $data['warnings'] = array_merge($data['warnings'] ?? [], $compatibility['warnings']);
            $oldPaths = array_column($images, 'path');
            $images = $radio ? app(AutogenesiExtraImages::class)->append($images, $data, $copy, dirname($manifest)) : $images;
            foreach ($images as $image) {
                if (in_array($image['path'], $oldPaths, true)) {
                    continue;
                }
                $written[] = $image['path'];
                if (! empty($image['uncropped_path'])) {
                    $written[] = $image['uncropped_path'];
                }
            }
            $selectedImages = $radio ? app(AutogenesiExtraImages::class)->curate($images, $data, $copy) : $images;
            $discarded = array_diff(array_column($images, 'path'), array_column($selectedImages, 'path'));
            $disk->delete(array_values($discarded));
            $images = $selectedImages;
            if (! empty($copy['before_after_image'])) {
                $data['warnings'] = array_values(array_filter($data['warnings'] ?? [], fn ($w) => $w !== 'Foto del cruscotto originale non identificata.'));
            }
            $variants = array_map(function ($v, $i) use ($data, $web, $radio) {
                $cost = number_format((float) $v['supplier_price'], 2, '.', '');
                $pricing = $radio ? app(AutogenesiPrice::class)->quote($cost) : null;

                return ['label' => $v['label'], 'supplier_price' => $cost, 'currency' => 'EUR', 'selling_price' => $pricing['selling_price'] ?? null,
                    'pricing' => $pricing, 'sku' => ($web ? 'WEB-' : 'AE-').$data['source_id'].'-'.($i + 1), 'source_options' => $v['options'] ?? [],
                    'source_sku_id' => (string) ($v['source_sku_id'] ?? ''), 'source_product_id' => $data['source_id'],
                    'observed_at' => $v['observed_at'] ?? ($data['captured_at'] ?? null)];
            }, $data['variants'], array_keys($data['variants']));
            $variants = $radio ? app(AutogenesiVariants::class)->normalize($variants, $copy['variant_specs'] ?? []) : $variants;

            $control->assertActive($runId);

            return AutogenesiProduct::create($vehicle + ['source_id' => $data['source_id'], 'source_url' => $data['source_url'],
                'handle' => Str::slug($radio ? $vehicle['brand'].'-'.$vehicle['model'].'-'.$vehicle['year_from'].'-'.$vehicle['year_to'] : $copy['title']).($web ? '-web-' : '-ae-').$data['source_id'],
                'status' => 'draft', 'title' => $copy['title'], 'body_html' => $copy['body_html'], 'variants' => $variants, 'images' => $images,
                'metadata' => ['category' => $category, 'product_brand' => $input['product_brand'] ?? null, 'product_model' => $input['product_model'] ?? null, 'vehicle_transform' => $radio ? ['rule' => 'TRASFORMA', 'applied_at' => now()->toIso8601String()] : null, 'variant_acquisition' => $data['variant_acquisition'] ?? null, 'requested_vehicle' => $requestedVehicle, 'vehicle_compatibilities' => $compatibility['entries'], 'source_platform' => $web ? 'web' : 'aliexpress', 'source_title' => $data['source_title'], 'seller' => $data['seller'] ?? null, 'captured_at' => $data['captured_at'] ?? null,
                    'warnings' => array_values(array_unique(array_merge($data['warnings'] ?? [], $copy['notes']))), 'source_text' => $data['source_text'] ?? '', 'compatibility_verified' => false,
                    'description_source' => $data['description'], 'capture_directory' => dirname($manifest), 'description_generation' => array_diff_key($copy, array_flip(['title', 'body_html', 'notes']))]]);
        } catch (\Throwable $e) {
            foreach ($written as $path) {
                $disk->delete($path);
            }
            throw $e;
        }
    }

    private function validateSource(string $url): void
    {
        $parts = parse_url($url);
        if (($parts['scheme'] ?? '') !== 'https' || ! in_array($parts['host'] ?? '', ['es.aliexpress.com', 'www.aliexpress.com'], true)
            || ! preg_match('~^/item/\d+\.html$~', $parts['path'] ?? '') || isset($parts['user']) || isset($parts['pass'])) {
            throw new RuntimeException('Inserisci il link HTTPS della scheda prodotto AliExpress.');
        }
    }

    private function sourceId(string $url): string
    {
        return pathinfo(parse_url($url, PHP_URL_PATH), PATHINFO_FILENAME);
    }
}
