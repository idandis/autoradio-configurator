<div class="christmas-garland" aria-hidden="true">
    @for ($swag = 0; $swag < 6; $swag++)
        <div class="christmas-garland__swag">
            @for ($bulb = 0; $bulb < 4; $bulb++)
                <span class="christmas-garland__bulb"></span>
            @endfor
        </div>
    @endfor

    @foreach (['left', 'right'] as $side)
        <div class="christmas-holly christmas-holly--{{ $side }}">
            @for ($sprig = 0; $sprig < 18; $sprig++)
                <div class="christmas-holly__sprig" style="--offset: {{ mt_rand(-9, 9) }}px; --tilt: {{ mt_rand(-13, 13) }}deg; --phase: -{{ mt_rand(0, 40) }}00ms;">
                    @foreach ([-58, -32, -4, 27, 55] as $angle)
                        <span class="christmas-holly__leaf" style="--angle: {{ $angle + mt_rand(-8, 8) }}deg; --length: {{ mt_rand(30, 48) }}px; --hue: {{ mt_rand(131, 157) }};"></span>
                    @endforeach
                    <span class="christmas-holly__berries"></span>
                    @foreach (['#ff5269', '#ffd35a', '#52dcff', '#b98aff', '#7dec90'] as $color)
                        @continue($loop->index % 2 === 1 && mt_rand(0, 2) === 0)
                        <span class="christmas-holly__light" style="--x: {{ mt_rand(12, 39) }}px; --y: {{ ($loop->index * 10) + mt_rand(4, 12) }}px; color: {{ $color }}; animation-delay: calc(var(--phase) - {{ $loop->index * 560 }}ms);"></span>
                    @endforeach
                </div>
            @endfor
        </div>
    @endforeach
</div>
