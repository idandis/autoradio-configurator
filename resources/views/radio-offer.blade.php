<!doctype html>
@php
    $it = $locale === 'it';
    $en = $locale === 'en';
    $money = fn ($n) => $en ? '€'.number_format($n / 100, 2) : number_format($n / 100, 2, ',', '.').' €';
    $country = is_string($country) && preg_match('/^[A-Z]{2}$/D', $country) ? $country : '';
@endphp
<html lang="{{ $locale }}">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{{ $it ? 'Offerta di Natale · Autoradio Italiano' : ($en ? 'Christmas offer' : 'Oferta de Navidad').' · Autoradio Canario' }}</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#101111;color:white;font:16px/1.5 system-ui}
main{max-width:768px;margin:auto;padding:24px 16px 140px}body{background:#121212}
h1{font-size:clamp(24px,4vw,30px);line-height:1.2}
.gallery{position:relative}button{border:none;background:none;color:white;cursor:pointer;padding:0}
.product-details-slide,.description img{cursor:zoom-in}
.gallery output{position:absolute;bottom:10px;right:12px;background:#121212de;padding:2px 10px;border-radius:20px}
.description{margin-top:24px;background:#171717;border:1px solid #262626;border-radius:12px;padding:18px;overflow:auto;overflow-wrap:anywhere}
.description img{max-width:100%;height:auto}.description h2{margin-top:0}
dialog{background:transparent;border:0;padding:0;cursor:zoom-out}dialog::backdrop{background:#000e}dialog img{max-width:90vw;max-height:88vh;display:block}
form{position:fixed;inset:auto 0 0;background:#121212fa;padding:12px 16px max(12px,env(safe-area-inset-bottom));box-shadow:0 -10px 24px #0008;text-align:center}
form button{width:100%;max-width:736px;background:#fc0;color:black;border-radius:12px;padding:14px;font:bold 17px system-ui}
em{color:#ff969e}small{display:block;margin-top:8px}a{color:white}
.offer-back{display:flex;width:100%;height:48px;align-items:center;justify-content:center;border-radius:8px;background:#334fb4;transition:background-color .15s}
.offer-back:hover{background:#405dc7}
.product-details-carousel { display: flex; width: 100%; overflow-x: auto; overscroll-behavior-x: contain; scroll-snap-type: x mandatory; scrollbar-width: none; border: 1px solid #262626; border-radius: 0.75rem; background: #000; }
.product-details-carousel::-webkit-scrollbar { display: none; }
.product-details-slide { display: flex; min-width: 100%; height: clamp(16rem, 70vw, 32rem); align-items: center; justify-content: center; scroll-snap-align: start; scroll-snap-stop: always; }
.product-details-slide img { width: 100%; height: 100%; padding: 0.75rem; object-fit: contain; object-position: center; }
.product-carousel-arrow { position: absolute; top: 50%; display: grid; width: 2.75rem; height: 2.75rem; transform: translateY(-50%); place-items: center; border: 1px solid #fbbf24; border-radius: 9999px; background: rgba(18, 18, 18, 0.9); color: #fbbf24; font-size: 2rem; line-height: 1; transition: transform 100ms ease, background-color 150ms ease; }
.product-carousel-arrow:hover { background: #292524; }
.product-carousel-arrow:focus-visible { outline: 2px solid #fff; outline-offset: 2px; }
.product-carousel-arrow:active { transform: translateY(-50%) scale(0.95); }
.product-carousel-arrow:disabled { cursor: default; opacity: 0.3; }
</style>
</head>
<body>
<main>
@php
    $product = $radio->product;
    $images = collect([$product->image_url, ...(array) ($product->meta['gallery_images'] ?? []), ...$product->variants->pluck('image_url')])
        ->map(fn ($url) => trim((string) $url))->filter()->unique()->values();
    $description = $en ? (string) $product->body_html_en : $product->localizedDescription('es');
    if ($en && (blank(strip_tags($description)) || preg_match('~whatsapp|wa\.me|€|\d+\s*%\s*discount~iu', $description)
        || ($radio->shopify_variant_id == '59404535333208' && preg_match('/128\s*GB/i', $description)))) {
        $sheets = json_decode(file_get_contents(resource_path('data/radio-offers-en.json')), true, 512, JSON_THROW_ON_ERROR);
        $description = $sheets[$radio->shopify_variant_id] ?? '';
    }
    if ($it) {
        $description = (string) $product->body_html_it;
        if (blank(strip_tags($description)) || preg_match('~whatsapp|wa\.me|€|\d+\s*%~iu', $description)
            || ($radio->shopify_variant_id == '59404535333208' && preg_match('/128\s*GB/i', $description))) {
            $sheets = json_decode(file_get_contents(resource_path('data/radio-offers-it.json')), true, 512, JSON_THROW_ON_ERROR);
            $description = $sheets[$radio->shopify_variant_id] ?? '';
        }
    }
    $description = \App\Services\ProductHtml::sanitize($description);
@endphp
<a class="offer-back" href="{{ $it ? '/' : 'https://www.autoradiocanario.com/'.($en ? 'en' : '') }}" aria-label="{{ $it ? 'Torna ad Autoradio Italiano' : ($en ? 'Back to Autoradio Canario' : 'Volver a Autoradio Canario') }}" title="{{ $it ? 'Torna ad Autoradio Italiano' : ($en ? 'Back to Autoradio Canario' : 'Volver a Autoradio Canario') }}">
    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M19 12H5m6-6-6 6 6 6" /></svg>
</a>
@if (auth()->user()?->is_admin)
<a style="display:inline-block;margin-top:16px" href="{{ route('imported-products.sheet', $product, false) }}">{{ $it ? 'Modifica scheda' : ($en ? 'Edit product' : 'Editar producto') }}</a>
@endif
<h1>{{ $quote['items'][0]['title'] }}</h1>
@if ($images->isNotEmpty())
<section class="gallery" aria-label="{{ $it ? 'Immagini del prodotto' : ($en ? 'Product images' : 'Imágenes del producto') }}">
<div class="product-details-carousel">
@foreach ($images as $image)
<button class="product-details-slide" type="button"><img src="{{ $image }}" alt="{{ $quote['items'][0]['title'] }} · {{ $loop->iteration }}" loading="{{ $loop->first ? 'eager' : 'lazy' }}"></button>
@endforeach
</div>
@if ($images->count() > 1)
<button class="product-carousel-arrow" style="left:8px" aria-label="{{ $it ? 'Precedente' : ($en ? 'Previous' : 'Anterior') }}" disabled>‹</button>
<button class="product-carousel-arrow" style="right:8px" aria-label="{{ $it ? 'Successiva' : ($en ? 'Next' : 'Siguiente') }}">›</button>
<output>1 / {{ $images->count() }}</output>
@endif
</section>
@endif
<p>{{ $quote['items'][0]['variant_title'] }}</p>
@if ($it)
<p>Disponibile in pronta consegna · Spedizione rapida</p>
@elseif ($en)
<p>In stock · <strong>{{ $money($quote['subtotal_amount'] - $quote['discount_amount']) }}</strong> · Shipping calculated at checkout</p>
@else
<p>En stock · El envío se calcula al introducir la dirección</p>
@endif
<p><s>{{ $money($quote['subtotal_amount']) }}</s> · <em>{{ $quote['discount_label'] }}</em></p>
@if ($description)
<section class="description"><h2>{{ $it ? 'Descrizione del prodotto' : ($en ? 'Product description' : 'Descripción del producto') }}</h2>{!! $description !!}</section>
@endif
<form method="post" action="/checkout">
@error('items')<p role="alert">{{ $message }}</p>@enderror
@csrf
<input type="hidden" name="locale" value="{{ $locale }}">
@if ($en)
<input type="hidden" name="destination" value="{{ $country }}">
@endif
<input type="hidden" name="stock_offer" value="1">
<input type="hidden" name="items[0][type]" value="variant">
<input type="hidden" name="items[0][id]" value="{{ $radio->id }}">
<input type="hidden" name="items[0][quantity]" value="1">
<button>{{ $it ? 'Continua al pagamento' : ($en ? 'Continue to checkout' : 'Continuar al pago') }} · {{ $money($quote['total_amount']) }}</button>
<small>{{ $it ? 'Pagamento sicuro con Stripe' : ($en ? 'Secure payment with Stripe' : 'Pago seguro con Stripe') }}</small>
</form>
</main>
<dialog aria-label="{{ $it ? 'Immagine ingrandita' : ($en ? 'Zoomed image' : 'Imagen ampliada') }}"><img alt=""></dialog>
<script>
const track = document.querySelector('.product-details-carousel');
const arrows = document.querySelectorAll('.product-carousel-arrow');
if (arrows.length) {
    arrows.forEach((button, i) => button.onclick = () => track.scrollBy({left: (i ? 1 : -1) * track.clientWidth, behavior: 'smooth'}));
    track.onscroll = () => {
        const index = Math.round(track.scrollLeft / track.clientWidth);
        arrows[0].disabled = index === 0;
        arrows[1].disabled = index === track.children.length - 1;
        document.querySelector('.gallery output').textContent = (index + 1) + ' / ' + track.children.length;
    };
}
const zoom = document.querySelector('dialog');
document.querySelectorAll('main img').forEach(image => {
    const trigger = image.closest('.product-details-slide') || image;
    trigger.onclick = event => {
        event.preventDefault();
        zoom.firstElementChild.src = image.currentSrc || image.src;
        zoom.firstElementChild.alt = image.alt;
        zoom.showModal();
    };
});
zoom.onclick = () => zoom.close();
</script>
</body>
</html>
