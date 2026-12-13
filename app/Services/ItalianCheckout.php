<?php

namespace App\Services;

use App\Models\ConfiguratorProduct;
use App\Models\ConfiguratorVariant;
use App\Models\StockProduct;
use Illuminate\Support\Facades\Schema;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ItalianCheckout
{
    public const NAVIDAD = [
        '59404687606104' => 64200,
        '59404686786904' => 55100,
        '59404688425304' => 36000,
        '59404535333208' => 43000,
    ];

    public const ITALIAN_OFFERS = [
        '59404687606104' => ['Nissan Juke 2011–2018', '9,7″ con telecamere 360°', '8 core · 8 GB + 128 GB · 4G LTE'],
        '59404686786904' => ['Nissan Juke 2011–2018', '9,7″ con 4G LTE', '8 core · 8 GB + 128 GB · 4G LTE'],
        '59404688425304' => ['Volkswagen Polo Plus 2018–2021', '9″ QLED con 4G LTE', '8 core · 4 GB + 32 GB · 4G LTE'],
        '59404535333208' => ['Hyundai i20 2014–2018', '9″ QLED', '8 core · 4 GB + 64 GB'],
    ];

    private const ENGLISH_OFFERS = [
        '59404687606104' => 'Nissan Juke 2011–2018 · 9.7″ Android stereo with 360° cameras',
        '59404686786904' => 'Nissan Juke 2011–2018 · 9.7″ Android 14 car stereo with 4G · Infiniti ESQ 2014–2019',
        '59404688425304' => 'Volkswagen Polo Plus 2018–2021 (MQB) · 9″ Android 14 car stereo · 8-core · 4 GB RAM · 32 GB · 4G LTE',
        '59404535333208' => 'Hyundai i20 2014–2018 · 9″ QLED Android stereo',
    ];

    private const ENGLISH_VARIANTS = [
        '59404687606104' => '8-core · 8 GB RAM · 128 GB storage · 4G LTE · 360° cameras',
        '59404686786904' => '8-core · 8 GB RAM · 128 GB storage · 4G LTE',
        '59404688425304' => '8-core · 4 GB RAM · 32 GB storage · 4G LTE',
        '59404535333208' => '8-core · 4 GB RAM · 64 GB storage',
    ];

    public const INTERNATIONAL_SHIPPING = 3500;

    public static function enabled(): bool
    {
        if (! config('italian_checkout.enabled')) {
            return false;
        }
        if (app()->environment('production')) {
            return StripePayments::live() && StripePayments::configured()
                && str_starts_with((string) config('stripe.webhook_secret'), 'whsec_');
        }

        return app()->environment('local', 'testing') && (! StripePayments::live() || app()->environment('testing'));
    }

    public static function availableForRequest(Request $request): bool
    {
        return self::enabled() && (! app()->environment('production')
            || in_array($request->getHost(), config('italian_checkout.hosts'), true));
    }

    /** @return array<int, array{type: string, id: int, quantity: int, import_unit_amount: int}> */
    public function normalizeItems(array $input, bool $allowCustomAmounts = false, string $locale = 'it'): array
    {
        $es = $locale === 'es';
        $data = Validator::make($input, [
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*' => ['required', 'array:type,id,quantity,import_unit_amount'],
            'items.*.type' => ['required', Rule::in(['variant', 'product'])],
            'items.*.id' => ['required', 'integer', 'min:1'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:99'],
            'items.*.import_unit_amount' => ['sometimes', 'integer', 'min:0', 'max:99999999'],
        ], [
            'items.required' => $es ? 'Selecciona al menos un producto.' : 'Seleziona almeno un prodotto.',
            'items.*.quantity.*' => $es ? 'La cantidad debe estar entre 1 y 99.' : 'La quantità deve essere compresa tra 1 e 99.',
            'items.*.import_unit_amount.*' => $es ? 'El coste de importación no es válido.' : 'Il costo di importazione non è valido.',
        ])->validate();

        $items = [];
        foreach ($data['items'] as $item) {
            $importUnitAmount = (int) ($item['import_unit_amount'] ?? 0);
            if ($importUnitAmount > 0 && ! $allowCustomAmounts) {
                throw ValidationException::withMessages(['items' => $es ? 'Solo un administrador puede definir los costes de importación.' : 'Solo un amministratore può impostare i costi di importazione.']);
            }
            $key = $item['type'].'-'.$item['id'].'-'.$importUnitAmount;
            $quantity = ($items[$key]['quantity'] ?? 0) + (int) $item['quantity'];
            if ($quantity > 99) {
                throw ValidationException::withMessages(['items' => $es ? 'Máximo 99 unidades por producto.' : 'Massimo 99 unità per prodotto.']);
            }
            $items[$key] = [
                'type' => $item['type'],
                'id' => (int) $item['id'],
                'quantity' => $quantity,
                'import_unit_amount' => $importUnitAmount,
            ];
        }
        ksort($items);

        return array_values($items);
    }

    /** Read every price and description from the catalog; never accept browser amounts. */
    public function normalizeDiscount(array $input, bool $allowCustomAmounts = false, string $locale = 'it'): ?array
    {
        $es = $locale === 'es';
        $discount = Validator::make($input, [
            'custom_discount' => ['nullable', 'array:code,type,value,items'],
            'custom_discount.code' => ['required_with:custom_discount', 'string', 'max:2000'],
            'custom_discount.type' => ['required_with:custom_discount', Rule::in(['percentage', 'fixed'])],
            'custom_discount.value' => ['required_with:custom_discount', 'integer', 'min:1', 'max:99999999'],
            'custom_discount.items' => ['sometimes', 'array', 'min:1', 'max:100'],
            'custom_discount.items.*.type' => ['required', Rule::in(['variant', 'product'])],
            'custom_discount.items.*.id' => ['required', 'integer', 'min:1'],
            'custom_discount.items.*.code' => ['required', 'string', 'max:100'],
            'custom_discount.items.*.kind' => ['sometimes', Rule::in(['percentage', 'fixed'])],
            'custom_discount.items.*.value' => ['required', 'integer', 'min:1', 'max:99999999'],
        ])->validate()['custom_discount'] ?? null;

        if ($discount && ! $allowCustomAmounts) {
            throw ValidationException::withMessages(['custom_discount' => $es ? 'Solo un administrador puede definir un descuento personalizado.' : 'Solo un amministratore può impostare uno sconto personalizzato.']);
        }
        if (($discount['type'] ?? null) === 'percentage' && $discount['value'] > 10000) {
            throw ValidationException::withMessages(['custom_discount' => $es ? 'El porcentaje de descuento no puede superar el 100%.' : 'La percentuale di sconto non può superare il 100%.']);
        }
        foreach ($discount['items'] ?? [] as $index => $entry) {
            if (($entry['kind'] ?? 'percentage') === 'percentage' && $entry['value'] > 10000) {
                throw ValidationException::withMessages(["custom_discount.items.$index.value" => $es ? 'El porcentaje de descuento no puede superar el 100%.' : 'La percentuale di sconto non può superare il 100%.']);
            }
        }

        return $discount;
    }

    public function normalizeImportAmount(array $input, bool $allowCustomAmounts = false): int
    {
        $data = Validator::make($input, [
            'import_amount' => ['sometimes', 'integer', 'min:0', 'max:99999999'],
        ])->validate();
        $amount = (int) ($data['import_amount'] ?? 0);
        if ($amount > 0 && ! $allowCustomAmounts) {
            throw ValidationException::withMessages(['import_amount' => 'Solo un amministratore può impostare i costi di importazione.']);
        }

        return $amount;
    }

    public function quote(array $items, bool $lock = false, string $locale = 'it', ?array $customDiscount = null, int $importAmount = 0, bool $stockOffer = false): array
    {
        $international = $stockOffer && $locale === 'en';
        $locale = $international || in_array($locale, ['it', 'es'], true) ? $locale : 'it';
        $lines = [];
        foreach ($items as $item) {
            $variant = null;
            if ($item['type'] === 'variant') {
                $variant = ConfiguratorVariant::query()->when($lock, fn ($q) => $q->lockForUpdate())->find($item['id']);
                $productId = $variant?->configurator_product_id;
            } else {
                $productId = $item['id'];
            }
            $product = ConfiguratorProduct::query()->when($lock, fn ($q) => $q->lockForUpdate())->find($productId);
            if (! $product || ! in_array($product->category, ['screen', 'camera', 'speaker', 'accessory'], true)) {
                throw ValidationException::withMessages(['items' => $locale === 'es' ? 'Un artículo ya no está disponible. Vuelve al configurador y actualiza la selección.' : 'Un articolo non è più acquistabile. Torna al configuratore e aggiorna la selezione.']);
            }
            if ($item['type'] === 'product' && $product->variants()->exists()) {
                throw ValidationException::withMessages(['items' => ($locale === 'es' ? 'Selecciona una variante para ' : 'Seleziona una variante per ').$product->localizedTitle($locale).'.']);
            }
            if (($locale === 'it' || $stockOffer) && $item['quantity'] > 1 && Schema::hasTable('stock_products')
                && $product->variants()->count() <= 1
                && StockProduct::where('product_handle', $product->handle)->where('quantity', '>', 0)->where('discount_percent', '>', 0)->exists()) {
                throw ValidationException::withMessages(['items' => $locale === 'es' ? 'Solo puedes comprar una unidad de este producto en oferta.' : 'Questo prodotto in offerta è acquistabile in quantità massima 1.']);
            }
            $navidad = $stockOffer ? self::NAVIDAD[$variant?->shopify_variant_id] ?? null : null;
            $italian = $locale === 'it' && $stockOffer;
            if ($italian && (!$navidad || count($items) !== 1 || $item['quantity'] !== 1 || $product->category !== 'screen')) {
                throw ValidationException::withMessages(['items' => 'Seleziona una sola autoradio in offerta.']);
            }
            $details = $italian ? self::ITALIAN_OFFERS[$variant->shopify_variant_id] : null;
            if ($international && (!$navidad || count($items) !== 1 || $item['quantity'] !== 1 || $product->category !== 'screen')) {
                throw ValidationException::withMessages(['items' => 'Select one available car stereo.']);
            }
            if ($navidad && (count($items) !== 1 || $item['quantity'] !== 1 || $product->category !== 'screen')) {
                throw ValidationException::withMessages(['items' => 'Esta oferta es válida para una sola radio.']);
            }
            $price = $variant ? $variant->price : $product->price_min;
            if ($price === null || ! preg_match('/^\d{1,8}(?:\.\d{1,2})?$/', (string) $price)) {
                throw ValidationException::withMessages(['items' => ($locale === 'es' ? 'Precio no disponible para ' : 'Prezzo non disponibile per ').$product->localizedTitle($locale).'.']);
            }
            [$whole, $fraction] = array_pad(explode('.', (string) $price, 2), 2, '');
            $amount = (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
            $amount = $navidad ?? $amount;
            if ($amount <= 0) {
                throw ValidationException::withMessages(['items' => ($locale === 'es' ? 'Precio no disponible para ' : 'Prezzo non disponibile per ').$product->localizedTitle($locale).'.']);
            }
            $importUnitAmount = (int) ($item['import_unit_amount'] ?? 0);
            $lines[] = [
                'type' => $item['type'],
                'id' => $item['id'],
                'product_handle' => $product->handle,
                'variant_key' => $variant ? StockProduct::variantKey($variant) : null,
                'title' => $details ? $details[0].' · '.$details[1] : ($international ? self::ENGLISH_OFFERS[$variant->shopify_variant_id] : ($navidad
                    ? (string) str($product->localizedTitle('es'))->before(' – 15% DTO.')->before(' – Navegador')->replace(' STOCK', '')
                    : $product->localizedTitle($locale))),
                'variant_title' => $details[2] ?? ($international ? self::ENGLISH_VARIANTS[$variant->shopify_variant_id] : ($variant?->option_value ?: $variant?->title)),
                'sku' => $variant?->sku,
                'quantity' => $item['quantity'],
                'unit_amount' => $amount,
                'import_unit_amount' => $importUnitAmount,
                'total_amount' => $amount * $item['quantity'],
                'import_total_amount' => $importUnitAmount * $item['quantity'],
            ];
        }

        $subtotal = array_sum(array_column($lines, 'total_amount'));
        $importAmount += array_sum(array_column($lines, 'import_total_amount'));
        $promotions = ($locale === 'it' || $stockOffer) && Schema::hasTable('stock_products')
            ? StockProduct::with('product')->where('quantity', '>', 0)->whereIn('product_handle', array_column($lines, 'product_handle'))->get()->keyBy('product_handle')
            : collect();
        $promotions = $promotions->filter(fn ($promotion) => collect($lines)->contains(fn ($line) => $line['product_handle'] === $promotion->product_handle && $promotion->appliesTo($line['variant_key'])));
        if (isset($navidad) && (int) $promotions->first()?->discount_percent <= 0) {
            throw ValidationException::withMessages(['items' => match ($locale) { 'it' => 'Offerta non più disponibile.', 'en' => 'This offer is no longer available.', default => 'La oferta ya no está disponible.' }]);
        }
        // Same automatic tiers already shown by the configurator, calculated in cents.
        if (isset($navidad)) {
            $discount = intdiv($subtotal, 2);
            $label = match ($locale) { 'it' => 'Offerta di Natale · Sconto del 50%', 'en' => 'Christmas offer · 50% off', default => 'Oferta de Navidad · 50 % de descuento' };
        } elseif ($promotions->isNotEmpty()) {
            $discount = 0;
            $labels = [];
            foreach ($lines as $line) {
                $promotion = $promotions->get($line['product_handle']);
                if (! $promotion?->appliesTo($line['variant_key'])) {
                    continue;
                }
                $percentage = (int) $promotion->discount_percent;
                $discount += intdiv($line['total_amount'] * $percentage + 50, 100);
                if ($percentage > 0) $labels[] = ($locale === 'es' ? 'Oferta ' : 'Offerta ').$percentage.'%';
                $gift = $promotion->christmasDiscountCents();
                $unitOffer = $line['unit_amount'] - intdiv($line['unit_amount'] * $percentage + 50, 100);
                if ($gift > 0 && $unitOffer - $gift >= 50) {
                    $discount += $gift * $line['quantity'];
                    $labels[] = $locale === 'es' ? 'Regalo de Navidad' : 'Regalo di Natale';
                }
            }
            $label = $labels ? implode(' + ', array_unique($labels)) : null;
        } elseif (! empty($customDiscount['items'])) {
            $discount = 0;
            $seen = [];
            $labels = [];
            foreach ($customDiscount['items'] as $entry) {
                $key = $entry['type'].':'.$entry['id'];
                $matches = array_filter($lines, fn ($line) => $line['type'] === $entry['type'] && $line['id'] === $entry['id']);
                if (! $matches || isset($seen[$key])) {
                    throw ValidationException::withMessages(['custom_discount' => 'Prodotto scontato non valido o duplicato.']);
                }
                $seen[$key] = true;
                $value = (int) $entry['value'];
                if (($entry['kind'] ?? 'percentage') === 'fixed') {
                    $amount = min(array_sum(array_column($matches, 'total_amount')), $value);
                    $discount += $amount;
                    $label = number_format($amount / 100, 2, ',', '.').' €';
                } else {
                    foreach ($matches as $line) {
                        $discount += intdiv($line['total_amount'] * $value + 5000, 10000);
                    }
                    $label = number_format($value / 100, 2, ',', '').'%';
                }
                $labels[] = $entry['code'].' ('.$label.')';
            }
            $label = implode(' + ', $labels);
        } elseif ($customDiscount) {
            $discount = $customDiscount['type'] === 'percentage'
                ? intdiv($subtotal * (int) $customDiscount['value'] + 5000, 10000)
                : (int) $customDiscount['value'];
            $discount = min($subtotal, $discount);
            $value = $customDiscount['type'] === 'percentage'
                ? number_format($customDiscount['value'] / 100, 2, ',', '').'%'
                : number_format($customDiscount['value'] / 100, 2, ',', '.').' €';
            $label = ($locale === 'es' ? 'Descuento especial ' : 'Sconto speciale ').$value;
        } else {
            [$discount, $label] = match (true) {
                $subtotal >= 90000 => [5000, $locale === 'es' ? 'Descuento Vip' : 'Sconto Vip'],
                $subtotal >= 50000 => [intdiv($subtotal * 3 + 50, 100), $locale === 'es' ? 'Descuento Pro 3%' : 'Sconto Pro 3%'],
                $subtotal >= 30000 => [intdiv($subtotal * 2 + 50, 100), $locale === 'es' ? 'Descuento Base 2%' : 'Sconto Base 2%'],
                default => [0, null],
            };
        }
        $total = $subtotal + $importAmount - $discount;
        if ($total <= 0 || $total > 99999999) {
            throw ValidationException::withMessages(['items' => $locale === 'es' ? 'El total del presupuesto no es válido.' : 'Il totale del preventivo non è valido.']);
        }

        return [
            'items' => $lines,
            'subtotal_amount' => $subtotal,
            'import_amount' => $importAmount,
            'shipping_amount' => 0,
            ...($stockOffer && $locale !== 'it' ? ['international_rate' => self::INTERNATIONAL_SHIPPING] : []),
            'discount_amount' => $discount,
            'discount_label' => $label,
            'total_amount' => $total,
            'currency' => 'EUR',
        ];
    }

    public function fingerprint(array $quote): string
    {
        return hash('sha256', json_encode($quote, JSON_THROW_ON_ERROR));
    }
}
