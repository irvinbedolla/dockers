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
    // Recuadro de explicación en palabras sencillas: qué muestra y cómo se lee.
    $explica = fn (string $que, ?string $como = null, ?string $lectura = null) => '<div class="ra-que"><b>¿Qué muestra?</b> '.e($que)
        .($como ? '<br><b>¿Cómo se lee?</b> '.e($como) : '').($lectura ? '<br><b>En este periodo:</b> '.e($lectura) : '').'</div>';
    // Nombres de las etapas como las vive la persona.
    $nombreEtapa = fn (string $n) => \App\Support\ReporteAtencion::ETAPAS_TEXTO[$n] ?? $n;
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
    .ra-met td.e { width: 78px; color: #5E6E6F; }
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
    .ra-que { background: #FBF7EA; border-left: 3px solid #CEA845; padding: 5px 8px; margin: 0 0 6px; font-size: 8.5px; line-height: 1.45; color: #3E4C4D; }
    .ra-que b { color: #2E3C3D; }
    .ra-intro { background: #F4F7F7; border: 1px solid #DDE4E4; padding: 7px 9px; margin: 0 0 8px; font-size: 9px; line-height: 1.5; color: #2E3C3D; }
    .ra-preg { width: 100%; border-collapse: collapse; margin-top: 4px; }
    .ra-preg td { padding: 1.5px 4px; font-size: 8px; vertical-align: top; color: #3E4C4D; }
    .ra-preg td.n { width: 14px; font-weight: bold; color: #496163; }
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

    {{-- De dónde salen los datos --}}
    <div class="ra-intro">
        <b>¿De dónde salen estos datos?</b> Cuando concluye un trámite de conciliación, el sistema envía por correo a cada parte (trabajador y empleador)
        un formulario breve y anónimo para que califique cómo la atendimos. Este reporte resume lo que contestaron {{ number_format($total) }} personas.
        Las preguntas son:
        <table class="ra-preg">
            @foreach (AT::PREGUNTAS as $n => $p)
                <tr><td class="n">{{ $n }}.</td><td>{{ $p['texto'] }} <span style="color: #8A9899;">({{ implode(' / ', $p['opciones']) }})</span></td></tr>
            @endforeach
        </table>
    </div>

    <table class="ra-cifras">
        <tr>
            <td><b>{{ number_format($total) }}</b><span>Personas que contestaron</span><small>{{ $porParte['trabajadora'] }} trabajadores · {{ $porParte['empleadora'] }} empleadores</small></td>
            <td><b>{{ $pct($pctRespuesta) }}</b><span>Contestaron el correo</span><small>de {{ number_format($envios) }} formularios enviados</small></td>
            <td style="border-color: {{ $tono($indice) }};"><b style="color: {{ $tono($indice) }};">{{ $indice ?? '—' }}</b><span>Calificación general</span><small>de 0 a 100 · recepción, registro y audiencia</small></td>
            <td style="border-color: {{ $tono($e4['indice']) }};"><b style="color: {{ $tono($e4['indice']) }};">{{ $e4['indice'] ?? '—' }}</b><span>Calificación al conciliador</span><small>de 0 a 100 · trato en la audiencia</small></td>
            <td><b>{{ $pct($derSi['pct'] ?? null) }}</b><span>Sí les explicaron sus derechos</span><small>pregunta 3</small></td>
            <td><b>{{ $pct($pctParejo) }}</b><span>Lo sintieron imparcial</span><small>«fue parejo y justo con los dos»</small></td>
            <td style="{{ $presion ? 'border-color: #E3B9AE; background: #FBEFEC;' : '' }}"><b style="{{ $presion ? 'color: #9A3A22;' : '' }}">{{ $presion }}</b><span>Sintieron presión al firmar</span><small>{{ $pct($pctPresion) }} de {{ $convenios }} convenios</small></td>
            <td><b>{{ $pendientes }}</b><span>Quejas por revisar</span><small>presión o calificación mala</small></td>
        </tr>
    </table>
    <div class="ra-que" style="margin-top: 6px;"><b>¿Cómo se calcula la calificación de 0 a 100?</b> Cada respuesta «Buena» vale 100 puntos, «Regular» 50 y «Mala» 0, y se saca el promedio.
        Por ejemplo, si 8 personas dicen «Buena» y 2 «Regular», la calificación es 90. <b>Colores:</b> verde de 85 a 100 (bien), amarillo de 70 a 84 (aceptable, hay que cuidar) y rojo menos de 70 (hay que atender).</div>

    {{-- Mejores y peores evaluados --}}
    @if (empty($rk['todos']))
        <div class="ra-sec">Conciliadores</div>
        <div class="ra-vacio">Ningún conciliador tiene todavía {{ $rk['minimo'] }} formularios contestados o más en este periodo, así que no se arma la comparación para no juzgar a nadie con pocas opiniones. Prueba con un periodo más largo.</div>
    @else
        <div class="ra-sec verde {{ $esPdf ? 'ra-salto' : '' }}">Los conciliadores mejor evaluados</div>
        {!! $explica(
            'Los tres conciliadores con la calificación más alta según lo que contestaron las partes que atendieron en audiencia.',
            'Cada conciliador recibe una calificación de 0 a 100 que junta cuatro preguntas: cómo fue su trato en la audiencia (vale la mitad, '.$rk['pesos']['trato'].' %), si lo sintieron imparcial ('.$rk['pesos']['parejo'].' %), si explicó los derechos ('.$rk['pesos']['derechos'].' %) y si nadie sintió presión al firmar el convenio ('.$rk['pesos']['sinPresion'].' %). Las barras de cada tarjeta muestran cada una de esas cuatro partes y abajo se explica en palabras por qué destaca. Sólo se compara a quien tiene '.$rk['minimo'].' formularios o más, para que una sola opinión no decida.'
        ) !!}
        @include('estadisticas.atencion._reporte_tarjetas', ['lista' => $rk['mejores'], 'clase' => 'bien'])

        <div class="ra-sec rojo {{ $esPdf ? 'ra-salto' : '' }}">Conciliadores que necesitan acompañamiento</div>
        @if ($rk['atencion'])
            {!! $explica(
                'Los conciliadores con la calificación más baja del periodo (menos de '.EA::BIEN.' puntos) y qué respuestas la bajaron.',
                'Es una señal para dar acompañamiento y capacitación, no una sanción. Antes de sacar conclusiones conviene leer los comentarios y las quejas de cada caso (al final del reporte), porque una persona inconforme con el resultado de su audiencia puede calificar mal aunque el trato haya sido correcto.'
            ) !!}
            @include('estadisticas.atencion._reporte_tarjetas', ['lista' => $rk['atencion'], 'clase' => 'mal'])
        @else
            <div class="ra-vacio" style="color: #1E6B3A;">Nadie más bajó de {{ EA::BIEN }} puntos: en este periodo ningún conciliador necesita acompañamiento.</div>
        @endif

        <div class="ra-junto">
        <div class="ra-sec {{ $esPdf ? 'ra-salto' : '' }}">Comparación de todos los conciliadores</div>
        {!! $explica(
            'La calificación de cada conciliador (de 0 a 100), del más alto al más bajo. En verde los mejor evaluados, en rojo los que necesitan acompañamiento y en gris el resto.',
            'La tabla de abajo desglosa de dónde sale cada calificación, columna por columna.'
        ) !!}
        @if (! empty($graficas['ranking']))
            <img class="ra-img" src="{{ GraficaSvg::uri($graficas['ranking']) }}" alt="Comparación de conciliadores">
        @endif
        </div>
        <table class="ra-t" style="margin-top: 6px;">
            <thead><tr>
                <th>Lugar</th><th class="i">Conciliador(a)</th><th>Sede</th><th>Personas que lo calificaron</th><th style="width: 90px;">Calificación final (0 a 100)</th>
                <th>Trato en audiencia (0 a 100)</th><th>Dijeron Bueno / Regular / Malo</th><th>Lo sintieron imparcial</th><th>Sintieron que favoreció al trabajador / al empleador</th><th>Sí explicó derechos</th><th>Sintieron presión al firmar</th>
            </tr></thead>
            @php
                $mej = array_column($rk['mejores'], 'nombre');
                $ate = array_column($rk['atencion'], 'nombre');
            @endphp
            @foreach ($rk['todos'] as $c)
                <tr class="{{ in_array($c['nombre'], $mej, true) ? 'bien' : (in_array($c['nombre'], $ate, true) ? 'mal' : '') }}">
                    <td><b>{{ $c['lugar'] }}º</b></td>
                    <td class="i"><b>{{ $c['nombre'] }}</b></td>
                    <td>{{ $c['sede'] }}</td>
                    <td>{{ $c['n'] }}</td>
                    <td class="i"><b style="color: {{ $tono($c['puntaje']) }};">{{ $c['puntaje'] }}</b> {!! $barra($c['puntaje']) !!}</td>
                    <td>{{ $c['m']['trato'] ?? '—' }}</td>
                    <td>{{ $c['trato']['buena'] }} / {{ $c['trato']['regular'] }} / <span style="{{ $c['trato']['mala'] ? 'color: #9A3A22; font-weight: bold;' : '' }}">{{ $c['trato']['mala'] }}</span></td>
                    <td>{{ $pct($c['m']['parejo']) }}</td>
                    <td>{{ $c['alTrab'] }} / {{ $c['alEmp'] }}</td>
                    <td>{{ $pct($c['m']['derechos']) }}</td>
                    <td style="{{ $c['presion'] ? 'color: #9A3A22; font-weight: bold;' : '' }}">{{ $c['presion'] }}{{ $c['convenios'] ? ' de '.$c['convenios'].' convenios' : '' }}</td>
                </tr>
            @endforeach
        </table>
        <table class="ra-glo" style="margin-top: 4px;">
            <tr><td class="i">Personas que lo calificaron</td><td>Cuántos formularios contestados mencionan a ese conciliador como quien llevó la audiencia.</td></tr>
            <tr><td class="i">Calificación final</td><td>La suma ponderada de las cuatro preguntas que se explica arriba (trato, imparcialidad, derechos y presión).</td></tr>
            <tr><td class="i">Trato en audiencia</td><td>Calificación de 0 a 100 de la pregunta 4 («El trato del conciliador durante su audiencia fue…»).</td></tr>
            <tr><td class="i">Bueno / Regular / Malo</td><td>Cuántas personas eligieron cada respuesta en la pregunta 4. Ejemplo: «20 / 3 / 1» son 20 que dijeron bueno, 3 regular y 1 malo.</td></tr>
            <tr><td class="i">Lo sintieron imparcial</td><td>De cada 100 personas, cuántas contestaron «No, fue parejo y justo con los dos» en la pregunta 5.</td></tr>
            <tr><td class="i">Favoreció al trabajador / al empleador</td><td>Cuántas personas sintieron que el conciliador se inclinó hacia el trabajador y cuántas hacia el empleador. Si casi todas señalan al mismo lado, conviene revisarlo.</td></tr>
            <tr><td class="i">Sí explicó derechos</td><td>De cada 100 personas, cuántas dijeron que sí les explicaron sus derechos y obligaciones (pregunta 3).</td></tr>
            <tr><td class="i">Presión al firmar</td><td>De las personas que firmaron convenio, cuántas dijeron haber sentido presión del conciliador (pregunta 7). Ejemplo: «1 de 10 convenios».</td></tr>
        </table>
        @if ($rk['pocos'])
            <div class="ra-nota"><b>Con menos de {{ $rk['minimo'] }} formularios (no se comparan todavía):</b>
                {{ collect($rk['pocos'])->map(fn ($c) => $c['nombre'].' ('.$c['n'].' '.($c['n'] === 1 ? 'formulario' : 'formularios').')')->implode(' · ') }}.</div>
        @endif
    @endif

    {{-- Cómo califican cada etapa --}}
    @php
        $conIndice = collect($etapas)->filter(fn ($e) => $e['indice'] !== null);
        $mejorE = $conIndice->sortByDesc('indice')->first();
        $peorE = $conIndice->sortBy('indice')->first();
    @endphp
    <div class="ra-sec {{ $esPdf ? 'ra-salto' : '' }}">¿Cómo calificaron cada momento de su trámite?</div>
    {!! $explica(
        'El trámite tiene tres momentos en los que la persona trata con nuestro personal: (1) la recepción en la sede, cuando llega y la reciben; (2) el registro de su solicitud, con quien captura sus datos para iniciar el trámite; y (3) la audiencia con el conciliador. En cada uno la persona dijo si la atención fue buena, regular o mala.',
        'Las barras cuentan cuántas personas eligieron cada respuesta en cada momento: verde «Buena», amarillo «Regular» y rojo «Mala». La tabla trae la calificación de 0 a 100 y los porcentajes. El momento con más barras rojas es donde más hay que mejorar.',
        $mejorE && $peorE && $mejorE['nombre'] !== $peorE['nombre']
            ? 'lo mejor calificado fue '.mb_strtolower($nombreEtapa($mejorE['nombre'])).' ('.$mejorE['indice'].' de 100) y lo más bajo, '.mb_strtolower($nombreEtapa($peorE['nombre'])).' ('.$peorE['indice'].' de 100).'
            : null
    ) !!}
    <table class="ra-graf">
        <tr>
            <td style="width: 55%;"><img src="{{ GraficaSvg::uri($graficas['etapas']) }}" alt="Calificación por momento del trámite"></td>
            <td style="width: 45%;">
                <table class="ra-t">
                    <tr><th class="i">Momento del trámite</th><th>Calificación (0 a 100)</th><th>Dijeron «Buena»</th><th>Dijeron «Regular»</th><th>Dijeron «Mala»</th></tr>
                    @foreach ($etapas as $n => $e)
                        <tr>
                            <td class="i"><b>{{ $nombreEtapa($e['nombre']) }}</b><br><small style="color: #8A9899;">pregunta {{ $n }} · {{ $e['n'] }} respuestas</small>{!! $barra($e['indice']) !!}</td>
                            <td><b style="color: {{ $tono($e['indice']) }};">{{ $e['indice'] ?? '—' }}</b></td>
                            <td>{{ $e['buena'] }} personas<br><small>{{ $pct($e['pctBuena']) }}</small></td>
                            <td>{{ $e['regular'] }} personas<br><small>{{ $pct($e['pctRegular']) }}</small></td>
                            <td style="{{ $e['mala'] ? 'color: #9A3A22;' : '' }}">{{ $e['mala'] }} personas<br><small>{{ $pct($e['pctMala']) }}</small></td>
                        </tr>
                    @endforeach
                </table>
                <div class="ra-nota">Los porcentajes dicen de cada 100 personas cuántas eligieron esa respuesta en ese momento del trámite.</div>
            </td>
        </tr>
    </table>

    <div class="ra-junto">
        <div class="ra-sec">¿Cuántas personas contestaron {{ mb_strtolower($serie['texto']) }}?</div>
        {!! $explica('Cuántos formularios llegaron '.mb_strtolower($serie['texto']).'. Sirve para saber cuánta gente está opinando y en qué días hubo más respuestas.', 'Una barra alta es un '.($serie['unidad'] === 'Mes' ? 'mes' : 'día').' con muchas respuestas; un hueco es un '.($serie['unidad'] === 'Mes' ? 'mes' : 'día').' en que nadie contestó (por ejemplo, fines de semana o días inhábiles).') !!}
        <img class="ra-img" src="{{ GraficaSvg::uri($graficas['serie']) }}" alt="Formularios contestados">
    </div>
    @if (! empty($graficas['tendencia']))
        <div class="ra-junto">
            <div class="ra-sec">¿Mejoró o empeoró la calificación con el tiempo?</div>
            {!! $explica('La calificación de 0 a 100 '.mb_strtolower($serie['texto']).': la línea verde oscuro es la calificación general (los tres momentos del trámite) y la dorada, la del conciliador en la audiencia.', 'Si la línea baja en ciertos días, conviene revisar qué pasó en esas audiencias (comentarios y quejas). Los días con pocas respuestas pueden subir o bajar mucho por una sola opinión.') !!}
            <img class="ra-img" src="{{ GraficaSvg::uri($graficas['tendencia']) }}" alt="Tendencia de la calificación">
        </div>
    @endif

    {{-- Por sede --}}
    @if (! empty($graficas['sedes']))
        @php
            $sedesC = collect($porSede)->filter(fn ($s) => $s['conciliador'] !== null);
            $sMejor = $sedesC->sortByDesc('conciliador')->first();
            $sPeor = $sedesC->sortBy('conciliador')->first();
        @endphp
        <div class="ra-sec {{ $esPdf ? 'ra-salto' : '' }}">¿Cómo califican a cada sede?</div>
        {!! $explica(
            'La calificación de 0 a 100 de los tres momentos del trámite en cada sede: recepción (gris), registro de la solicitud (verde) y audiencia con el conciliador (dorado).',
            'Compara las sedes entre sí: una barra más baja indica en qué sede y en qué momento hay que poner atención. La tabla agrega cuántas personas contestaron, cuántas dieron al menos una calificación «Mala», y los porcentajes de derechos explicados e imparcialidad.',
            $sMejor && $sPeor && $sMejor['etiqueta'] !== $sPeor['etiqueta'] ? 'la audiencia mejor calificada fue en '.$sMejor['etiqueta'].' ('.$sMejor['conciliador'].') y la más baja en '.$sPeor['etiqueta'].' ('.$sPeor['conciliador'].').' : null
        ) !!}
        <img class="ra-img" src="{{ GraficaSvg::uri($graficas['sedes']) }}" alt="Calificación por sede">
        <table class="ra-t">
            <tr><th class="i">Sede</th><th>Personas que contestaron</th><th>Recepción (0 a 100)</th><th>Registro de la solicitud (0 a 100)</th><th>Audiencia con el conciliador (0 a 100)</th><th>Dieron al menos una «Mala»</th><th>Sí les explicaron derechos</th><th>Lo sintieron imparcial</th><th>Presión al firmar</th></tr>
            @foreach ($porSede as $s)
                <tr>
                    <td class="i"><b>{{ $s['etiqueta'] }}</b></td><td>{{ $s['n'] }}</td>
                    @foreach (['recepcion', 'captura', 'conciliador'] as $k)<td><b style="color: {{ $tono($s[$k]) }};">{{ $s[$k] ?? '—' }}</b></td>@endforeach
                    <td>{{ $s['malas'] }}</td><td>{{ $pct($s['informado']) }}</td><td>{{ $pct($s['equilibrado']) }}</td>
                    <td>{{ $s['presion'] }}{{ $s['convenios'] ? ' de '.$s['convenios'].' convenios' : '' }}</td>
                </tr>
            @endforeach
        </table>
    @endif

    {{-- Imparcialidad, derechos y presión --}}
    @php
        $fpp = $imparcialidad['favorecePorParte'];
        $hacia = $fav['trabajador'] > $fav['empleador'] * 1.5 ? 'al trabajador' : ($fav['empleador'] > $fav['trabajador'] * 1.5 ? 'al empleador' : null);
    @endphp
    <div class="ra-junto">
    <div class="ra-sec">Imparcialidad, derechos y presión al firmar</div>
    {!! $explica(
        'Tres preguntas clave sobre la audiencia: si el conciliador fue imparcial (pregunta 5), si a la persona le explicaron sus derechos y obligaciones (pregunta 3) y si quien firmó convenio sintió presión del conciliador (pregunta 7).',
        'Cada círculo se lee como un pastel: el color más grande es la respuesta que más dieron y el número del centro es cuántas personas contestaron esa pregunta. En la tabla de abajo, la imparcialidad se separa según quién contestó: si cada parte siente que se favoreció a la otra en cantidades parecidas, es señal de equilibrio; si trabajadores y empleadores señalan al mismo lado, hay que revisarlo.',
        ($pctParejo !== null ? $pct($pctParejo).' sintió al conciliador imparcial' : '')
            .($hacia ? '; entre quienes notaron inclinación, la mayoría sintió que favoreció '.$hacia : '')
            .($derSi ? '; al '.$pct($derSi['pct']).' sí le explicaron sus derechos' : '')
            .($convenios ? '; '.$presion.' de '.$convenios.' personas con convenio dijeron sentir presión.' : '.')
    ) !!}
    <table class="ra-graf">
        <tr>
            <td style="width: 33.3%;"><b>¿El conciliador fue imparcial?</b>
                @if (! empty($graficas['imparcialidad']))<img src="{{ GraficaSvg::uri($graficas['imparcialidad']) }}" alt="">@else<div class="ra-nota">Sin respuestas.</div>@endif
            </td>
            <td style="width: 33.3%;"><b>¿Les explicaron sus derechos?</b>
                @if (! empty($graficas['derechos']))<img src="{{ GraficaSvg::uri($graficas['derechos']) }}" alt="">@else<div class="ra-nota">Sin respuestas.</div>@endif
            </td>
            <td style="width: 33.3%;"><b>¿Sintieron presión al firmar el convenio?</b>
                @if (! empty($graficas['presion']))<img src="{{ GraficaSvg::uri($graficas['presion']) }}" alt="">@else<div class="ra-nota">Sin convenios en el periodo.</div>@endif
            </td>
        </tr>
    </table>
    <table class="ra-t chica" style="margin-top: 4px;">
        <tr><th class="i">Quién contestó</th><th>«Fue parejo y justo con los dos»</th><th>Sintió que favoreció al trabajador</th><th>Sintió que favoreció al empleador</th></tr>
        @foreach ($fpp as $parte => $c)
            <tr><td class="i">{{ $parte === 'trabajadora' ? 'Trabajadores' : 'Empleadores' }}</td><td>{{ $c['equilibrado'] }}</td><td>{{ $c['trabajador'] }}</td><td>{{ $c['empleador'] }}</td></tr>
        @endforeach
    </table>
    </div>

    {{-- Resultado --}}
    @if ($resultado['comparables'])
        <div class="ra-junto">
        <div class="ra-sec">¿Las partes saben en qué terminó su audiencia?</div>
        {!! $explica(
            'Comparamos lo que la persona dijo que pasó en su audiencia (pregunta 6: si llegaron a un convenio o no) con lo que quedó registrado en SICONCILIO.',
            'Si coincide, la persona entendió el resultado de su trámite. Si no coincide, puede ser que no le quedó claro qué firmó (por ejemplo, cree que hubo convenio y se emitió constancia de no conciliación) o que hay un error en el registro; en ambos casos conviene revisar el expediente.',
            'coincide en '.$resultado['coinciden'].' de '.$resultado['comparables'].' casos ('.$pct($resultado['pct']).').'
        ) !!}
        <table class="ra-graf">
            <tr>
                <td style="width: 30%;">
                    <table class="ra-cifras" style="margin: 0;"><tr><td style="width: 100%; border-color: {{ $tono($resultado['pct']) }};"><b style="color: {{ $tono($resultado['pct']) }};">{{ $pct($resultado['pct']) }}</b><span>sí coincide con lo registrado</span><small>{{ $resultado['coinciden'] }} de {{ $resultado['comparables'] }} casos</small></td></tr></table>
                </td>
                <td style="width: 70%;">
                    <table class="ra-t chica">
                        <tr><th class="i">La persona contestó</th><th>En SICONCILIO: con convenio</th><th>En SICONCILIO: sin convenio</th></tr>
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
        <div class="ra-sec {{ $esPdf ? 'ra-salto' : '' }}">Registro de la solicitud: calificación de quien capturó</div>
        {!! $explica(
            'La calificación de 0 a 100 que recibió cada persona del equipo que captura las solicitudes (pregunta 2: «La atención de quien registró su solicitud para iniciar el trámite fue…»).',
            'La barra muestra la calificación; «Dieron al menos una Mala» cuenta los formularios con alguna respuesta «Mala» en ese caso (en cualquier momento del trámite). Con menos de '.EA::MINIMO.' formularios la calificación es poco confiable.'
        ) !!}
        <table class="ra-t">
            <tr><th class="i">Quién capturó</th><th>Personas que contestaron</th><th style="width: 120px;">Calificación del registro (0 a 100)</th><th>Dieron al menos una «Mala»</th><th>Nota</th></tr>
            @foreach ($capturistas as $c)
                <tr>
                    <td class="i"><b>{{ $c['etiqueta'] }}</b></td><td>{{ $c['n'] }}</td>
                    <td class="i"><b style="color: {{ $tono($c['captura']) }};">{{ $c['captura'] ?? '—' }}</b> {!! $barra($c['captura']) !!}</td>
                    <td>{{ $c['malas'] }}</td>
                    <td>{{ $c['suficiente'] ? '' : 'Pocos formularios' }}</td>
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
            <div class="ra-sec ra-salto">Lo que escribieron las partes</div>
            {!! $explica('Los comentarios que las personas escribieron, tal cual, junto a la pregunta en la que los dejaron.', '«Sobre» es la persona del CCL a la que se refiere el comentario (el conciliador en las preguntas de audiencia o quien capturó en la de registro). Primero van los negativos (los que conviene atender) y luego los positivos.') !!}
            @foreach ([['Comentarios negativos', $malosC, '#9A3A22'], ['Comentarios positivos', $buenosC, '#1E6B3A']] as [$tit, $lista, $col])
                @if ($lista->isNotEmpty())
                    <div style="font-weight: bold; color: {{ $col }}; margin: 6px 0 2px;">{{ $tit }} ({{ $lista->count() }}{{ $lista->count() >= 20 ? ' más recientes' : '' }})</div>
                    <table class="ra-t chica">
                        <tr><th>Fecha</th><th>Folio</th><th>Sede</th><th>Quién contestó</th><th class="i">Pregunta</th><th>Respuesta</th><th class="i">Sobre</th><th class="i">Comentario</th></tr>
                        @foreach ($lista as $c)
                            <tr><td>{{ $c['fecha'] }}</td><td>{{ $c['folio'] }}</td><td>{{ $c['sede'] }}</td><td>{{ $c['parte'] }}</td><td class="i">{{ $c['pregunta'] }}</td><td>{{ $c['respuesta'] }}</td><td class="i">{{ $c['persona'] ?: '—' }}</td><td class="i">{{ $c['texto'] }}</td></tr>
                        @endforeach
                    </table>
                @endif
            @endforeach
        @endif
        @if (! empty($alertas))
            <div class="ra-sec">Quejas del periodo ({{ count($alertas) }} · {{ $pendientes }} sin revisar)</div>
            {!! $explica('Los casos en los que alguien dijo haber sentido presión al firmar el convenio, o calificó «Mala» alguna atención y dejó un comentario.', '«Seguimiento» indica si alguien del CCL ya revisó el caso (Atendida) o sigue pendiente; en «Nota» va lo que se hizo. Se revisan desde la pantalla de estadísticas de atención.') !!}
            <table class="ra-t chica">
                <tr><th>Fecha</th><th>Folio</th><th>Sede</th><th>Quién contestó</th><th class="i">Conciliador(a)</th><th>Seguimiento</th><th class="i">Nota</th></tr>
                @foreach (array_slice($alertas, 0, 60) as $a)
                    <tr><td>{{ $a['fecha'] }}</td><td>{{ $a['folio'] }}</td><td>{{ $a['sede'] }}</td><td>{{ $a['parte'] }}</td><td class="i">{{ $a['conciliador'] ?? '—' }}</td>
                        <td style="{{ $a['seguimiento'] === 'atendida' ? 'color: #1E6B3A;' : 'color: #9A3A22; font-weight: bold;' }}">{{ $a['seguimiento'] === 'atendida' ? 'Atendida' : 'Pendiente' }}</td><td class="i">{{ $a['nota'] ?? '' }}</td></tr>
                @endforeach
            </table>
        @endif
    @endif
    @endif

    <div class="ra-junto">
    <div class="ra-sec">Glosario: qué significa cada término</div>
    <table class="ra-glo">
        <tr><td class="i">Calificación de 0 a 100</td><td>Promedio de las respuestas: «Buena» vale 100, «Regular» 50 y «Mala» 0. La calificación general junta la recepción, el registro de la solicitud y la audiencia.</td></tr>
        <tr><td class="i">Calificación final del conciliador</td><td>Junta cuatro preguntas: trato en la audiencia ({{ $rk['pesos']['trato'] }} %), imparcialidad ({{ $rk['pesos']['parejo'] }} %), explicación de derechos ({{ $rk['pesos']['derechos'] }} %) y que nadie sintiera presión al firmar ({{ $rk['pesos']['sinPresion'] }} %). Si a alguien le falta una (por ejemplo, no tuvo convenios), su peso se reparte entre las demás.</td></tr>
        <tr><td class="i">Mínimo de formularios</td><td>Sólo se compara a quien tiene {{ $rk['minimo'] }} formularios contestados o más en el periodo; con menos, una sola opinión movería demasiado la calificación.</td></tr>
        <tr><td class="i">Imparcial</td><td>La persona contestó «No, fue parejo y justo con los dos» a la pregunta «¿sintió que el conciliador(a) favoreció a alguien?».</td></tr>
        <tr><td class="i">Queja por revisar</td><td>Formulario con presión al firmar el convenio, o con una calificación «Mala» y comentario, que nadie ha marcado como revisado.</td></tr>
        <tr><td class="i">Contestaron el correo</td><td>De cada 100 formularios enviados por correo en el periodo, cuántos se contestaron.</td></tr>
        <tr><td class="i">Periodo</td><td>Cuenta la fecha en que la persona contestó el formulario. El formulario existe desde el {{ \Carbon\Carbon::parse($inicio)->format('d/m/Y') }}.</td></tr>
    </table>
    </div>
</div>
