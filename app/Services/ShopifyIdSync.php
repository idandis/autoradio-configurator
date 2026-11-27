<?php

namespace App\Services;

use App\Models\ConfiguratorProduct;
use Illuminate\Support\Facades\Http;

class ShopifyIdSync
{
    public function sync(ConfiguratorProduct $product, bool $refresh = false, ?int $selectedVariantId = null): array
    {
        $url = rtrim((string) (config('services.shopify.storefront_url') ?: 'https://www.autoradiocanario.com'), '/');
        $response = Http::acceptJson()->connectTimeout(5)->timeout(12)
            ->get($url.'/products/'.rawurlencode($product->handle).'.js');

        if ($response->status() === 404) return ['status' => 'missing', 'variants' => 0];
        if (! $response->successful()) return ['status' => 'error', 'variants' => 0];

        $data = $response->json();
        if (! is_array($data) || ($data['handle'] ?? null) !== $product->handle
            || ! preg_match('/^\d+$/', (string) ($data['id'] ?? ''))
            || ! is_array($data['variants'] ?? null)) {
            return ['status' => 'error', 'variants' => 0];
        }

        $remote = collect($data['variants'])->filter(fn ($v) => is_array($v) && preg_match('/^\d+$/', (string) ($v['id'] ?? '')));
        $used = $refresh ? [] : $product->variants->pluck('shopify_variant_id')->filter()->mapWithKeys(fn ($id) => [(string) $id => true])->all();
        $updated = 0;
        $unmatched = 0;
        $selectedShopifyId = null;
        foreach ($product->variants as $variant) {
            if (! $refresh && filled($variant->shopify_variant_id)) continue;
            $sku = trim((string) $variant->sku);
            $matches = $sku !== '' ? $remote->filter(fn ($v) => trim((string) ($v['sku'] ?? '')) === $sku) : collect();
            if ($matches->count() !== 1) {
                $name = trim((string) ($variant->option_value ?: $variant->title));
                $matches = $name !== '' ? $remote->filter(fn ($v) => trim((string) ($v['option1'] ?? $v['title'] ?? '')) === $name) : collect();
            }
            if ($matches->count() !== 1 && $product->variants->count() === 1 && $remote->count() === 1) $matches = $remote;
            if ($matches->count() !== 1) {
                if ($refresh && filled($variant->shopify_variant_id) && ! $remote->contains(fn ($v) => (string) $v['id'] === (string) $variant->shopify_variant_id)) {
                    $variant->update(['shopify_variant_id' => null]);
                }
                $unmatched++;
                continue;
            }
            $id = (string) $matches->first()['id'];
            if (isset($used[$id])) { $unmatched++; continue; }
            if ((string) $variant->shopify_variant_id !== $id) {
                $variant->update(['shopify_variant_id' => $id]);
                $updated++;
            }
            if ($variant->id === $selectedVariantId && ($matches->first()['available'] ?? false) === true) {
                $selectedShopifyId = $id;
            }
            $used[$id] = true;
        }

        $meta = $product->meta ?? [];
        if (($meta['shopify_product_id'] ?? null) !== (string) $data['id']) {
            $meta['shopify_product_id'] = (string) $data['id'];
            $product->update(['meta' => $meta]);
        }

        $result = ['status' => $updated ? 'updated' : ($unmatched ? 'unmatched' : 'unchanged'), 'variants' => $updated];

        return $selectedVariantId === null ? $result : $result + ['selected_variant_id' => $selectedShopifyId];
    }
}
