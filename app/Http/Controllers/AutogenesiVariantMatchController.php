<?php

namespace App\Http\Controllers;

use App\Models\AutogenesiProduct;
use App\Models\ConfiguratorProduct;
use App\Models\ConfiguratorVariant;
use App\Services\AutogenesiAliExpressApi;
use App\Services\AutogenesiPrice;
use App\Services\AutogenesiSearch;
use App\Services\CatalogPriceUpdater;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

class AutogenesiVariantMatchController extends Controller
{
    private function check(AutogenesiProduct $product): void
    {
        abort_unless(app()->environment('local'), 403);
        abort_unless($product->status === 'draft' && empty($product->metadata['configurator_import']), 409);
    }

    private function id(array $v): int
    {
        return (int) hexdec(substr(hash('sha256', $v['sku']), 0, 12));
    }

    private function projection(AutogenesiProduct $p): ConfiguratorProduct
    {
        $product = new ConfiguratorProduct(['title' => $p->title, 'category' => $p->category(), 'handle' => '',
            'meta' => array_replace($p->metadata ?? [], ['source_url' => $p->source_url])]);
        $product->id = $p->id;
        $product->setRelation('variants', new Collection(array_map(fn ($v) => (new ConfiguratorVariant)->forceFill([
            'id' => $this->id($v), 'title' => $v['label'], 'sku' => $v['sku'], 'price' => $v['selling_price'],
            'meta' => ['variant_cost' => $v['supplier_price'] ?? null, 'source_sku_id' => $v['source_sku_id'] ?? null,
                'source_product_id' => $v['source_product_id'] ?? (!empty($v['source_sku_id']) ? $p->source_id : null),
                'supplier_variant_label' => $v['supplier_variant_label'] ?? $v['source_label'] ?? null],
        ]), $p->variants)));
        return $product;
    }

    public function page(Request $request, AutogenesiProduct $product)
    {
        $this->check($product);
        return Inertia::render('ImportedProductVariantMatcher', ['product' => ['id' => $product->id, 'title' => $product->title],
            'draft' => true, 'allowReplacement' => $request->boolean('replace')]);
    }

    public function show(Request $request, AutogenesiProduct $product, AutogenesiAliExpressApi $api, CatalogPriceUpdater $updater)
    {
        $this->check($product);
        return app(CatalogVariantMatchController::class)->show($request, $this->projection($product), $api, $updater);
    }

    private function rows(AutogenesiProduct $p): array
    {
        return $this->projection($p)->variants->sortBy(fn ($v) => app(CatalogPriceUpdater::class)->variantOrder($v))->values()->map(fn ($v) => [
            'id' => $v->id, 'label' => $v->title, 'sku' => $v->sku, 'price' => $v->price,
            'source_id' => $v->meta['source_product_id'], 'sku_id' => $v->meta['source_sku_id'],
            'supplier_label' => $v->meta['supplier_variant_label'], 'supplier_cost' => $v->meta['variant_cost'],
            'rule_price' => $v->meta['variant_cost'] > 0 ? app(AutogenesiPrice::class)->quote($v->meta['variant_cost'])['selling_price'] : null,
        ])->all();
    }

    private function priced(array $v, array $offer): array
    {
        $quote = app(AutogenesiPrice::class)->quote($offer['cost']);
        return array_replace($v, ['supplier_price' => $quote['supplier_cost'], 'selling_price' => $quote['selling_price'],
            'pricing' => $quote, 'currency' => 'EUR', 'source_product_id' => $offer['source_id'], 'source_sku_id' => $offer['sku_id'],
            'supplier_variant_label' => $offer['label'], 'source_label' => $offer['label'], 'label_edited' => true]);
    }

