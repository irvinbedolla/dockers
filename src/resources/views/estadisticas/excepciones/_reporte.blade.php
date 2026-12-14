{{--
    Contenido del reporte de casos de excepción (App\Support\ReporteExcepcion)
    para el PDF (dompdf) y la imagen: sólo tablas e <img> con las gráficas en
    SVG, para que los dos salgan iguales. $esPdf: el logo va por ruta de
    archivo en el PDF y por URL en la imagen. $conLista: la lista de casos
    (en la imagen no, sería demasiado larga).
--}}
@php
    use App\Support\GraficaSvg;
    $r = $resumen;
    $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    $logo = $esPdf ? public_path('assets/images/logo-ccl.png') : asset('assets/images/logo-ccl.png');
@endphp
<style>
    .rx { font-family: DejaVu Sans, Arial, sans-serif; color: #2E3C3D; font-size: 9px; }
    .rx-cab { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
    .rx-cab td { vertical-align: middle; padding: 0; }
    .rx-logo { width: 62px; }
    .rx-h1 { font-size: 17px; font-weight: bold; color: #354647; }
    .rx-h2 { font-size: 11px; font-weight: bold; color: #496163; margin-top: 2px; }
    .rx-fil { font-size: 9px; color: #6B7A7B; margin-top: 2px; }
    .rx-gen { font-size: 8px; color: #8A9899; text-align: right; }
    .rx-barra { height: 4px; background: #496163; margin: 4px 0 10px; }
    .rx-barra span { display: block; width: 90px; height: 4px; background: #CEA845; }
    .rx-sec { font-size: 11px; font-weight: bold; color: #fff; background: #354647; padding: 4px 8px; margin: 12px 0 5px; }
    .rx-cifras { width: 100%; border-collapse: separate; border-spacing: 4px 0; margin: 2px -4px 0; }
    .rx-cifras td { border: 1px solid #DDE4E4; background: #F7F9F9; padding: 6px 6px; vertical-align: top; width: 12.5%; }
    .rx-cifras b { display: block; font-size: 15px; }
    .rx-cifras span { font-size: 8px; font-weight: bold; color: #5E6E6F; }
    .rx-cifras small { display: block; font-size: 7px; color: #8A9899; }
    .rx-cifras td.ok { border-color: #BFE0CA; background: #F1F8F3; }
    .rx-cifras td.ca { border-color: #EBDDB0; background: #FBF7EA; }
    .rx-t { width: 100%; border-collapse: collapse; margin-top: 4px; }
    .rx-t th { background: #496163; color: #fff; font-size: 7.5px; font-weight: bold; padding: 4px 3px; text-align: center; border: 1px solid #3A4E50; }
    .rx-t td { padding: 3px 3px; border: 1px solid #DDE4E4; text-align: center; }
    .rx-t .i { text-align: left; }
    .rx-t tr.tot td { font-weight: bold; background: #EEF2F2; }
    .rx-t.chica td { font-size: 7.5px; padding: 2px 3px; }
    .rx-graf { width: 100%; border-collapse: collapse; }
    .rx-graf td { vertical-align: top; padding: 0 4px; width: 50%; }
    .rx-graf img, .rx-img { width: 100%; }
    .rx-glo td { border: 0; padding: 2px 4px; vertical-align: top; font-size: 8px; color: #5E6E6F; }
    .rx-glo td.i { font-weight: bold; color: #2E3C3D; white-space: nowrap; }
    .rx-nota { font-size: 8px; color: #6B7A7B; margin-top: 3px; }
    .rx-salto { page-break-before: always; }
</style>
<div class="rx">
    <table class="rx-cab">
        <tr>
            <td style="width: 70px;"><img class="rx-logo" src="{{ $logo }}" alt=""></td>
            <td>
                <div class="rx-h1">{{ $titulo }} · art. 685 Ter LFT</div>
                <div class="rx-h2">Centro de Conciliación Laboral del Estado de Michoacán · {{ $periodo }}</div>
                <div class="rx-fil">{{ $filtrosTexto }}</div>
            </td>
            <td class="rx-gen">Generado el {{ $generado->format('d/m/Y H:i') }}{{ $por ? ' por '.$por : '' }}</td>
        </tr>
    </table>
    <div class="rx-barra"><span></span></div>

    <table class="rx-cifras">
        <tr>
            <td><b>{{ number_format($r['detectados']) }}</b><span>Detectados</span><small>{{ $r['enLinea'] }} en línea · {{ $r['ventanilla'] }} ventanilla{{ $r['conEnvio'] ? ' · '.$r['modulo'].' en módulo' : '' }} · {{ $r['solicitudes'] }} solicitud</small></td>
            <td><b>{{ number_format($r['atendidos']) }}</b><span>Atendidos</span><small>formato terminado</small></td>
            <td class="ok"><b>{{ number_format($r['continua']) }}</b><span>Continúan</span><small>{{ $r['integral'] ? $r['integral'].' además canalizados' : 'con la conciliación' }}</small></td>
            <td class="ca"><b>{{ number_format($r['canaliza']) }}</b><span>Canalizados</span><small>{{ $pct($r['pctCanaliza']) }} de los atendidos</small></td>
            <td><b>{{ number_format($r['incompetente']) }}</b><span>No competentes</span><small>{{ $pct($r['pctIncompetente']) }} de los atendidos</small></td>
            <td><b>{{ number_format($r['noExcepcion']) }}</b><span>No eran excepción</span><small>reclasificados</small></td>
            <td><b>{{ number_format($r['porAtender']) }}</b><span>Por atender hoy</span><small>últimos 30 días</small></td>
            <td><b>{{ number_format($r['borradores']) }}</b><span>Borradores</span><small>sin terminar</small></td>
        </tr>
    </table>

    <div class="rx-sec">Detectados y atendidos · {{ mb_strtolower($serie['texto']) }}</div>
    <img class="rx-img" src="{{ GraficaSvg::uri($graficas['serie']) }}" alt="Detectados y atendidos">

    <table class="rx-graf" style="margin-top: 6px;">
        <tr>
            <td>
                <div class="rx-sec" style="margin-top: 0;">¿Quién los detectó?</div>
                @if ($r['detectados'])
                    <img src="{{ GraficaSvg::uri($graficas['via']) }}" alt="Vía de detección">
                @else
                    <div class="rx-nota">Sin casos detectados en el periodo.</div>
                @endif
            </td>
            <td>
                <div class="rx-sec" style="margin-top: 0;">¿Cómo se resolvieron los atendidos?</div>
                @if ($r['atendidos'])
                    <img src="{{ GraficaSvg::uri($graficas['resultados']) }}" alt="Resultado de los atendidos">
                @else
                    <div class="rx-nota">Sin casos atendidos en el periodo.</div>
                @endif
            </td>
        </tr>
    </table>

    @if (! empty($graficas['sedes']))
        <div class="rx-sec {{ $esPdf ? 'rx-salto' : '' }}">Por sede</div>
        <img class="rx-img" src="{{ GraficaSvg::uri($graficas['sedes']) }}" alt="Por sede">
        <table class="rx-t">
            <tr><th class="i">Sede</th><th>Detectados</th><th>En módulo</th><th>Atendidos</th><th>Continúan</th><th>Canalizados</th><th>No competentes</th><th>No eran excepción</th><th>Por atender hoy</th></tr>
            @php $cols = ['detectados', 'modulo', 'atendidos', 'continua', 'canaliza', 'incompetente', 'noExcepcion', 'porAtender']; @endphp
            @foreach ($porSede as $s)
                <tr><td class="i">{{ $s['sede'] }}</td>@foreach ($cols as $k)<td>{{ number_format($s[$k]) }}</td>@endforeach</tr>
            @endforeach
            <tr class="tot"><td class="i">Total</td>@foreach ($cols as $k)<td>{{ number_format($porSede->sum($k)) }}</td>@endforeach</tr>
        </table>
    @endif

    <div class="rx-sec {{ $esPdf && empty($graficas['sedes']) ? 'rx-salto' : '' }}">{{ $serie['texto'] }}</div>
    <table class="rx-t">
        <tr><th class="i">{{ $serie['unidad'] }}</th><th>Detectados</th><th>Atendidos</th><th>Continúan</th><th>Canalizados</th><th>No competentes</th><th>No eran excepción</th></tr>
        @foreach ($serie['filas'] as $s)
            <tr><td class="i">{{ $s['etiqueta'] }}</td><td>{{ $s['detectados'] }}</td><td>{{ $s['atendidos'] }}</td><td>{{ $s['continua'] }}</td><td>{{ $s['canaliza'] }}</td><td>{{ $s['incompetente'] }}</td><td>{{ $s['no_excepcion'] }}</td></tr>
        @endforeach
        <tr class="tot"><td class="i">Total</td>
            @foreach (['detectados', 'atendidos', 'continua', 'canaliza', 'incompetente', 'no_excepcion'] as $k)<td>{{ array_sum(array_column($serie['filas'], $k)) }}</td>@endforeach
        </tr>
    </table>

    <div class="rx-sec">Casos detectados por motivo</div>
    @if (empty($motivos['filas']))
        <div class="rx-nota">Sin casos en el periodo.</div>
    @else
        @php $mesesM = count($motivos['meses']) <= 12 ? $motivos['meses'] : []; @endphp
        <table class="rx-t">
            <tr><th class="i">Motivo</th><th class="i">Grupo</th>@foreach ($mesesM as $m)<th>{{ $m }}</th>@endforeach<th>Total</th></tr>
            @foreach ($motivos['filas'] as $m)
                <tr><td class="i">{{ $m['etiqueta'] }}</td><td class="i">{{ $m['grupo'] }}</td>@foreach (array_keys($mesesM) as $k)<td>{{ $m['meses'][$k] ?? 0 }}</td>@endforeach<td><b>{{ $m['total'] }}</b></td></tr>
            @endforeach
            <tr class="tot"><td class="i">Total</td><td></td>@foreach (array_keys($mesesM) as $k)<td>{{ array_sum(array_map(fn ($m) => $m['meses'][$k] ?? 0, $motivos['filas'])) }}</td>@endforeach<td>{{ $motivos['total'] }}</td></tr>
        </table>
        @if (count($motivos['meses']) > 12)
            <div class="rx-nota">El desglose por mes de más de 12 meses va en el Excel.</div>
        @endif
    @endif

    <div class="rx-sec">Perfil de los casos atendidos</div>
    <table class="rx-graf">
        @foreach (array_chunk($perfil, 2, true) as $par)
            <tr>
                @foreach ($par as $nombre => $bloque)
                    <td>
                        <table class="rx-t" style="margin-bottom: 8px;">
                            <tr><th class="i">{{ $nombre }}</th><th style="width: 60px;">Casos</th></tr>
                            @forelse ($bloque['filas'] as $p)
                                <tr><td class="i">{{ $p['etiqueta'] }}</td><td>{{ $p['total'] }}</td></tr>
                            @empty
                                <tr><td class="i" colspan="2">Sin casos atendidos.</td></tr>
                            @endforelse
                        </table>
                        <div class="rx-nota" style="margin: -6px 0 8px;">{{ $bloque['nota'] }}.</div>
                    </td>
                @endforeach
                @if (count($par) === 1)<td></td>@endif
            </tr>
        @endforeach
    </table>

    @if ($conLista)
        <div class="rx-sec rx-salto">Lista de casos detectados ({{ count($casos) }})</div>
        @if ($casos->isEmpty())
            <div class="rx-nota">Sin casos en el periodo.</div>
        @else
            <table class="rx-t chica">
                <tr><th class="i">Folio / NUE</th><th>Fecha</th><th>Sede</th><th>Trámite</th><th>Detectado</th><th class="i">Motivo</th><th>Formato</th><th>Resultado</th><th class="i">Canalizado a</th><th class="i">Atendió</th></tr>
                @foreach ($casos as $c)
                    <tr><td class="i">{{ $c['folio'] }}</td><td>{{ \Illuminate\Support\Carbon::parse($c['fecha'])->format('d/m/Y') }}</td><td>{{ $c['sede'] }}</td><td>{{ $c['tramite'] }}</td><td>{{ $c['via'] }}</td><td class="i">{{ $c['motivo'] }}</td><td>{{ $c['formato'] }}</td><td>{{ $c['resultado'] }}</td><td class="i">{{ $c['instituciones'] }}</td><td class="i">{{ $c['atendio'] }}</td></tr>
                @endforeach
            </table>
            <div class="rx-nota">Sin nombres ni datos de contacto: cada caso se identifica por su folio o NUE. El Excel trae además tipo de situación, género, edad, grupo prioritario y frecuencia.</div>
        @endif
    @endif

    <div class="rx-sec">Qué cuenta cada cifra</div>
    <table class="rx-glo">
        @foreach ($glosario as $termino => $texto)
            <tr><td class="i">{{ $termino }}</td><td>{{ $texto }}</td></tr>
        @endforeach
    </table>
</div>
