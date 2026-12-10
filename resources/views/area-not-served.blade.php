<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Area not served</title>
    <link rel="stylesheet" href="{{ asset('css/christmas-garland.css') }}">
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; min-height: 100vh; display: grid; place-items: center; padding: 24px; background: #f5f5f4; color: #1c1917; font-family: Arial, sans-serif; }
        main { width: 100%; max-width: 620px; padding: 48px 36px; border: 1px solid #e7e5e4; border-radius: 18px; background: #fff; text-align: center; box-shadow: 0 16px 45px rgba(28, 25, 23, .08); }
        h1 { margin: 0 0 18px; font-size: clamp(28px, 5vw, 42px); }
        p { margin: 0; font-size: 18px; line-height: 1.65; color: #57534e; }
        a { color: #c2410c; font-weight: 700; }
        .christmas-garland { position: fixed; inset: 0 0 auto; }
    </style>
</head>
<body>
    @include('partials.christmas-garland')
    <main>
        <h1>This area is not currently served</h1>
        <p>
            If you are interested in purchasing a car stereo from us, please email
            @php($contactEmail = in_array(request()->getHost(), ['autoradioitaliano.it', 'www.autoradioitaliano.it'], true) ? 'info@autoradioitaliano.it' : 'info@autoradiocanario.com')
            <a href="mailto:{{ $contactEmail }}">{{ $contactEmail }}</a>.
            We will do our best to assist you.
        </p>
    </main>
</body>
</html>
