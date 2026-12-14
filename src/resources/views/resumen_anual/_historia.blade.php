{{--
    "Tu año en el CCL" (App\Support\ResumenAnual): el visor de la historia y la
    animación del anillo de la foto de perfil (components/resumen-anual/anillo).

    - El anillo se "rellena" al cargar la página mientras no se ha visto; al
      tocarlo se vuelve punteado y gira mientras llegan los datos.
    - En celular la historia ocupa toda la pantalla (tocar a la derecha avanza,
      a la izquierda regresa, mantener presionado pausa); en escritorio va al
      centro con el fondo desenfocado y botones de anterior y siguiente.
    - Corre sola. Al cerrarla se marca como vista, salvo con "Ver como".

    Espera $ra = ResumenAnual::paraVista(usuario).
--}}
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:opsz,wght@12..96,700;12..96,800&display=swap">
<style>
    :root {
        --ra-verde: #496163; --ra-osc: #22302F; --ra-oro: #CEA845; --ra-coral: #E5735A; --ra-menta: #8FD3BE; --ra-tinta: #121C1C;
        --ra-display: "Bricolage Grotesque", "Arial Black", system-ui, sans-serif;
    }
    /* Visor */
    .ra-sv { position: fixed; inset: 0; z-index: 2000; display: flex; align-items: center; justify-content: center; background: rgba(10, 18, 18, .55); -webkit-backdrop-filter: blur(22px) saturate(1.1); backdrop-filter: blur(22px) saturate(1.1); opacity: 0; transition: opacity .25s ease; font-family: "Inter", system-ui, -apple-system, "Segoe UI", sans-serif; }
    .ra-sv.is-abierto { opacity: 1; }
    .ra-sv__glow { position: absolute; width: 60vmin; height: 60vmin; border-radius: 50%; filter: blur(90px); opacity: .55; background: var(--s-bg, var(--ra-verde)); transition: background .5s ease; pointer-events: none; }
    .ra-sv__escena { position: relative; display: flex; align-items: center; gap: 22px; }
    .ra-sv__nav { width: 44px; height: 44px; border-radius: 50%; border: 0; background: rgba(255,255,255,.92); color: var(--ra-tinta); cursor: pointer; display: grid; place-items: center; box-shadow: 0 6px 20px rgba(0,0,0,.25); transition: transform .15s ease, opacity .15s; }
    .ra-sv__nav:hover { transform: scale(1.06); }
    .ra-sv__nav[disabled] { opacity: 0; pointer-events: none; }
    .ra-sv__nav svg, .ra-sv__cerrar svg, .ra-h__btn svg { width: 20px; height: 20px; }
    .ra-sv__cerrar { position: fixed; top: calc(16px + env(safe-area-inset-top, 0px)); right: 18px; width: 42px; height: 42px; border-radius: 50%; border: 0; background: rgba(255,255,255,.14); color: #fff; cursor: pointer; display: grid; place-items: center; }

    .ra-h { container-type: inline-size; position: relative; height: min(calc(100dvh - 48px), 860px); aspect-ratio: 9 / 16; max-width: calc(100vw - 160px); border-radius: 16px; overflow: hidden; background: var(--s-bg, var(--ra-verde)); color: var(--s-fg, #fff); box-shadow: 0 30px 80px rgba(0,0,0,.45); transition: background .45s ease, color .45s ease; user-select: none; -webkit-user-select: none; touch-action: manipulation; }
    .ra-h__barras { position: absolute; top: 0; left: 0; right: 0; z-index: 5; display: flex; gap: 4px; padding: 10px 10px 0; }
    .ra-h__barra { flex: 1; height: 3px; border-radius: 3px; background: color-mix(in srgb, var(--s-fg, #fff) 30%, transparent); overflow: hidden; }
    .ra-h__barra i { display: block; height: 100%; width: 0; background: var(--s-fg, #fff); border-radius: 3px; }
    .ra-h__cab { position: absolute; top: 20px; left: 12px; right: 10px; z-index: 6; display: flex; align-items: center; gap: 9px; font-size: 13px; }
    .ra-h__mini { width: 30px; height: 30px; border-radius: 50%; overflow: hidden; flex: none; display: grid; place-items: center; font: 800 11px var(--ra-display); background: #354647; color: #fff; box-shadow: 0 0 0 2px color-mix(in srgb, var(--s-fg, #fff) 70%, transparent); }
    .ra-h__mini img { width: 100%; height: 100%; object-fit: cover; }
    .ra-h__quien { line-height: 1.15; min-width: 0; } .ra-h__quien b { display: block; font-weight: 700; } .ra-h__quien small { opacity: .75; font-size: 11.5px; }
    .ra-h__btn { margin-left: auto; width: 34px; height: 34px; border: 0; border-radius: 50%; background: transparent; color: inherit; cursor: pointer; display: grid; place-items: center; }
    .ra-h__btn + .ra-h__btn { margin-left: 0; }
    .ra-h__cerrar { display: none; }
    .ra-h__zonas { position: absolute; inset: 0; z-index: 3; display: grid; grid-template-columns: 30% 70%; }
    .ra-h__zonas button { border: 0; background: transparent; cursor: pointer; -webkit-tap-highlight-color: transparent; }
    .ra-h__pausa { position: absolute; z-index: 4; inset: 0; display: grid; place-items: center; pointer-events: none; opacity: 0; transition: opacity .2s; }
    .ra-h.is-pausada .ra-h__pausa { opacity: 1; }
    .ra-h__pausa span { background: rgba(0,0,0,.35); color: #fff; padding: 6px 14px; border-radius: 999px; font-size: 12.5px; font-weight: 600; }
    .ra-h__estado { position: absolute; inset: 0; display: grid; place-items: center; text-align: center; padding: 30px; z-index: 4; font-size: 14px; }

    /* Pantallas */
    .ra-d { position: absolute; inset: 0; padding: 78px 26px 34px; display: flex; flex-direction: column; justify-content: center; gap: 14px; z-index: 4; pointer-events: none; }
    .ra-d .ra-pulsable { pointer-events: auto; position: relative; z-index: 6; }
    .ra-d__kicker { font-size: clamp(13px, 1.9vh, 15px); font-weight: 600; opacity: .85; }
    .ra-d__titulo { font-family: var(--ra-display); font-weight: 800; font-size: clamp(24px, 8.4cqw, 38px); line-height: 1.05; letter-spacing: -.01em; margin: 0; text-wrap: balance; color: inherit; }
    .ra-d__num { font-family: var(--ra-display); font-weight: 800; font-size: min(23cqw, 112px); line-height: .9; letter-spacing: -.035em; font-variant-numeric: tabular-nums; }
    .ra-d__sub { font-size: clamp(14px, 2.1vh, 17px); line-height: 1.45; opacity: .9; max-width: 30ch; }
    .ra-d__nota { position: absolute; left: 26px; right: 26px; bottom: 18px; font-size: 11px; opacity: .7; }
    .ra-d__anio { font-family: var(--ra-display); font-weight: 800; font-size: min(33cqw, 200px); line-height: .82; letter-spacing: -.05em; }
    .ra-d > * { opacity: 0; transform: translateY(14px); transition: opacity .5s ease, transform .5s cubic-bezier(.2,.8,.2,1); }
    .ra-d.is-on > * { opacity: 1; transform: none; }
    .ra-d.is-on > *:nth-child(2) { transition-delay: .12s; } .ra-d.is-on > *:nth-child(3) { transition-delay: .3s; } .ra-d.is-on > *:nth-child(4) { transition-delay: .5s; } .ra-d.is-on > *:nth-child(5) { transition-delay: .7s; }
    .ra-barras { display: grid; gap: 7px; margin-top: 6px; }
    .ra-barras__fila { display: grid; grid-template-columns: 78px 1fr 56px; align-items: center; gap: 8px; font-size: 12.5px; }
    .ra-barras__fila span:first-child { opacity: .85; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
    .ra-barras__fila b { text-align: right; font-variant-numeric: tabular-nums; }
    .ra-barras__pista { height: 14px; border-radius: 4px; background: color-mix(in srgb, var(--s-fg, #fff) 14%, transparent); overflow: hidden; }
    .ra-barras__pista i { display: block; height: 100%; width: 0; border-radius: 4px; background: color-mix(in srgb, var(--s-fg, #fff) 55%, transparent); transition: width 1s cubic-bezier(.2,.8,.2,1); }
    .ra-barras__fila.is-top .ra-barras__pista i { background: var(--s-acento, var(--ra-oro)); }
    .ra-d.is-on .ra-barras__pista i { width: var(--w); }
    .ra-meses { display: grid; grid-template-columns: repeat(12, 1fr); align-items: end; gap: 4px; height: 26vh; max-height: 220px; margin-top: 8px; }
    .ra-meses div { display: flex; flex-direction: column; align-items: center; gap: 5px; height: 100%; justify-content: flex-end; }
    .ra-meses i { display: block; width: 100%; border-radius: 4px 4px 2px 2px; background: color-mix(in srgb, var(--s-fg, #fff) 35%, transparent); height: 0; transition: height 1s cubic-bezier(.2,.8,.2,1); }
    .ra-meses div.is-top i { background: var(--s-acento, var(--ra-oro)); }
    .ra-d.is-on .ra-meses i { height: var(--h); }
    .ra-meses span { font-size: 10px; opacity: .75; }
    .ra-top { list-style: none; margin: 6px 0 0; padding: 0; display: grid; gap: 10px; }
    .ra-top li { display: grid; grid-template-columns: 30px 1fr auto; align-items: baseline; gap: 10px; border-bottom: 1px solid color-mix(in srgb, var(--s-fg, #fff) 18%, transparent); padding-bottom: 8px; }
    .ra-top li:first-child .ra-top__nom { font-family: var(--ra-display); font-weight: 800; font-size: 26px; }
    .ra-top__pos { font-family: var(--ra-display); font-weight: 800; font-size: 18px; opacity: .6; }
    .ra-top__nom { font-weight: 600; font-size: 16px; min-width: 0; overflow-wrap: anywhere; }
    .ra-top__val { font-variant-numeric: tabular-nums; font-size: 13px; opacity: .85; }
    .ra-medidor { position: relative; width: min(52cqw, 210px); aspect-ratio: 1; }
    .ra-medidor svg { width: 100%; height: 100%; transform: rotate(-90deg); }
    .ra-medidor circle { fill: none; stroke-width: 14; }
    .ra-medidor .m-fondo { stroke: color-mix(in srgb, var(--s-fg, #fff) 18%, transparent); }
    .ra-medidor .m-valor { stroke: var(--s-acento, var(--ra-oro)); stroke-linecap: round; transition: stroke-dashoffset 1.4s cubic-bezier(.2,.8,.2,1) .3s; }
    .ra-medidor b { position: absolute; inset: 0; display: grid; place-items: center; font-family: var(--ra-display); font-weight: 800; font-size: clamp(34px, 12cqw, 50px); }
    .ra-par { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-top: 4px; }
    .ra-par div { border-radius: 14px; padding: 14px; background: color-mix(in srgb, var(--s-fg, #fff) 10%, transparent); }
    .ra-par b { display: block; font-family: var(--ra-display); font-weight: 800; font-size: clamp(26px, 10cqw, 44px); line-height: 1; font-variant-numeric: tabular-nums; }
    .ra-par span { font-size: 12.5px; opacity: .85; }
    .ra-sello { align-self: flex-start; font-family: var(--ra-display); font-weight: 800; font-size: min(15cqw, 72px); line-height: .92; letter-spacing: -.03em; text-transform: uppercase; }
    .ra-sello em { font-style: normal; color: var(--s-acento, var(--ra-oro)); }
    .ra-tarjeta { border-radius: 18px; padding: 18px; background: color-mix(in srgb, var(--s-fg, #fff) 8%, transparent); border: 1px solid color-mix(in srgb, var(--s-fg, #fff) 22%, transparent); display: grid; gap: 12px; }
    .ra-tarjeta__cab { display: flex; align-items: center; gap: 10px; }
    .ra-tarjeta__cab .ra-h__mini { width: 40px; height: 40px; font-size: 14px; }
    .ra-tarjeta__cab b { display: block; font-size: 15px; } .ra-tarjeta__cab small { opacity: .75; font-size: 12px; }
    .ra-tarjeta__anio { margin-left: auto; font-family: var(--ra-display); font-weight: 800; font-size: 28px; color: var(--s-acento, var(--ra-oro)); }
    .ra-tarjeta__datos { display: grid; grid-template-columns: 1fr 1fr; gap: 10px 14px; }
    .ra-tarjeta__datos div { display: grid; min-width: 0; }
    .ra-tarjeta__datos b { font-family: var(--ra-display); font-weight: 800; font-size: 24px; line-height: 1.05; font-variant-numeric: tabular-nums; overflow-wrap: anywhere; }
    .ra-tarjeta__datos span { font-size: 11.5px; opacity: .8; }
    .ra-tarjeta__sello { font-family: var(--ra-display); font-weight: 800; font-size: 18px; text-transform: uppercase; color: var(--s-acento, var(--ra-oro)); }
    .ra-tarjeta__pie { font-size: 10.5px; opacity: .6; }
    .ra-descargar { justify-self: start; align-self: flex-start; border: 0; border-radius: 999px; padding: 10px 16px; font-weight: 700; cursor: pointer; background: var(--s-fg, #fff); color: var(--s-bg, var(--ra-verde)); display: inline-flex; gap: 8px; align-items: center; }
    .ra-descargar svg { width: 18px; height: 18px; }
    .ra-guardar { position: absolute; inset: 0; z-index: 8; display: flex; flex-direction: column; align-items: center; justify-content: center; gap: 14px; padding: 70px 22px 30px; background: rgba(10, 18, 18, .92); color: #fff; text-align: center; font-size: 14px; }
    .ra-guardar img { max-height: 70%; max-width: 100%; border-radius: 12px; box-shadow: 0 10px 30px rgba(0,0,0,.4); -webkit-touch-callout: default; user-select: auto; -webkit-user-select: auto; }
    .ra-guardar p { margin: 0; max-width: 30ch; }
    .ra-guardar .ra-descargar { align-self: center; }

    @media (max-width: 640px) {
        .ra-sv { background: #000; -webkit-backdrop-filter: none; backdrop-filter: none; }
        .ra-sv__nav, .ra-sv__cerrar, .ra-sv__glow { display: none; }
        .ra-sv__escena { width: 100%; height: 100%; }
        .ra-h { width: 100vw; height: 100%; max-width: none; aspect-ratio: auto; border-radius: 0; }
        .ra-h__barras { top: env(safe-area-inset-top, 0px); }
        .ra-h__cab { top: calc(20px + env(safe-area-inset-top, 0px)); }
        .ra-h__cerrar { display: grid; }
        .ra-d { padding-top: calc(82px + env(safe-area-inset-top, 0px)); padding-bottom: calc(34px + env(safe-area-inset-bottom, 0px)); }
    }
    @media (prefers-reduced-motion: reduce) {
        .ra-d > *, .ra-barras__pista i, .ra-meses i, .ra-medidor .m-valor { transition: none !important; }
    }
</style>


<div class="ra-sv" id="raVisor" hidden role="dialog" aria-modal="true" aria-label="Tu {{ $ra['anio'] }} en el CCL">
    <div class="ra-sv__glow" aria-hidden="true"></div>
    <button type="button" class="ra-sv__cerrar" data-ra-cerrar aria-label="Cerrar">
        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
    </button>
    <div class="ra-sv__escena">
        <button type="button" class="ra-sv__nav" id="raAnterior" aria-label="Anterior">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M15 5l-7 7 7 7"/></svg>
        </button>
        <div class="ra-h" id="raHist">
            <div class="ra-h__barras" id="raBarras"></div>
            <div class="ra-h__cab">
                <span class="ra-h__mini"><img src="{{ $ra['avatar'] }}" alt=""></span>
                <span class="ra-h__quien"><b>Tu {{ $ra['anio'] }} en el CCL</b><small>{{ $ra['rol'] }}</small></span>
                <button type="button" class="ra-h__btn" id="raPausa" aria-label="Pausar"></button>
                <button type="button" class="ra-h__btn ra-h__cerrar" data-ra-cerrar aria-label="Cerrar">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round"><path d="M6 6l12 12M18 6L6 18"/></svg>
                </button>
            </div>
            <div id="raDias"></div>
            <div class="ra-h__zonas">
                <button type="button" id="raZonaAtras" aria-label="Anterior" tabindex="-1"></button>
                <button type="button" id="raZonaAdelante" aria-label="Siguiente" tabindex="-1"></button>
            </div>
            <div class="ra-h__pausa" aria-hidden="true"><span>En pausa</span></div>
        </div>
        <button type="button" class="ra-sv__nav" id="raSiguiente" aria-label="Siguiente">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><path d="M9 5l7 7-7 7"/></svg>
        </button>
    </div>
</div>

<script>
(function () {
    var RA = @json($ra);
    var TOKEN = @json(csrf_token());
    var MESES = ['E','F','M','A','M','J','J','A','S','O','N','D'];
    var nf = new Intl.NumberFormat('es-MX');
    var C = { verde: '#496163', osc: '#22302F', oro: '#CEA845', coral: '#E5735A', menta: '#8FD3BE', tinta: '#121C1C' };
    var T = {
        verde: [C.verde, '#FFFFFF', C.oro], osc: [C.osc, '#FFFFFF', C.menta], oro: [C.oro, C.tinta, C.osc],
        coral: [C.coral, '#FFFFFF', C.tinta], menta: [C.menta, C.tinta, C.verde], tinta: [C.tinta, '#FFFFFF', C.oro]
    };
    var DURACION = 6000, DURACION_FINAL = 11000;
    var ICONO_PAUSA = '<svg viewBox="0 0 24 24" fill="currentColor"><rect x="6" y="5" width="4" height="14" rx="1"/><rect x="14" y="5" width="4" height="14" rx="1"/></svg>';
    var ICONO_PLAY = '<svg viewBox="0 0 24 24" fill="currentColor"><path d="M8 5.5v13a1 1 0 0 0 1.5.86l10.5-6.5a1 1 0 0 0 0-1.72L9.5 4.64A1 1 0 0 0 8 5.5z"/></svg>';

    var $ = function (id) { return document.getElementById(id); };
    var visor = $('raVisor'), hist = $('raHist'), cajaDias = $('raDias'), barras = $('raBarras');
    if (!visor) { return; }
    document.body.appendChild(visor);
    var reduce = window.matchMedia('(prefers-reduced-motion: reduce)').matches;
    var datos = null, cargando = false;

    function esc(t) { return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) { return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c]; }); }
    function fmt(n) { return nf.format(n); }
    function cuenta(v) { return '<span data-cuenta="' + (+v) + '">' + (reduce ? fmt(v) : '0') + '</span>'; }
    function mini() { return '<span class="ra-h__mini"><img src="' + esc(RA.avatar) + '" alt=""></span>'; }

    // ---------- Pantallas ----------
    function pantalla(d) {
        var h = '', nota = d.nota ? '<div class="ra-d__nota">' + esc(d.nota) + '</div>' : '';
        switch (d.tipo) {
            case 'intro':
                h = '<div class="ra-d__kicker">' + esc(d.kicker) + '</div><div class="ra-d__anio">' + esc(datos.anio) + '</div><div class="ra-d__sub">' + esc(d.sub) + '</div>';
                break;
            case 'numero':
                h = '<div class="ra-d__kicker">' + esc(d.kicker) + '</div><div class="ra-d__num">' + cuenta(d.valor) + '</div><h2 class="ra-d__titulo">' + esc(d.label) + '</h2>' + (d.sub ? '<div class="ra-d__sub">' + esc(d.sub) + '</div>' : '');
                break;
            case 'medidor':
                var r = 80, c = 2 * Math.PI * r, pct = d.total ? d.valor / d.total : 0;
                h = '<div class="ra-d__kicker">' + esc(d.kicker) + '</div>' +
                    '<div class="ra-medidor"><svg viewBox="0 0 200 200"><circle class="m-fondo" cx="100" cy="100" r="' + r + '"/><circle class="m-valor" cx="100" cy="100" r="' + r + '" style="stroke-dasharray:' + c.toFixed(1) + ';stroke-dashoffset:' + c.toFixed(1) + '" data-off="' + (c * (1 - pct)).toFixed(1) + '"/></svg><b>' + Math.round(pct * 100) + ' %</b></div>' +
                    '<h2 class="ra-d__titulo">' + esc(d.titulo) + '</h2><div class="ra-d__sub">' + esc(d.sub) + '</div>';
                break;
            case 'meses':
                var mx = Math.max.apply(null, d.datos) || 1;
                h = '<div class="ra-d__kicker">' + esc(d.kicker) + '</div><h2 class="ra-d__titulo">' + esc(d.titulo) + '</h2><div class="ra-meses">' +
                    d.datos.map(function (v, i) { return '<div class="' + (v === mx ? 'is-top' : '') + '"><i style="--h:' + Math.round(v / mx * 100) + '%"></i><span>' + MESES[i] + '</span></div>'; }).join('') + '</div>';
                break;
            case 'barras':
                var m2 = Math.max.apply(null, d.datos.map(function (x) { return x[1]; })) || 1;
                h = '<div class="ra-d__kicker">' + esc(d.kicker) + '</div><h2 class="ra-d__titulo">' + esc(d.titulo) + '</h2><div class="ra-barras">' +
                    d.datos.map(function (x) { return '<div class="ra-barras__fila' + (x[1] === m2 ? ' is-top' : '') + '"><span>' + esc(x[0]) + '</span><span class="ra-barras__pista"><i style="--w:' + Math.round(x[1] / m2 * 100) + '%"></i></span><b>' + fmt(x[1]) + '</b></div>'; }).join('') + '</div>';
                break;
            case 'top':
                h = '<div class="ra-d__kicker">' + esc(d.kicker) + '</div><ol class="ra-top">' +
                    d.datos.map(function (x, i) { return '<li><span class="ra-top__pos">' + (i + 1) + '</span><span class="ra-top__nom">' + esc(x[0]) + '</span><span class="ra-top__val">' + esc(x[1]) + '</span></li>'; }).join('') + '</ol>';
                break;
            case 'par':
                h = '<div class="ra-d__kicker">' + esc(d.kicker) + '</div><div class="ra-par"><div><b>' + cuenta(d.a[0]) + '</b><span>' + esc(d.a[1]) + '</span></div><div><b>' + cuenta(d.b[0]) + '</b><span>' + esc(d.b[1]) + '</span></div></div>';
                break;
            case 'texto':
                h = '<div class="ra-d__kicker">' + esc(d.kicker) + '</div><div class="ra-d__num">' + esc(d.titulo) + '</div><div class="ra-d__sub">' + esc(d.sub) + '</div>';
                break;
            case 'sello':
                // El sello lo arma el servidor con texto fijo (lleva <br> y <em>).
                h = '<div class="ra-d__kicker">' + esc(d.kicker) + '</div><div class="ra-sello">' + d.sello + '</div><div class="ra-d__sub">' + esc(d.sub) + '</div>';
                break;
            case 'final':
                h = '<div class="ra-d__kicker">Tu tarjeta del año</div><div class="ra-tarjeta">' +
                    '<div class="ra-tarjeta__cab">' + mini() + '<span><b>' + esc(datos.nombreCompleto || RA.nombre) + '</b><small>' + esc(datos.rol) + '</small></span><span class="ra-tarjeta__anio">' + esc(datos.anio) + '</span></div>' +
                    '<div class="ra-tarjeta__datos">' + d.datos.map(function (x) { return '<div><b>' + esc(x[0]) + '</b><span>' + esc(x[1]) + '</span></div>'; }).join('') + '</div>' +
                    '<div class="ra-tarjeta__sello">' + esc(d.sello) + '</div><div class="ra-tarjeta__pie">SICONCILIO · Centro de Conciliación Laboral del Estado de Michoacán · al ' + esc(datos.corte) + '</div></div>' +
                    '<button type="button" class="ra-descargar ra-pulsable" data-ra-descargar><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 4v11M7 10l5 5 5-5M5 20h14"/></svg>Descargar imagen</button>';
                break;
        }
        return '<section class="ra-d">' + h + nota + '</section>';
    }
    function contar(el) {
        var fin = +el.getAttribute('data-cuenta'), t0 = performance.now(), dur = 1200;
        if (reduce) { el.textContent = fmt(fin); return; }
        (function paso(t) {
            var k = Math.min(1, (t - t0) / dur), e = 1 - Math.pow(1 - k, 3);
            el.textContent = fmt(Math.round(fin * e));
            if (k < 1 && el.isConnected) { requestAnimationFrame(paso); }
        })(t0);
    }

    // ---------- Reproductor ----------
    var actual = 0, inicio = 0, acumulado = 0, pausada = false, raf = null, origen = null;
    function duracion(i) { return datos.dias[i].tipo === 'final' ? DURACION_FINAL : DURACION; }
    function mostrar(i) {
        actual = i; acumulado = 0; inicio = performance.now();
        var d = datos.dias[i], t = T[d.t] || T.verde;
        hist.style.setProperty('--s-bg', t[0]); hist.style.setProperty('--s-fg', t[1]); hist.style.setProperty('--s-acento', t[2]);
        visor.style.setProperty('--s-bg', t[0]);
        cajaDias.innerHTML = pantalla(d);
        var s = cajaDias.firstChild;
        requestAnimationFrame(function () { requestAnimationFrame(function () {
            s.classList.add('is-on');
            s.querySelectorAll('[data-cuenta]').forEach(contar);
            s.querySelectorAll('.m-valor').forEach(function (m) { m.style.strokeDashoffset = m.getAttribute('data-off'); });
        }); });
        Array.prototype.forEach.call(barras.children, function (b, k) { b.firstChild.style.width = k < i ? '100%' : '0%'; });
        $('raAnterior').disabled = i === 0;
        if (d.tipo === 'final') { prepararImagen(); }
    }
    function avanzar() { if (actual < datos.dias.length - 1) { mostrar(actual + 1); } else { cerrar(); } }
    function retroceder() { mostrar(Math.max(0, actual - 1)); }
    function ciclo(t) {
        if (!pausada) {
            var k = Math.min(1, (acumulado + (t - inicio)) / duracion(actual));
            var b = barras.children[actual]; if (b) { b.firstChild.style.width = (k * 100) + '%'; }
            if (k >= 1) { avanzar(); if (visor.hidden) { return; } }
        }
        raf = requestAnimationFrame(ciclo);
    }
    function pausar(si) {
        if (si === pausada) { return; }
        var ahora = performance.now();
        if (si) { acumulado += ahora - inicio; } else { inicio = ahora; }
        pausada = si;
        hist.classList.toggle('is-pausada', si);
        $('raPausa').setAttribute('aria-label', si ? 'Reanudar' : 'Pausar');
        $('raPausa').innerHTML = si ? ICONO_PLAY : ICONO_PAUSA;
    }

    function anillos(clase, si) { document.querySelectorAll('[data-ra-ava]').forEach(function (a) { a.classList.toggle(clase, si); }); }
    function abrir(desde) {
        if (cargando) { return; }
        origen = desde;
        cargando = true;
        anillos('is-cargando', true);
        var espera = new Promise(function (r) { setTimeout(r, reduce ? 0 : 650); });
        var pedido = datos ? Promise.resolve(datos) : fetch(RA.urlDatos, { headers: { 'Accept': 'application/json' }, credentials: 'same-origin', cache: 'no-store' })
            .then(function (r) { if (!r.ok) { throw new Error('http'); } return r.json(); });
        Promise.all([pedido, espera]).then(function (res) {
            datos = res[0];
            barras.innerHTML = datos.dias.map(function () { return '<span class="ra-h__barra"><i></i></span>'; }).join('');
            visor.hidden = false;
            document.body.style.overflow = 'hidden';
            requestAnimationFrame(function () { visor.classList.add('is-abierto'); });
            pausada = true; pausar(false);
            mostrar(0);
            cancelAnimationFrame(raf); raf = requestAnimationFrame(ciclo);
            $('raSiguiente').focus({ preventScroll: true });
        }).catch(function () {
            if (window.Swal) { Swal.fire({ icon: 'error', title: 'No se pudo abrir', text: 'Revisa tu conexión e intenta de nuevo.', confirmButtonColor: '#496163' }); }
        }).then(function () { cargando = false; anillos('is-cargando', false); });
    }
    function marcarVisto() {
        anillos('is-nuevo', false); anillos('is-visto', true);
        document.querySelectorAll('[data-ra-chip]').forEach(function (c) { c.textContent = 'Vista'; });
        document.querySelectorAll('[data-ra-texto]').forEach(function (c) { c.textContent = c.getAttribute('data-ra-texto'); });
        if (RA.visto) { return; }
        RA.visto = true;
        fetch(RA.urlVisto, { method: 'POST', headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': TOKEN }, credentials: 'same-origin' }).catch(function () {});
    }
    function cerrar() {
        cancelAnimationFrame(raf);
        visor.classList.remove('is-abierto');
        setTimeout(function () { visor.hidden = true; cajaDias.innerHTML = ''; hist.querySelectorAll('.ra-guardar').forEach(function (g) { g.remove(); }); }, 220);
        document.body.style.overflow = '';
        // Con "Ver como" no se marca: el anillo sigue como lo ve la persona.
        if (RA.marca) { marcarVisto(); }
        if (origen && origen.focus) { origen.focus({ preventScroll: true }); }
    }

    // ---------- Imagen para compartir ----------
    // Se dibuja al llegar a la tarjeta final, para que al tocar "Descargar" ya
    // esté lista: en el celular, compartir un archivo (navigator.share) sólo
    // funciona en el mismo toque, sin esperas de por medio. En el iPhone con
    // SICONCILIO instalado en la pantalla de inicio, <a download> no hace nada:
    // ahí se comparte (Guardar imagen) o, si no se puede, se muestra la imagen
    // para guardarla manteniéndola presionada.
    var imagen = null, preparando = null;
    var esIOS = /iPad|iPhone|iPod/.test(navigator.userAgent) || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    var esTactil = window.matchMedia('(pointer: coarse)').matches;
    function nombreImagen() { return 'mi-' + datos.anio + '-en-el-ccl.png'; }
    function dibujar() {
        var fin = datos.dias[datos.dias.length - 1], t = T[fin.t] || T.osc;
        var cv = document.createElement('canvas'); cv.width = 1080; cv.height = 1920;
        var g = cv.getContext('2d'), D = '"Bricolage Grotesque", "Arial Black", sans-serif', S = 'Inter, "Segoe UI", Arial, sans-serif';
        function texto(s, x, y, f, col, max) { g.font = f; g.fillStyle = col; g.fillText(s, x, y, max); }
        var listo = document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve();
        return listo.then(function () {
            g.fillStyle = t[0]; g.fillRect(0, 0, 1080, 1920);
            texto('Tu año en el CCL', 90, 230, '600 44px ' + S, t[1]);
            texto(String(datos.anio), 80, 500, '800 300px ' + D, t[2]);
            texto(datos.nombreCompleto || RA.nombre, 90, 640, '800 64px ' + D, t[1], 900);
            texto(datos.rol || '', 90, 705, '500 36px ' + S, t[1], 900);
            fin.datos.forEach(function (x, i) {
                var cx = 90 + (i % 2) * 460, cy = 900 + Math.floor(i / 2) * 260;
                texto(String(x[0]), cx, cy, '800 96px ' + D, t[1], 420);
                texto(String(x[1]), cx, cy + 60, '500 34px ' + S, t[1], 420);
            });
            texto(String(fin.sello).toUpperCase(), 90, 1520, '800 64px ' + D, t[2], 900);
            texto('SICONCILIO · Centro de Conciliación Laboral del Estado de Michoacán', 90, 1800, '500 28px ' + S, t[1], 900);
            return cv;
        });
    }
    function prepararImagen() {
        if (imagen) { return Promise.resolve(imagen); }
        preparando = preparando || dibujar().then(function (cv) {
            return new Promise(function (res) {
                cv.toBlob(function (blob) {
                    imagen = { blob: blob, url: URL.createObjectURL(blob) };
                    res(imagen);
                }, 'image/png');
            });
        });
        return preparando;
    }
    // Para el iPhone sin "compartir": la imagen en grande para guardarla a mano.
    function mostrarParaGuardar(img) {
        var caja = document.createElement('div');
        caja.className = 'ra-guardar ra-pulsable';
        caja.innerHTML = '<img src="' + img.url + '" alt="Tu tarjeta del año">' +
            '<p>Mantén presionada la imagen y elige <b>Guardar en Fotos</b>.</p>' +
            '<button type="button" class="ra-descargar" data-ra-guardar-cerrar>Listo</button>';
        hist.appendChild(caja);
        caja.querySelector('[data-ra-guardar-cerrar]').addEventListener('click', function (e) { e.stopPropagation(); caja.remove(); pausar(false); });
    }
    function bajarArchivo(img) {
        var a = document.createElement('a');
        a.href = img.url; a.download = nombreImagen();
        document.body.appendChild(a); a.click(); a.remove();
    }
    function entregar(img, enElToque) {
        var archivo = window.File ? new File([img.blob], nombreImagen(), { type: 'image/png' }) : null;
        if (enElToque && esTactil && archivo && navigator.canShare && navigator.canShare({ files: [archivo] })) {
            navigator.share({ files: [archivo], title: 'Mi ' + datos.anio + ' en el CCL' })
                .catch(function (e) { if (!e || e.name !== 'AbortError') { esIOS ? mostrarParaGuardar(img) : bajarArchivo(img); } });
            return;
        }
        if (esIOS) { mostrarParaGuardar(img); return; }
        bajarArchivo(img);
    }
    function descargar() {
        pausar(true);
        if (imagen) { entregar(imagen, true); return; }
        prepararImagen().then(function (img) { entregar(img, false); });
    }

    // ---------- Eventos ----------
    document.addEventListener('click', function (e) {
        var b = e.target.closest('[data-ra-abrir]');
        if (b) { e.preventDefault(); e.stopPropagation(); abrir(b); }
    }, true);
    $('raSiguiente').addEventListener('click', avanzar);
    $('raAnterior').addEventListener('click', retroceder);
    visor.querySelectorAll('[data-ra-cerrar]').forEach(function (b) { b.addEventListener('click', cerrar); });
    $('raPausa').addEventListener('click', function () { pausar(!pausada); });
    var presion = null, sostenida = false;
    function zona(el, accion) {
        el.addEventListener('pointerdown', function () { sostenida = false; presion = setTimeout(function () { sostenida = true; pausar(true); }, 220); });
        el.addEventListener('pointerup', function () { clearTimeout(presion); if (sostenida) { pausar(false); } else { accion(); } });
        el.addEventListener('pointerleave', function () { clearTimeout(presion); if (sostenida) { sostenida = false; pausar(false); } });
        el.addEventListener('contextmenu', function (e) { e.preventDefault(); });
    }
    zona($('raZonaAtras'), retroceder);
    zona($('raZonaAdelante'), avanzar);
    visor.addEventListener('click', function (e) { if (e.target === visor || e.target.classList.contains('ra-sv__escena')) { cerrar(); } });
    cajaDias.addEventListener('click', function (e) { if (e.target.closest('[data-ra-descargar]')) { descargar(); } });
    document.addEventListener('keydown', function (e) {
        if (visor.hidden) { return; }
        if (e.key === 'ArrowRight') { e.preventDefault(); avanzar(); }
        else if (e.key === 'ArrowLeft') { e.preventDefault(); retroceder(); }
        else if (e.key === 'Escape') { cerrar(); }
        else if (e.key === ' ') { e.preventDefault(); pausar(!pausada); }
    });
    document.addEventListener('visibilitychange', function () { if (!visor.hidden && document.hidden) { pausar(true); } });
})();
</script>
