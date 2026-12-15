{{--
    /estadisticas/turnos a fondo (App\Support\EstadisticasTurnosDetalle): promedios,
    días y horas, anticipación, de dónde vienen, género, edad, grupos
    prioritarios, puntualidad, quién atendió, quién agendó en ventanilla, casos
    de excepción por motivo y proyección del año siguiente. Gráficas con
    Chart.js (las mismas que ya usa la página).
--}}
@php
    $pctD = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    $numD = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.');
    $pr = $det['promedios'];
    $an = $pr['anio'];
    $py = $det['proyeccion'];
    $graficas = [];
    $verde = '#496163'; $oro = '#CEA845'; $claro = '#8FA7A5'; $rojo = '#B35A47'; $okc = '#3F8F5E';
    $topDia = collect($det['dias'])->sortByDesc('promedio')->first();
    $topHora = collect($det['horas'])->sortByDesc('citas')->first();
    $graficas['etDias'] = ['tipo' => 'bar', 'etiquetas' => array_column($det['dias'], 'etiqueta'), 'series' => [
        ['label' => 'Citas en promedio', 'data' => array_column($det['dias'], 'promedio'), 'backgroundColor' => array_map(fn ($d) => $topDia && $d['etiqueta'] === $topDia['etiqueta'] ? $oro : $verde, $det['dias'])]]];
    $graficas['etHoras'] = ['tipo' => 'bar', 'etiquetas' => array_column($det['horas'], 'etiqueta'), 'series' => [
        ['label' => 'Citas', 'data' => array_column($det['horas'], 'citas'), 'backgroundColor' => array_map(fn ($h) => $topHora && $h['etiqueta'] === $topHora['etiqueta'] ? $oro : $claro, $det['horas'])],
        ['label' => 'Llegaron tarde', 'data' => array_column($det['horas'], 'tarde'), 'backgroundColor' => $rojo]]];
    $graficas['etAntic'] = ['tipo' => 'bar', 'apilada' => true, 'etiquetas' => array_column($det['anticipacion'], 'etiqueta'), 'series' => [
        ['label' => 'En línea', 'data' => array_column($det['anticipacion'], 'linea'), 'backgroundColor' => $oro],
        ['label' => 'Ventanilla', 'data' => array_column($det['anticipacion'], 'ventanilla'), 'backgroundColor' => $verde]]];
    $graficas['etMun'] = ['tipo' => 'bar', 'horizontal' => true, 'etiquetas' => array_column($det['municipios'], 'etiqueta'), 'series' => [
        ['label' => 'En línea', 'data' => array_column($det['municipios'], 'linea'), 'backgroundColor' => $oro],
        ['label' => 'Ventanilla', 'data' => array_column($det['municipios'], 'ventanilla'), 'backgroundColor' => $verde]], 'apilada' => true];
    $sexos = array_values(array_filter($det['sexos'], fn ($s) => $s['clave'] !== 'ND'));
    $graficas['etSexo'] = ['tipo' => 'doughnut', 'etiquetas' => array_column($sexos, 'etiqueta'), 'series' => [
        ['label' => 'Citas', 'data' => array_column($sexos, 'citas'), 'backgroundColor' => array_map(fn ($s) => ['H' => $verde, 'M' => $oro, 'NB' => $claro][$s['clave']], $sexos)]]];
    $edades = array_values(array_filter($det['edades'], fn ($e) => $e['etiqueta'] !== 'Sin dato'));
    $graficas['etEdad'] = ['tipo' => 'bar', 'etiquetas' => array_column($edades, 'etiqueta'), 'series' => [
        ['label' => 'Citas', 'data' => array_column($edades, 'citas'), 'backgroundColor' => $claro]]];
    $graficas['etAtendio'] = ['tipo' => 'bar', 'horizontal' => true, 'etiquetas' => array_column($det['atendio'], 'etiqueta'), 'series' => [
        ['label' => 'Atendidas', 'data' => array_column($det['atendio'], 'atendidas'), 'backgroundColor' => array_map(fn ($i) => $i === 0 ? $oro : $verde, array_keys($det['atendio']))]]];
    if (! empty($py['suficiente'])) {
        $graficas['etProy'] = ['tipo' => 'bar', 'etiquetas' => array_column($py['meses'], 'corta'), 'series' => [
            ['label' => 'Bajo', 'data' => array_column($py['meses'], 'bajo'), 'backgroundColor' => '#C9D3D3'],
            ['label' => 'Medio', 'data' => array_column($py['meses'], 'medio'), 'backgroundColor' => $verde],
            ['label' => 'Alto', 'data' => array_column($py['meses'], 'alto'), 'backgroundColor' => $oro]]];
    }
    $excM = $det['excepcion']['motivos'];
