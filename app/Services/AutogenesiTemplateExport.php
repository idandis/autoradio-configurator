<?php

namespace App\Services;

use App\Models\AutogenesiProduct;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class AutogenesiTemplateExport
{
    public const RADIO_CATEGORY = 'Vehicles & Parts > Vehicle Parts & Accessories > Motor Vehicle Electronics > Motor Vehicle A/V Players & In-Dash Systems';

    public const AMPLIFIER_CATEGORY = 'Vehicles & Parts > Vehicle Parts & Accessories > Motor Vehicle Electronics > Motor Vehicle Amplifiers';

    public const CHANNELS = [
        'Published: Online Store' => 'TRUE',
        'Published: Point of Sale' => 'FALSE',
        'Published: Shop' => 'TRUE',
        'Published: Google & YouTube' => 'TRUE',
        'Published: Facebook & Instagram' => 'TRUE',
        'Published: TikTok' => 'TRUE',
    ];

    public const SOURCE = 'Metafield: custom.aliexpress_url [url]';

    public const BRAND = 'Metafield: custom.radio_type [single_line_text_field]';

    public const DIN = 'Metafield: custom.dimensioni_schermo [single_line_text_field]';

    public const MODEL = 'Metafield: custom.modello_auto [single_line_text_field]';

    public const YEAR = 'Metafield: custom.anno [single_line_text_field]';

    public const DASHBOARD = 'Metafield: custom.foto_cruscotto_originale [list.file_reference]';

    public function columns(): array
    {
        return [...json_decode(file_get_contents(resource_path('autogenesi/export-columns.json')), true, flags: JSON_THROW_ON_ERROR), 'Status', 'Variant Inventory Tracker', 'Variant Inventory Policy', 'Command', 'Variant Command', 'Image Command'];
    }

    public function uniqueVariantLabels(array $labels): array
    {
        $key = fn ($label) => mb_strtolower(trim((string) $label));
        $counts = array_count_values(array_map($key, $labels));
        $used = [];
        foreach ($labels as $label) if ($counts[$key($label)] === 1) $used[$key($label)] = true;
        foreach ($labels as $index => $label) {
            if ($counts[$key($label)] === 1) continue;
            $suffix = 0;
            do {
                $n = $suffix++; $letters = '';
                do { $letters = chr(65 + $n % 26).$letters; $n = intdiv($n, 26) - 1; } while ($n >= 0);
                $candidate = rtrim((string) $label).'-'.$letters;
            } while (isset($used[$key($candidate)]));
            $labels[$index] = $candidate;
            $used[$key($candidate)] = true;
        }
        return $labels;
    }

    public function rows(AutogenesiProduct $p): array
    {
        return $this->rowsAndFiles($p)['rows'];
    }

    public function rowsAndFiles(AutogenesiProduct $p): array
    {
        $category = $p->category();
        $radio = $category === 'screen';
        $images = $this->images($p);
        $dashboard = $this->dashboardExport($p, $images);
        $fields = app(AutogenesiVehicleTransform::class)->fromFields($p->brand, $p->model);
        $base = array_replace(array_fill_keys($this->columns(), ''), [
            'Title' => $p->title, 'Handle' => $p->handle, 'ID' => $p->metadata['shopify_product_id'] ?? '',
            'Type' => \App\Models\ConfiguratorProduct::CATALOG_TYPES[$category], 'Body HTML' => $p->body_html, self::BRAND => $fields['brand'],
            self::DIN => $radio ? $this->din($p) : '', self::MODEL => $fields['model'], self::YEAR => $p->year_from && $p->year_to ? $p->year_from.'-'.$p->year_to : '',
            self::DASHBOARD => $dashboard['value'], 'Status' => 'Active',
            'Vendor' => $p->metadata['product_brand'] ?? 'ARC', 'Category' => match ($category) { 'screen' => self::RADIO_CATEGORY, 'amplifier' => self::AMPLIFIER_CATEGORY, default => '' }, 'Command' => 'MERGE', ...self::CHANNELS,
        ]);
        $rows = [];
        $labels = $this->uniqueVariantLabels(array_column($p->variants, 'label'));
        $imageUrls = [];
        foreach ($images as $image) {
            $imageUrls[] = $dashboard['image_urls'][$image['sha256'] ?? ''] ?? $this->publicUrl($image);
        }
        $imageUrls = array_values(array_filter($imageUrls));
        for ($i = 0; $i < max(count($p->variants), 1); $i++) {
            $row = $base;
            if ($i > 0) {
                $row['Body HTML'] = '';
                foreach (array_keys($row) as $column) {
                    if (str_starts_with($column, 'Metafield:')) {
                        $row[$column] = '';
                    }
                }
            }
            if ($variant = $p->variants[$i] ?? null) {
                $row['Variant Command'] = 'REPLACE';
                $row['Option1 Name'] = 'Variantes';
                $row['Option1 Value'] = $labels[$i];
                $row['Variant ID'] = '';
                $row['Variant SKU'] = $variant['sku'];
                $row['Variant Price'] = $variant['selling_price'] ?? '';
                $row['Variant Inventory Tracker'] = '';
                $row['Variant Inventory Policy'] = 'continue';
                foreach (['Italia' => 'italia', 'Resto del Mondo' => 'resto_del_mondo', 'USA-CANADA' => 'usa_canada', 'spagna' => 'spagna'] as $label => $key) {
                    $row['Price / '.$label] = $variant['regional_prices'][$key] ?? '';
                }
            }
            if ($i === 0) $row['Image Src'] = implode(';', $imageUrls);
            if ($i === 0) {
                if ($images && count($imageUrls) === count($images)) $row['Image Command'] = 'REPLACE';
            }
            $rows[] = $row;
        }

        return ['rows' => $rows, 'files' => $dashboard['files']];
    }

    public function analysis(AutogenesiProduct $p): array
    {
        $rows = $this->rows($p);
        $images = $this->images($p);
        $map = [
            'Title' => ['Bozza', 'Titolo corrente, comprese le modifiche manuali.'],
            'Image Src' => ['Foto', 'URL pubblico della foto corrente; mai URL fornitore di una foto modificata o localhost.'],
            'Option1 Value' => ['Varianti', 'Nome attuale di ciascuna variante; ogni riga corrisponde a una variante.'],
            'Handle' => ['Bozza', 'Handle univoco già memorizzato.'],
            'ID' => ['Assegnato da Shopify', 'Vuoto per un nuovo prodotto: non usare ID locale o ID AliExpress.'],
            'Variant ID' => ['Assegnato da Shopify', 'Vuoto: Matrixify ricrea le varianti; sincronizzare i nuovi ID Shopify dopo l’importazione.'],
            'Type' => ['Classificazione', 'Tipo corrispondente alla categoria del prodotto.'],
            'Variant Price' => ['Varianti', 'Prezzo di vendita attuale salvato; non il costo fornitore né una vecchia stima.'],
            'Variant SKU' => ['Varianti', 'SKU interno stabile; non rinumerare dopo eliminazioni.'],
            'Body HTML' => ['Bozza', 'Descrizione HTML corrente, comprese le modifiche manuali.'],
            self::BRAND => ['Vettura', 'Marca in maiuscolo dai campi compatibilità.'],
            self::DIN => ['Titolo / specifiche', 'Questo metafield contiene il DIN (1DIN/2DIN), non i pollici, come nel modello e nell’importatore.'],
            self::MODEL => ['Vettura', 'TRASFORMA: indici soltanto quando ci sono più marche.'],
            self::YEAR => ['Vettura', 'Intervallo anni salvato nella bozza.'],
            self::DASHBOARD => ['Shopify Files', 'Foto scelta con il flag Cruscotto originale. Nome file della stessa foto presente in Image Src, oppure riferimento Shopify manuale. Il file deve essere disponibile in Shopify per risolvere il metafield.'],
            'Status' => ['Aggiunta necessaria', 'Active: il prodotto viene importato come attivo, come richiesto.'],
            'Variant Inventory Tracker' => ['Scorte non monitorate', 'Vuoto: disattiva il monitoraggio delle scorte durante l’importazione.'],
            'Variant Inventory Policy' => ['Vendita consentita', 'continue: consente l’acquisto anche senza quantità disponibile.'],
        ];
        $audit = [];
        foreach ($this->columns() as $column) {
            $values = array_values(array_unique(array_filter(array_column($rows, $column), fn ($v) => $v !== '' && $v !== null)));
            [$state, $rule] = $map[$column] ?? ['Non applicabile', 'Campo altoparlanti: non applicabile a questa autoradio; vuoto, come nel modello.'];
            if (str_starts_with($column, 'Price / ')) {
                [$state, $rule] = ['Vuoto come da esempio', 'Nessun prezzo di mercato aggiuntivo: conservata la scelta dell’utente.'];
            }
            if ($values && ! in_array($column, ['ID', 'Variant ID'], true)) {
                $state = 'Compilato';
            }
            if (! $values && in_array($column, ['Title', 'Handle', 'Option1 Value', 'Variant Price', 'Variant SKU', 'Body HTML', self::BRAND, self::MODEL, self::YEAR, self::DIN, self::DASHBOARD], true)) {
                $state = 'Da completare';
            }
            if ($column === 'Image Src') {
                $state = count(array_filter(array_map(fn ($i) => $this->publicUrl($i), $images))) === count($images) && $images ? 'Compilato' : 'Da completare';
            }
            if ($column === 'Image Src' && collect($images)->contains(fn ($i) => ! empty($i['aruba_url']) && $this->publicUrl($i) === $i['aruba_url'])) {
                $state = 'Predisposto Aruba';
                $rule = 'URL di produzione predisposto: caricare prima storage/app/public/autogenesi/catalog/ su Aruba con FileZilla e verificare accesso pubblico.';
            }
            if ($column === 'Body HTML') {
                $values = [mb_strlen($p->body_html).' caratteri HTML, testo completo in Products!J.'];
            }
            $audit[] = ['Campo' => $column, 'Stato' => $state, 'Valore' => implode(' | ', $values), 'Origine / regola' => $rule];
        }
        foreach ($images as $index => $image) {
            $url = $this->publicUrl($image);
            $local = ! empty($image['configurator_path']) && ($image['configurator_sha256'] ?? null) === $image['sha256']
                ? 'Configuratore: foto già copiata in /storage/'.$image['configurator_path'].'. ' : '';
            $staged = $url && $url === ($image['aruba_url'] ?? null);
            $audit[] = ['Campo' => 'Foto '.($index + 1).' · '.$image['role'], 'Stato' => $staged ? 'Da caricare su Aruba' : ($url ? 'Compilato' : 'Da completare'),
                'Valore' => $url ?: basename($image['path']), 'Origine / regola' => $local.'Products!B'.($index + 2).': '.($url ? ($staged ? 'URL predisposto. Caricare storage/app/public/autogenesi/catalog/ su Aruba con FileZilla prima di usare il file in Shopify.' : 'URL della foto corrente.') : 'Per Shopify o import remoto: caricare la foto su hosting pubblico e inserire l’URL. File locale conservato nella bozza.')];
        }
        foreach ($p->variants as $index => $variant) {
            if (empty($variant['selling_price'])) {
                $audit[] = ['Campo' => 'Prezzo · '.$variant['sku'], 'Stato' => 'Da completare', 'Valore' => '', 'Origine / regola' => 'Manca il prezzo di vendita della variante, riga Products '.($index + 2).'.'];
            }
        }
        foreach ($p->metadata['warnings'] ?? [] as $warning) {
            if (preg_match('/\bDIN\b|core count|corrispondenza univoca|RAM\/ROM/iu', $warning)) {
                $audit[] = ['Campo' => 'Verifica tecnica', 'Stato' => 'Da verificare', 'Valore' => '', 'Origine / regola' => $warning];
            }
        }

        return $audit;
    }

    public function write(AutogenesiProduct $p, string $path): void
    {
        $this->writeMany([$p], $path);
    }

    public function writeMany(iterable $drafts, string $path): void
    {
        $rows = [];
        $analysis = [];
        $notes = [];
        $fileLinks = [];
        $fileProducts = [];
        foreach ($drafts as $p) {
            if (mb_strlen($p->body_html) > 32767) {
                throw new \RuntimeException('Descrizione troppo lunga per Excel: '.$p->title);
            }
            $offset = count($rows);
            $export = $this->rowsAndFiles($p);
            array_push($rows, ...$export['rows']);
            foreach ($export['files'] as $name => $url) {
                if (isset($fileLinks[$name]) && $fileLinks[$name] !== $url && ! preg_match('/^[a-f0-9]{64}\.(?:jpg|jpeg|png|webp)$/i', $name)) {
                    throw self::dashboardNameConflict($name, [...array_keys($fileProducts[$name]), $p->title]);
                }
                $fileLinks[$name] ??= $url;
                $fileProducts[$name][$p->title] = true;
            }
            foreach ($this->analysis($p) as $item) {
                $item['Origine / regola'] = preg_replace_callback('/Products!([A-Z]+)(\d+)/', fn ($m) => 'Products!'.$m[1].((int) $m[2] + $offset), $item['Origine / regola']);
                $analysis[] = ['Prodotto' => $p->title] + $item;
            }
            foreach ($this->images($p) as $index => $image) {
                $url = $this->publicUrl($image);
                if (! $url) {
                    $notes['B'.($offset + 2)] = 'URL pubblico mancante per '.basename($image['path']).'. Caricare la foto su un indirizzo pubblico prima dell’importazione.';
                } elseif ($url === ($image['aruba_url'] ?? null)) {
                    $notes['B'.($offset + 2)] = 'URL predisposto per Aruba: caricare prima storage/app/public/autogenesi/catalog/ con FileZilla e verificare l’accesso pubblico.';
                }
            }
            if (! $this->dashboard($p)) {
                $notes['U'.($offset + 2)] = 'Manca il riferimento Shopify della foto cruscotto.';
            }
        }
        if (! $rows) {
            throw new \RuntimeException('Nessuna bozza da esportare.');
        }
        $this->writeRows($rows, $analysis, $path, $notes, $fileLinks);
    }

    public function writeRows(array $rows, array $analysis, string $path, array $notes = [], array $fileLinks = []): void
    {
        if (! $rows) throw new \RuntimeException('Nessun prodotto da esportare.');
        $book = new Spreadsheet;
        $products = $book->getActiveSheet()->setTitle('Products');
        $this->fill($products, $rows);
        $files = [];
        $images = [];
        foreach ($rows as $row) {
            foreach (preg_split('/\s*;\s*/', (string) ($row['Image Src'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $url) {
                $name = rawurldecode(basename(parse_url($url, PHP_URL_PATH) ?? ''));
                if ($name !== '') $images[$name] = $url;
            }
        }
        $fileProducts = [];
        foreach ($rows as $row) {
            foreach ($this->dashboardReferences($row[self::DASHBOARD] ?? '') as $reference) {
                $fileProducts[$reference][] = $row['Title'] ?? '';
                if ($reference && ! str_starts_with($reference, 'gid://shopify/') && isset($images[$reference])) {
                    $this->addFile($files, $reference, $images[$reference], $fileProducts[$reference]);
                }
            }
        }
        foreach ($fileLinks as $name => $url) {
            if ($name && $url) $this->addFile($files, $name, $url, $fileProducts[$name] ?? []);
        }
        if ($files) {
            $sheet = new Worksheet($book, 'Files');
            $book->addSheet($sheet, 0);
            $this->fill($sheet, array_values($files));
        }
        $products->freezePane('A2')->setAutoFilter($products->calculateWorksheetDimension());
        foreach (['A' => 55, 'B' => 65, 'C' => 25, 'D' => 50, 'J' => 75] as $column => $width) {
            $products->getColumnDimension($column)->setWidth($width);
        }
        $products->getStyle('J2:J'.$products->getHighestRow())->getAlignment()->setWrapText(true);
        foreach ($notes as $cell => $note) {
            $products->getStyle($cell)->getFill()->setFillType('solid')->getStartColor()->setARGB('FFFFE7A0');
            $products->getComment($cell)->setAuthor('AutoGenesi')->getText()->createText($note);
        }
        $book->setActiveSheetIndex($book->getIndex($products));
        (new Xlsx($book))->save($path);
        $book->disconnectWorksheets();
    }

    private function fill(Worksheet $sheet, array $rows): void
    {
        foreach ([array_keys($rows[0]), ...array_map('array_values', $rows)] as $i => $row) {
            foreach ($row as $j => $value) {
                $sheet->setCellValueExplicit(Coordinate::stringFromColumnIndex($j + 1).($i + 1), (string) $value, DataType::TYPE_STRING);
            }
        }
        $sheet->getStyle('A1:'.$sheet->getHighestColumn().'1')->getFont()->setBold(true);
        $sheet->getStyle('A1:'.$sheet->getHighestColumn().'1')->getFill()->setFillType('solid')->getStartColor()->setARGB('FF20354A');
        $sheet->getStyle('A1:'.$sheet->getHighestColumn().'1')->getFont()->getColor()->setARGB('FFFFFFFF');
    }

    private function images(AutogenesiProduct $p): array
    {
        return collect($p->images)->values()->map(function ($image) use ($p) {
            $file = app(AutogenesiArubaImages::class)->descriptor($p, $image);
            if ($file) {
                $image['aruba_url'] = $file['url'];
                $image['aruba_relative'] = $file['relative'];
            }

            return $image;
        })->all();
    }

    private function publicUrl(array $image): string
    {
        $candidates = [$image['aruba_url'] ?? '', $image['shopify_url'] ?? '', $image['public_url'] ?? ''];
        if (! empty($image['configurator_path']) && ($image['configurator_sha256'] ?? null) === $image['sha256']) {
            $candidates[] = Storage::disk('public')->url($image['configurator_path']);
        }
        if (empty($image['uploaded']) && empty($image['ai_edited']) && empty($image['square_cropped']) && empty($image['manually_cropped'])) {
            $candidates[] = $image['source_url'] ?? '';
        }
        foreach ($candidates as $url) {
            $host = strtolower(parse_url($url, PHP_URL_HOST) ?? '');
            if (! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https' || ! $host || $host === 'localhost' || str_ends_with($host, '.localhost') || str_ends_with($host, '.local')) {
                continue;
            }
            $ip = trim($host, '[]');
            if (filter_var($ip, FILTER_VALIDATE_IP) && ! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                continue;
            }

            return $url;
        }

        return '';
    }

    private function din(AutogenesiProduct $p): string
    {
        if (preg_match('/\b([12])\s*DIN\b/i', $p->title, $match)) {
            return $match[1].'DIN';
        }
        foreach ($p->metadata['description_source']['specifications'] ?? [] as $spec) {
            if (strtoupper(trim($spec['name'])) !== 'DIN') {
                continue;
            }
            $value = mb_strtolower(trim($spec['value']));
            if (preg_match('/\b([12])\s*din\b/', $value, $match)) {
                return $match[1].'DIN';
            }
            if (in_array($value, ['un din', 'one din', 'single din'], true)) {
                return '1DIN';
            }
            if (in_array($value, ['dos din', 'two din', 'double din'], true)) {
                return '2DIN';
            }
        }

        return '';
    }

    private function dashboard(AutogenesiProduct $p): string
    {
        return $this->dashboardExport($p, $this->images($p))['value'];
    }

    private function dashboardExport(AutogenesiProduct $p, array $images): array
    {
        $references = [];
        $fileLinks = [];
        $imageUrls = [];
        $byHash = collect($images)->keyBy('sha256');
        $mediaBase = rtrim((string) config('autogenesi.media_base_url'), '/');

        foreach (AutogenesiImageLayout::dashboards($p) as $selected) {
            $hash = $selected['sha256'] ?? '';
            $image = $byHash->get($hash);
            if (! $image) continue;
            $url = $this->publicUrl($image);
            $reference = trim((string) ($selected['shopify_file_reference'] ?? ''));
            if ($reference === '') $reference = trim((string) ($selected['original_name'] ?? ''));
            if (str_starts_with($reference, 'gid://shopify/')) {
                $references[] = $reference;
                continue;
            }
            if ($reference === '' && $url) $reference = rawurldecode(basename(parse_url($url, PHP_URL_PATH) ?? ''));
            $extension = strtolower(pathinfo($image['aruba_relative'] ?? parse_url($url, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION));
            if (! in_array($extension, ['jpg', 'jpeg', 'png', 'webp'], true)) continue;
            $stem = app(AutogenesiImageFilename::class)->stem($reference);
            if ($stem === '') $stem = app(AutogenesiImageFilename::class)->stem(basename(parse_url($url, PHP_URL_PATH) ?? ''));
            if ($stem === '') continue;
            $name = $stem.'.'.$extension;

            if (! empty($image['aruba_relative'])) {
                $sourceRelative = $image['aruba_relative'];
                $targetRelative = dirname($sourceRelative).'/'.$name;
                $public = Storage::disk('public');
                if ($targetRelative !== $sourceRelative) {
                    if ($public->exists($targetRelative) && hash_file('sha256', $public->path($targetRelative)) !== $image['sha256']) {
                        throw self::dashboardNameConflict($name, [$p->title]);
                    }
                    if (! $public->exists($targetRelative) && ! $public->copy($sourceRelative, $targetRelative)) {
                        throw new \RuntimeException('Impossibile preparare la foto Shopify '.$name.'.');
                    }
                }
                if ($mediaBase !== '') $url = $mediaBase.'/'.$targetRelative;
            }
            if ($url === '') continue;
            if (isset($fileLinks[$name]) && $fileLinks[$name] !== $url) {
                throw self::dashboardNameConflict($name, [$p->title]);
            }
            $references[] = $name;
            $fileLinks[$name] = $url;
            $imageUrls[$hash] = $url;
        }

        return ['value' => $references ? (json_encode(array_values(array_unique($references)), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) ?: '') : '',
            'files' => $fileLinks, 'image_urls' => $imageUrls];
    }

    private function dashboardReferences(string $value): array
    {
        $decoded = json_decode($value, true);
        if (is_array($decoded)) return array_values(array_filter(array_map('strval', $decoded)));
        return array_values(array_filter(array_map('trim', preg_split('/\s*[,;\n]\s*/', $value) ?: [])));
    }

    public static function dashboardNameConflict(string $name, array $titles): \RuntimeException
    {
        $titles = array_unique(array_filter($titles));
        $products = $titles ? ' Prodotti coinvolti: «'.implode('», «', $titles).'».' : '';

        return new \RuntimeException('Due foto cruscotto diverse hanno lo stesso nome Shopify: '.$name.'.'.$products.' Rinomina una delle foto.');
    }

    private function addFile(array &$files, string $name, string $url, array $titles): void
    {
        $name = basename(str_replace('\\', '/', $name));
        if (isset($files[$name]) && $files[$name]['Link'] !== $url && ! preg_match('/^[a-f0-9]{64}\.(?:jpg|jpeg|png|webp)$/i', $name)) {
            throw self::dashboardNameConflict($name, $titles);
        }
        $files[$name] ??= ['File Name' => $name, 'Command' => 'REPLACE', 'Link' => $url];
    }
}
