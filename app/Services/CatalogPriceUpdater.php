<?php

namespace App\Services;

use App\Models\ConfiguratorProduct;
use Illuminate\Support\Facades\DB;

class CatalogPriceUpdater
{
    public function isRadio(ConfiguratorProduct $p): bool
    {
        return $p->category === 'screen' && strtoupper((string) ($p->meta['type'] ?? '')) !== 'DASHCAM'
            && !preg_match('/^(?:DVR\s|Dashcam\s|Marco\s|Donation$)/i', $p->title);
    }

    public function sources(ConfiguratorProduct $p): array
    {
        $meta = $p->meta ?? [];
        $urls = [$meta['autogenesi']['source_url'] ?? '', $meta['source_url'] ?? '',
            ...($meta['autogenesi']['additional_source_urls'] ?? []), ...($meta['additional_source_urls'] ?? [])];
        if (empty($meta['supplier_replacement']) && preg_match('/-ae-(\d+)$/', $p->handle, $m)) $urls[] = 'https://es.aliexpress.com/item/'.$m[1].'.html';
        $ids = [];
        foreach ($urls as $url) {
            $u = is_string($url) ? parse_url($url) : false;
            if ($u && in_array($u['scheme'] ?? '', ['https', 'http'], true) && !isset($u['user']) && !isset($u['pass'])
                && preg_match('/(^|\.)aliexpress\.com$/i', $u['host'] ?? '') && preg_match('~^/item/(\d+)\.html$~', $u['path'] ?? '', $m)) $ids[] = $m[1];
        }
        return array_values(array_unique($ids));
    }

    public function offers(array $product, string $source, bool $includeUnavailable = false): array
    {
        $rows = data_get($product, 'ae_item_sku_info_dtos.ae_item_sku_info_d_t_o', []);
        if (isset($rows['sku_id'])) $rows = [$rows];
        $profile = app(RadioVariantConfigurations::class)->profile($product);
        $out = [];
        foreach ($rows as $r) {
            $cost = $r['offer_sale_price'] ?? $r['sku_price'] ?? null;
            $unavailable = ($r['currency_code'] ?? '') !== 'EUR' || !is_numeric($cost) || $cost <= 0 || $cost > 999999
                || (isset($r['sku_available_stock']) && (int) $r['sku_available_stock'] <= 0)
                || in_array($r['sku_stock'] ?? true, [false, 'false', 0, '0'], true);
            if ($unavailable && !$includeUnavailable) continue;
            $props = data_get($r, 'ae_sku_property_dtos.ae_sku_property_d_t_o', []);
            if (isset($props['sku_property_id'])) $props = [$props];
            $label = implode(' · ', array_filter(array_map(fn ($p) => trim($p['property_value_definition_name'] ?? '') ?: trim($p['sku_property_value'] ?? ''), $props))) ?: (string) ($r['sku_attr'] ?? '');
            if ($this->excludedVariant($label)) continue;
            $out[] = ['source_id' => $source, 'sku_id' => (string) ($r['sku_id'] ?? ''),
                'label' => $label, 'configuration_profile' => $profile,
                'attr' => $this->attributes((string) ($r['sku_attr'] ?? '')),
                'cost' => $unavailable ? null : number_format((float) $cost, 2, '.', '')];
        }
        return $out;
    }

    public function recreationOffers(array $offers, bool $sameNames = false): array
    {
        $eligible = [];
        foreach ($offers as $offer) {
            $name = $sameNames ? $this->supplierVariantName($offer['label'])
                : $this->recreatedVariantName($offer['label'], $offer['configuration_profile'] ?? null, $offer['source_id']);
            if ($offer['sku_id'] === '' || $name === null) continue;
            if (!isset($eligible[$name])
                || (bool) preg_match('/\bDVR\b/iu', $eligible[$name]['label']) > (bool) preg_match('/\bDVR\b/iu', $offer['label'])
                || ((bool) preg_match('/\bDVR\b/iu', $eligible[$name]['label']) === (bool) preg_match('/\bDVR\b/iu', $offer['label'])
                    && (float) $offer['cost'] < (float) $eligible[$name]['cost'])) {
                $eligible[$name] = [...$offer, 'clean_name' => $name];
            }
        }
        return array_values($eligible);
    }

