{{--
    Contenido del reporte de satisfacción con la atención (App\Support\ReporteAtencion)
    para el PDF (dompdf) y la imagen: sólo tablas, barras de HTML e <img> con
    gráficas SVG, para que los dos salgan iguales. $esPdf: el logo va por
    ruta de archivo en el PDF y por URL en la imagen; en la imagen no van las
    tablas largas (comentarios y alertas).
--}}
@php
    use App\Support\GraficaSvg;
    use App\Support\AtencionTramite as AT;
    use App\Support\EstadisticasAtencion as EA;
    $pct = fn ($v) => $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').'%';
    $logo = $esPdf ? public_path('assets/images/logo-ccl.png') : asset('assets/images/logo-ccl.png');
    // Color por calificación (0 a 100).
    $tono = fn ($v) => $v === null ? '#A9B6B6' : ($v >= 85 ? '#3F8F5E' : ($v >= 70 ? '#CEA845' : '#B35A47'));
    $barra = fn ($v, $color = null) => '<div class="ra-bar"><div style="width: '.max(0, min(100, (int) ($v ?? 0))).'%; background: '.($color ?? $tono($v)).';"></div></div>';
    $rk = $ranking ?? ['mejores' => [], 'atencion' => [], 'todos' => [], 'pocos' => [], 'pesos' => EA::PESOS, 'minimo' => EA::MINIMO];
    $medallas = [1 => ['#CEA845', '#FFF6DA'], 2 => ['#9AA7A8', '#F1F4F4'], 3 => ['#B7835A', '#F8EEE6']];
    $hayDatos = ($total ?? 0) > 0;