@endphp
<style>
    .ed-sec { margin: 26px 0 4px; display: flex; align-items: center; gap: 10px; font-size: 13px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase; color: var(--tn-verde); }
    .ed-sec::after { content: ''; flex: 1; height: 1px; background: var(--tn-borde); }
    .ed-rejilla { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 16px; }
    .ed-rejilla > .tn-tarjeta { margin-top: 16px; }
    .ed-rejilla > * { min-width: 0; }
    .ed-pptx > * { min-width: 0; }
    @media (max-width: 1100px) { .ed-rejilla { grid-template-columns: 1fr; } }
    .ed-graf { position: relative; height: 280px; }
    .ed-graf--alta { height: 420px; }
    .ed-dato { font-size: 13px; color: var(--tn-suave); margin-top: 10px; }
    .ed-dato b { color: var(--tn-tinta); }
    .ed-prom { display: grid; grid-template-columns: repeat(4, minmax(0, 1fr)); gap: 10px; }
    @media (max-width: 900px) { .ed-prom { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
    .ed-prom div { border: 1px solid var(--tn-borde); border-radius: 10px; padding: 12px 14px; background: var(--tn-fondo); }
    .ed-prom div.is-anio { background: #354647; border-color: #354647; }
    .ed-prom b { display: block; font-size: 26px; font-weight: 800; color: var(--tn-verde); line-height: 1.1; }
    .ed-prom .is-anio b { color: #fff; }
    .ed-prom span { font-size: 12.5px; font-weight: 700; color: var(--tn-tinta); }
    .ed-prom .is-anio span { color: #CEA845; }
    .ed-prom small { display: block; font-size: 11px; color: var(--tn-tenue); }
    .ed-prom .is-anio small { color: #C9D3D3; }
    .ed-barra { height: 6px; border-radius: 3px; background: #E5EBEB; overflow: hidden; min-width: 80px; }
    .ed-barra span { display: block; height: 6px; background: var(--tn-verde); }
    .ed-pptx { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 12px; background: linear-gradient(90deg, #354647, #496163); color: #fff; border-radius: 12px; padding: 16px 18px; }
    .ed-pptx h4 { margin: 0; font-size: 16px; font-weight: 800; color: #fff; }
    .ed-pptx p { margin: 2px 0 0; font-size: 12.5px; color: #DDE6E6; }
    .ed-pptx .btn { background: #CEA845; border-color: #CEA845; color: #2E3C3D; font-weight: 800; }
    .ed-pptx .btn-outline-light { background: transparent; color: #fff; border-color: rgba(255,255,255,.6); }
    .ed-proy { display: grid; grid-template-columns: minmax(0, 1fr) 240px; gap: 16px; align-items: start; }
    @media (max-width: 900px) { .ed-proy { grid-template-columns: 1fr; } }
    .ed-proy__total { background: #354647; color: #fff; border-radius: 12px; padding: 16px; text-align: center; }
    .ed-proy__total b { display: block; font-size: 34px; font-weight: 800; }
    .ed-proy__total span { color: #CEA845; font-weight: 700; font-size: 13px; }
    .ed-proy__total small { display: block; color: #C9D3D3; font-size: 12px; margin-top: 4px; }
</style>

{{-- Presentación --}}
<div class="ed-pptx et-bloque">
    <div>
        <h4><i class="bi bi-easel2"></i> Presentación de PowerPoint</h4>
        <p>Informe gráfico con todo lo de esta página, satisfacción, casos de excepción, proyección {{ $py['anio'] }} y propuestas, con los logos del CCL.</p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a class="btn btn-sm" href="{{ route('estadisticas.turnos.presentacion', array_filter(['desde' => $det['inicioLinea'], 'hasta' => now()->toDateString(), 'sede' => $f['sede'], 'tipo' => $f['tipo'], 'origen' => $f['origen']])) }}"><i class="bi bi-download"></i> Desde que iniciaron las citas en línea</a>
        <a class="btn btn-sm btn-outline-light" href="{{ route('estadisticas.turnos.presentacion', array_filter(['desde' => $f['desde'], 'hasta' => $f['hasta'], 'sede' => $f['sede'], 'tipo' => $f['tipo'], 'origen' => $f['origen']])) }}">Del periodo elegido</a>
    </div>
</div>

<div class="ed-sec">A fondo</div>

{{-- Promedios --}}
<div class="tn-tarjeta et-bloque">
    <div class="et-cabeza"><h4 class="et-titulo">Promedios</h4><span class="et-sub">Del tiempo ya transcurrido del periodo · {{ $pr['diasHabiles'] }} días hábiles</span></div>
    <div class="ed-prom">
        <div><b>{{ $numD($pr['porDia']) }}</b><span>citas por día hábil</span><small>lunes a viernes sin días de descanso</small></div>
        <div><b>{{ $numD($pr['porSemana']) }}</b><span>citas por semana</span><small>promedio del periodo</small></div>
        <div><b>{{ number_format((int) $pr['porMes']) }}</b><span>citas por mes</span><small>promedio del periodo</small></div>
        <div class="is-anio"><b>{{ number_format($an['citas']) }}</b><span>en lo que va de {{ $an['anio'] }}</span><small>{{ $numD($an['porDia']) }} por día hábil · {{ $numD($an['porSemana']) }} por semana · {{ number_format($an['porMes']) }} por mes</small></div>
    </div>
</div>

<div class="ed-rejilla">
    <div class="tn-tarjeta">
        <div class="et-cabeza"><h4 class="et-titulo">¿Qué días?</h4><span class="et-sub">Citas en promedio por cada día de la semana</span></div>
        <div class="ed-graf"><canvas id="etDias"></canvas></div>
        @if ($topDia)<div class="ed-dato">Día más cargado: <b>{{ $topDia['etiqueta'] }}</b> con {{ $numD($topDia['promedio']) }} citas en promedio; ese día no acudió el {{ $pctD($topDia['pctNo']) }}.</div>@endif
    </div>
    <div class="tn-tarjeta">
        <div class="et-cabeza"><h4 class="et-titulo">¿A qué hora?</h4><span class="et-sub">Citas por hora de la cita y cuántos llegaron tarde</span></div>
        <div class="ed-graf"><canvas id="etHoras"></canvas></div>
        @if ($topHora)<div class="ed-dato">Hora pico: <b>{{ $topHora['etiqueta'] }}</b> ({{ number_format($topHora['citas']) }} citas).</div>@endif
    </div>
    <div class="tn-tarjeta">
        <div class="et-cabeza"><h4 class="et-titulo">¿Con cuánta anticipación agendan?</h4><span class="et-sub">Días entre que se registra y el día de la cita</span></div>
        <div class="ed-graf"><canvas id="etAntic"></canvas></div>
        <div class="ed-dato">El <b>{{ $pctD($det['anticipacion'][0]['pct'] ?? null) }}</b> se agenda el mismo día de la cita.</div>
    </div>
    <div class="tn-tarjeta">
        <div class="et-cabeza"><h4 class="et-titulo">En línea contra ventanilla</h4><span class="et-sub">¿Quién cumple más con su cita?</span></div>
        <div class="table-responsive">
            <table class="table et-tabla mb-0">
                <thead><tr><th>Origen</th><th class="et-num">Citas</th><th class="et-num">% del total</th><th class="et-num">Atendidas</th><th class="et-num">No acudieron</th><th class="et-num">Llegaron tarde</th></tr></thead>
                <tbody>
                    @foreach ($det['origenes'] as $o)
                        <tr><td class="et-etq">{{ $o['etiqueta'] }}</td><td class="et-num">{{ number_format($o['citas']) }}</td><td class="et-num">{{ $pctD($o['pct']) }}</td><td class="et-num">{{ number_format($o['atendidas']) }}</td>
                            <td class="et-num" style="{{ ($o['pctNo'] ?? 0) >= 15 ? 'color:#9A3A22;font-weight:800' : '' }}">{{ $pctD($o['pctNo']) }}</td><td class="et-num">{{ $pctD($o['atendidas'] ? $o['tarde'] * 100 / $o['atendidas'] : null) }}</td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        <div class="et-cabeza mt-3"><h4 class="et-titulo" style="font-size:14px">Por trámite</h4></div>
        <div class="table-responsive">
            <table class="table et-tabla mb-0">
                <thead><tr><th>Trámite</th><th class="et-num">En línea</th><th class="et-num">Ventanilla</th><th class="et-num">Total</th></tr></thead>
                <tbody>
                    @foreach ($det['tramites'] as $t)
                        <tr><td class="et-etq">{{ $t['etiqueta'] }}</td><td class="et-num">{{ number_format($t['linea']) }}</td><td class="et-num">{{ number_format($t['ventanilla']) }}</td><td class="et-num"><b>{{ number_format($t['citas']) }}</b></td></tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>

{{-- De dónde vienen --}}
<div class="ed-sec">Quiénes y de dónde</div>
<div class="tn-tarjeta et-bloque">
    <div class="et-cabeza">
        <h4 class="et-titulo">¿De dónde vienen?</h4>
        <span class="et-sub">Municipio de la fuente de empleo o de la persona a citar · {{ number_format($det['municipiosTotal']) }} municipios distintos{{ $det['sinMunicipio'] ? ' · '.number_format($det['sinMunicipio']).' citas sin municipio' : '' }}</span>
    </div>
    @if (! $det['municipios'])
        <div class="et-vacio">Todavía no hay citas con municipio en este periodo.</div>
    @else
        <div class="ed-rejilla" style="align-items:start">
            <div class="ed-graf ed-graf--alta"><canvas id="etMun"></canvas></div>
            <div class="table-responsive">
                <table class="table et-tabla mb-0">
                    <thead><tr><th>#</th><th>Municipio</th><th>Sede</th><th class="et-num">Citas</th><th>%</th><th class="et-num">No acudieron</th></tr></thead>
                    <tbody>
                        @foreach ($det['municipios'] as $i => $m)
                            <tr><td>{{ $i + 1 }}</td><td class="et-etq">{{ $m['etiqueta'] }}</td><td>{{ $m['sede'] }}</td><td class="et-num">{{ number_format($m['citas']) }}</td>
                                <td><div class="d-flex align-items-center gap-2"><div class="ed-barra"><span style="width: {{ min(100, $m['pct'] ?? 0) * 2 }}%"></span></div><small>{{ $pctD($m['pct']) }}</small></div></td>
                                <td class="et-num">{{ $pctD($m['pctNo']) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>

<div class="ed-rejilla">
    <div class="tn-tarjeta">
        <div class="et-cabeza"><h4 class="et-titulo">Género</h4><span class="et-sub">Cuando la cita pide este dato</span></div>
        <div class="ed-graf"><canvas id="etSexo"></canvas></div>
        <div class="ed-dato">@foreach ($det['sexos'] as $s)<b>{{ $s['etiqueta'] }}</b> {{ $pctD($s['pct']) }} (no acudió {{ $pctD($s['pctNo']) }})@if (! $loop->last) · @endif @endforeach</div>
    </div>
    <div class="tn-tarjeta">
        <div class="et-cabeza"><h4 class="et-titulo">Edad</h4><span class="et-sub">Años de quien agendó</span></div>
        <div class="ed-graf"><canvas id="etEdad"></canvas></div>
        @php $topEdad = collect($edades)->sortByDesc('citas')->first(); @endphp
        @if ($topEdad)<div class="ed-dato">La edad más frecuente es de <b>{{ $topEdad['etiqueta'] }} años</b> ({{ $pctD($topEdad['pct']) }}).</div>@endif
    </div>
</div>
<div class="tn-tarjeta et-bloque">
    <div class="et-cabeza"><h4 class="et-titulo">Grupos de atención prioritaria</h4><span class="et-sub">{{ number_format($det['sinGrupo']) }} citas sin grupo o «no aplica»</span></div>
    @if (! $det['grupos'])
        <div class="et-vacio">Nadie indicó pertenecer a un grupo prioritario en este periodo.</div>
    @else
        <div class="table-responsive">
            <table class="table et-tabla mb-0">
                <thead><tr><th>Grupo</th><th class="et-num">Citas</th><th class="et-num">% de todas</th><th class="et-num">Atendidas</th><th class="et-num">No acudieron</th></tr></thead>
                <tbody>@foreach ($det['grupos'] as $g2)<tr><td class="et-etq">{{ $g2['etiqueta'] }}</td><td class="et-num">{{ number_format($g2['citas']) }}</td><td class="et-num">{{ $pctD($g2['pct']) }}</td><td class="et-num">{{ number_format($g2['atendidas']) }}</td><td class="et-num">{{ $pctD($g2['pctNo']) }}</td></tr>@endforeach</tbody>
            </table>
        </div>
    @endif
</div>

{{-- La atención --}}
<div class="ed-sec">La atención</div>
<div class="ed-rejilla">
    <div class="tn-tarjeta">
        <div class="et-cabeza"><h4 class="et-titulo">¿Quién atendió más?</h4><span class="et-sub">Quien terminó la atención en Mi módulo · {{ $det['atendioPersonas'] }} personas</span></div>
        @if (! $det['atendio'])
            <div class="et-vacio">Todavía no hay atenciones con el nombre de quien atendió.</div>
        @else
            <div class="ed-graf ed-graf--alta"><canvas id="etAtendio"></canvas></div>
        @endif
    </div>
    <div class="tn-tarjeta">
        <div class="et-cabeza"><h4 class="et-titulo">Detalle por persona</h4><span class="et-sub">{{ $det['atendioSinNombre'] ? number_format($det['atendioSinNombre']).' atenciones sin nombre de quien atendió' : '' }}</span></div>
        <div class="table-responsive et-scroll">
            <table class="table et-tabla mb-0">
                <thead><tr><th>Persona</th><th class="et-num">Atendidas</th><th class="et-num">% del total</th><th class="et-num">Min. promedio</th><th class="et-num">Llegaron tarde</th><th>Trámite</th><th>Sede</th></tr></thead>
                <tbody>@foreach ($det['atendio'] as $a)<tr><td class="et-etq">{{ $a['etiqueta'] }}</td><td class="et-num">{{ number_format($a['atendidas']) }}</td><td class="et-num">{{ $pctD($a['pct']) }}</td><td class="et-num">{{ $a['promedio'] ?? '—' }}</td><td class="et-num">{{ $a['tarde'] }}</td><td>{{ $a['tramite'] }}</td><td>{{ $a['sede'] }}</td></tr>@endforeach</tbody>
            </table>
        </div>
        @if ($det['agendo'])
            <div class="et-cabeza mt-3"><h4 class="et-titulo" style="font-size:14px">Quién agendó más en ventanilla</h4><span class="et-sub">{{ number_format($det['agendoTotal']) }} turnos con nombre</span></div>
            <div class="table-responsive">
                <table class="table et-tabla mb-0">
                    <thead><tr><th>Persona</th><th class="et-num">Turnos</th><th>Sede</th></tr></thead>
                    <tbody>@foreach (array_slice($det['agendo'], 0, 8) as $a)<tr><td class="et-etq">{{ $a['etiqueta'] }}</td><td class="et-num">{{ number_format($a['citas']) }}</td><td>{{ $a['sede'] }}</td></tr>@endforeach</tbody>
                </table>
            </div>
        @endif
    </div>
    <div class="tn-tarjeta">
        <div class="et-cabeza"><h4 class="et-titulo">¿Cuántos llegan tarde?</h4><span class="et-sub">{{ number_format($det['tarde']['total']) }} de {{ number_format($det['tarde']['atendidas']) }} atendidos · {{ $pctD($det['tarde']['pct']) }}</span></div>
        <div class="table-responsive">
            <table class="table et-tabla mb-0">
                <thead><tr><th>Sede</th><th class="et-num">Llegaron tarde</th><th class="et-num">Atendidos</th><th>%</th></tr></thead>
                <tbody>@foreach ($det['tardeSede'] as $t)<tr><td class="et-etq">{{ $t['etiqueta'] }}</td><td class="et-num">{{ number_format($t['tarde']) }}</td><td class="et-num">{{ number_format($t['atendidas']) }}</td>
                    <td><div class="d-flex align-items-center gap-2"><div class="ed-barra"><span style="width: {{ min(100, ($t['pct'] ?? 0) * 4) }}%; background:#CEA845"></span></div><small>{{ $pctD($t['pct']) }}</small></div></td></tr>@endforeach</tbody>
            </table>
        </div>
        <div class="et-cabeza mt-3"><h4 class="et-titulo" style="font-size:14px">Por trámite</h4></div>
        <div class="table-responsive">
            <table class="table et-tabla mb-0">
                <thead><tr><th>Trámite</th><th class="et-num">Llegaron tarde</th><th class="et-num">Atendidos</th><th class="et-num">%</th></tr></thead>
                <tbody>@foreach ($det['tardeTipo'] as $t)<tr><td class="et-etq">{{ $t['etiqueta'] }}</td><td class="et-num">{{ number_format($t['tarde']) }}</td><td class="et-num">{{ number_format($t['atendidas']) }}</td><td class="et-num">{{ $pctD($t['pct']) }}</td></tr>@endforeach</tbody>
            </table>
        </div>
    </div>
    <div class="tn-tarjeta">
        <div class="et-cabeza"><h4 class="et-titulo"><span class="et-chip-exc">Art. 685 Ter</span> Casos de excepción por motivo</h4><span class="et-sub">{{ number_format($det['excepcion']['total']) }} citas · {{ $pctD($det['excepcion']['pct']) }} de todas</span></div>
        @if (! $excM)
            <div class="et-vacio">Sin casos de excepción en el periodo.</div>
        @else
            <div class="table-responsive">
                <table class="table et-tabla mb-0">
                    <thead><tr><th>Motivo</th><th class="et-num">Citas</th><th>%</th></tr></thead>
                    <tbody>@foreach ($excM as $m)<tr><td class="et-etq" style="white-space:normal">{{ $m['etiqueta'] }}</td><td class="et-num">{{ number_format($m['citas']) }}</td>
                        <td><div class="d-flex align-items-center gap-2"><div class="ed-barra"><span style="width: {{ min(100, $m['pct'] ?? 0) }}%; background:#8C1D40"></span></div><small>{{ $pctD($m['pct']) }}</small></div></td></tr>@endforeach</tbody>
                </table>
            </div>
            <div class="ed-dato">Por sede: @foreach ($det['excepcion']['sedes'] as $x2)<b>{{ $x2['etiqueta'] }}</b> {{ $x2['citas'] }}@if (! $loop->last) · @endif @endforeach. Seguimiento de su formato en <a href="{{ route('estadisticas.excepciones') }}">Casos de excepción</a>.</div>
        @endif
    </div>
</div>

{{-- Proyección --}}
<div class="ed-sec">Lo que viene</div>
<div class="tn-tarjeta et-bloque">
    <div class="et-cabeza"><h4 class="et-titulo">Expectativa de citas {{ $py['anio'] }}</h4><span class="et-sub">Escenarios bajo, medio y alto, mes por mes</span></div>
    @if (empty($py['suficiente']))
        <div class="et-vacio">Todavía no hay suficientes semanas con citas para proyectar el año siguiente.</div>
    @else
        <div class="ed-proy">
            <div class="ed-graf"><canvas id="etProy"></canvas></div>
            <div>
                <div class="ed-proy__total"><b>{{ number_format($py['total']['medio']) }}</b><span>citas esperadas en {{ $py['anio'] }}</span><small>entre {{ number_format($py['total']['bajo']) }} y {{ number_format($py['total']['alto']) }}</small></div>
                <div class="ed-dato">≈ <b>{{ number_format((int) round($py['total']['medio'] / 12)) }}</b> al mes y <b>{{ number_format((int) round($py['total']['medio'] / max(1, $py['diasHabiles']))) }}</b> por día hábil ({{ $py['diasHabiles'] }} días hábiles).</div>
            </div>
        </div>
        <div class="ed-dato"><b>Cómo se calcula:</b> ritmo de {{ $numD($py['porDiaHabil']) }} citas por día hábil ({{ mb_strtolower($py['ventana']) }}, {{ $py['semanas'] }} semanas){{ $py['usaTemporada'] ? ', ajustado a cómo se movió cada mes en '.$py['anioTemporada'] : '' }}, tendencia de {{ $py['crecimiento'] > 0 ? '+' : '' }}{{ $py['crecimiento'] }} % al mes durante seis meses y los días hábiles de {{ $py['anio'] }} (sin fines de semana ni días de descanso oficiales). Bajo −15 %, alto +15 %. Es una estimación que se recalcula con cada consulta; respeta la sede, el trámite y el origen elegidos.</div>
    @endif
</div>

<script>
(function () {
    var graficas = {!! json_encode($graficas, JSON_UNESCAPED_UNICODE) !!};
    function dibujar() {
        Object.keys(graficas).forEach(function (id) {
            var lienzo = document.getElementById(id);
            if (!lienzo) { return; }
            var g = graficas[id];
            var dona = g.tipo === 'doughnut';
            new Chart(lienzo.getContext('2d'), {
                type: g.tipo,
                data: { labels: g.etiquetas, datasets: g.series.map(function (s) { return Object.assign({ borderRadius: dona ? 0 : 3, maxBarThickness: 34, borderWidth: dona ? 2 : 0, borderColor: '#fff' }, s); }) },
                options: {
                    responsive: true, maintainAspectRatio: false, indexAxis: g.horizontal ? 'y' : 'x', cutout: dona ? '58%' : undefined,
                    plugins: { legend: { display: dona || g.series.length > 1, position: 'bottom', labels: { boxWidth: 12, color: '#5E6E6F' } } },
                    scales: dona ? {} : {
                        x: { stacked: !!g.apilada, beginAtZero: true, grid: { display: !!g.horizontal, color: '#EDF1F1' }, ticks: { color: '#5E6E6F', maxRotation: 0, autoSkip: true } },
                        y: { stacked: !!g.apilada, beginAtZero: true, grid: { display: !g.horizontal, color: '#EDF1F1' }, border: { display: false }, ticks: { color: '#5E6E6F', precision: 0, autoSkip: false } }
                    }
                }
            });
        });
    }
    function iniciar() {
        if (typeof Chart !== 'undefined') { dibujar(); return; }
        var s = document.createElement('script');
        s.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js';
        s.onload = dibujar;
        document.head.appendChild(s);
    }
    if (document.readyState === 'complete') { iniciar(); } else { window.addEventListener('load', iniciar); }
})();
</script>