    private function supplierVariantName(string $label): ?string
    {
        $name = preg_replace('/\bChina\s+Mainland\b/iu', '', $label);
        $parts = array_filter(array_map('trim', preg_split('/\s*·\s*/u', $name)), fn ($part) => $part !== '');
        $name = implode(' · ', $parts);
        return $name !== '' ? mb_substr($name, 0, 255) : null;
    }

    private function attributes(string $sku): string
    {
        preg_match_all('/(?:^|;)\s*(\d+):(-?\d+)/', $sku, $m, PREG_SET_ORDER);
        $pairs = [];
        foreach ($m as $pair) $pairs[] = $pair[1].':'.$pair[2];
        sort($pairs, SORT_STRING);
        return implode(';', array_unique($pairs));
    }

    public function excludedVariant(string $label): bool
    {
        return (bool) preg_match('/360/iu', $label);
    }

    public function eligibleRecreatedVariant(string $label): bool
    {
        return trim($label) !== '' && !$this->excludedVariant($label);
    }

    public function recreatedVariantName(string $label, ?string $profile = null, ?string $source = null): ?string
    {
        if (!$this->eligibleRecreatedVariant($label)) return null;
        if (preg_match('/\b(\d{1,2})\s*G(?:B)?\s*RAM\b/iu', $label, $ramMatch)
            && preg_match('/\b(16|32|64|128|256|512|1024)\s*G(?:B)?\s*ROM\b/iu', $label, $romMatch)) {
            $ram = (int) $ramMatch[1]; $rom = (int) $romMatch[1];
        } elseif (preg_match('/\b(\d{1,2})\s*(?:G(?:B)?)?\s*[-+\/ ,·]+\s*(16|32|64|128|256|512|1024)\s*G(?:B)?\b/iu', $label, $memory)) {
            $ram = (int) $memory[1]; $rom = (int) $memory[2];
        } elseif (preg_match('/\b(\d{1,2})\s*G(?:B)?\s*[-+\/ ,·]+\s*(16|32|64|128|256|512|1024)\b/iu', $label, $memory)) {
            $ram = (int) $memory[1]; $rom = (int) $memory[2];
        } elseif (($memory = $this->memory($label)) !== null) {
            [$ram, $rom] = $memory;
        } elseif (($memory = $this->mappedMemory($label, $source)) !== null) {
            [$ram, $rom] = $memory;
        } elseif (in_array($profile, [RadioVariantConfigurations::PROFILE, RadioVariantConfigurations::SINOSMART_PROFILE, RadioVariantConfigurations::SRNUBI_PROFILE], true)) {
            $resolved = app(RadioVariantConfigurations::class)->resolve($label, $profile, null, null);
            if (!$resolved['memory']) return null;
            [$ram, $rom] = $resolved['memory'];
        } else return null;
        if ($ram < 1 || $ram > 32 || $rom <= $ram) return null;
        $cores = $this->cores($label, $profile);
        if (in_array($profile, [RadioVariantConfigurations::PROFILE, RadioVariantConfigurations::SINOSMART_PROFILE, RadioVariantConfigurations::SRNUBI_PROFILE], true)) {
            $resolved = app(RadioVariantConfigurations::class)->resolve($label, $profile, [$ram, $rom], $cores);
            if ($resolved['conflict']) return null;
            if ($cores === null) $cores = $resolved['cores'];
            if ($profile === RadioVariantConfigurations::PROFILE && app(RadioVariantConfigurations::class)->code($label) === 'P1L') $cores = 4;
        }
        if ($platform = $this->platform($label)) {
            return ($this->qualcomm($label) ? 'Qualcomm ' : '').$ram.'G '.$rom.'G '.$platform.(($level = $this->variantLevel($label)) ? ' '.ucfirst($level) : '');
        }

        return ($cores ? $cores.'Core ' : '').$ram.'G '.$rom.'G'.(($level = $this->variantLevel($label)) ? ' '.ucfirst($level) : '').(($version = $this->variantVersion($label)) ? '-'.$version : '');
    }

