<?php

namespace App\Services;

use App\Models\ConfiguratorProduct;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

class ImportedProductsExport
{
    public function date(ConfiguratorProduct $product): string
    {
        $value = $product->meta['imported_at'] ?? $product->meta['autogenesi']['imported_at'] ?? $product->created_at;
        return CarbonImmutable::parse($value)->setTimezone('Europe/Rome')->format('Y-m-d');
    }

    public function dates(): array
    {
        return ConfiguratorProduct::whereIn('category', array_keys(ConfiguratorProduct::CATALOG_TYPES))->get(['id', 'meta', 'created_at'])
            ->map(fn ($p) => $this->date($p))->unique()->sortDesc()->values()->all();
    }

    public function idsOnDate(string $date): array
    {
        return ConfiguratorProduct::whereIn('category', array_keys(ConfiguratorProduct::CATALOG_TYPES))->get(['id', 'meta', 'created_at'])
            ->filter(fn ($p) => $this->date($p) === $date)->pluck('id')->all();
    }

    public function write(string $date): string
    {
        $ids = $this->idsOnDate($date);
        $products = ConfiguratorProduct::with('variants')->whereIn('id', $ids)->orderBy('id')->get();
        if ($products->isEmpty()) throw new \RuntimeException('Nessun prodotto importato nella data selezionata.');
        return $this->writeProducts($products, $date, 'prodotti-importati-'.$date.'-shopify.xlsx');
    }

    public function writeProduct(ConfiguratorProduct $product): string
    {
        return $this->writeProducts(collect([$product->fresh()->load('variants')]), 'Prodotto '.$product->id, 'prodotto-'.$product->id.'-shopify.xlsx');
    }

    public function writeAllRadios(): string
    {
        $products = $this->radios()->get();
        if ($products->isEmpty()) throw new \RuntimeException('Nessuna radio nel catalogo.');
        return $this->writeProducts($products, 'Tutte le radio', 'tutte-le-radio-shopify.xlsx');
    }

    public function writeBlue(array $ids): string
    {
        if (!$ids) throw new \RuntimeException('Nessun prodotto blu da esportare.');
        $products = $this->radios()->whereIn('id', $ids)->get();
        if ($products->isEmpty()) throw new \RuntimeException('Nessun prodotto blu da esportare.');
        return $this->writeProducts($products, 'Prodotti blu', 'prodotti-blu-shopify.xlsx');
    }

    private function radios(): \Illuminate\Database\Eloquent\Builder
    {
        return ConfiguratorProduct::with('variants')->where('category', 'screen')
            ->where(fn ($q) => $q->whereNull('meta->type')->orWhere('meta->type', '!=', 'DASHCAM'))
            ->whereNot(fn ($q) => $q->where('title', 'like', 'DVR %')->orWhere('title', 'like', 'Dashcam %')
                ->orWhere('title', 'like', 'Marco %')->orWhere('title', 'Donation'))
            ->orderBy('id');
    }

