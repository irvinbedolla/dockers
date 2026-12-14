{{--
    Hojas del Excel de casos de excepción (App\Exports\CasosExcepcionExport).
    $hoja: resumen, periodo, motivos, sedes, perfil o casos. Las tablas
    empiezan en la fila 6 (la exportación fija el encabezado ahí).
--}}
@php
    $th = 'background-color: #496163; color: #ffffff; font-weight: bold; text-align: center; border: 1px solid #3A4E50;';
    $td = 'border: 1px solid #D5DDDD; text-align: center;';
    $izq = ' text-align: left;';
    $tot = ' font-weight: bold; background-color: #EEF2F2;';
    $r = $resumen;
    $pct = fn ($v) => $v === null ? '' : $v;
    $titulos = ['resumen' => 'Resumen', 'periodo' => 'Detectados y atendidos · '.mb_strtolower($serie['texto']), 'motivos' => 'Casos detectados por motivo', 'sedes' => 'Por sede', 'perfil' => 'Perfil de los casos atendidos', 'casos' => 'Lista de casos detectados ('.count($casos).')'];
    $ancho = 12;
@endphp
<table>
    <tr><td colspan="{{ $ancho }}" style="font-size: 16px; font-weight: bold; color: #354647; height: 28px;">{{ $titulo }} (art. 685 Ter LFT) · Centro de Conciliación Laboral del Estado de Michoacán</td></tr>
    <tr><td colspan="{{ $ancho }}" style="font-size: 12px; font-weight: bold; color: #496163;">{{ $titulos[$hoja] }} · {{ $periodo }}</td></tr>
    <tr><td colspan="{{ $ancho }}" style="color: #5F6B6C;">{{ $filtrosTexto }}</td></tr>
    <tr><td colspan="{{ $ancho }}" style="color: #8A9899;">Generado el {{ $generado->format('d/m/Y H:i') }}{{ $por ? ' por '.$por : '' }}.</td></tr>
    <tr><td colspan="{{ $ancho }}"></td></tr>

    @if ($hoja === 'resumen')
        <tr><th width="46" style="{{ $th }}{{ $izq }}">Cifra</th><th width="14" style="{{ $th }}">Casos</th><th width="16" style="{{ $th }}">% de atendidos</th></tr>
        <tr style="{{ $tot }}"><td style="{{ $td }}{{ $izq }}{{ $tot }}">Detectados</td><td style="{{ $td }}{{ $tot }}">{{ $r['detectados'] }}</td><td style="{{ $td }}{{ $tot }}"></td></tr>
        <tr><td style="{{ $td }}{{ $izq }}">   En línea (recepción al agendar)</td><td style="{{ $td }}">{{ $r['enLinea'] }}</td><td style="{{ $td }}"></td></tr>
        <tr><td style="{{ $td }}{{ $izq }}">   Ventanilla (recepción al agendar)</td><td style="{{ $td }}">{{ $r['ventanilla'] }}</td><td style="{{ $td }}"></td></tr>
        @if ($r['conEnvio'])
            <tr><td style="{{ $td }}{{ $izq }}">   En módulo (orientador o auxiliar)</td><td style="{{ $td }}">{{ $r['modulo'] }}</td><td style="{{ $td }}"></td></tr>
        @endif
        <tr><td style="{{ $td }}{{ $izq }}">   Solicitudes marcadas</td><td style="{{ $td }}">{{ $r['solicitudes'] }}</td><td style="{{ $td }}"></td></tr>
        <tr style="{{ $tot }}"><td style="{{ $td }}{{ $izq }}{{ $tot }}">Atendidos (formato terminado)</td><td style="{{ $td }}{{ $tot }}">{{ $r['atendidos'] }}</td><td style="{{ $td }}{{ $tot }}">{{ $r['atendidos'] ? 100 : '' }}</td></tr>
        <tr><td style="{{ $td }}{{ $izq }}">   Continúan con la conciliación</td><td style="{{ $td }}">{{ $r['continua'] }}</td><td style="{{ $td }}">{{ $r['atendidos'] ? round($r['continua'] * 100 / $r['atendidos'], 1) : '' }}</td></tr>
        <tr><td style="{{ $td }}{{ $izq }}">      … y además canalizados (atención integral)</td><td style="{{ $td }}">{{ $r['integral'] }}</td><td style="{{ $td }}"></td></tr>
        <tr><td style="{{ $td }}{{ $izq }}">   Canalizados</td><td style="{{ $td }}">{{ $r['canaliza'] }}</td><td style="{{ $td }}">{{ $pct($r['pctCanaliza']) }}</td></tr>
        <tr><td style="{{ $td }}{{ $izq }}">   No competentes</td><td style="{{ $td }}">{{ $r['incompetente'] }}</td><td style="{{ $td }}">{{ $pct($r['pctIncompetente']) }}</td></tr>
        <tr><td style="{{ $td }}{{ $izq }}">   No eran excepción</td><td style="{{ $td }}">{{ $r['noExcepcion'] }}</td><td style="{{ $td }}">{{ $r['atendidos'] ? round($r['noExcepcion'] * 100 / $r['atendidos'], 1) : '' }}</td></tr>
        <tr><td style="{{ $td }}{{ $izq }}">Por atender hoy (últimos 30 días)</td><td style="{{ $td }}">{{ $r['porAtender'] }}</td><td style="{{ $td }}"></td></tr>
        <tr><td style="{{ $td }}{{ $izq }}">Borradores (formato sin terminar)</td><td style="{{ $td }}">{{ $r['borradores'] }}</td><td style="{{ $td }}"></td></tr>
        <tr><td colspan="3"></td></tr>
        <tr><th style="{{ $th }}{{ $izq }}">Qué cuenta cada cifra</th><th colspan="5" style="{{ $th }}{{ $izq }}"></th></tr>
        @foreach ($glosario as $termino => $texto)
            <tr><td style="{{ $td }}{{ $izq }} font-weight: bold;">{{ $termino }}</td><td colspan="5" style="{{ $td }}{{ $izq }}">{{ $texto }}</td></tr>
        @endforeach

    @elseif ($hoja === 'periodo')
        <tr>
            <th width="30" style="{{ $th }}{{ $izq }}">{{ $serie['unidad'] }}</th>
            <th width="13" style="{{ $th }}">Detectados</th><th width="13" style="{{ $th }}">Atendidos</th>
            <th width="13" style="{{ $th }}">Continúan</th><th width="13" style="{{ $th }}">Canalizados</th>
            <th width="14" style="{{ $th }}">No competentes</th><th width="14" style="{{ $th }}">No eran excepción</th>
        </tr>
        @foreach ($serie['filas'] as $s)
            <tr>
                <td style="{{ $td }}{{ $izq }}">{{ $s['etiqueta'] }}</td>
                <td style="{{ $td }}">{{ $s['detectados'] }}</td><td style="{{ $td }}">{{ $s['atendidos'] }}</td>
                <td style="{{ $td }}">{{ $s['continua'] }}</td><td style="{{ $td }}">{{ $s['canaliza'] }}</td>
                <td style="{{ $td }}">{{ $s['incompetente'] }}</td><td style="{{ $td }}">{{ $s['no_excepcion'] }}</td>
            </tr>
        @endforeach
        <tr style="{{ $tot }}">
            <td style="{{ $td }}{{ $izq }}{{ $tot }}">Total</td>
            @foreach (['detectados', 'atendidos', 'continua', 'canaliza', 'incompetente', 'no_excepcion'] as $k)
                <td style="{{ $td }}{{ $tot }}">{{ array_sum(array_column($serie['filas'], $k)) }}</td>
            @endforeach
        </tr>

    @elseif ($hoja === 'motivos')
        <tr>
            <th width="42" style="{{ $th }}{{ $izq }}">Motivo</th><th width="34" style="{{ $th }}{{ $izq }}">Grupo</th>
            @foreach ($motivos['meses'] as $mes)<th width="11" style="{{ $th }}">{{ $mes }}</th>@endforeach
            <th width="10" style="{{ $th }}">Total</th>
        </tr>
        @foreach ($motivos['filas'] as $m)
            <tr>
                <td style="{{ $td }}{{ $izq }}">{{ $m['etiqueta'] }}</td><td style="{{ $td }}{{ $izq }}">{{ $m['grupo'] }}</td>
                @foreach (array_keys($motivos['meses']) as $mes)<td style="{{ $td }}">{{ $m['meses'][$mes] ?? 0 }}</td>@endforeach
                <td style="{{ $td }} font-weight: bold;">{{ $m['total'] }}</td>
            </tr>
        @endforeach
        <tr style="{{ $tot }}">
            <td style="{{ $td }}{{ $izq }}{{ $tot }}">Total</td><td style="{{ $td }}{{ $tot }}"></td>
            @foreach (array_keys($motivos['meses']) as $mes)<td style="{{ $td }}{{ $tot }}">{{ array_sum(array_map(fn ($m) => $m['meses'][$mes] ?? 0, $motivos['filas'])) }}</td>@endforeach
            <td style="{{ $td }}{{ $tot }}">{{ $motivos['total'] }}</td>
        </tr>

    @elseif ($hoja === 'sedes')
        <tr>
            <th width="22" style="{{ $th }}{{ $izq }}">Sede</th><th width="13" style="{{ $th }}">Detectados</th><th width="13" style="{{ $th }}">En módulo</th>
            <th width="13" style="{{ $th }}">Atendidos</th><th width="13" style="{{ $th }}">Continúan</th><th width="13" style="{{ $th }}">Canalizados</th>
            <th width="14" style="{{ $th }}">No competentes</th><th width="14" style="{{ $th }}">No eran excepción</th><th width="13" style="{{ $th }}">Por atender hoy</th>
        </tr>
        @php $cols = ['detectados', 'modulo', 'atendidos', 'continua', 'canaliza', 'incompetente', 'noExcepcion', 'porAtender']; @endphp
        @foreach ($porSede as $s)
            <tr><td style="{{ $td }}{{ $izq }}">{{ $s['sede'] }}</td>@foreach ($cols as $k)<td style="{{ $td }}">{{ $s[$k] }}</td>@endforeach</tr>
        @endforeach
        <tr style="{{ $tot }}"><td style="{{ $td }}{{ $izq }}{{ $tot }}">Total</td>@foreach ($cols as $k)<td style="{{ $td }}{{ $tot }}">{{ $porSede->sum($k) }}</td>@endforeach</tr>

    @elseif ($hoja === 'perfil')
        @foreach ($perfil as $nombre => $bloque)
            <tr><th width="46" style="{{ $th }}{{ $izq }}">{{ $nombre }}</th><th width="14" style="{{ $th }}">Casos</th><th width="30" style="{{ $th }}{{ $izq }}">{{ $bloque['nota'] }}</th></tr>
            @forelse ($bloque['filas'] as $p)
                <tr><td style="{{ $td }}{{ $izq }}">{{ $p['etiqueta'] }}</td><td style="{{ $td }}">{{ $p['total'] }}</td><td style="{{ $td }}"></td></tr>
            @empty
                <tr><td style="{{ $td }}{{ $izq }}" colspan="3">Sin casos atendidos en el periodo.</td></tr>
            @endforelse
            <tr><td colspan="3"></td></tr>
        @endforeach

    @else
        <tr>
            <th width="16" style="{{ $th }}{{ $izq }}">Folio / NUE</th><th width="11" style="{{ $th }}">Origen</th><th width="12" style="{{ $th }}">Fecha</th><th width="8" style="{{ $th }}">Hora</th>
            <th width="16" style="{{ $th }}">Sede</th><th width="14" style="{{ $th }}">Trámite</th><th width="13" style="{{ $th }}">Detectado</th><th width="36" style="{{ $th }}{{ $izq }}">Motivo</th>
            <th width="12" style="{{ $th }}">Estatus de la cita</th><th width="13" style="{{ $th }}">Formato</th><th width="12" style="{{ $th }}">Fecha de atención</th><th width="24" style="{{ $th }}">Resultado</th>
            <th width="34" style="{{ $th }}{{ $izq }}">Tipo de situación</th><th width="34" style="{{ $th }}{{ $izq }}">Canalizado a</th><th width="12" style="{{ $th }}">Género</th><th width="8" style="{{ $th }}">Edad</th>
            <th width="20" style="{{ $th }}">Grupo prioritario</th><th width="16" style="{{ $th }}">Frecuencia</th><th width="26" style="{{ $th }}{{ $izq }}">Atendió</th>
        </tr>
        @foreach ($casos as $c)
            <tr>
                <td style="{{ $td }}{{ $izq }}">{{ $c['folio'] }}</td><td style="{{ $td }}">{{ $c['origen'] }}</td><td style="{{ $td }}">{{ $c['fecha'] }}</td><td style="{{ $td }}">{{ $c['hora'] }}</td>
                <td style="{{ $td }}">{{ $c['sede'] }}</td><td style="{{ $td }}">{{ $c['tramite'] }}</td><td style="{{ $td }}">{{ $c['via'] }}</td><td style="{{ $td }}{{ $izq }}">{{ $c['motivo'] }}</td>
                <td style="{{ $td }}">{{ $c['estatus'] }}</td><td style="{{ $td }}">{{ $c['formato'] }}</td><td style="{{ $td }}">{{ $c['atencion'] }}</td><td style="{{ $td }}">{{ $c['resultado'] }}</td>
                <td style="{{ $td }}{{ $izq }}">{{ $c['tipos'] }}</td><td style="{{ $td }}{{ $izq }}">{{ $c['instituciones'] }}</td><td style="{{ $td }}">{{ $c['genero'] }}</td><td style="{{ $td }}">{{ $c['edad'] }}</td>
                <td style="{{ $td }}">{{ $c['vulnerable'] }}</td><td style="{{ $td }}">{{ $c['frecuencia'] }}</td><td style="{{ $td }}{{ $izq }}">{{ $c['atendio'] }}</td>
            </tr>
        @endforeach
    @endif
</table>