    private function variantLevel(string $label): ?string
    {
        if (preg_match('/\b(?:LOWER|LOW)\b/iu', $label)) return 'low';
        return preg_match('/\b(?:HIGHER|HIGH)\b/iu', $label) ? 'high' : null;
    }

    private function mappedMemory(string $label, ?string $source): ?array
    {
        $map = $source ? config('autogenesi.supplier_memory_map.'.$source, []) : [];
        if (!$map || !preg_match_all('/\b(16|32|64|128|256|512|1024)\s*G(?:B)?\b/iu', $label, $matches)) return null;
        $roms = array_unique(array_map('intval', $matches[1]));
        if (count($roms) !== 1) return null;
        $rom = reset($roms);
        return isset($map[$rom]) ? [(int) $map[$rom], $rom] : null;
    }

    public function variantVersion(string $label): ?string
    {
        $label = preg_replace('/(?<![A-Z0-9])G20[\s_-]?[CDEF](?![A-Z0-9])/iu', '', $label);
        if (preg_match('/-([A-Z])(?=$|[\s·,;])/u', trim($label), $m)
            || preg_match('/\b(?:CAM(?:ERA)?|DVR|AHD|LOW|HIGH)\s+([A-Z])(?=$|[\s·,;])/iu', $label, $m)
            || preg_match('/\b(?:MODEL(?:LO)?|VERSION(?:E)?|TYPE|TIPO)\s*[-:]?\s*([A-Z])\b/iu', $label, $m)
            || preg_match('/\)\s*[- ]?\s*([A-Z])(?=$|[\s·,;])/iu', $label, $m)
            || preg_match('/\b(?:16|32|64|128|256|512|1024)\s*G(?:B)?\s*[- ]\s*([A-Z])(?=$|[\s·,;])/iu', $label, $m)
            || preg_match('/(?:^|[\s-])([A-Z])\s*-\s*(?=\d{1,2}\s*G(?:B)?\b)/iu', $label, $m)
            || preg_match('/(?:^|[\s·])([A-Z])\s+(?=\d{1,2}\s*[-+\/]\s*(?:16|32|64|128|256|512|1024)(?!\d))/iu', $label, $m)
            || preg_match('/(?:^|[\s·])([A-Z])\s+(?=\d{1,2}\s*G(?:B)?\s+(?:16|32|64|128|256|512|1024)\s*G(?:B)?\b)/iu', $label, $m)) {
            return strtoupper($m[1]);
        }
        return null;
    }

    private function platform(string $label): ?string
    {
        if (!preg_match('/\b(F\d{2})[\s_-]+(NBT(?:[\s_-]+EVO)?|EVO|CIC|CCC)\b/i', $label, $match)) return null;

        return strtoupper($match[1].' '.preg_replace('/[\s_-]+/', ' ', $match[2]));
    }

    private function qualcomm(string $label): bool
    {
        return (bool) preg_match('/\bQUALCOMM\b|\bQ(?=\d{1,2}\s*G)/i', $label);
    }

    private function memory(string $label): ?array
    {
        if ($this->platform($label)) $label = preg_replace('/\bQ(?=\d{1,2}\s*G)/i', '', $label);
        if (!preg_match('/\b(\d{1,2})\s*(?:G(?:B)?)?\s*[-+\/ ,]+\s*(\d{2,4})\s*G(?:B)?\b/iu', $label, $m)
            && !preg_match('/(?<![\pL\pN])(\d{1,2})\s*[-+\/]\s*(16|32|64|128|256|512|1024)(?!\d)/iu', $label, $m)
            && !preg_match('/(?<![\pL\pN])(\d{1,2})\s*G(?:B)?\s*(16|32|64|128|256|512|1024)(?:\s*G(?:B)?)?(?![\pL\pN])/iu', $label, $m)) return null;
        return (int) $m[1] >= 1 && (int) $m[1] <= 32 ? [(int) $m[1], (int) $m[2]] : null;
    }

