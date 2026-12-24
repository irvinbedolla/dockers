@extends('layouts.app')
@section('title', 'Cifras a la medida')

{{--
    /estadisticas/cifras (EstadisticasCifrasController, App\Support\CifrasMedida):
    se eligen el periodo (desde el inicio, año, mes o rango), la delegación y
    las cifras; se ven aquí y se descargan en imagen (PNG) o PDF.
--}}

@php
    use App\Support\CifrasMedida as CM;
    $hoyC = \Illuminate\Support\Carbon::today();
    $inicioH = CM::inicioHistorico();
    $q = request()->query();
@endphp

@section('page_css')
    @include('turnos._estilos')
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <style>
        .cf-migas { font-size: 12.5px; color: var(--tn-tenue); text-decoration: none; display: inline-flex; align-items: center; gap: 4px; }
        .cf-form { display: grid; gap: 16px; }
        .cf-fila { display: flex; flex-wrap: wrap; gap: 12px 16px; align-items: end; }
        .cf-etq { display: block; font-size: 11.5px; font-weight: 700; color: var(--tn-suave); margin-bottom: 5px; }
        .cf-modos { display: inline-flex; border: 1px solid var(--tn-borde); border-radius: 10px; overflow: hidden; }
        .cf-modos label { margin: 0; }
        .cf-modos input { display: none; }
        .cf-modos span { display: block; padding: 7px 16px; font-size: 13px; font-weight: 700; color: var(--tn-suave); background: #fff; cursor: pointer; border-left: 1px solid var(--tn-borde); }
        .cf-modos label:first-child span { border-left: 0; }
        .cf-modos input:checked + span { background: var(--tn-verde); color: #fff; }
        .cf-metricas { display: grid; grid-template-columns: repeat(auto-fill, minmax(230px, 1fr)); gap: 8px; }
        .cf-metrica { display: flex; align-items: center; gap: 8px; padding: 8px 12px; border: 1px solid var(--tn-borde); border-radius: 10px; font-size: 13px; font-weight: 600; color: var(--tn-suave); cursor: pointer; margin: 0; background: #fff; }
        .cf-metrica input { accent-color: #496163; margin: 0; }
        .cf-metrica i { color: #496163; }
        .cf-metrica.is-activo { border-color: #496163; background: #EEF3F3; color: var(--tn-tinta); }
        .cf-acciones { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
        .cf-btn-oro { background: #CEA845; border-color: #CEA845; color: #2E3C3D; font-weight: 800; }
        .cf-btn-oro:hover { background: #C39B33; color: #2E3C3D; }
        .cf-vista { overflow-x: auto; padding: 4px; }
        .cf-vista .cf-img { margin: 0 auto; box-shadow: 0 4px 18px rgba(0,0,0,.08); }
        .cf-aviso { border-radius: 10px; padding: 10px 14px; background: #FBF4E1; color: #6B5310; font-size: 13px; margin-bottom: 8px; }
        .cf-tabla th { font-size: 11.5px; color: var(--tn-suave); }
        .cf-tabla td, .cf-tabla th { white-space: nowrap; }
        .cf-num { text-align: right; font-variant-numeric: tabular-nums; }
        .cf-estado { font-size: 13px; color: var(--tn-tenue); }
    </style>
@endsection

@section('content')
<section class="section tn">
    <div class="section-header d-flex justify-content-between align-items-end flex-wrap gap-2 mb-3">
        <div>
            <a class="cf-migas" href="{{ route('estadisticas.index') }}"><i class="bi bi-arrow-left"></i> Panel estadístico</a>
            <h3 class="page__heading mb-0">Cifras a la medida</h3>
            <span class="small" style="color: var(--tn-tenue);">Elige el periodo, la delegación y las cifras; descárgalas en imagen o PDF</span>
        </div>
    </div>

    <div class="section-body">
        <form class="tn-tarjeta cf-form" method="GET" action="{{ route('estadisticas.cifras') }}" id="cfForm">
            <div class="cf-fila">
                <div>
                    <span class="cf-etq">Periodo</span>
                    <div class="cf-modos">
                        @foreach (CM::MODOS as $k => $t)
                            <label><input type="radio" name="modo" value="{{ $k }}" @checked($f['modo'] === $k)><span>{{ $t }}</span></label>
                        @endforeach
                    </div>
                </div>
                <div data-modo="anio"><label class="cf-etq" for="cfAnio">Año</label>
                    <select id="cfAnio" name="anio" class="form-select">
                        @for ($a = $hoyC->year; $a >= $inicioH->year; $a--)<option value="{{ $a }}" @selected((int) $f['anio'] === $a)>{{ $a }}</option>@endfor
                    </select></div>
                <div data-modo="mes"><label class="cf-etq" for="cfMes">Mes</label>
                    <input type="month" id="cfMes" name="mes" class="form-control" min="{{ $inicioH->format('Y-m') }}" max="{{ $hoyC->format('Y-m') }}" value="{{ $f['mes'] }}"></div>
                <div data-modo="rango"><label class="cf-etq" for="cfDesde">Desde</label>
                    <input type="date" id="cfDesde" name="desde" class="form-control" min="{{ $inicioH->toDateString() }}" value="{{ $f['modo'] === 'rango' ? $f['desde'] : $hoyC->copy()->startOfYear()->toDateString() }}"></div>
                <div data-modo="rango"><label class="cf-etq" for="cfHasta">Hasta</label>
                    <input type="date" id="cfHasta" name="hasta" class="form-control" min="{{ $inicioH->toDateString() }}" value="{{ $f['modo'] === 'rango' ? $f['hasta'] : $hoyC->toDateString() }}"></div>
                <div data-modo="inicio" class="cf-estado" style="padding-bottom: 8px;">Del {{ $inicioH->format('d/m/Y') }} a hoy: histórico del Centro + SICONCILIO desde el {{ $corte->format('d/m/Y') }}.</div>
                <div><label class="cf-etq" for="cfSede">Delegación</label>
                    <select id="cfSede" name="sede" class="form-select">
                        <option value="">Todas las sedes</option>
                        @foreach (CM::SEDES as $s => $o)<option value="{{ $s }}" @selected($f['sede'] === $s)>{{ $s }} (con {{ $o }})</option>@endforeach
                    </select></div>
            </div>
            <div>
                <span class="cf-etq">Cifras que se incluyen</span>
                <div class="cf-metricas">
                    @foreach (CM::METRICAS as $k => [$t, $ico])
                        <label class="cf-metrica {{ in_array($k, $f['metricas'], true) ? 'is-activo' : '' }}" title="{{ CM::COMO[$k] }}">
                            <input type="checkbox" name="m[]" value="{{ $k }}" @checked(in_array($k, $f['metricas'], true))><i class="bi {{ $ico }}"></i>{{ $t }}
                        </label>
                    @endforeach
                </div>
            </div>
            <div class="cf-fila">
                <div style="flex: 1; min-width: 260px;"><label class="cf-etq" for="cfTitulo">Título de la imagen (opcional)</label>
                    <input type="text" id="cfTitulo" name="titulo" class="form-control" maxlength="80" value="{{ $f['titulo'] }}" placeholder="{{ $titulo }}"></div>
                <div><button type="submit" class="btn btn-primary"><i class="bi bi-arrow-repeat"></i> Ver cifras</button></div>
            </div>
        </form>

        <div class="tn-tarjeta mt-3">
            <div class="cf-acciones mb-3">
                <button type="button" class="btn cf-btn-oro" id="cfDescargar" disabled><i class="bi bi-image"></i> Descargar imagen (PNG)</button>
                <a class="btn btn-outline-secondary" href="{{ route('estadisticas.cifras.pdf', $q) }}"><i class="bi bi-file-earmark-pdf"></i> Descargar PDF</a>
                <span class="cf-estado" id="cfEstado">Preparando…</span>
            </div>
            @foreach ($avisos as $a)<div class="cf-aviso"><i class="bi bi-info-circle"></i> {{ $a }}</div>@endforeach
            <div class="cf-vista">@include('estadisticas.cifras._imagen')</div>
        </div>

        <div class="tn-tarjeta mt-3">
            <h4 style="font-size:16px;font-weight:800;margin:0 0 4px;">¿De dónde sale cada cifra?</h4>
            <p class="cf-estado mb-2">Lo anterior al {{ $corte->format('d/m/Y') }} es el histórico del Centro (cifras reales de antes del sistema, en Datos de referencia); desde esa fecha cuenta el SICONCILIO.</p>
            <div class="table-responsive">
                <table class="table cf-tabla mb-0">
                    <thead><tr><th>Parte del periodo</th><th>Fuente</th>@foreach ($metricas as $k)<th class="cf-num">{{ CM::METRICAS[$k][0] }}</th>@endforeach</tr></thead>
                    <tbody>
                        @foreach ($partes as $p)
                            @php $c = $p['cifras'] + ['efectividad' => null]; @endphp
                            <tr><td>{{ $p['desde']->format('d/m/Y') }} al {{ $p['hasta']->format('d/m/Y') }}</td><td>{{ $p['fuente'] }}</td>
                                @foreach ($metricas as $k)<td class="cf-num">{{ $k === 'efectividad' ? '' : CM::formato($c[$k], $k) }}</td>@endforeach</tr>
                        @endforeach
                        <tr style="font-weight:800;background:#EEF2F2"><td colspan="2">Total</td>@foreach ($metricas as $k)<td class="cf-num">{{ CM::formato($total[$k], $k) }}</td>@endforeach</tr>
                    </tbody>
                </table>
            </div>
            <dl class="mt-3 mb-0" style="font-size:13px;">
                @foreach ($metricas as $k)<dt>{{ CM::METRICAS[$k][0] }}</dt><dd style="color:var(--tn-suave)">{{ CM::COMO[$k] }}</dd>@endforeach
            </dl>
        </div>
    </div>
</section>
@endsection

@section('scripts')
    <script src="https://cdn.jsdelivr.net/npm/html2canvas-pro@1.5.12/dist/html2canvas-pro.min.js"></script>
    <script>
    (function () {
        var form = document.getElementById('cfForm');
        function modo() { var r = form.querySelector('input[name=modo]:checked'); return r ? r.value : 'anio'; }
        function mostrar() {
            form.querySelectorAll('[data-modo]').forEach(function (el) {
                var ver = el.getAttribute('data-modo') === modo();
                el.hidden = !ver;
                el.querySelectorAll('input, select').forEach(function (i) { i.disabled = !ver; });
            });
        }
        form.querySelectorAll('input[name=modo]').forEach(function (r) { r.addEventListener('change', mostrar); });
        form.querySelectorAll('.cf-metrica input').forEach(function (c) {
            c.addEventListener('change', function () { c.parentNode.classList.toggle('is-activo', c.checked); });
        });
        mostrar();

        var boton = document.getElementById('cfDescargar');
        var estado = document.getElementById('cfEstado');
        var nombre = {!! json_encode($archivo.'.png') !!};
        function listo() { boton.disabled = false; estado.textContent = 'Lista para descargar'; }
        boton.addEventListener('click', function () {
            if (typeof html2canvas === 'undefined') { estado.textContent = 'No se pudo cargar el generador de imágenes.'; return; }
            boton.disabled = true;
            estado.textContent = 'Generando la imagen…';
            var hoja = document.getElementById('cfImagen');
            html2canvas(hoja, { scale: 1, width: 1080, height: hoja.offsetHeight, backgroundColor: '#ffffff', useCORS: true, scrollX: 0, scrollY: 0, logging: false }).then(function (lienzo) {
                lienzo.toBlob(function (blob) {
                    var a = document.createElement('a');
                    a.href = URL.createObjectURL(blob);
                    a.download = nombre;
                    document.body.appendChild(a);
                    a.click();
                    setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1500);
                    estado.textContent = 'Listo: ' + nombre;
                    boton.disabled = false;
                }, 'image/png');
            }).catch(function (e) {
                estado.textContent = 'No se pudo generar la imagen: ' + (e && e.message ? e.message : e);
                boton.disabled = false;
            });
        });
        window.addEventListener('load', function () {
            (document.fonts && document.fonts.ready ? document.fonts.ready : Promise.resolve()).then(listo, listo);
        });
    })();
    </script>
@endsection
