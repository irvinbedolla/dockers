@extends('layouts.app')
@section('title', 'Estadísticas de casos de excepción')
{{--
    /estadisticas/excepciones (EstadisticasController::excepciones,
    App\Support\EstadisticasExcepcion): casos del art. 685 Ter LFT por
    periodo y sede. Lo ven el Panel estadístico y Conciliación, Género e
    Igualdad.
--}}
@php
    $hoyC = \Illuminate\Support\Carbon::today();
    $periodos = [
        'Hoy'         => [$hoyC->toDateString(), $hoyC->toDateString()],
        'Esta semana' => [$hoyC->copy()->startOfWeek()->toDateString(), $hoyC->copy()->endOfWeek()->toDateString()],
        'Semana pasada' => [$hoyC->copy()->subWeek()->startOfWeek()->toDateString(), $hoyC->copy()->subWeek()->endOfWeek()->toDateString()],
        'Este mes'    => [$hoyC->copy()->startOfMonth()->toDateString(), $hoyC->copy()->endOfMonth()->toDateString()],
        'Mes pasado'  => [$hoyC->copy()->subMonthNoOverflow()->startOfMonth()->toDateString(), $hoyC->copy()->subMonthNoOverflow()->endOfMonth()->toDateString()],
        'Este año'    => [$hoyC->copy()->startOfYear()->toDateString(), $hoyC->copy()->endOfYear()->toDateString()],
        'Año pasado'  => [$hoyC->copy()->subYear()->startOfYear()->toDateString(), $hoyC->copy()->subYear()->endOfYear()->toDateString()],
    ];
    // Descarga del reporte completo (App\Support\ReporteExcepcion): el mismo periodo y sede, agrupado como se elija.
    $agruparRep = array_key_exists(request('agrupar'), \App\Support\ReporteExcepcion::AGRUPAR) ? request('agrupar') : '';
    $descargar = fn (string $formato) => route('estadisticas.excepciones.descargar', array_filter([
        'formato' => $formato, 'desde' => $filtros['desde'], 'hasta' => $filtros['hasta'], 'sede' => $filtros['sede'] ?? null, 'agrupar' => $agruparRep ?: null,
    ]));
    $agruparAuto = \App\Support\ReporteExcepcion::AGRUPAR[\App\Support\ReporteExcepcion::agruparPara($filtros['desde'], $filtros['hasta'])];
    $desde = $filtros['desde']; $hasta = $filtros['hasta'];
    $url = fn (array $c) => route('estadisticas.excepciones', array_filter(array_merge(['desde' => $desde, 'hasta' => $hasta, 'sede' => $filtros['sede'] ?? null, 'agrupar' => request('agrupar')], $c)));
    $corta = fn ($f) => \Illuminate\Support\Carbon::parse($f)->locale('es')->isoFormat('D MMM YYYY');
    $textoPeriodo = $desde === $hasta ? $corta($desde) : $corta($desde).' – '.$corta($hasta);
    $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    $hayGrafica = array_sum($tendencia['detectados']) + array_sum($tendencia['continua']) + array_sum($tendencia['canaliza']) + array_sum($tendencia['incompetente'] ?? []) + array_sum($tendencia['noExcepcion'] ?? []) > 0;
    $r = $resumen;
@endphp