    private function cores(string $label, ?string $profile = null): ?int
    {
        if (($cores = $this->explicitCores($label)) !== null) return $cores;
        if (preg_match('/\bV1\s*[- ]?\s*(PRO|PLUS)\b/iu', $label, $m)) return strtoupper($m[1]) === 'PRO' ? 4 : 8;
        if ($profile === RadioVariantConfigurations::JUNSUN_PROFILE && preg_match('/\bV(?:[2-9]|[1-9]\d+)\b/iu', $label)) return 8;
        if (in_array($profile, [RadioVariantConfigurations::SINOSMART_PROFILE, RadioVariantConfigurations::SRNUBI_PROFILE], true)) return app(RadioVariantConfigurations::class)->resolve($label, $profile, null, null)['cores'];
        if ($profile === RadioVariantConfigurations::PROFILE && app(RadioVariantConfigurations::class)->code($label) === 'P1L') return null;
        if (preg_match('/^\s*([PS])\d[\pL\pN]*/iu', $label, $m)) return strtoupper($m[1]) === 'P' ? 4 : 8;
        return null;
    }

    private function explicitCores(string $label): ?int
    {
        if (preg_match('/\b([48])\s*(?:CORES?|N[ÚU]CLEOS?|NUCLEI)\b/iu', $label, $m)) return (int) $m[1];
        if (preg_match('/\b(OCHO|EIGHT|OTTO|OITO|CUATRO|FOUR|QUATTRO)\s+(?:CORES?|N[ÚU]CLEOS?|NUCLEI)\b/iu', $label, $m))
            return in_array(mb_strtoupper($m[1]), ['OCHO', 'EIGHT', 'OTTO', 'OITO'], true) ? 8 : 4;
        return null;
    }

    private function nearestWarehouse(array $matches): array
    {
        if (count($matches) < 2) return $matches;
        $countries = ['España|Espana|Spain|Spagna', 'Portugal|Portogallo', 'France|Francia', 'Italy|Italia', 'Germany|Alemania|Germania', 'Belgium|Bélgica|Belgio', 'Netherlands|Países Bajos|Olanda', 'Czech Republic|República Checa|Repubblica Ceca', 'Poland|Polonia', 'United Kingdom|Reino Unido|Regno Unito', 'China|Cina'];
        $ranked = []; $names = [];
        foreach ($matches as $o) {
            $rank = null; $name = $o['label'];
            foreach ($countries as $i => $country) {
                $pattern = '/\b(?:'.$country.')\b/iu';
                if (preg_match($pattern, $name)) { $rank = $i; $name = preg_replace($pattern, '', $name); break; }
            }
            if ($rank === null) return $matches;
            $names[] = preg_replace('/[^\pL\pN]+/u', '', mb_strtolower($name));
            $ranked[$rank][] = $o;
        }
        if (count(array_unique($names)) !== 1) return $matches;
        ksort($ranked);
        return reset($ranked);
    }

    private function preferPlainOffer(array $matches, string $local): array
    {
        if (count($matches) < 2) return $matches;
        if (!preg_match('/\bDVR\b/iu', $local)) {
            $plain = array_values(array_filter($matches, fn ($offer) => !preg_match('/\bDVR\b/iu', $offer['label'])));
            if ($plain) $matches = $plain;
        }
        $features = ['CAM(?:ERA)?|C[AÁ]MARA', 'AHD\w*', 'HDT\w*', 'DVR', '360', 'AI', '2K', '4K', 'QLED', 'OLED', '4G', 'DAB\+?', 'TPMS', 'OBD\w*'];
        $scores = [];
        foreach ($matches as $i => $offer) {
            $scores[$i] = 0;
            foreach ($features as $feature) {
                $pattern = '/\b(?:'.$feature.')\b/iu';
                if (!preg_match($pattern, $local) && preg_match($pattern, $offer['label'] ?? '')) $scores[$i]++;
            }
        }
        $best = min($scores);
        return array_values(array_filter($matches, fn ($offer, $i) => $scores[$i] === $best, ARRAY_FILTER_USE_BOTH));
    }

