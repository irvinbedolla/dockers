{{--
    Anillo de "Tu año en el CCL" alrededor de la foto de perfil (App\Support\ResumenAnual).
    De color mientras la persona no ha visto su historia; gris cuando ya la vio
    (sigue ahí para volver a verla). Lo dibuja y lo anima resumen_anual/_historia.

    Uso: <x-resumen-anual.anillo :ra="$ra" tam="grande" :boton="true">(la foto)</x-resumen-anual.anillo>
    $ra es ResumenAnual::paraVista; tam 'barra' o 'grande'; boton lo hace un
    botón que abre la historia.
--}}
@props(['ra', 'tam' => 'barra', 'boton' => false])
@php
    $box = $tam === 'grande' ? 116 : 46;
    $r   = $tam === 'grande' ? 55 : 21.5;
    $w   = $tam === 'grande' ? 4 : 2.6;
    $c   = round(2 * M_PI * $r, 1);
    $tag = $boton ? 'button' : 'span';
@endphp
<{{ $tag }} @if ($tag === 'button') type="button" data-ra-abrir aria-label="Ver mi {{ $ra['anio'] }} en el CCL" @endif
    class="ra-ava ra-ava--{{ $tam }} {{ $ra['visto'] ? 'is-visto' : 'is-nuevo' }}" data-ra-ava>
    {{-- Tamaño, relleno y trazo también como atributos: así el SVG no se dibuja como un círculo negro gigante si la hoja tarda. --}}
    <svg viewBox="0 0 {{ $box }} {{ $box }}" width="{{ $box }}" height="{{ $box }}" aria-hidden="true" focusable="false">
        <defs>
            <linearGradient id="ra-grad-{{ $tam }}" x1="0" y1="1" x2="1" y2="0">
                <stop offset="0" stop-color="#CEA845"/>
                <stop offset=".5" stop-color="#E5735A"/>
                <stop offset="1" stop-color="#496163"/>
            </linearGradient>
        </defs>
        <circle class="ra-anillo ra-anillo--visto" cx="{{ $box / 2 }}" cy="{{ $box / 2 }}" r="{{ $r }}" fill="none" stroke="#C3CDCC" stroke-width="{{ $w * .6 }}"/>
        <circle class="ra-anillo ra-anillo--nuevo" cx="{{ $box / 2 }}" cy="{{ $box / 2 }}" r="{{ $r }}" fill="none" stroke="url(#ra-grad-{{ $tam }})" stroke-width="{{ $w }}"
                style="--c: {{ $c }}; stroke-dasharray: {{ $c }}; stroke-dashoffset: 0"/>
    </svg>
    {{ $slot }}
    @if ($tam === 'grande')
        <span class="ra-ava__chip" data-ra-chip>{{ $ra['visto'] ? 'Vista' : 'Tu '.$ra['anio'] }}</span>
    @endif
</{{ $tag }}>
