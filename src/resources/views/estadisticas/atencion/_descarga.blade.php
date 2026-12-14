{{--
    Tarjeta "Descargar el reporte" de /estadisticas/atencion (App\Support\ReporteAtencion):
    un día, un mes, un año o un rango (nunca antes de $inicio), las sedes (todas
    si no se quita ninguna) y quién contestó; PDF, Excel o imagen.
--}}
@php
    $ini = \Illuminate\Support\Carbon::parse($inicio);
    $hoyD = \Illuminate\Support\Carbon::today();
    $mesesD = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    $sedesSel = ! empty($filtros['sede']) ? [$filtros['sede']] : \App\Support\Recepcion::TODAS_LAS_SEDES;
@endphp
<style>
    .ea-dl__modos { display: inline-flex; border: 1px solid var(--tn-borde); border-radius: 10px; overflow: hidden; }
    .ea-dl__modos button { border: 0; background: #fff; padding: 7px 16px; font-size: 13px; font-weight: 700; color: var(--tn-suave); }
    .ea-dl__modos button + button { border-left: 1px solid var(--tn-borde); }
    .ea-dl__modos button.is-activo { background: var(--tn-verde); color: #fff; }
    .ea-dl__fila { display: flex; flex-wrap: wrap; gap: 12px 16px; align-items: end; margin-top: 12px; }
    .ea-dl__fila label, .ea-dl__etq { display: block; font-size: 11.5px; font-weight: 700; color: var(--tn-suave); margin-bottom: 5px; }
    .ea-dl__sedes { display: flex; flex-wrap: wrap; gap: 6px; }
    .ea-dl__sede { display: inline-flex; align-items: center; gap: 6px; padding: 5px 11px; border: 1px solid var(--tn-borde); border-radius: 999px; font-size: 12.5px; font-weight: 600; color: var(--tn-suave); cursor: pointer; background: #fff; user-select: none; }
    .ea-dl__sede input { accent-color: #496163; margin: 0; }
    .ea-dl__sede.is-activo { border-color: #496163; background: #EEF3F3; color: var(--tn-tinta); }
    .ea-dl__todas { font-size: 12px; font-weight: 700; background: none; border: 0; color: #496163; text-decoration: underline; padding: 0 4px; }
    .ea-dl__texto { margin-top: 12px; font-size: 13px; color: var(--tn-suave); }
    .ea-dl__texto b { color: var(--tn-tinta); }
    .ea-dl__error { margin-top: 8px; font-size: 12.5px; color: #9A3A22; font-weight: 700; }
    .ea-dl__fmts { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 12px; }
    .ea-dl__fmt { display: inline-flex; align-items: center; gap: 8px; padding: 9px 16px; border-radius: 10px; border: 1px solid var(--tn-borde); background: #fff; font-weight: 700; font-size: 13.5px; color: var(--tn-tinta); text-decoration: none; }
    .ea-dl__fmt i { font-size: 18px; }
    .ea-dl__fmt:hover { border-color: #496163; background: #F4F7F7; color: var(--tn-tinta); }
    .ea-dl__fmt.is-off { opacity: .45; pointer-events: none; }
    .ea-dl__fmt small { display: block; font-size: 11px; font-weight: 500; color: var(--tn-tenue); }
</style>
<div class="tn-tarjeta ea-bloque" id="eaDescarga" data-url="{{ route('estadisticas.atencion.reporte') }}" data-inicio="{{ $ini->toDateString() }}">
    <div class="ea-cabeza">
        <h4 class="ea-titulo"><i class="bi bi-download"></i> Descargar el reporte</h4>
        <span class="ea-sub">El formulario existe desde el {{ $ini->format('d/m/Y') }}: no se puede elegir antes.</span>
    </div>

    <div class="ea-dl__modos" role="tablist">
        @foreach (\App\Support\ReporteAtencion::MODOS as $k => $t)
            <button type="button" data-modo="{{ $k }}" class="{{ $k === 'mes' ? 'is-activo' : '' }}">{{ $t }}</button>
        @endforeach
    </div>

    <div class="ea-dl__fila">
        <div data-campo="dia" hidden><label for="eaDlFecha">Fecha</label>
            <input type="date" id="eaDlFecha" class="form-control" min="{{ $ini->toDateString() }}" value="{{ $hoyD->toDateString() }}"></div>
        <div data-campo="mes"><label for="eaDlMes">Mes</label>
            <input type="month" id="eaDlMes" class="form-control" min="{{ $ini->format('Y-m') }}" value="{{ $hoyD->format('Y-m') }}"></div>
        <div data-campo="anio" hidden><label for="eaDlAnio">Año</label>
            <select id="eaDlAnio" class="form-select">
                @for ($a = $hoyD->year; $a >= $ini->year; $a--)<option value="{{ $a }}">{{ $a }}</option>@endfor
            </select></div>
        <div data-campo="rango" hidden><label for="eaDlDesde">Desde</label>
            <input type="date" id="eaDlDesde" class="form-control" min="{{ $ini->toDateString() }}" value="{{ max($filtros['desde'], $ini->toDateString()) }}"></div>
        <div data-campo="rango" hidden><label for="eaDlHasta">Hasta</label>
            <input type="date" id="eaDlHasta" class="form-control" min="{{ $ini->toDateString() }}" value="{{ $filtros['hasta'] }}"></div>
        <div><label for="eaDlParte">Contestó</label>
            <select id="eaDlParte" class="form-select">
                <option value="">Ambas partes</option>
                @foreach (\App\Support\AtencionTramite::PARTES as $k => $t)<option value="{{ $k }}" @selected($filtros['parte'] === $k)>{{ $t }}</option>@endforeach
            </select></div>
    </div>

    <div class="ea-dl__fila">
        <div>
            <span class="ea-dl__etq">Sedes <button type="button" class="ea-dl__todas" id="eaDlTodas">todas</button></span>
            <div class="ea-dl__sedes">
                @foreach (\App\Support\Recepcion::TODAS_LAS_SEDES as $s)
                    <label class="ea-dl__sede"><input type="checkbox" value="{{ $s }}" @checked(in_array($s, $sedesSel, true))> {{ $s }}</label>
                @endforeach
            </div>
        </div>
    </div>

    <div class="ea-dl__texto" id="eaDlTexto"></div>
    <div class="ea-dl__error" id="eaDlError" hidden></div>

    <div class="ea-dl__fmts">
        <a class="ea-dl__fmt" data-formato="pdf" href="#"><i class="bi bi-file-earmark-pdf" style="color: #B35A47;"></i><span>PDF<small>gráfico y completo</small></span></a>
        <a class="ea-dl__fmt" data-formato="xlsx" href="#"><i class="bi bi-file-earmark-excel" style="color: #1E7B3C;"></i><span>Excel<small>todas las hojas y datos</small></span></a>
        <a class="ea-dl__fmt" data-formato="png" href="#" target="_blank" rel="noopener"><i class="bi bi-file-earmark-image" style="color: #496163;"></i><span>Imagen<small>para compartir</small></span></a>
    </div>
</div>
<script>
(function () {
    var caja = document.getElementById('eaDescarga');
    if (!caja) { return; }
    var inicio = caja.getAttribute('data-inicio');
    var meses = {!! json_encode(array_values($mesesD)) !!};
    var modo = 'mes';
    var $ = function (id) { return document.getElementById(id); };
    var sedes = caja.querySelectorAll('.ea-dl__sede input');
    var fmts = caja.querySelectorAll('.ea-dl__fmt');
    var parteTxt = { '': 'ambas partes', trabajadora: 'parte trabajadora', empleadora: 'parte empleadora' };

    function fmt(iso) { var p = iso.split('-'); return parseInt(p[2], 10) + ' ' + meses[parseInt(p[1], 10) - 1].slice(0, 3) + ' ' + p[0]; }

    function periodo() {
        if (modo === 'dia') { var f = $('eaDlFecha').value; return f ? { ok: f >= inicio, texto: 'del ' + fmt(f), q: { fecha: f } } : { ok: false }; }
        if (modo === 'mes') { var m = $('eaDlMes').value; if (!m) { return { ok: false }; } var p = m.split('-');
            return { ok: m >= inicio.slice(0, 7), texto: 'de ' + meses[parseInt(p[1], 10) - 1] + ' de ' + p[0], q: { mes: m } }; }
        if (modo === 'anio') { var a = $('eaDlAnio').value; return { ok: true, texto: 'del año ' + a, q: { anio: a } }; }
        var d = $('eaDlDesde').value, h = $('eaDlHasta').value;
        if (!d || !h) { return { ok: false }; }
        if (d < inicio) { return { ok: false, error: 'El formulario existe desde el ' + fmt(inicio) + '.' }; }
        if (d > h) { return { ok: false, error: '«Desde» no puede ser después de «Hasta».' }; }
        return { ok: true, texto: 'del ' + fmt(d) + ' al ' + fmt(h), q: { desde: d, hasta: h } };
    }

    function actualizar() {
        caja.querySelectorAll('.ea-dl__modos button').forEach(function (b) { b.classList.toggle('is-activo', b.getAttribute('data-modo') === modo); });
        caja.querySelectorAll('[data-campo]').forEach(function (c) { c.hidden = c.getAttribute('data-campo') !== modo; });
        var elegidas = [];
        sedes.forEach(function (s) { s.parentNode.classList.toggle('is-activo', s.checked); if (s.checked) { elegidas.push(s.value); } });
        var p = periodo();
        var error = p.error || (!elegidas.length ? 'Elige al menos una sede.' : (!p.ok && !p.error ? 'Elige una fecha a partir del ' + fmt(inicio) + '.' : ''));
        $('eaDlError').hidden = !error;
        $('eaDlError').textContent = error;
        var todas = elegidas.length === sedes.length;
        var textoSedes = todas ? 'todas las sedes' : (elegidas.length > 1 ? elegidas.slice(0, -1).join(', ') + ' y ' + elegidas[elegidas.length - 1] : (elegidas[0] || '—'));
        $('eaDlTexto').innerHTML = p.ok && !error ? 'Reporte <b>' + p.texto + '</b> · <b>' + textoSedes + '</b> · ' + parteTxt[$('eaDlParte').value] + ': cifras, mejores y peores evaluados con su porqué, ranking, etapas, tendencia, sedes, imparcialidad y comentarios.' : '';
        var qs = new URLSearchParams();
        qs.set('modo', modo);
        if (p.q) { Object.keys(p.q).forEach(function (k) { qs.set(k, p.q[k]); }); }
        if (!todas) { elegidas.forEach(function (s) { qs.append('sedes[]', s); }); }
        if ($('eaDlParte').value) { qs.set('parte', $('eaDlParte').value); }
        fmts.forEach(function (a) {
            var q = new URLSearchParams(qs); q.set('formato', a.getAttribute('data-formato'));
            a.href = caja.getAttribute('data-url') + '?' + q.toString();
            a.classList.toggle('is-off', !!error || !p.ok);
        });
    }

    caja.querySelectorAll('.ea-dl__modos button').forEach(function (b) { b.addEventListener('click', function () { modo = b.getAttribute('data-modo'); actualizar(); }); });
    caja.querySelectorAll('input, select').forEach(function (el) { el.addEventListener('input', actualizar); el.addEventListener('change', actualizar); });
    $('eaDlTodas').addEventListener('click', function () { sedes.forEach(function (s) { s.checked = true; }); actualizar(); });
    actualizar();
})();
</script>
