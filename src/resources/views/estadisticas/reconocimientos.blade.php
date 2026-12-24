<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Reconocimientos de {{ $r['mes'] }} {{ $r['anio'] }}</title>
    {{--
        /estadisticas/reconocimientos (EstadisticasController::reconocimientos,
        App\Support\Reconocimientos): imagen de 1080 × 1100 con los
        conciliadores de mayor efectividad, el auxiliar y la sede del mes. Se
        convierte a PNG con html2canvas, como las demás imágenes del sistema.
    --}}
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    @php
        $img = fn ($f) => asset('assets/images/reconocimiento/'.$f);
        $foto = fn ($p) => ! empty($p['foto']) ? asset('storage/'.$p['foto']) : null;
        $iniciales = fn ($n) => collect(preg_split('/\s+/', trim($n)))->filter()->take(2)->map(fn ($w) => mb_strtoupper(mb_substr($w, 0, 1)))->implode('');
        $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').' %';
        $hoy = now()->startOfMonth();
        $meses = collect(range(0, 12))->map(fn ($i) => $hoy->copy()->subMonths($i));
        $aux = $r['auxiliar'];
        $sede = $r['sede'];
    @endphp
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; background: #E3E8E8; font-family: Poppins, Arial, sans-serif; color: #2E3C3D; }
        .barra { position: sticky; top: 0; z-index: 5; display: flex; flex-wrap: wrap; gap: 10px 16px; align-items: center; justify-content: space-between; padding: 10px 16px; background: #354647; color: #fff; font-size: 13px; }
        .barra form, .barra .grupo { display: flex; flex-wrap: wrap; gap: 8px 14px; align-items: center; }
        .barra label { display: flex; align-items: center; gap: 6px; }
        .barra select { border: 0; border-radius: 8px; padding: 6px 8px; font: inherit; color: #2E3C3D; }
        .barra button { border: 0; border-radius: 8px; padding: 8px 14px; font: inherit; font-weight: 700; cursor: pointer; background: #CEA845; color: #2E3C3D; }
        .barra button[disabled] { opacity: .6; cursor: wait; }
        .barra a { color: #DDE6E6; }
        .aviso { max-width: 1080px; margin: 14px auto 0; padding: 10px 14px; border-radius: 10px; background: #FBF4E1; color: #6B5310; font-size: 13px; }
        .marco { width: 100%; overflow-x: auto; padding: 16px 0; }
        /* ===== La imagen ===== */
        .rec { position: relative; width: 1080px; height: 1100px; margin: 0 auto; background: #fff; overflow: hidden; color: #1F2A2B; }
        .rec > * { position: relative; }
        .rec > .rec-fondo { position: absolute; left: 50%; top: 70px; width: 940px; height: 1518px; margin-left: -470px; }
        .rec-titulo { padding: 24px 40px 0; text-align: center; font-size: 37px; line-height: 1.12; font-weight: 500; color: #1F2A2B; }
        .rec-titulo b, .rec-banda b { font-weight: 700; }
        .rec-titulo b { color: #496163; }
        .rec-banda { background: rgba(226, 231, 231, .88); color: #5A6062; text-align: center; font-size: 32px; line-height: 1.08; font-weight: 500; padding: 12px 20px; }
        .rec-banda b { color: #4E5658; }
        .rec-banda--1 { margin-top: 14px; }
        .rec-tres { display: flex; justify-content: space-around; padding: 18px 20px 0; height: 352px; }
        .rec-persona { width: 330px; text-align: center; }
        .rec-foto { position: relative; width: 214px; height: 214px; margin: 0 auto; }
        .rec-foto .circ { width: 214px; height: 214px; border-radius: 50%; border: 5px solid #4A6163; overflow: hidden; background: #DCE5E5; }
        .rec-foto .circ img { width: 100%; height: 100%; display: block; }
        .rec-foto .ini { width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; font-size: 72px; font-weight: 700; color: #4A6163; }
        .rec-medalla { position: absolute; left: -14px; bottom: -30px; width: 82px; }
        .rec-nombre { margin-top: 22px; font-size: 29px; line-height: 1.02; font-weight: 700; color: #4A6163; }
        .rec-deleg { margin-top: 6px; font-size: 19px; color: #5E6668; }
        .rec-vacio { width: 100%; align-self: center; text-align: center; font-size: 24px; color: #8A9899; }
        .rec-bandas { display: flex; justify-content: space-between; margin-top: 0; }
        .rec-bandas .rec-banda { width: 540px; font-size: 28px; padding: 10px 12px; }
        .rec-abajo { display: flex; height: 250px; }
        .rec-aux { width: 540px; display: flex; align-items: center; padding-left: 52px; gap: 22px; }
        .rec-aux .rec-foto, .rec-aux .rec-foto .circ { width: 184px; height: 184px; }
        .rec-aux .rec-foto .ini { font-size: 60px; }
        .rec-aux .texto { flex: 1; text-align: center; padding-right: 10px; max-width: 270px; margin: 0 auto; }
        .rec-aux .rec-nombre { margin-top: 0; font-size: 29px; }
        .rec-sede { width: 540px; display: flex; align-items: center; gap: 18px; padding-left: 40px; }
        .rec-sede img { width: 104px; height: 104px; }
        .rec-sede .nom { font-size: 31px; font-weight: 700; color: #4A6163; line-height: 1.1; }
        .rec-sede .desc { font-size: 20px; line-height: 1.12; color: #4A6163; margin-top: 4px; }
        .rec-linea { height: 2px; background: #CEA845; margin: 2px 68px 0; }
        .rec-gracias { text-align: center; margin-top: 14px; font-size: 28px; color: #4E5658; }
        .rec-enhora { text-align: center; margin-top: 4px; font-size: 30px; font-weight: 700; color: #4A6163; }
        .rec-pie { position: absolute; left: 0; right: 0; bottom: 0; height: 88px; background: #4A5E60; border-top: 4px solid #CEA845; display: flex; align-items: center; justify-content: center; gap: 46px; }
        .rec-pie .ccl { display: flex; align-items: center; gap: 8px; color: #fff; font-size: 11px; line-height: 1.15; font-weight: 600; letter-spacing: .02em; }
        .rec-pie .ccl img { height: 54px; }
        .rec-pie .ccl b { font-size: 14px; display: block; }
        /* ===== Por qué ===== */
        .porque { max-width: 1080px; margin: 0 auto 30px; background: #fff; border-radius: 12px; padding: 18px 22px; font-size: 13.5px; line-height: 1.5; }
        .porque h2 { font-size: 17px; margin: 0 0 6px; color: #354647; }
        .porque h3 { font-size: 14px; margin: 16px 0 6px; color: #496163; }
        .porque table { width: 100%; border-collapse: collapse; }
        .porque th, .porque td { padding: 5px 8px; border-bottom: 1px solid #E3E8E8; text-align: left; }
        .porque th { font-size: 12px; color: #6B7A7B; }
        .porque td.n, .porque th.n { text-align: right; }
        .porque tr.gana td { background: #FBF7EA; font-weight: 600; }
        .porque p { margin: 4px 0; color: #5E6E6F; }
    </style>
</head>
<body>
    <div class="barra">
        <form method="GET" action="{{ route('estadisticas.reconocimientos') }}">
            <label>Mes
                <select name="mes" onchange="this.form.submit()">
                    @foreach ($meses as $m)
                        <option value="{{ $m->format('Y-m') }}" @selected($m->format('Y-m') === $r['clave'])>{{ ucfirst(\App\Support\Reconocimientos::MESES[$m->month]) }} {{ $m->year }}{{ $m->isSameMonth(now()) ? ' (en curso)' : '' }}</option>
                    @endforeach
                </select>
            </label>
        </form>
        <div class="grupo">
            @if ($aux)
                <label>Texto del auxiliar
                    <select id="recArticulo">
                        <option value="La" @selected($aux['articulo'] === 'La')>La Auxiliar de Conciliación</option>
                        <option value="El" @selected($aux['articulo'] === 'El')>El Auxiliar de Conciliación</option>
                    </select>
                </label>
            @endif
            <span id="recEstado">Preparando…</span>
            <button type="button" id="recDescargar" disabled>Descargar imagen (PNG)</button>
        </div>
    </div>

    @if ($r['enCurso'])
        <div class="aviso"><b>Mes en curso:</b> la imagen lleva lo que va de {{ $r['mes'] }} (corte {{ $r['corte'] }}). Los lugares son los mismos de la tabla de posiciones del Inicio y cambian conforme avanza el mes (se recalculan cada 15 minutos).</div>
    @endif

    <div class="marco">
        <div class="rec" id="recImagen">
            <img class="rec-fondo" src="{{ $img('fondo-escudo.png') }}" alt="">

            <div class="rec-titulo">El Centro de Conciliación Laboral del Estado de Michoacán de Ocampo <b>reconoce</b> y <b>felicita</b> a:</div>

            <div class="rec-banda rec-banda--1">Los <b>Conciliadores</b> con más <b>{{ $r['criterio'] }}</b><br>en el mes de <b>{{ $r['mes'] }}:</b></div>
            <div class="rec-tres">
                @forelse ($r['conciliadores'] as $c)
                    <div class="rec-persona">
                        <div class="rec-foto">
                            <div class="circ">@if ($foto($c))<img src="{{ $foto($c) }}" alt="">@else<div class="ini">{{ $iniciales($c['nombre']) }}</div>@endif</div>
                            <img class="rec-medalla" src="{{ $img('medalla-'.$c['lugar'].'.png') }}" alt="">
                        </div>
                        <div class="rec-nombre">{{ $c['nombre'] }}</div>
                        <div class="rec-deleg">{{ $c['sede'] ? 'Delegación '.$c['sede'] : '' }}</div>
                    </div>
                @empty
                    <div class="rec-vacio">Todavía no hay convenios en audiencia este mes.</div>
                @endforelse
            </div>

            <div class="rec-bandas">
                <div class="rec-banda"><span id="recArt">{{ $aux['articulo'] ?? 'La' }}</span> <b>Auxiliar de Conciliación</b> del<br>mes de <b>{{ $r['mes'] }}</b>:</div>
                <div class="rec-banda">La <b>sede</b> con <b>mejores resultados</b><br>en el mes de <b>{{ $r['mes'] }}</b>:</div>
            </div>
            <div class="rec-abajo">
                <div class="rec-aux">
                    @if ($aux)
                        <div class="rec-foto">
                            <div class="circ">@if ($foto($aux))<img src="{{ $foto($aux) }}" alt="">@else<div class="ini">{{ $iniciales($aux['nombre']) }}</div>@endif</div>
                            <img class="rec-medalla" src="{{ $img('medalla-1.png') }}" alt="">
                        </div>
                        <div class="texto">
                            <div class="rec-nombre">{{ $aux['nombre'] }}</div>
                            <div class="rec-deleg">{{ $aux['sede'] ? 'Delegación '.$aux['sede'] : '' }}</div>
                        </div>
                    @else
                        <div class="rec-vacio">Sin registros todavía.</div>
                    @endif
                </div>
                <div class="rec-sede">
                    @if ($sede)
                        <img src="{{ $img('pin-sede.png') }}" alt="">
                        <div>
                            <div class="nom">{{ $sede['sede'] }}</div>
                            <div class="desc">{{ $sede['texto'] }}</div>
                        </div>
                    @else
                        <div class="rec-vacio">Sin audiencias resueltas todavía.</div>
                    @endif
                </div>
            </div>

            <div class="rec-linea"></div>
            <div class="rec-gracias">Gracias por su compromiso y gran labor.</div>
            <div class="rec-enhora">¡Enhorabuena!</div>

            <div class="rec-pie">
                <div class="ccl"><img src="{{ $img('ccl-blanco.png') }}" alt=""><span><b>CENTRO DE</b><b>CONCILIACIÓN</b>LABORAL DE MICHOACÁN</span></div>
                <img src="{{ $img('siconcilio-blanco.png') }}" alt="" style="height: 44px;">
                <img src="{{ $img('michoacan-blanco.png') }}" alt="" style="height: 52px;">
            </div>
        </div>
    </div>

    {{-- Por qué salió cada quien (no va en la imagen) --}}
    <div class="porque">
        <h2>¿Cómo se eligió? · {{ ucfirst($r['mes']) }} {{ $r['anio'] }}{{ $r['enCurso'] ? ' (hasta hoy)' : '' }}</h2>
        <h3>Conciliadores</h3>
        <p>Se toman en vivo de la tabla de posiciones del Inicio, con el mismo orden y lugar (si dos empatan, comparten lugar y medalla), así que cambian conforme avanza el mes. Criterio de la tabla: {{ $r['criterioTexto'] }} La efectividad es sólo informativa: de cuántas audiencias resueltas terminaron en convenio.</p>
        @if ($r['conciliadores'] || $r['otros'])
            <table>
                <tr><th>Lugar</th><th>Conciliador(a)</th><th>Sede</th><th class="n">Convenios</th><th class="n">Audiencias resueltas</th><th class="n">Efectividad</th></tr>
                @foreach (array_merge($r['conciliadores'], $r['otros']) as $i => $c)
                    <tr class="{{ $i < 3 ? 'gana' : '' }}"><td>{{ $c['lugar'] }}º</td><td>{{ $c['nombre'] }}</td><td>{{ $c['sede'] }}</td><td class="n">{{ $c['convenios'] }}</td><td class="n">{{ $c['resueltas'] }}</td><td class="n">{{ $pct($c['tasa']) }}</td></tr>
                @endforeach
            </table>
        @endif

        <h3>Auxiliar de Conciliación</h3>
        <p>El primer lugar de la tabla de posiciones: solicitudes que capturó más ratificaciones que hizo (confirmadas, concluidas o en incumplimiento).</p>
        @if ($r['auxiliares'])
            <table>
                <tr><th>Lugar</th><th>Auxiliar</th><th>Sede</th><th class="n">Solicitudes</th><th class="n">Ratificaciones</th><th class="n">Total</th></tr>
                @foreach ($r['auxiliares'] as $i => $a)
                    <tr class="{{ $i === 0 ? 'gana' : '' }}"><td>{{ $a['puesto'] ?? $i + 1 }}º</td><td>{{ $a['nombre'] }}</td><td>{{ \App\Support\Reconocimientos::sede($a['sede']) ?? $a['sede'] }}</td><td class="n">{{ $a['desglose']['solicitudes'] ?? 0 }}</td><td class="n">{{ $a['desglose']['ratificaciones'] ?? 0 }}</td><td class="n">{{ $a['valor'] }}</td></tr>
                @endforeach
            </table>
        @endif

        <h3>Sede con mejores resultados</h3>
        <p>Se promedian dos tasas: <b>conciliación</b> (convenios ÷ audiencias resueltas) y <b>asuntos resueltos</b> (audiencias que cerraron el asunto —convenio, no conciliación, incomparecencia, incompetencia, desistimiento o archivo— ÷ audiencias celebradas hasta hoy). Gana el mejor promedio.</p>
        @if ($r['sedes'])
            <table>
                <tr><th>Sede</th><th class="n">Convenios</th><th class="n">Resueltas</th><th class="n">Tasa de conciliación</th><th class="n">Concluidas</th><th class="n">Celebradas</th><th class="n">Tasa de asuntos resueltos</th><th class="n">Promedio</th></tr>
                @foreach ($r['sedes'] as $i => $s)
                    <tr class="{{ $i === 0 ? 'gana' : '' }}"><td>{{ $s['sede'] }}</td><td class="n">{{ $s['convenios'] }}</td><td class="n">{{ $s['resueltas'] }}</td><td class="n">{{ $pct($s['tasaConciliacion']) }}</td><td class="n">{{ $s['concluidas'] }}</td><td class="n">{{ $s['celebradas'] }}</td><td class="n">{{ $pct($s['tasaResueltos']) }}</td><td class="n"><b>{{ $pct($s['promedio']) }}</b></td></tr>
                @endforeach
            </table>
        @endif
        <p style="margin-top: 12px;"><a href="{{ route('estadisticas.index') }}">← Volver al panel estadístico</a></p>
    </div>

    <div class="vista" id="recVista" hidden>
        <div class="vista-caja">
            <p><b>Tu imagen está lista.</b> Si no se descargó sola, usa el botón o da clic derecho sobre la imagen → «Guardar imagen como…».</p>
            <img id="recVistaImg" alt="Reconocimientos del mes">
            <div class="vista-botones">
                <a id="recVistaLink" class="vista-btn" download>Descargar PNG</a>
                <button type="button" id="recVistaCerrar" class="vista-btn vista-btn--sec">Cerrar</button>
            </div>
        </div>
    </div>
    <style>
        .vista { position: fixed; inset: 0; z-index: 20; background: rgba(30, 40, 41, .72); display: flex; align-items: center; justify-content: center; padding: 16px; }
        .vista[hidden] { display: none; }
        .vista-caja { background: #fff; border-radius: 14px; padding: 16px; max-width: 560px; width: 100%; max-height: 100%; overflow: auto; text-align: center; font-size: 13.5px; }
        .vista-caja img { width: 100%; height: auto; border: 1px solid #DDE4E4; border-radius: 6px; margin: 8px 0 12px; }
        .vista-botones { display: flex; gap: 10px; justify-content: center; }
        .vista-btn { border: 0; border-radius: 8px; padding: 9px 16px; font: inherit; font-weight: 700; cursor: pointer; background: #CEA845; color: #2E3C3D; text-decoration: none; }
        .vista-btn--sec { background: #E3E8E8; }
    </style>
    {{-- html2canvas-pro: el mismo html2canvas, mantenido, que sí entiende colores modernos (oklch, color-mix)
         como los que meten algunas extensiones del navegador; html2canvas 1.4.1 truena con ellos. --}}
    <script src="https://cdn.jsdelivr.net/npm/html2canvas-pro@1.5.12/dist/html2canvas-pro.min.js"></script>
    <script>
    (function () {
        var boton = document.getElementById('recDescargar');
        var estado = document.getElementById('recEstado');
        var hoja = document.getElementById('recImagen');
        var nombre = {!! json_encode('reconocimientos_'.$r['mes'].'_'.$r['anio'].'.png') !!};
        var art = document.getElementById('recArticulo');
        var vista = document.getElementById('recVista');
        var url = null;
        if (art) { art.addEventListener('change', function () { document.getElementById('recArt').textContent = art.value; }); }
        document.getElementById('recVistaCerrar').addEventListener('click', function () { vista.hidden = true; });

        // Si jsdelivr no responde, se intenta con html2canvas de cdnjs.
        function cargarGenerador() {
            if (typeof html2canvas !== 'undefined') { return Promise.resolve(); }
            return new Promise(function (ok, mal) {
                var s = document.createElement('script');
                s.src = 'https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js';
                s.onload = ok;
                s.onerror = function () { mal(new Error('no se pudo cargar el generador de imágenes (html2canvas)')); };
                document.head.appendChild(s);
            });
        }
        function listo() { boton.disabled = false; estado.textContent = 'Lista para descargar'; }
        function aBlob(lienzo) {
            return new Promise(function (ok) {
                if (lienzo.toBlob) { lienzo.toBlob(function (b) { ok(b); }, 'image/png'); } else { ok(null); }
            });
        }
        function descargar() {
            boton.disabled = true;
            estado.textContent = 'Generando la imagen…';
            window.scrollTo(0, 0);
            cargarGenerador().then(function () {
                return html2canvas(hoja, { scale: 1, width: 1080, height: 1100, backgroundColor: '#ffffff', useCORS: true, scrollX: 0, scrollY: 0, logging: false });
            }).then(function (lienzo) {
                return aBlob(lienzo).then(function (blob) {
                    if (url) { URL.revokeObjectURL(url); }
                    url = blob ? URL.createObjectURL(blob) : lienzo.toDataURL('image/png');
                    var a = document.getElementById('recVistaLink');
                    a.href = url;
                    a.download = nombre;
                    document.getElementById('recVistaImg').src = url;
                    vista.hidden = false;
                    try { a.click(); } catch (e) { /* queda el botón de la ventana */ }
                    estado.textContent = 'Lista: ' + nombre;
                });
            }).catch(function (e) {
                estado.textContent = 'No se pudo generar la imagen: ' + (e && e.message ? e.message : e);
                if (window.console) { console.error('Reconocimientos:', e); }
            }).then(function () { boton.disabled = false; });
        }
        boton.addEventListener('click', descargar);
        // Espera a la tipografía y a las fotos antes de permitir la descarga.
        window.addEventListener('load', function () {
            (document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve()).then(listo, listo);
        });
    })();
    </script>
</body>
</html>