@endphp
<style>
    .ra { font-family: DejaVu Sans, Arial, sans-serif; color: #2E3C3D; font-size: 9px; }
    .ra-cab { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
    .ra-cab td { vertical-align: middle; padding: 0; }
    .ra-logo { width: 62px; }
    .ra-h1 { font-size: 17px; font-weight: bold; color: #354647; }
    .ra-h2 { font-size: 11px; font-weight: bold; color: #496163; margin-top: 2px; }
    .ra-fil { font-size: 9px; color: #6B7A7B; margin-top: 2px; }
    .ra-gen { font-size: 8px; color: #8A9899; text-align: right; }
    .ra-franja { height: 4px; background: #496163; margin: 4px 0 10px; }
    .ra-franja span { display: block; width: 90px; height: 4px; background: #CEA845; }
    .ra-sec { font-size: 11px; font-weight: bold; color: #fff; background: #354647; padding: 4px 8px; margin: 12px 0 5px; }
    .ra-sec.verde { background: #2F6E48; }
    .ra-sec.rojo { background: #8E3F30; }
    .ra-sub { font-size: 8.5px; color: #5E6E6F; margin: -2px 0 5px; }
    .ra-cifras { width: 100%; border-collapse: separate; border-spacing: 4px 0; margin: 2px -4px 0; }
    .ra-cifras td { border: 1px solid #DDE4E4; background: #F7F9F9; padding: 6px 6px; vertical-align: top; width: 12.5%; }
    .ra-cifras b { display: block; font-size: 16px; }
    .ra-cifras span { font-size: 8px; font-weight: bold; color: #5E6E6F; }
    .ra-cifras small { display: block; font-size: 7px; color: #8A9899; }
    .ra-bar { height: 7px; background: #E5EBEB; border-radius: 4px; overflow: hidden; }
    .ra-bar div { height: 7px; border-radius: 4px; }
    .ra-cards { width: 100%; border-collapse: separate; border-spacing: 6px 0; margin: 0 -6px; }
    .ra-card { vertical-align: top; border: 1px solid #DDE4E4; border-top-width: 4px; padding: 8px 9px; width: 33.3%; background: #fff; }
    .ra-card.bien { border-top-color: #3F8F5E; }
    .ra-card.mal { border-top-color: #B35A47; background: #FFFBFA; }
    .ra-medalla { width: 28px; height: 21px; padding-top: 7px; border-radius: 16px; text-align: center; font-size: 12px; font-weight: bold; line-height: 14px; }
    .ra-nombre { font-size: 11px; font-weight: bold; color: #2E3C3D; }
    .ra-meta { font-size: 7.5px; color: #6B7A7B; }
    .ra-punt { font-size: 22px; font-weight: bold; text-align: right; line-height: 22px; }
    .ra-punt small { display: block; font-size: 7px; color: #8A9899; font-weight: normal; }
    .ra-met { width: 100%; border-collapse: collapse; margin: 6px 0 4px; }
    .ra-met td { padding: 1.5px 0; font-size: 7.5px; vertical-align: middle; }
    .ra-met td.e { width: 62px; color: #5E6E6F; }
    .ra-met td.v { width: 30px; text-align: right; font-weight: bold; }
    .ra-porque { margin: 4px 0 0; padding: 0 0 0 10px; font-size: 8px; }
    .ra-porque li { margin-bottom: 2px; }
    .ra-cita { margin-top: 5px; padding: 4px 6px; background: #F4F7F7; border-left: 3px solid #8FA7A5; font-size: 7.5px; font-style: italic; color: #4A5A5B; }
    .ra-card.mal .ra-cita { border-left-color: #B35A47; background: #FBEFEC; }
    .ra-t { width: 100%; border-collapse: collapse; margin-top: 4px; }
    .ra-t th { background: #496163; color: #fff; font-size: 7.5px; font-weight: bold; padding: 4px 3px; text-align: center; border: 1px solid #3A4E50; }
    .ra-t td { padding: 3px 3px; border: 1px solid #DDE4E4; text-align: center; vertical-align: middle; }
    .ra-t .i { text-align: left; }
    .ra-t tr.tot td { font-weight: bold; background: #EEF2F2; }
    .ra-t tr.bien td { background: #F1F8F3; }
    .ra-t tr.mal td { background: #FBEFEC; }
    .ra-t.chica td { font-size: 7.5px; padding: 2px 3px; }
    .ra-graf { width: 100%; border-collapse: collapse; }
    .ra-graf td { vertical-align: top; padding: 0 4px; }
    .ra-graf img, .ra-img { width: 100%; }
    .ra-nota { font-size: 8px; color: #6B7A7B; margin-top: 3px; }
    .ra-vacio { padding: 18px; text-align: center; color: #6B7A7B; border: 1px dashed #C9D3D3; font-size: 10px; }
    .ra-chip { display: inline-block; padding: 1px 5px; border-radius: 6px; font-size: 7px; font-weight: bold; color: #fff; }
    .ra-glo td { border: 0; padding: 2px 4px; vertical-align: top; font-size: 8px; color: #5E6E6F; }
    .ra-glo td.i { font-weight: bold; color: #2E3C3D; white-space: nowrap; }
    .ra-salto { page-break-before: always; }
    .ra-junto { page-break-inside: avoid; }
</style>
<div class="ra">
    <table class="ra-cab">
        <tr>
            <td style="width: 70px;"><img class="ra-logo" src="{{ $logo }}" alt=""></td>
            <td>
                <div class="ra-h1">{{ $titulo }}</div>
                <div class="ra-h2">Centro de Conciliación Laboral del Estado de Michoacán · {{ $periodo }}</div>
                <div class="ra-fil">{{ $filtrosTexto }}</div>
            </td>
            <td class="ra-gen">Generado el {{ $generado->format('d/m/Y H:i') }}{{ $por ? ' por '.$por : '' }}<br>Formulario vigente desde el {{ \Carbon\Carbon::parse($inicio)->format('d/m/Y') }}</td>
        </tr>
    </table>
    <div class="ra-franja"><span></span></div>

    @if (! $hayDatos)
        <div class="ra-vacio">Nadie contestó el formulario de atención en este periodo y sedes.</div>
    @else
    @php
        $e4 = $etapas[4] ?? ['indice' => null];
        $derSi = collect($derechos['opciones'])->firstWhere('valor', 'si');
        $fav = $imparcialidad['favorece'];
        $pctParejo = array_sum($fav) ? round($fav['equilibrado'] * 100 / array_sum($fav), 1) : null;
    @endphp
    <table class="ra-cifras">
        <tr>
            <td><b>{{ number_format($total) }}</b><span>Formularios contestados</span><small>{{ $porParte['trabajadora'] }} trabajadora · {{ $porParte['empleadora'] }} empleadora</small></td>
            <td><b>{{ $pct($pctRespuesta) }}</b><span>Tasa de respuesta</span><small>de {{ number_format($envios) }} correos enviados</small></td>
            <td style="border-color: {{ $tono($indice) }};"><b style="color: {{ $tono($indice) }};">{{ $indice ?? '—' }}</b><span>Índice general</span><small>de 100 · las tres etapas</small></td>
            <td style="border-color: {{ $tono($e4['indice']) }};"><b style="color: {{ $tono($e4['indice']) }};">{{ $e4['indice'] ?? '—' }}</b><span>Trato del conciliador</span><small>de 100</small></td>
            <td><b>{{ $pct($derSi['pct'] ?? null) }}</b><span>Les explicaron derechos</span><small>{{ $derechos['n'] }} respuestas</small></td>
            <td><b>{{ $pct($pctParejo) }}</b><span>Lo sintieron parejo</span><small>imparcialidad</small></td>
            <td style="{{ $presion ? 'border-color: #E3B9AE; background: #FBEFEC;' : '' }}"><b style="{{ $presion ? 'color: #9A3A22;' : '' }}">{{ $presion }}</b><span>Sintieron presión</span><small>{{ $pct($pctPresion) }} de {{ $convenios }} convenios</small></td>
            <td><b>{{ $pendientes }}</b><span>Alertas sin atender</span><small>del periodo</small></td>
        </tr>
    </table>

    {{-- Mejores y peores evaluados --}}
    @if (empty($rk['todos']))
        <div class="ra-sec">Conciliadores</div>
        <div class="ra-vacio">Ningún conciliador tiene todavía {{ $rk['minimo'] }} respuestas o más en este periodo, así que no se arma el ranking para no juzgar a nadie con pocas opiniones. Prueba con un periodo más largo.</div>
    @else
        <div class="ra-sec verde">Los mejor evaluados</div>
        <div class="ra-sub">Puntaje de 0 a 100 con lo que contestan las partes: trato {{ $rk['pesos']['trato'] }} % · imparcialidad {{ $rk['pesos']['parejo'] }} % · explicó derechos {{ $rk['pesos']['derechos'] }} % · sin presión al firmar {{ $rk['pesos']['sinPresion'] }} %. Sólo cuenta quien tiene {{ $rk['minimo'] }} respuestas o más.</div>
        @include('estadisticas.atencion._reporte_tarjetas', ['lista' => $rk['mejores'], 'clase' => 'bien'])

        @if ($rk['atencion'])
            <div class="ra-sec rojo {{ $esPdf ? 'ra-salto' : '' }}">Necesitan atención</div>
            <div class="ra-sub">Los puntajes más bajos del periodo (menos de {{ EA::BIEN }}) y qué los bajó. Sirve para acompañar y capacitar, no como sanción: revisen los comentarios y las alertas de cada caso.</div>
            @include('estadisticas.atencion._reporte_tarjetas', ['lista' => $rk['atencion'], 'clase' => 'mal'])
        @else
            <div class="ra-sec rojo {{ $esPdf ? 'ra-salto' : '' }}">Necesitan atención</div>
            <div class="ra-vacio" style="color: #1E6B3A;">Nadie más bajó de {{ EA::BIEN }} puntos: en este periodo ningún conciliador necesita atención.</div>
        @endif

        <div class="ra-sec">Ranking de conciliadores</div>
        @if (! empty($graficas['ranking']))
            <img class="ra-img" src="{{ GraficaSvg::uri($graficas['ranking']) }}" alt="Ranking">
            <div class="ra-nota"><span class="ra-chip" style="background: #3F8F5E;">Verde</span> mejor evaluados · <span class="ra-chip" style="background: #B35A47;">Rojo</span> necesitan atención · <span class="ra-chip" style="background: #A9B6B6;">Gris</span> el resto.</div>
        @endif
        <table class="ra-t" style="margin-top: 6px;">
            <thead><tr>
                <th>#</th><th class="i">Conciliador(a)</th><th>Sede</th><th>Resp.</th><th style="width: 90px;">Puntaje</th>
                <th>Trato</th><th>Buena / Reg. / Mala</th><th>Parejo</th><th>Favoreció T / E</th><th>Derechos</th><th>Presión</th>
            </tr></thead>
            @php
                $mej = array_column($rk['mejores'], 'nombre');
                $ate = array_column($rk['atencion'], 'nombre');
            @endphp
            @foreach ($rk['todos'] as $c)
                <tr class="{{ in_array($c['nombre'], $mej, true) ? 'bien' : (in_array($c['nombre'], $ate, true) ? 'mal' : '') }}">
                    <td><b>{{ $c['lugar'] }}</b></td>
                    <td class="i"><b>{{ $c['nombre'] }}</b></td>
                    <td>{{ $c['sede'] }}</td>
                    <td>{{ $c['n'] }}</td>
                    <td class="i"><b style="color: {{ $tono($c['puntaje']) }};">{{ $c['puntaje'] }}</b> {!! $barra($c['puntaje']) !!}</td>
                    <td>{{ $c['m']['trato'] ?? '—' }}</td>
                    <td>{{ $c['trato']['buena'] }} / {{ $c['trato']['regular'] }} / <span style="{{ $c['trato']['mala'] ? 'color: #9A3A22; font-weight: bold;' : '' }}">{{ $c['trato']['mala'] }}</span></td>
                    <td>{{ $pct($c['m']['parejo']) }}</td>
                    <td>{{ $c['alTrab'] }} / {{ $c['alEmp'] }}</td>
                    <td>{{ $pct($c['m']['derechos']) }}</td>
                    <td style="{{ $c['presion'] ? 'color: #9A3A22; font-weight: bold;' : '' }}">{{ $c['presion'] }}{{ $c['convenios'] ? ' de '.$c['convenios'] : '' }}</td>
                </tr>
            @endforeach
        </table>
        @if ($rk['pocos'])
            <div class="ra-nota"><b>Con pocas respuestas (menos de {{ $rk['minimo'] }}), fuera del ranking:</b>
                {{ collect($rk['pocos'])->map(fn ($c) => $c['nombre'].' ('.$c['n'].($c['puntaje'] !== null ? ', '.$c['puntaje'] : '').')')->implode(' · ') }}.</div>
        @endif
    @endif

    {{-- Cómo califican cada etapa --}}
    <div class="ra-sec {{ $esPdf ? 'ra-salto' : '' }}">Cómo califican cada etapa del trámite</div>
    <table class="ra-graf">
        <tr>
            <td style="width: 58%;"><img src="{{ GraficaSvg::uri($graficas['etapas']) }}" alt="Etapas"></td>
            <td style="width: 42%;">
                <table class="ra-t">
                    <tr><th class="i">Etapa</th><th>Índice</th><th>Buena</th><th>Regular</th><th>Mala</th></tr>
                    @foreach ($etapas as $e)
                        <tr>
                            <td class="i"><b>{{ $e['nombre'] }}</b>{!! $barra($e['indice']) !!}</td>
                            <td><b style="color: {{ $tono($e['indice']) }};">{{ $e['indice'] ?? '—' }}</b></td>
                            <td>{{ $e['buena'] }}<br><small>{{ $pct($e['pctBuena']) }}</small></td>
                            <td>{{ $e['regular'] }}<br><small>{{ $pct($e['pctRegular']) }}</small></td>
                            <td style="{{ $e['mala'] ? 'color: #9A3A22;' : '' }}">{{ $e['mala'] }}<br><small>{{ $pct($e['pctMala']) }}</small></td>
                        </tr>
                    @endforeach
                </table>
                <div class="ra-nota">Índice: Buena = 100, Regular = 50, Mala = 0. Verde 85 o más, amarillo 70 a 84, rojo menos de 70.</div>
            </td>
        </tr>
    </table>

    <div class="ra-junto">
        <div class="ra-sec">Respuestas {{ mb_strtolower($serie['texto']) }}</div>
        <img class="ra-img" src="{{ GraficaSvg::uri($graficas['serie']) }}" alt="Respuestas">
    </div>
    @if (! empty($graficas['tendencia']))
        <div class="ra-junto">
            <div class="ra-sec">Tendencia del índice {{ mb_strtolower($serie['texto']) }}</div>
            <img class="ra-img" src="{{ GraficaSvg::uri($graficas['tendencia']) }}" alt="Tendencia">
        </div>
    @endif

    {{-- Por sede --}}
    @if (! empty($graficas['sedes']))
        <div class="ra-sec {{ $esPdf ? 'ra-salto' : '' }}">Por sede</div>
        <img class="ra-img" src="{{ GraficaSvg::uri($graficas['sedes']) }}" alt="Por sede">
        <table class="ra-t">
            <tr><th class="i">Sede</th><th>Respuestas</th><th>Recepción</th><th>Captura</th><th>Conciliador(a)</th><th>Con alguna «mala»</th><th>Derechos</th><th>Parejo</th><th>Presión al firmar</th></tr>
            @foreach ($porSede as $s)
                <tr>
                    <td class="i"><b>{{ $s['etiqueta'] }}</b></td><td>{{ $s['n'] }}</td>
                    @foreach (['recepcion', 'captura', 'conciliador'] as $k)<td><b style="color: {{ $tono($s[$k]) }};">{{ $s[$k] ?? '—' }}</b></td>@endforeach
                    <td>{{ $s['malas'] }}</td><td>{{ $pct($s['informado']) }}</td><td>{{ $pct($s['equilibrado']) }}</td>
                    <td>{{ $s['presion'] }}{{ $s['convenios'] ? ' de '.$s['convenios'] : '' }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    {{-- Imparcialidad, derechos y presión --}}
    <div class="ra-junto">
    <div class="ra-sec">Imparcialidad, derechos y presión al firmar</div>
    <table class="ra-graf">
        <tr>
            <td style="width: 33.3%;"><b>¿Fue parejo con las dos partes?</b>
                @if (! empty($graficas['imparcialidad']))<img src="{{ GraficaSvg::uri($graficas['imparcialidad']) }}" alt="">@else<div class="ra-nota">Sin respuestas.</div>@endif
            </td>
            <td style="width: 33.3%;"><b>¿Les explicaron sus derechos?</b>
                @if (! empty($graficas['derechos']))<img src="{{ GraficaSvg::uri($graficas['derechos']) }}" alt="">@else<div class="ra-nota">Sin respuestas.</div>@endif
            </td>
            <td style="width: 33.3%;"><b>¿Sintieron presión al firmar?</b>
                @if (! empty($graficas['presion']))<img src="{{ GraficaSvg::uri($graficas['presion']) }}" alt="">@else<div class="ra-nota">Sin convenios en el periodo.</div>@endif
            </td>
        </tr>
    </table>
    <table class="ra-t chica" style="margin-top: 4px;">
        <tr><th class="i">Contestó</th><th>Parejo</th><th>Favoreció al trabajador</th><th>Favoreció al empleador</th></tr>
        @foreach ($imparcialidad['favorecePorParte'] as $parte => $c)
            <tr><td class="i">Parte {{ mb_strtolower(AT::PARTES[$parte]) }}</td><td>{{ $c['equilibrado'] }}</td><td>{{ $c['trabajador'] }}</td><td>{{ $c['empleador'] }}</td></tr>
        @endforeach
    </table>
    <div class="ra-nota">Si cada parte siente que se favoreció a la otra en proporciones parecidas, es señal de equilibrio; si las dos señalan al mismo lado, hay que revisarlo.</div>
    </div>

    {{-- Resultado --}}
    @if ($resultado['comparables'])
        <div class="ra-junto">
        <div class="ra-sec">¿Lo que contestaron coincide con lo registrado?</div>
        <table class="ra-graf">
            <tr>
                <td style="width: 30%;">
                    <table class="ra-cifras" style="margin: 0;"><tr><td style="width: 100%; border-color: {{ $tono($resultado['pct']) }};"><b style="color: {{ $tono($resultado['pct']) }};">{{ $pct($resultado['pct']) }}</b><span>coincide</span><small>{{ $resultado['coinciden'] }} de {{ $resultado['comparables'] }} respuestas</small></td></tr></table>
                </td>
                <td style="width: 70%;">
                    <table class="ra-t chica">
                        <tr><th class="i">Contestaron</th><th>Registrado con convenio</th><th>Registrado sin convenio</th></tr>
                        @foreach ($resultado['matriz'] as $dicho => $reg)
                            <tr><td class="i">{{ $dicho }}</td><td>{{ $reg['Con convenio'] ?? 0 }}</td><td>{{ $reg['Sin convenio'] ?? 0 }}</td></tr>
                        @endforeach
                    </table>
                </td>
            </tr>
        </table>
        </div>
    @endif

    {{-- Quien capturó --}}
    @if (! empty($capturistas))
        <div class="ra-sec {{ $esPdf ? 'ra-salto' : '' }}">Captura de datos · por quien capturó</div>
        <table class="ra-t">
            <tr><th class="i">Capturó</th><th>Respuestas</th><th style="width: 120px;">Índice de captura</th><th>Con alguna «mala»</th><th>Nota</th></tr>
            @foreach ($capturistas as $c)
                <tr>
                    <td class="i"><b>{{ $c['etiqueta'] }}</b></td><td>{{ $c['n'] }}</td>
                    <td class="i"><b style="color: {{ $tono($c['captura']) }};">{{ $c['captura'] ?? '—' }}</b> {!! $barra($c['captura']) !!}</td>
                    <td>{{ $c['malas'] }}</td>
                    <td>{{ $c['suficiente'] ? '' : 'Pocas respuestas' }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    {{-- Comentarios y alertas: sólo en el PDF --}}
    @if ($esPdf)
        @php
            $malosC = collect($comentarios)->where('nivel', 'malo')->take(40);
            $buenosC = collect($comentarios)->where('nivel', 'bueno')->take(20);
        @endphp
        @if ($malosC->isNotEmpty() || $buenosC->isNotEmpty())
            <div class="ra-sec ra-salto">Lo que dijeron las partes</div>
            @foreach ([['Comentarios negativos', $malosC, '#9A3A22'], ['Comentarios positivos', $buenosC, '#1E6B3A']] as [$tit, $lista, $col])
                @if ($lista->isNotEmpty())
                    <div style="font-weight: bold; color: {{ $col }}; margin: 6px 0 2px;">{{ $tit }} ({{ $lista->count() }}{{ $lista->count() >= 20 ? ' más recientes' : '' }})</div>
                    <table class="ra-t chica">
                        <tr><th>Fecha</th><th>Folio</th><th>Sede</th><th>Contestó</th><th class="i">Pregunta</th><th>Respuesta</th><th class="i">Sobre</th><th class="i">Comentario</th></tr>
                        @foreach ($lista as $c)
                            <tr><td>{{ $c['fecha'] }}</td><td>{{ $c['folio'] }}</td><td>{{ $c['sede'] }}</td><td>{{ $c['parte'] }}</td><td class="i">{{ $c['pregunta'] }}</td><td>{{ $c['respuesta'] }}</td><td class="i">{{ $c['persona'] ?: '—' }}</td><td class="i">{{ $c['texto'] }}</td></tr>
                        @endforeach
                    </table>
                @endif
            @endforeach
        @endif
        @if (! empty($alertas))
            <div class="ra-sec">Alertas del periodo ({{ count($alertas) }} · {{ $pendientes }} sin atender)</div>
            <table class="ra-t chica">
                <tr><th>Fecha</th><th>Folio</th><th>Sede</th><th>Contestó</th><th class="i">Conciliador(a)</th><th>Seguimiento</th><th class="i">Nota</th></tr>
                @foreach (array_slice($alertas, 0, 60) as $a)
                    <tr><td>{{ $a['fecha'] }}</td><td>{{ $a['folio'] }}</td><td>{{ $a['sede'] }}</td><td>{{ $a['parte'] }}</td><td class="i">{{ $a['conciliador'] ?? '—' }}</td>
                        <td style="{{ $a['seguimiento'] === 'atendida' ? 'color: #1E6B3A;' : 'color: #9A3A22; font-weight: bold;' }}">{{ $a['seguimiento'] === 'atendida' ? 'Atendida' : 'Pendiente' }}</td><td class="i">{{ $a['nota'] ?? '' }}</td></tr>
                @endforeach
            </table>
        @endif
    @endif
    @endif

    <div class="ra-junto">
    <div class="ra-sec">Cómo leer este reporte</div>
    <table class="ra-glo">
        <tr><td class="i">Índice</td><td>Promedio de las calificaciones: Buena = 100, Regular = 50, Mala = 0. El general junta recepción, captura y conciliador.</td></tr>
        <tr><td class="i">Puntaje del conciliador</td><td>Trato (pregunta 4) {{ $rk['pesos']['trato'] }} %, «parejo con los dos» (pregunta 5) {{ $rk['pesos']['parejo'] }} %, explicó derechos (pregunta 3) {{ $rk['pesos']['derechos'] }} % y sin presión al firmar (pregunta 7) {{ $rk['pesos']['sinPresion'] }} %. Si alguien no tiene un rubro (p. ej. sin convenios), su peso se reparte entre los demás.</td></tr>
        <tr><td class="i">Mínimo de respuestas</td><td>Sólo se ordena a quien tiene {{ $rk['minimo'] }} respuestas o más en el periodo; con menos, una sola opinión movería demasiado el puntaje.</td></tr>
        <tr><td class="i">Periodo</td><td>Por la fecha en que la parte contestó el formulario. El formulario existe desde el {{ \Carbon\Carbon::parse($inicio)->format('d/m/Y') }}.</td></tr>
        <tr><td class="i">Tasa de respuesta</td><td>Formularios contestados entre correos enviados en el periodo.</td></tr>
    </table>
    </div>
</div>