    private function writeProducts(\Illuminate\Support\Collection $products, string $date, string $filename): string
    {
        $template = app(AutogenesiTemplateExport::class);
        $rows = [];
        $analysis = [];
        $fileLinks = [];
        $fileProducts = [];
        foreach ($products as $p) {
            $html = $p->body_html ?? '';
            if (mb_strlen($html) > 32767) $html = preg_replace('~(</(?:p|li|ul|ol|div|h[1-6])>)\s+(?=<)~iu', '$1', trim($html));
            if (mb_strlen($html) > 32767) throw new \RuntimeException('Descrizione troppo lunga per Excel: '.$p->title);
            $sheetImageRecords = collect($p->meta['product_sheet_images'] ?? []);
            $references = [];
            $dashboards = $sheetImageRecords->filter(fn ($image) => ! empty($image['dashboard_selected']))
                ->map(fn ($image) => ['url' => $image['catalog_url'] ?? $image['source_url'] ?? '',
                    'shopify_file_reference' => $image['shopify_file_reference'] ?? '', 'original_name' => $image['original_name'] ?? '']);
            if ($dashboards->isEmpty()) $dashboards = collect($p->meta['original_dashboard_images'] ?? []);
            $dashboardUrls = [];
            foreach ($dashboards as $dashboard) {
                $sourceUrl = trim((string) ($dashboard['url'] ?? $dashboard['catalog_url'] ?? $dashboard['source_url'] ?? ''));
                $ref = trim((string) ($dashboard['shopify_file_reference'] ?? ''));
                if (! $ref) $ref = trim((string) ($dashboard['original_name'] ?? ''));
                $isShopifyGid = str_starts_with($ref, 'gid://shopify/');
                if (! $ref && $sourceUrl) $ref = rawurldecode(basename(parse_url($sourceUrl, PHP_URL_PATH)));
                if (! $isShopifyGid && $ref) $ref = $this->dashboardFilename($ref, $sourceUrl);
                $url = $isShopifyGid ? $sourceUrl : $this->namedDashboardUrl($sourceUrl, $ref);
                if ($url && $ref && ! $isShopifyGid) {
                    $fileUrl = $this->imageUrl($url);
                    if ($fileUrl) {
                        if (isset($fileLinks[$ref]) && $fileLinks[$ref] !== $fileUrl) {
                            throw AutogenesiTemplateExport::dashboardNameConflict($ref, [...array_keys($fileProducts[$ref]), $p->title]);
                        }
                        $fileLinks[$ref] = $fileUrl;
                        $fileProducts[$ref][$p->title] = true;
                    }
                }
                if ($ref && ($isShopifyGid || isset($fileLinks[$ref]))) $references[] = $ref;
                if ($sourceUrl) $dashboardUrls[$sourceUrl] = $url;
            }
            $sheetImages = $sheetImageRecords->pluck('catalog_url')->filter()->values();
            $rawImages = $sheetImages->isNotEmpty()
                ? $sheetImages->all()
                : collect([$p->image_url, ...($p->meta['gallery_images'] ?? []), ...$p->variants->pluck('image_url')->all(), ...array_column($p->meta['original_dashboard_images'] ?? [], 'url')])->filter()->unique()->values()->all();
            $images = array_values(array_unique(array_map(fn ($url) => $dashboardUrls[$url] ?? $url, $rawImages)));
            $imageUrls = array_map(fn ($url) => $this->imageUrl($url), $images);
            foreach ($images as $index => $url) {
                if (! $imageUrls[$index]) $analysis[] = $this->note($p, 'Immagine', 'Da completare', 'URL pubblico non disponibile: '.$url);
            }
            $reference = $references ? (json_encode(array_values(array_unique($references)), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '') : '';
            $base = array_replace(array_fill_keys($template->columns(), ''), [
                'Title' => $p->title, 'Handle' => $p->handle, 'ID' => $p->meta['shopify_product_id'] ?? '',
                'Type' => $p->category === 'amplifier' ? ConfiguratorProduct::CATALOG_TYPES['amplifier']
                    : (($p->meta['type'] ?? null) ?: (ConfiguratorProduct::CATALOG_TYPES[$p->category] ?? 'Accesorios')),
                'Body HTML' => $html, 'Status' => 'Active', AutogenesiTemplateExport::BRAND => app(AutogenesiVehicleTransform::class)->fromFields($p->brand ?? '', $p->model ?? '')['brand'],
                AutogenesiTemplateExport::MODEL => app(AutogenesiVehicleTransform::class)->fromFields($p->brand ?? '', $p->model ?? '')['model'],
                AutogenesiTemplateExport::YEAR => $p->year_from && $p->year_to ? $p->year_from.'-'.$p->year_to : '',
                AutogenesiTemplateExport::DIN => $p->meta['din'] ?? '', AutogenesiTemplateExport::DASHBOARD => $reference,
                'Metafield: custom.altavoces [single_line_text_field]' => implode(' | ', (array) ($p->meta['speaker_sizes'] ?? [])),
                'Metafield: shopify.vehicle-coaxial-speaker-nominal-size [list.metaobject_reference]' => $p->meta['speaker_nominal_size'] ?? '',
                'Vendor' => $p->meta['product_brand'] ?? 'ARC', 'Command' => 'MERGE',
                'Category' => match ($p->category) {
                    'screen' => ($p->meta['type'] ?? null) !== 'DASHCAM' ? AutogenesiTemplateExport::RADIO_CATEGORY : '',
                    'amplifier' => AutogenesiTemplateExport::AMPLIFIER_CATEGORY,
                    default => '',
                },
                ...AutogenesiTemplateExport::CHANNELS,
            ]);
            $variants = $p->variants->sortBy(fn ($v) => app(CatalogPriceUpdater::class)->variantOrder($v))->values();
            $labels = $template->uniqueVariantLabels($variants->map(fn ($v) => $v->option_value ?: $v->title)->all());
            $offset = count($rows);
            for ($i = 0; $i < max($variants->count(), 1); $i++) {
                $row = $base;
                if ($i > 0) {
                    $row['Body HTML'] = '';
                    foreach ($row as $key => $value) if (str_starts_with($key, 'Metafield:')) $row[$key] = '';
                }
                if ($v = $variants[$i] ?? null) {
                    $row['Variant Command'] = 'REPLACE';
                    $row['Option1 Name'] = 'Variantes';
                    $row['Option1 Value'] = $labels[$i];
                    $row['Variant ID'] = '';
                    $row['Variant SKU'] = $v->sku ?? '';
                    $row['Variant Price'] = $v->price ?? '';
                    $row['Variant Inventory Tracker'] = '';
                    $row['Variant Inventory Policy'] = 'continue';
                    foreach (['Italia' => 'italia', 'Resto del Mondo' => 'resto_del_mondo', 'USA-CANADA' => 'usa_canada', 'spagna' => 'spagna'] as $label => $key) $row['Price / '.$label] = $v->meta['regional_prices'][$key] ?? '';
                } elseif ($i === 0 && $variants->isEmpty()) {
                    $row['Option1 Value'] = 'Default Title';
                    $row['Variant Price'] = $p->price_min ?? '';
                    $row['Variant Inventory Tracker'] = '';
                    $row['Variant Inventory Policy'] = 'continue';
                }
                $row['Image Src'] = $i === 0 ? implode(';', array_values(array_filter($imageUrls))) : '';
                if ($i === 0) {
                    if ($imageUrls && collect($imageUrls)->every(fn ($url) => $url !== '')) $row['Image Command'] = 'REPLACE';
                }
                $rows[] = $row;
            }
            $analysis[] = $this->note($p, 'Data importazione', 'Esportato', $date.' · Europe/Rome · Products!A'.($offset + 2));
            if (!empty($p->meta['original_dashboard_images']) && ! $reference) $analysis[] = $this->note($p, 'Foto cruscotto', 'Da completare', 'La foto è selezionata nel configuratore. Per il metafield Shopify serve il nome esatto o GID del file già caricato in Shopify Files.');
            foreach ($p->meta['vehicle_compatibilities'] ?? [] as $entry) $analysis[] = $this->note($p, 'Compatibilità', 'Intervallo specifico', $entry['brand'].' '.$entry['model'].' '.$entry['year_from'].'-'.$entry['year_to']);
        }
        $disk = Storage::disk('local');
        $disk->makeDirectory('imported-products/exports');
        $path = $disk->path('imported-products/exports/'.$filename);
        $template->writeRows($rows, $analysis, $path, [], $fileLinks);
        return $path;
    }

    private function note(ConfiguratorProduct $p, string $field, string $state, string $rule): array
    {
        return ['Prodotto' => $p->title, 'Campo' => $field, 'Stato' => $state, 'Valore' => '', 'Origine / regola' => $rule];
    }

    private function imageUrl(string $value): string
    {
        $parts = parse_url($value);
        $host = strtolower($parts['host'] ?? '');
        $path = $parts['path'] ?? '';
        $mediaHost = strtolower(parse_url((string) config('autogenesi.media_base_url'), PHP_URL_HOST) ?? '');
        $appHost = strtolower(parse_url((string) config('app.url'), PHP_URL_HOST) ?? '');
        if (str_starts_with($path, '/storage/') && (! $host || in_array($host, ['localhost', '127.0.0.1'], true))) {
            return rtrim(config('autogenesi.media_base_url'), '/').substr($path, strlen('/storage'));
        }
        if (str_starts_with($path, '/storage/') && $host && in_array($host, array_filter([$mediaHost, $appHost]), true)) return $value;
        if (! filter_var($value, FILTER_VALIDATE_URL) || ($parts['scheme'] ?? '') !== 'https' || ! $host || filter_var($host, FILTER_VALIDATE_IP)
            || preg_match('/(?:^|\.)(?:localhost|local|internal)$/', $host) || isset($parts['user']) || isset($parts['pass'])) return '';
        return $value;
    }

    private function dashboardFilename(string $reference, string $url): string
    {
        $name = trim(basename(str_replace('\\', '/', $reference)));
        $extension = pathinfo(parse_url($url, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION);
        return $extension !== '' ? pathinfo($name, PATHINFO_FILENAME).'.'.$extension : $name;
    }

    private function namedDashboardUrl(string $url, string $filename): string
    {
        if ($filename === '') return $url;
        $parts = parse_url($url);
        $path = $parts['path'] ?? '';
        if (! str_starts_with($path, '/storage/')) return $url;
        $host = strtolower($parts['host'] ?? '');
        $mediaHost = strtolower(parse_url((string) config('autogenesi.media_base_url'), PHP_URL_HOST) ?? '');
        $appHost = strtolower(parse_url((string) config('app.url'), PHP_URL_HOST) ?? '');
        if ($host && ! in_array($host, array_filter([$mediaHost, $appHost, 'localhost', '127.0.0.1']), true)) return $url;

        $relative = rawurldecode(substr($path, strlen('/storage/')));
        if (str_contains($relative, '..') || str_contains($relative, '\\')) return $url;
        $source = Storage::disk('public')->path($relative);
        $targetRelative = dirname($relative).'/'.$filename;
        $target = Storage::disk('public')->path($targetRelative);
        if (is_file($source) && realpath($source) !== realpath($target)) {
            if (is_file($target) && hash_file('sha256', $source) !== hash_file('sha256', $target)) {
                throw new \RuntimeException('Esiste già una foto diversa con il nome Shopify '.$filename.'.');
            }
            if (! is_file($target) && ! Storage::disk('public')->copy($relative, $targetRelative)) {
                throw new \RuntimeException('Impossibile preparare la foto Shopify '.$filename.'.');
            }
        } elseif (! is_file($source) && ! is_file($target)) {
            return $url;
        }
        $parts['path'] = dirname($path).'/'.rawurlencode($filename);
        if (empty($parts['scheme'])) return $parts['path'];
        $host = $parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
        return $parts['scheme'].'://'.$host.$parts['path'].(isset($parts['query']) ? '?'.$parts['query'] : '');
    }
}
