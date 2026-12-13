<!doctype html>
<html lang="es">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Oferta de Navidad · Autoradio Canario</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#101111;color:white;font:16px/1.5 system-ui}
main{max-width:950px;margin:6vh auto;padding:24px;display:grid;grid-template-columns:repeat(auto-fit,minmax(min(100%,320px),1fr));align-items:center;gap:32px}
img{width:100%;border-radius:18px}h1{font-size:clamp(24px,3vw,34px);line-height:1.2}
strong{color:#fc0;font-size:32px}button{width:100%;background:#fc0;color:black;border:0;border-radius:12px;padding:16px;font:bold 18px system-ui;cursor:pointer}
em{color:#ff969e}small{display:block;text-align:center;margin-top:8px}a{color:white}
</style>
</head>
<body>
<main>
@if ($image = $radio->image_url ?: $radio->product->image_url)
<img src="{{ $image }}" alt="{{ $radio->title }}">
@endif
<section>
<a href="https://www.autoradiocanario.com/">← Autoradio Canario</a>
<h1>{{ str($radio->product->localizedTitle('es'))->before(' – 15% DTO.')->before(' – Navegador')->replace(' STOCK', '') }}</h1>
<p>{{ $radio->option_value ?: $radio->title }}</p>
<p>En stock · Envío rápido y gratis a toda España</p>
<em>Regalo de Navidad −200 € incluido</em>
<p><strong>{{ number_format($quote['total_amount'] / 100, 2, ',', '.') }} €</strong></p>
@error('items')<p role="alert">{{ $message }}</p>@enderror
<form method="post" action="/checkout">
@csrf
<input type="hidden" name="locale" value="es">
<input type="hidden" name="stock_offer" value="1">
<input type="hidden" name="items[0][type]" value="variant">
<input type="hidden" name="items[0][id]" value="{{ $radio->id }}">
<input type="hidden" name="items[0][quantity]" value="1">
<button>Continuar al pago</button>
<small>Pago seguro con Stripe</small>
</form>
</section>
</main>
</body>
</html>