    public function mutate(Request $request, AutogenesiProduct $product, CatalogPriceUpdater $updater, AutogenesiAliExpressApi $api)
    {
        $this->check($product);
        $action = $request->route('action');
        $variant = $request->route('variant');
        if (!in_array($action, ['rename', 'delete', 'price'], true)) {
            abort_unless($updater->isRadio($this->projection($product)), 422, 'La regola prezzo si applica soltanto alle autoradio.');
        }
        $data = $request->validate(['source_url' => 'nullable|string|url|max:2048', 'replacement_url' => 'nullable|string|url|max:2048',
            'source_id' => ['sometimes', 'required', 'string', 'regex:/^\d{1,30}$/'], 'sku_id' => ['sometimes', 'required', 'string', 'regex:/^\d{1,40}$/'],
            'title' => 'sometimes|required|string|max:255', 'variants' => 'sometimes|required|array|size:1',
            'variants.*.id' => 'required|integer', 'variants.*.price' => 'required|numeric|min:0|max:999999.99']);
        $replacement = $data['replacement_url'] ?? $data['source_url'] ?? null;
        if ($replacement) {
            $replacement = app(AutogenesiSearch::class)->sourceUrl($replacement);
            if (!$replacement) throw ValidationException::withMessages(['source_url' => 'Inserisci un link prodotto AliExpress valido.']);
        }
        $sources = $replacement ? [pathinfo(parse_url($replacement, PHP_URL_PATH), PATHINFO_FILENAME)] : $updater->sources($this->projection($product));
        if (in_array($action, ['match', 'add'], true)) {
            if (empty($data['source_id']) || empty($data['sku_id']) || !in_array($data['source_id'], $sources, true)) {
                throw ValidationException::withMessages(['source_id' => 'Seleziona una variante di questo fornitore.']);
            }
            $sources = [$data['source_id']];
        }
        $offers = [];
        if (in_array($action, ['match', 'add', 'attempt', 'recreate', 'recreate-same'], true)) {
            try {
                foreach (array_slice($sources, 0, 3) as $source) array_push($offers, ...$updater->offers($api->product($request->user()->id, $source), $source));
            } catch (\RuntimeException $e) { return response()->json(['message' => $e->getMessage()], 422); }
        }
        $result = DB::transaction(function () use ($request, $product, $updater, $api, $action, $variant, $data, $replacement, $sources, $offers) {
            $p = $product->locked(); $this->check($p); $vs = $p->variants; $meta = $p->metadata ?? []; $pricing = null; $changed = [];
            if (!in_array($action, ['rename', 'delete', 'price'], true)) abort_unless($updater->isRadio($this->projection($p)), 422);
            if (!$replacement && in_array($action, ['match', 'add'], true)) abort_unless(in_array($data['source_id'], $updater->sources($this->projection($p)), true), 422);
            $key = $variant === null ? null : array_search((int) $variant, array_map($this->id(...), $vs), true);
            if ($variant !== null) abort_if($key === false, 404);
            if ($action === 'price') {
                if (empty($data['variants'])) throw ValidationException::withMessages(['variants' => 'Indica variante e prezzo.']);
                $key = array_search((int) $data['variants'][0]['id'], array_map($this->id(...), $vs), true); abort_if($key === false, 404);
                $vs[$key]['selling_price'] = number_format((float) $data['variants'][0]['price'], 2, '.', '');
            } elseif ($action === 'rename') {
                if (empty(trim($data['title'] ?? ''))) throw ValidationException::withMessages(['title' => 'Inserisci il nome variante.']);
                $vs[$key]['label'] = trim($data['title']); $vs[$key]['label_edited'] = true;
            } elseif ($action === 'delete') {
                if (count($vs) < 2) throw ValidationException::withMessages(['variant' => 'Deve rimanere almeno una variante.']);
                $meta['deleted_variants'][] = ['deleted_at' => now()->toIso8601String(), 'variant' => $vs[$key]]; unset($vs[$key]);
            } elseif ($action === 'add-manual') {
                if (empty(trim($data['title'] ?? ''))) throw ValidationException::withMessages(['title' => 'Inserisci il nome variante.']);
                $vs[] = ['sku' => 'MANUAL-'.Str::uuid(), 'label' => trim($data['title']), 'label_edited' => true, 'supplier_price' => null, 'selling_price' => null, 'currency' => 'EUR'];
                $key = array_key_last($vs);
            } elseif ($action === 'reprice') {
                $v = $vs[$key]; $cost = $v['supplier_price'] ?? null;
                if (!$cost && !empty($v['source_sku_id'])) {
                    $source = $v['source_product_id'] ?? $p->source_id;
                    abort_unless(in_array($source, $updater->sources($this->projection($p)), true), 422);
                    try { $offers = $updater->offers($api->product($request->user()->id, $source), $source); }
                    catch (\RuntimeException $e) { throw ValidationException::withMessages(['variant' => $e->getMessage()]); }
                    $matches = array_values(array_filter($offers, fn ($o) => $o['sku_id'] === $v['source_sku_id']));
                    if (count($matches) === 1) $cost = $matches[0]['cost'];
                }
                if (!$cost) throw ValidationException::withMessages(['variant' => 'Costo EUR non disponibile.']);
                $pricing = app(AutogenesiPrice::class)->quote($cost);
                $vs[$key] = array_replace($v, ['supplier_price' => $pricing['supplier_cost'], 'selling_price' => $pricing['selling_price'], 'pricing' => $pricing]);
            } elseif (in_array($action, ['match', 'add'], true)) {
                $matches = array_values(array_filter($offers, fn ($o) => $o['sku_id'] === $data['sku_id']));
                if (count($matches) !== 1) throw ValidationException::withMessages(['sku_id' => 'Variante non disponibile con costo EUR verificabile.']);
                foreach ($vs as $i => $v) if ($i !== $key && ($v['source_product_id'] ?? $p->source_id) === $data['source_id'] && ($v['source_sku_id'] ?? '') === $data['sku_id']) {
                    throw ValidationException::withMessages(['sku_id' => 'Questa variante AliExpress è già abbinata.']);
                }
                if ($action === 'add') {
                    $sku = 'AE-'.$data['source_id'].'-'.$data['sku_id'];
                    if (in_array($sku, array_column($vs, 'sku'), true)) throw ValidationException::withMessages(['sku_id' => 'Variante già presente.']);
                    $vs[] = ['sku' => $sku, 'label' => trim($data['title'] ?? '') ?: $matches[0]['label']]; $key = array_key_last($vs);
                }
                $vs[$key] = $this->priced($vs[$key], $matches[0]); $changed[] = ['new_price' => $vs[$key]['selling_price'], 'minimum' => $vs[$key]['selling_price'], 'cost' => $vs[$key]['supplier_price'], 'supplier_label' => $matches[0]['label']];
            } elseif ($action === 'attempt') {
                $matches = []; $uses = [];
                foreach ($vs as $i => $v) {
                    $eligible = array_values(array_filter($offers, fn ($o) => $updater->compatibleNames($v['label'], $o['label'], $o['configuration_profile'] ?? null)));
                    $eligible = $updater->preferredOffers($eligible, $v['label']);
                    if (count($eligible) !== 1) continue;
                    $matches[$i] = $eligible[0]; $k = $eligible[0]['source_id'].':'.$eligible[0]['sku_id']; $uses[$k] = ($uses[$k] ?? 0) + 1;
                }
                foreach ($matches as $i => $o) if ($uses[$o['source_id'].':'.$o['sku_id']] === 1) { $vs[$i] = $this->priced($vs[$i], $o); $changed[] = ['new_price' => $vs[$i]['selling_price']]; }
                if (!$changed) throw ValidationException::withMessages(['variants' => 'Nessun abbinamento univoco per nome. Abbina manualmente.']);
            } elseif (in_array($action, ['recreate', 'recreate-same'], true)) {
                $eligible = $updater->recreationOffers($offers, $action === 'recreate-same');
                if (!$eligible) throw ValidationException::withMessages(['variants' => 'Nessuna variante con nome e costo EUR verificabili.']);
                $meta['variant_recreation_history'][] = ['at' => now()->toIso8601String(), 'variants' => $vs]; $vs = [];
                foreach ($eligible as $o) $vs[] = $this->priced(['sku' => 'AE-'.$o['source_id'].'-'.$o['sku_id'], 'label' => $o['clean_name']], $o);
            } elseif ($action === 'create-version') {
                $letters = array_values(array_filter(array_map(fn ($v) => $updater->variantVersion($v['label']), $vs)));
                if ($letters && count($letters) !== count($vs)) throw ValidationException::withMessages(['variants' => 'Completa i suffissi delle varianti esistenti.']);
                $next = $letters ? chr(max(array_map('ord', $letters)) + 1) : 'B';
                if ($next > 'Z') throw ValidationException::withMessages(['variants' => 'Non sono disponibili altre lettere di versione.']);
                $bases = [];
                foreach ($vs as $i => &$v) {
                    $base = preg_replace('/-[A-Z]$/i', '', $v['label']);
                    if (!$letters) { $v['label'] = $base.'-A'; $v['label_edited'] = true; }
                    $k = $letters ? $base : $i;
                    if (!isset($bases[$k]) || $updater->variantVersion($v['label']) === 'A') $bases[$k] = [$base, $v];
                }
                unset($v);
                foreach ($bases as [$base, $v]) $vs[] = ['sku' => 'VERSION-'.Str::uuid(), 'label' => $base.'-'.$next, 'label_edited' => true, 'supplier_price' => null, 'selling_price' => $v['selling_price'], 'currency' => 'EUR'];
            } else abort(404);
            $attrs = ['variants' => array_values($vs), 'metadata' => $meta];
            if ($replacement) {
                $meta['supplier_link_history'][] = ['source_url' => $p->source_url, 'at' => now()->toIso8601String()];
                $attrs['source_url'] = $replacement; $attrs['metadata'] = $meta;
            }
            $p->update($attrs);
            $rows = $this->rows($p); $row = $key !== null && isset($vs[$key]) ? collect($rows)->firstWhere('id', $this->id($vs[$key])) : null;
            return ['message' => 'Varianti salvate nella bozza.', 'app' => $rows, 'app_variant' => $row,
                'result' => ['variants' => $changed], 'title' => $row['label'] ?? null, 'price' => $row['price'] ?? null,
                'rule_price' => $row['rule_price'] ?? null, 'pricing' => $pricing];
        });
        return $action === 'price' ? back()->with('status', $result['message']) : response()->json($result);
    }
}