    public function preferredOffers(array $matches, string $local): array
    {
        return $this->preferCheapestIdenticalOffer($this->nearestWarehouse($this->preferPlainOffer($matches, $local)));
    }

    private function preferCheapestIdenticalOffer(array $matches): array
    {
        if (count($matches) < 2) return $matches;
        $labels = array_unique(array_map(fn ($offer) => mb_strtolower(trim($offer['label'] ?? '')), $matches));
        if (count($labels) !== 1) return $matches;
        usort($matches, fn ($a, $b) => (float) $a['cost'] <=> (float) $b['cost']);
        return [$matches[0]];
    }

    public function compatibleNames(string $local, string $supplier, ?string $profile = null): bool
    {
        $platform = $this->platform($local);
        if ($platform !== $this->platform($supplier)) return false;
        if ($platform && $this->qualcomm($local) !== $this->qualcomm($supplier)) return false;
        $level = $this->variantLevel($local);
        if ($level !== $this->variantLevel($supplier)) return false;
        $localVersion = $this->variantVersion($local); $supplierVersion = $this->variantVersion($supplier);
        if ($localVersion !== $supplierVersion && !($level && ($localVersion === null || $supplierVersion === null))) return false;
        $rules = app(RadioVariantConfigurations::class);
        $a = $rules->resolve($local, $profile, $this->memory($local), $this->cores($local, $profile));
        $b = $rules->resolve($supplier, $profile, $this->memory($supplier), $this->cores($supplier, $profile));
        if ($a['conflict'] || $b['conflict'] || ($a['code'] && $b['code'] && $a['code'] !== $b['code'])) return false;
        if (in_array($b['code'], ['T0', 'P1L'], true) && $a['cores'] !== null && $b['cores'] === null) return false;
        if (in_array($a['code'], ['T0', 'P1L'], true) && $b['cores'] !== null && $a['cores'] === null) return false;
        $memory = $a['memory'];
        if ($this->excludedVariant($local) || $this->excludedVariant($supplier)) return false;
        if (!$memory) {
            $normalize = fn ($name) => trim(preg_replace('/[^\pL\pN]+/u', ' ', mb_strtolower($name)));
            return $normalize($local) !== '' && $normalize($local) === $normalize($supplier);
        }
        if ($memory !== $b['memory']) return false;
        foreach (['2K', '4K', 'QLED', 'OLED', 'PRO'] as $feature) {
            if (preg_match('/\b'.$feature.'\b/i', $local) && !preg_match('/\b'.$feature.'\b/i', $supplier)) return false;
        }
        if (preg_match('/\b(?:CAM|CAMERA|CÁMARA)\b/iu', $local) && !preg_match('/\b(?:CAM|CAMERA|CÁMARA)\b/iu', $supplier)) return false;
        return $a['cores'] === null || $b['cores'] === null || $a['cores'] === $b['cores'];
    }