@section('page_css')
    @include('turnos._estilos')
    <style>
        .ex-migas { font-size: 12.5px; color: var(--tn-tenue); text-decoration: none; display: inline-flex; align-items: center; gap: 4px; }
        .ex-migas:hover { color: var(--tn-verde); }
        .ex-filtros { display: flex; flex-wrap: wrap; align-items: end; gap: 12px 14px; }
        .ex-ayuda-f { margin: 8px 0 0; font-size: 12px; color: var(--tn-tenue); }
        .ex-descarga { display: grid; gap: 14px; }
        .ex-descarga__campos { display: flex; flex-wrap: wrap; align-items: flex-end; gap: 10px 12px; }
        .ex-descarga__campos label { display: block; font-size: 11.5px; font-weight: 700; letter-spacing: .03em; color: var(--tn-suave); margin-bottom: 4px; }
        .ex-descarga__campos .form-control { width: 150px; }
        .ex-descarga__campos .form-select { width: auto; min-width: 170px; }
        .ex-descarga__error { margin: 0; font-size: 12.5px; font-weight: 600; color: #B42318; }
        .ex-fmt.is-apagado { opacity: .45; pointer-events: none; }
        .ex-descarga__txt { display: flex; align-items: flex-start; gap: 12px; flex: 1 1 340px; min-width: 0; }
        .ex-descarga__txt b { display: block; color: var(--tn-tinta); font-size: 15px; }
        .ex-descarga__txt span:not(.ex-descarga__icono) { font-size: 12.5px; color: var(--tn-tenue); }
        .ex-descarga__icono { flex: none; width: 40px; height: 40px; border-radius: 10px; display: grid; place-items: center; background: var(--tn-fondo); color: var(--tn-verde); font-size: 19px; }
        .ex-descarga__acciones { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; margin: 0; }
        .ex-fmt { font-weight: 700; display: inline-flex; align-items: center; gap: 6px; background: #fff; border: 1px solid; }
        .btn.ex-fmt--pdf { color: #8C1D40; border-color: #E8C6D2; } .btn.ex-fmt--pdf:hover { background: #F6E4EA; color: #8C1D40; }
        .btn.ex-fmt--xlsx { color: #1E7B3C; border-color: #BFE0CA; } .btn.ex-fmt--xlsx:hover { background: #E5F3EA; color: #1E7B3C; }
        .btn.ex-fmt--png { color: #496163; border-color: #C9D5D5; } .btn.ex-fmt--png:hover { background: #EEF2F2; color: #354647; }
        @media (max-width: 576px) {
            .ex-descarga__campos > div { flex: 1 1 100%; }
            .ex-descarga__campos .form-control, .ex-descarga__campos .form-select { width: 100%; }
            .ex-descarga__acciones, .ex-fmt { width: 100%; justify-content: center; }
        }
        .ex-filtros label, .ex-etq { display: block; font-size: 11.5px; font-weight: 700; letter-spacing: .03em; color: var(--tn-suave); margin-bottom: 5px; }
        .ex-filtros .form-control, .ex-filtros .form-select { min-width: 150px; }
        .ex-atajos { display: flex; flex-wrap: wrap; gap: 6px; }
        .ex-atajo { padding: 5px 12px; border-radius: 999px; border: 1px solid var(--tn-borde); background: #fff; color: var(--tn-suave); font-size: 12.5px; font-weight: 600; text-decoration: none; white-space: nowrap; }
        .ex-atajo:hover { border-color: var(--tn-verde-claro); color: var(--tn-verde); }
        .ex-atajo.is-activo { background: var(--tn-verde); border-color: var(--tn-verde); color: #fff; }

        .ex-bloque { margin-top: 16px; }
        .ex-cabeza { display: flex; justify-content: space-between; align-items: baseline; flex-wrap: wrap; gap: 6px 12px; margin-bottom: 12px; }
        .ex-titulo { margin: 0; font-size: 16px; font-weight: 800; color: var(--tn-tinta); }
        .ex-sub { font-size: 12.5px; color: var(--tn-tenue); }

        .ex-cifras { display: grid; grid-template-columns: repeat(8, minmax(0, 1fr)); gap: 10px; }
        @media (max-width: 1400px) { .ex-cifras { grid-template-columns: repeat(4, minmax(0, 1fr)); } }
        @media (max-width: 1100px) { .ex-cifras { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
        @media (max-width: 560px)  { .ex-cifras { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
        .ex-cifra { border: 1px solid var(--tn-borde); border-radius: 10px; padding: 10px 12px; background: var(--tn-fondo); }
        .ex-cifra b { display: block; font-size: 24px; font-weight: 800; color: var(--tn-tinta); line-height: 1.1; font-variant-numeric: tabular-nums; }
        .ex-cifra span { font-size: 12px; color: var(--tn-suave); font-weight: 600; }
        .ex-cifra small { display: block; font-size: 11px; color: var(--tn-tenue); margin-top: 2px; }
        .ex-cifra--exito { background: #E9F5EE; border-color: #CBE7D6; } .ex-cifra--exito b { color: #1E7B3C; }
        .ex-cifra--canal { background: #FBEDEA; border-color: #F2D2CA; } .ex-cifra--canal b { color: #9A3A22; }
        .ex-cifra--incomp { background: #F1EFF8; border-color: #DCD6EE; } .ex-cifra--incomp b { color: #4B3F7A; }
        .ex-cifra--noexc { background: #F3F4F6; border-color: #DEE2E6; } .ex-cifra--noexc b { color: #5F6B7A; }
        .ex-cifra--pend b { color: #7A5D10; }

        .ex-grafica { position: relative; height: 280px; }
        .ex-leyenda { display: flex; flex-wrap: wrap; gap: 14px; font-size: 12.5px; color: var(--tn-suave); }
        .ex-leyenda i { display: inline-block; width: 10px; height: 10px; border-radius: 3px; margin-right: 6px; vertical-align: -1px; }
        .ex-leyenda i.is-linea { height: 2px; width: 14px; vertical-align: 3px; }
        .ex-tabla-grafica summary { font-size: 12.5px; color: var(--tn-verde); font-weight: 600; cursor: pointer; margin-top: 10px; }
        .ex-tabla-grafica .table-responsive { max-height: 260px; overflow: auto; margin-top: 8px; }

        .ex-columnas { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
        .ex-columnas--3 { grid-template-columns: repeat(3, minmax(0, 1fr)); }
        @media (max-width: 900px) { .ex-columnas, .ex-columnas--3 { grid-template-columns: 1fr; } }
        .ex-columnas > .tn-tarjeta { margin-top: 16px; }

        .ex-barras { display: flex; flex-direction: column; gap: 10px; }
        .ex-barra__fila { display: flex; justify-content: space-between; gap: 10px; font-size: 13px; color: var(--tn-tinta); margin-bottom: 4px; }
        .ex-barra__fila b { font-variant-numeric: tabular-nums; }
        .ex-barra { height: 8px; border-radius: 99px; background: #EDF1F1; overflow: hidden; }
        .ex-barra i { display: block; height: 100%; border-radius: 99px; background: #496163; }

        .ex-tabla td, .ex-tabla th { white-space: nowrap; vertical-align: middle; }
        .ex-tabla th { font-size: 12px; color: var(--tn-suave); font-weight: 700; }
        .ex-num { text-align: right; font-variant-numeric: tabular-nums; }
        .ex-vacio { padding: 18px 8px; text-align: center; color: var(--tn-tenue); font-size: 13.5px; }
    </style>
@endsection

@section('content')
    <section class="section tn">
        <div class="section-header d-flex justify-content-between align-items-end flex-wrap gap-2 mb-3">
            <div>
                @if ($esPanel)
                    <a class="ex-migas" href="{{ route('estadisticas.index') }}"><i class="bi bi-arrow-left"></i> Panel estadístico</a>
                @else
                    <a class="ex-migas" href="{{ route('excepcion') }}"><i class="bi bi-arrow-left"></i> Casos de excepción</a>
                @endif
                <h3 class="page__heading mb-0">Casos de excepción</h3>
                <span class="small" style="color: var(--tn-tenue);">Art. 685 Ter LFT · detectados, atendidos y canalizados por periodo y sede</span>
            </div>
            <a class="btn btn-outline-secondary btn-sm" href="{{ route('excepcion', array_filter(['vista' => 'citas', 'desde' => $desde, 'hasta' => $hasta, 'sede' => $filtros['sede'] ?? null])) }}"><i class="bi bi-list-ul"></i> Ver los casos</a>
        </div>

        <div class="section-body">
            @unless ($migrado)
                <div class="alert alert-warning">Falta correr la migración del formato 685 Ter (<code>php artisan migrate</code>); mientras tanto sólo se cuentan los casos detectados.</div>
            @endunless

            <form class="tn-tarjeta" method="GET" action="{{ route('estadisticas.excepciones') }}" id="exFiltros">
                <div class="ex-filtros">
                    <div>
                        <span class="ex-etq">Periodo</span>
                        <div class="ex-atajos">
                            @foreach ($periodos as $etiqueta => [$d, $h])
                                <a class="ex-atajo {{ $desde === $d && $hasta === $h ? 'is-activo' : '' }}" href="{{ $url(['desde' => $d, 'hasta' => $h]) }}">{{ $etiqueta }}</a>
                            @endforeach
                        </div>
                    </div>
                    <div><label for="exDesde">Desde</label><input type="date" id="exDesde" name="desde" class="form-control" value="{{ $desde }}"></div>
                    <div><label for="exHasta">Hasta</label><input type="date" id="exHasta" name="hasta" class="form-control" value="{{ $hasta }}"></div>
                    <div>
                        <label for="exSede">Sede</label>
                        <select id="exSede" name="sede" class="form-select ex-auto">
                            <option value="">Todas las sedes</option>
                            @foreach (\App\Support\CasosExcepcion::SEDES as $s)
                                <option value="{{ $s }}" @selected(($filtros['sede'] ?? '') === $s)>{{ $s }}</option>
                            @endforeach
                        </select>
                    </div>
                    @if (request('agrupar'))<input type="hidden" name="agrupar" value="{{ request('agrupar') }}">@endif
                    <div><button type="submit" class="btn btn-primary"><i class="bi bi-funnel"></i> Aplicar</button></div>
                </div>
                <p class="ex-ayuda-f">Para un solo día pon la misma fecha en «Desde» y «Hasta».</p>
            </form>

            {{-- Descargar el reporte completo: su propio periodo, sede y agrupación (por omisión, los de la pantalla). --}}
            <div class="tn-tarjeta ex-descarga" id="exDescarga" data-url="{{ route('estadisticas.excepciones.descargar') }}">
                <div class="ex-descarga__txt">
                    <span class="ex-descarga__icono"><i class="bi bi-file-earmark-arrow-down"></i></span>
                    <div>
                        <b>Descargar el reporte completo</b>
                        <span id="exDescargaTexto">{{ $textoPeriodo }} · {{ $filtros['sede'] ?? 'Todas las sedes' }}: cifras, gráficas, por motivo, por sede, perfil de los atendidos y la lista de casos.</span>
                    </div>
                </div>
                <div class="ex-descarga__campos">
                    <div><label for="exRepDesde">Desde</label><input type="date" id="exRepDesde" class="form-control form-control-sm" value="{{ $filtros['desde'] }}"></div>
                    <div><label for="exRepHasta">Hasta</label><input type="date" id="exRepHasta" class="form-control form-control-sm" value="{{ $filtros['hasta'] }}"></div>
                    <div>
                        <label for="exRepSede">Sede</label>
                        <select id="exRepSede" class="form-select form-select-sm">
                            <option value="">Todas las sedes</option>
                            @foreach (\App\Support\CasosExcepcion::SEDES as $s)
                                <option value="{{ $s }}" @selected(($filtros['sede'] ?? '') === $s)>{{ $s }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="exRepAgrupar">Desglose</label>
                        <select id="exRepAgrupar" class="form-select form-select-sm">
                            <option value="" id="exRepAuto">Automático ({{ mb_strtolower($agruparAuto) }})</option>
                            @foreach (\App\Support\ReporteExcepcion::AGRUPAR as $clave => $texto)
                                <option value="{{ $clave }}" @selected($agruparRep === $clave)>{{ $texto }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="ex-descarga__acciones">
                        <a class="btn btn-sm ex-fmt ex-fmt--pdf" data-formato="pdf" href="{{ $descargar('pdf') }}"><i class="bi bi-file-earmark-pdf"></i> PDF</a>
                        <a class="btn btn-sm ex-fmt ex-fmt--xlsx" data-formato="xlsx" href="{{ $descargar('xlsx') }}"><i class="bi bi-file-earmark-excel"></i> Excel</a>
                        <a class="btn btn-sm ex-fmt ex-fmt--png" data-formato="png" href="{{ $descargar('png') }}" target="_blank" rel="noopener"><i class="bi bi-image"></i> Imagen</a>
                    </div>
                </div>
                <p class="ex-descarga__error" id="exRepError" hidden>La fecha «Desde» no puede ser posterior a «Hasta».</p>
            </div>

            {{-- Cifras --}}
            <div class="tn-tarjeta ex-bloque">
                <div class="ex-cabeza">
                    <h4 class="ex-titulo">{{ $filtros['sede'] ?? 'Todas las sedes' }}</h4>
                    <span class="ex-sub">{{ $textoPeriodo }}</span>
                </div>
                <div class="ex-cifras">
                    <div class="ex-cifra" title="Citas y turnos marcados como excepción, más las solicitudes marcadas que no vienen de una de esas citas. En línea y ventanilla: los marcó recepción al agendar; en módulo: los detectó y envió el orientador o auxiliar que atendía la cita.">
                        <b>{{ number_format($r['detectados']) }}</b><span>Detectados</span>
                        <small>{{ $r['enLinea'] }} en línea · {{ $r['ventanilla'] }} ventanilla{{ $r['conEnvio'] ? ' · '.$r['modulo'].' en módulo' : '' }} · {{ $r['solicitudes'] }} solicitud</small>
                    </div>
                    <div class="ex-cifra"><b>{{ number_format($r['atendidos']) }}</b><span>Atendidos</span><small>formato terminado</small></div>
                    <div class="ex-cifra ex-cifra--exito"><b>{{ number_format($r['continua']) }}</b><span>Continúan</span><small>con la conciliación{{ $r['integral'] ? ' · '.$r['integral'].' además canalizados' : '' }}</small></div>
                    <div class="ex-cifra ex-cifra--canal"><b>{{ number_format($r['canaliza']) }}</b><span>Canalizados</span><small>{{ $pct($r['pctCanaliza']) }} de los atendidos</small></div>
                    <div class="ex-cifra ex-cifra--incomp" title="Se cerraron con «No somos competentes»: no siguen con la conciliación ni se canalizan."><b>{{ number_format($r['incompetente']) }}</b><span>No competentes</span><small>{{ $pct($r['pctIncompetente']) }} de los atendidos</small></div>
                    <div class="ex-cifra ex-cifra--noexc" title="Se cerraron con «No es caso de excepción»: siguen como cita normal (fila de hoy u otra fecha) o sólo se terminó la atención."><b>{{ number_format($r['noExcepcion']) }}</b><span>No eran excepción</span><small>reclasificados al atender</small></div>
                    <div class="ex-cifra ex-cifra--pend"><b>{{ number_format($r['porAtender']) }}</b><span>Por atender hoy</span><small>últimos 30 días</small></div>
                    <div class="ex-cifra"><b>{{ number_format($r['borradores']) }}</b><span>Borradores</span><small>formato sin terminar</small></div>
                </div>
            </div>

            {{-- Casos por motivo: el reporte mensual del departamento --}}
            @php
                $mm = $motivos;
                $verMeses = count($mm['meses']) > 1 && count($mm['meses']) <= 12;
                $maxMotivo = max(1, (int) collect($mm['filas'])->max('total'));
                $hayAntiguos = collect($mm['filas'])->contains(fn ($f) => str_ends_with($f['clave'], '_sin') || $f['clave'] === 'sin_motivo');
            @endphp
            <div class="tn-tarjeta ex-bloque" id="motivos">
                <div class="ex-cabeza">
                    <div>
                        <h4 class="ex-titulo">Casos por motivo</h4>
                        <span class="ex-sub">Casos detectados en el periodo · {{ $textoPeriodo }}{{ $verMeses ? ' · por mes' : '' }}</span>
                    </div>
                    <a class="btn btn-outline-secondary btn-sm" href="{{ route('estadisticas.excepciones.motivos', array_filter(['desde' => $desde, 'hasta' => $hasta, 'sede' => $filtros['sede'] ?? null])) }}">
                        <i class="bi bi-file-earmark-spreadsheet"></i> Descargar para Excel
                    </a>
                </div>
                @if (empty($mm['filas']))
                    <div class="ex-vacio">Sin casos en este periodo.</div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover ex-tabla mb-0">
                            <thead>
                                <tr>
                                    <th>Motivo</th>
                                    @if ($verMeses)
                                        @foreach ($mm['meses'] as $etqMes)<th class="ex-num">{{ \Illuminate\Support\Str::ucfirst($etqMes) }}</th>@endforeach
                                    @endif
                                    <th class="ex-num">Total</th>
                                    <th style="min-width: 160px">Proporción</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($mm['filas'] as $f)
                                    <tr>
                                        <td style="white-space: normal">
                                            <b style="color: var(--tn-tinta)">{{ $f['etiqueta'] }}</b>
                                            <span class="d-block" style="font-size: 11.5px; color: var(--tn-tenue)">{{ $f['grupo'] }}</span>
                                        </td>
                                        @if ($verMeses)
                                            @foreach (array_keys($mm['meses']) as $mes)<td class="ex-num">{{ $f['meses'][$mes] ?? 0 }}</td>@endforeach
                                        @endif
                                        <td class="ex-num"><b>{{ number_format($f['total']) }}</b></td>
                                        <td>
                                            <div class="d-flex align-items-center gap-2">
                                                <div class="ex-barra flex-grow-1"><i style="width: {{ round($f['total'] * 100 / $maxMotivo) }}%"></i></div>
                                                <span style="font-size: 12px; color: var(--tn-suave); min-width: 42px; text-align: right">{{ $pct($mm['total'] ? $f['total'] * 100 / $mm['total'] : null) }}</span>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <th>Total</th>
                                    @if ($verMeses)
                                        @foreach (array_keys($mm['meses']) as $mes)<th class="ex-num">{{ collect($mm['filas'])->sum(fn ($f) => $f['meses'][$mes] ?? 0) }}</th>@endforeach
                                    @endif
                                    <th class="ex-num">{{ number_format($mm['total']) }}</th>
                                    <th></th>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    @if ($hayAntiguos)
                        <p class="ex-sub mt-2 mb-0"><i class="bi bi-info-circle"></i> «Sin detalle» y «no registrado»: casos capturados antes de que el sistema guardara el motivo exacto (sólo se sabe su grupo) o solicitudes marcadas sin cita. Desde ahora cada cita guarda su motivo.</p>
                    @endif
                @endif
            </div>

            {{-- Gráfica --}}
            <div class="tn-tarjeta ex-bloque">
                <div class="ex-cabeza">
                    <div>
                        <h4 class="ex-titulo">Detectados y atendidos por {{ $tendencia['unidad'] === 'mes' ? 'mes' : 'día' }}</h4>
                        <span class="ex-sub">{{ $textoPeriodo }}</span>
                    </div>
                    <div class="ex-leyenda" aria-hidden="true">
                        <span><i style="background:#1E7B3C"></i>Continúan</span>
                        <span><i style="background:#E07A5F"></i>Canalizados</span>
                        <span><i class="is-linea" style="background:#2563A8"></i>Detectados</span>
                    </div>
                </div>
                @if ($hayGrafica)
                    <div class="ex-grafica"><canvas id="exGrafica" role="img" aria-label="Casos detectados y atendidos por {{ $tendencia['unidad'] === 'mes' ? 'mes' : 'día' }}"></canvas></div>
                    <details class="ex-tabla-grafica">
                        <summary>Ver como tabla</summary>
                        <div class="table-responsive">
                            <table class="table table-sm ex-tabla mb-0">
                                <thead><tr><th>{{ $tendencia['unidad'] === 'mes' ? 'Mes' : 'Día' }}</th><th class="ex-num">Detectados</th><th class="ex-num">Continúan</th><th class="ex-num">Canalizados</th><th class="ex-num">No competentes</th><th class="ex-num">No eran excepción</th></tr></thead>
                                <tbody>
                                    @foreach ($tendencia['etiquetas'] as $i => $e)
                                        @continue($tendencia['detectados'][$i] === null)
                                        <tr><td>{{ $e }}</td><td class="ex-num">{{ $tendencia['detectados'][$i] }}</td><td class="ex-num">{{ $tendencia['continua'][$i] }}</td><td class="ex-num">{{ $tendencia['canaliza'][$i] }}</td><td class="ex-num">{{ $tendencia['incompetente'][$i] }}</td><td class="ex-num">{{ $tendencia['noExcepcion'][$i] }}</td></tr>
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    </details>
                @else
                    <div class="ex-vacio"><i class="bi bi-bar-chart"></i> Sin casos en este periodo.</div>
                @endif
            </div>

            {{-- Instituciones y tipos --}}
            <div class="ex-columnas">
                @foreach ([['Canalizaciones por institución', 'Incluye atención integral de quien continúa', $instituciones], ['Tipo de situación', 'Un caso puede tener varios tipos', $tipos]] as [$titulo, $nota, $lista])
                    <div class="tn-tarjeta">
                        <div class="ex-cabeza"><h4 class="ex-titulo">{{ $titulo }}</h4><span class="ex-sub">{{ $nota }}</span></div>
                        @php $max = max(1, (int) $lista->max('total')); @endphp
                        @if ($lista->sum('total') === 0)
                            <div class="ex-vacio">Sin datos en este periodo.</div>
                        @else
                            <div class="ex-barras">
                                @foreach ($lista as $f)
                                    <div>
                                        <div class="ex-barra__fila"><span>{{ $f['etiqueta'] }}</span><b>{{ number_format($f['total']) }}</b></div>
                                        <div class="ex-barra"><i style="width: {{ round($f['total'] * 100 / $max) }}%"></i></div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>

            {{-- Por sede --}}
            @if ($porSede->isNotEmpty())
                <div class="tn-tarjeta ex-bloque">
                    <div class="ex-cabeza"><h4 class="ex-titulo">Por sede</h4><span class="ex-sub">{{ $textoPeriodo }}</span></div>
                    <div class="table-responsive">
                        <table class="table table-hover ex-tabla mb-0">
                            <thead><tr><th>Sede</th><th class="ex-num">Detectados</th>@if ($r['conEnvio'])<th class="ex-num" title="De los detectados, los que envió el orientador o auxiliar desde Mi módulo">En módulo</th>@endif<th class="ex-num">Atendidos</th><th class="ex-num">Continúan</th><th class="ex-num">Canalizados</th><th class="ex-num">No competentes</th><th class="ex-num">No eran excepción</th><th class="ex-num">Por atender hoy</th></tr></thead>
                            <tbody>
                                @foreach ($porSede as $f)
                                    <tr>
                                        <td><a href="{{ $url(['sede' => $f['sede']]) }}" style="color:var(--tn-tinta);font-weight:700;text-decoration:none">{{ $f['sede'] }}</a></td>
                                        <td class="ex-num">{{ number_format($f['detectados']) }}</td>
                                        @if ($r['conEnvio'])<td class="ex-num">{{ number_format($f['modulo']) }}</td>@endif
                                        <td class="ex-num">{{ number_format($f['atendidos']) }}</td>
                                        <td class="ex-num" style="color:#1E7B3C;font-weight:700">{{ number_format($f['continua']) }}</td>
                                        <td class="ex-num" style="color:#9A3A22;font-weight:700">{{ number_format($f['canaliza']) }}</td>
                                        <td class="ex-num" style="color:#4B3F7A;font-weight:700">{{ number_format($f['incompetente']) }}</td>
                                        <td class="ex-num" style="color:#5F6B7A;font-weight:700">{{ number_format($f['noExcepcion']) }}</td>
                                        <td class="ex-num">{{ number_format($f['porAtender']) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            {{-- Perfil de los casos atendidos --}}
            <div class="ex-columnas ex-columnas--3">
                @foreach ([['Género', $generos], ['Grupo vulnerable', $vulnerables], ['Frecuencia de los hechos', $frecuencias]] as [$titulo, $lista])
                    <div class="tn-tarjeta">
                        <div class="ex-cabeza"><h4 class="ex-titulo">{{ $titulo }}</h4><span class="ex-sub">casos atendidos</span></div>
                        @php $max = max(1, (int) $lista->max('total')); @endphp
                        @if ($lista->isEmpty())
                            <div class="ex-vacio">Sin datos en este periodo.</div>
                        @else
                            <div class="ex-barras">
                                @foreach ($lista as $f)
                                    <div>
                                        <div class="ex-barra__fila"><span>{{ rtrim($f['etiqueta'], '.') }}</span><b>{{ number_format($f['total']) }}</b></div>
                                        <div class="ex-barra"><i style="width: {{ round($f['total'] * 100 / $max) }}%"></i></div>
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        </div>
    </section>
@endsection

@section('scripts')
    <script>
        document.querySelectorAll('.ex-auto').forEach(function (s) { s.addEventListener('change', function () { s.form.submit(); }); });

        // Descarga del reporte: el texto y los enlaces siguen al periodo, la sede y el desglose elegidos.
        (function () {
            var caja = document.getElementById('exDescarga');
            if (!caja) { return; }
            var desde = document.getElementById('exRepDesde'), hasta = document.getElementById('exRepHasta');
            var sede = document.getElementById('exRepSede'), agrupar = document.getElementById('exRepAgrupar');
            var auto = document.getElementById('exRepAuto'), texto = document.getElementById('exDescargaTexto');
            var error = document.getElementById('exRepError'), botones = caja.querySelectorAll('[data-formato]');
            var NOMBRES = { dia: 'por día', semana: 'por semana', mes: 'por mes', anio: 'por año' };
            var fmt = new Intl.DateTimeFormat('es-MX', { day: 'numeric', month: 'short', year: 'numeric' });
            function fecha(v) { var p = v.split('-'); return new Date(+p[0], +p[1] - 1, +p[2]); }
            function corta(v) { return fmt.format(fecha(v)); }
            // La misma regla que ReporteExcepcion::agruparPara.
            function agruparPara(d, h) {
                var dias = Math.round((fecha(h) - fecha(d)) / 86400000) + 1;
                return dias <= 31 ? 'dia' : (dias <= 120 ? 'semana' : (dias <= 730 ? 'mes' : 'anio'));
            }
            function pintar() {
                var d = desde.value, h = hasta.value;
                var valido = !!d && !!h && d <= h;
                error.hidden = valido || !d || !h;
                botones.forEach(function (b) { b.classList.toggle('is-apagado', !valido); b.setAttribute('aria-disabled', String(!valido)); });
                if (!valido) { return; }
                auto.textContent = 'Automático (' + NOMBRES[agruparPara(d, h)] + ')';
                texto.textContent = (d === h ? corta(d) : corta(d) + ' – ' + corta(h)) + ' · ' + (sede.value || 'Todas las sedes') +
                    ': cifras, gráficas, por motivo, por sede, perfil de los atendidos y la lista de casos.';
                botones.forEach(function (b) {
                    var p = new URLSearchParams({ formato: b.dataset.formato, desde: d, hasta: h });
                    if (sede.value) { p.set('sede', sede.value); }
                    if (agrupar.value) { p.set('agrupar', agrupar.value); }
                    b.href = caja.dataset.url + '?' + p.toString();
                });
            }
            [desde, hasta, sede, agrupar].forEach(function (el) { el.addEventListener('input', pintar); el.addEventListener('change', pintar); });
            pintar();
        })();
    </script>
    @if ($hayGrafica)
        <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
        <script>
        (function () {
            var serie = @json($tendencia);
            var lienzo = document.getElementById('exGrafica');
            if (!lienzo || typeof Chart === 'undefined') { return; }
            new Chart(lienzo.getContext('2d'), {
                data: {
                    labels: serie.etiquetas,
                    datasets: [
                        { type: 'bar', label: 'Continúan', data: serie.continua, stack: 'a', backgroundColor: '#1E7B3C', maxBarThickness: 24, order: 2 },
                        { type: 'bar', label: 'Canalizados', data: serie.canaliza, stack: 'a', backgroundColor: '#E07A5F', borderColor: '#fff',
                          borderWidth: { bottom: 2 }, maxBarThickness: 24, order: 2 },
                        { type: 'bar', label: 'No competentes', data: serie.incompetente, stack: 'a', backgroundColor: '#7B6BB0', borderColor: '#fff',
                          borderWidth: { bottom: 2 }, maxBarThickness: 24, order: 2 },
                        { type: 'bar', label: 'No eran excepción', data: serie.noExcepcion, stack: 'a', backgroundColor: '#A7B0BA', borderColor: '#fff',
                          borderWidth: { bottom: 2 }, borderRadius: { topLeft: 4, topRight: 4 }, borderSkipped: false, maxBarThickness: 24, order: 2 },
                        { type: 'line', label: 'Detectados', data: serie.detectados, borderColor: '#2563A8', backgroundColor: '#2563A8', borderWidth: 2,
                          pointRadius: serie.etiquetas.length > 40 ? 0 : 4, pointHoverRadius: 5, pointBorderColor: '#fff', pointBorderWidth: 2,
                          cubicInterpolationMode: 'monotone', order: 1 }
                    ]
                },
                options: {
                    responsive: true, maintainAspectRatio: false,
                    interaction: { mode: 'index', intersect: false },
                    plugins: { legend: { display: false } },
                    scales: {
                        x: { stacked: true, grid: { display: false }, ticks: { color: '#5E6E6F', maxRotation: 0, autoSkip: true, autoSkipPadding: 12 } },
                        y: { stacked: true, beginAtZero: true, suggestedMax: 5, grid: { color: '#EDF1F1' }, border: { display: false }, ticks: { color: '#5E6E6F', precision: 0 } }
                    }
                }
            });
        })();
        </script>
    @endif
@endsection