    public function apply(int $productId, array $offers, ?callable $guard = null, ?int $variantId = null, bool $resetPrice = false, bool $byName = false): array
    {
        return DB::transaction(function () use ($productId, $offers, $guard, $variantId, $resetPrice, $byName) {
            if ($guard) $guard();
            $p = ConfiguratorProduct::lockForUpdate()->findOrFail($productId);
            if (!$this->isRadio($p)) throw new \RuntimeException('Questa regola prezzo è riservata alle autoradio. Camere e altre categorie escluse.');
            if (app(RadioVariantConfigurations::class)->knownBrand($p->title)) foreach ($offers as &$offer) $offer['configuration_profile'] ??= RadioVariantConfigurations::PROFILE;
            if (preg_match('/\bSINOSMART\b/i', $p->title.' '.json_encode($p->meta ?? []))) foreach ($offers as &$offer) $offer['configuration_profile'] ??= RadioVariantConfigurations::SINOSMART_PROFILE;
            if (preg_match('/\bSRNUBI\b/i', $p->title.' '.json_encode($p->meta ?? []))) foreach ($offers as &$offer) $offer['configuration_profile'] ??= RadioVariantConfigurations::SRNUBI_PROFILE;
            if (preg_match('/\bJUNSUN\b/i', $p->title)) foreach ($offers as &$offer) $offer['configuration_profile'] ??= RadioVariantConfigurations::JUNSUN_PROFILE;
            unset($offer);
            $sources = $this->sources($p);
            $variants = $p->variants()->when($variantId !== null, fn ($q) => $q->whereKey($variantId))->lockForUpdate()->get()->sortBy(fn ($v) => $this->variantOrder($v))->values();
            $results = []; $raised = 0; $unchanged = 0; $skipped = 0;
            $candidates = []; $uses = []; $methods = [];
            foreach ($variants as $v) {
                $meta = $v->meta ?? [];
                $source = (string) ($meta['source_product_id'] ?? '');
                $sourceSku = (string) ($meta['source_sku_id'] ?? '');
                $attr = $this->attributes((string) $v->sku);
                if ($variantId !== null && $resetPrice && !$byName) {
                    $candidates[$v->id] = array_values(array_filter($offers, fn ($o) => in_array($o['source_id'], $sources, true)
                        && $source === $o['source_id'] && $sourceSku !== '' && $sourceSku === $o['sku_id']));
                    $methods[$v->id] = 'manual_selected_sku';
                    if (count($candidates[$v->id]) === 1) {
                        $key = $candidates[$v->id][0]['source_id'].':'.$candidates[$v->id][0]['sku_id'];
                        $uses[$key] = ($uses[$key] ?? 0) + 1;
                    }
                    continue;
                }
                $matches = !empty($meta['supplier_match_required']) ? [] : array_values(array_filter($offers, fn ($o) => in_array($o['source_id'], $sources, true)
                    && (!$source || $source === $o['source_id'])
                    && ($sourceSku ? $sourceSku === $o['sku_id'] : ($attr !== '' && $attr === $o['attr']
                        && $this->variantVersion($v->title ?: $v->option_value ?: '') === $this->variantVersion($o['label'] ?? '')))));
                $methods[$v->id] = $sourceSku ? 'source_sku_id' : 'sku_attributes';
                if (empty($meta['supplier_match_required'])) {
                    $title = $v->title ?: $v->option_value ?: '';
                    if (!$sourceSku) $matches = array_values(array_filter($matches, fn ($o) => !$this->memory($title) || !$this->memory($o['label'] ?? '') || $this->compatibleNames($title, $o['label'], $o['configuration_profile'] ?? null)));
                    if (count($matches) !== 1) {
                        $matches = array_values(array_filter($offers, fn ($o) => in_array($o['source_id'], $sources, true) && (!$source || $source === $o['source_id']) && $this->compatibleNames($title, $o['label'] ?? '', $o['configuration_profile'] ?? null)));
                        $methods[$v->id] = $this->memory($title) ? 'memory_features' : 'exact_variant_name';
                    }
                }
                if ($byName) {
                    $title = $v->title ?: $v->option_value ?: '';
                    $matches = array_values(array_filter($offers, fn ($o) => in_array($o['source_id'], $sources, true) && $this->compatibleNames($title, $o['label'] ?? '', $o['configuration_profile'] ?? null)));
                    $methods[$v->id] = $this->memory($title) ? 'memory_features' : 'exact_variant_name';
                }
                if ($sourceSku && count($matches) > 1 && !$byName) {
                    $candidates[$v->id] = $matches;
                    continue;
                }
                $matches = $this->preferredOffers($matches, $v->title ?: $v->option_value ?: '');
                $candidates[$v->id] = $matches;
                if (count($matches) === 1) {
                    $key = $matches[0]['source_id'].':'.($matches[0]['sku_id'] ?: $matches[0]['attr']);
                    $uses[$key] = ($uses[$key] ?? 0) + 1;
                }
            }
            foreach ($variants as $v) {
                $meta = $v->meta ?? []; $matches = $candidates[$v->id];
                $base = ['id' => $v->id, 'title' => $v->title ?: $v->option_value, 'sku' => $v->sku, 'old_price' => $v->price];
                if (count($matches) !== 1 || ($uses[$matches[0]['source_id'].':'.($matches[0]['sku_id'] ?: $matches[0]['attr'])] ?? 0) > 1) {
                    $results[] = $base + ['status' => 'skipped', 'reason' => count($matches) ? 'Corrispondenza ambigua o identificativi locali duplicati; prezzo invariato.' : 'Nessuna corrispondenza certa tramite SKU; prezzo invariato.'];
                    $skipped++; continue;
                }
                $o = $matches[0]; $quote = app(AutogenesiPrice::class)->quote($o['cost']);
                if (!$resetPrice && ($v->price === null || !is_numeric($v->price))) {
                    $results[] = $base + ['status' => 'skipped', 'reason' => 'Prezzo di vendita mancante: da impostare manualmente.'];
                    $skipped++; continue;
                }
                $increase = (float) $v->price < (float) $quote['selling_price'];
                $new = $resetPrice || $increase ? $quote['selling_price'] : $v->price;
                $status = $increase ? 'raised' : ((float) $new !== (float) $v->price ? 'recalculated' : 'unchanged');
                $audit = ['checked_at' => now()->toIso8601String(), 'old_price' => $v->price, 'new_price' => $new, 'match_method' => $methods[$v->id],
                    'source_product_id' => $o['source_id'], 'source_sku_id' => $o['sku_id'], 'currency' => 'EUR', 'pricing' => $quote, 'mode' => $resetPrice ? 'reset_to_rule' : 'increase_only',
                    'configuration_profile' => $o['configuration_profile'] ?? null, 'configuration_code' => isset($o['configuration_profile']) ? app(RadioVariantConfigurations::class)->code($o['label']) : null];
                $meta['variant_cost'] = $o['cost'];
                $meta['source_sku_id'] = $o['sku_id']; $meta['source_product_id'] = $o['source_id'];
                $meta['price_update'] = $audit;
                $meta['supplier_variant_label'] = $o['label'] ?? '';
                if ($byName) unset($meta['supplier_match_required']);
                $v->update(['price' => $new, 'meta' => $meta]);
                $results[] = $base + ['status' => $status, 'cost' => $o['cost'], 'minimum' => $quote['selling_price'], 'new_price' => $new,
                    'supplier_label' => $o['label'] ?? '', 'match_method' => $methods[$v->id]];
                if ($increase) $raised++;
                elseif ($status === 'unchanged') $unchanged++;
            }
            if ($raised || $resetPrice) $p->update(['price_min' => $p->variants()->min('price')]);
            return ['variants' => $results, 'supplier_variants' => count($offers), 'raised' => $raised, 'unchanged' => $unchanged, 'skipped' => $skipped];
        });
    }

    public function variantOrder($v): array
    {
        $label = $v->title ?: $v->option_value ?: '';
        if (preg_match('/\b(\d+)\s*[-\/]\s*(\d+)\s*G(?:B)?\b/i', $label, $m)
            || preg_match('/\b(\d+)\s*G(?:B)?\s*[-\/ +,]\s*(\d+)\s*G(?:B)?\b/i', $label, $m)
            || preg_match('/\b(\d+)\s*G(?:B)?\s+(\d+)\s*G(?:B)?\b/i', $label, $m)) return [$v->price === null ? 1 : 0, (float) $v->price, (int) $m[1], (int) $m[2], $v->id];
        return [$v->price === null ? 1 : 0, (float) $v->price, 0, 0, $v->id];
    }
}
