{{--
    /estadisticas/atencion: ranking de conciliadores con el porqué
    (EstadisticasAtencion::ranking), tendencia por día e índice por sede.
--}}
@php
    $rk = $ranking;
    $tono = fn ($v) => $v === null ? '#A9B6B6' : ($v >= \App\Support\EstadisticasAtencion::BIEN ? '#1E7B3C' : ($v >= 70 ? '#B08A1E' : '#9A3A22'));
    $mejN = array_column($rk['mejores'], 'nombre');
    $ateN = array_column($rk['atencion'], 'nombre');
    $dias = collect($porDia ?? []);
    $tend = [
        'etiquetas' => $dias->keys()->map(fn ($d) => \Illuminate\Support\Carbon::parse($d)->format('d/m'))->values(),
        'n'         => $dias->pluck('n')->values(),
        'indice'    => $dias->map(fn ($v) => $v['suma'][1] ? (int) round($v['suma'][0] / $v['suma'][1]) : null)->values(),
        'conc'      => $dias->map(fn ($v) => $v['p4']['indice'])->values(),
    ];
    $sedesG = [
        'etiquetas' => array_column($porSede, 'etiqueta'),
        'recepcion' => array_column($porSede, 'recepcion'),
        'captura'   => array_column($porSede, 'captura'),
        'conc'      => array_column($porSede, 'conciliador'),
    ];
@endphp
<style>
    .ek-tarjetas { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 12px; }
    @media (max-width: 1100px) { .ek-tarjetas { grid-template-columns: 1fr; } }
    .ek-t { border: 1px solid var(--tn-borde); border-top: 4px solid #1E7B3C; border-radius: 10px; padding: 12px 14px; background: #fff; }
    .ek-t.is-mal { border-top-color: #9A3A22; background: #FFFBFA; }
    .ek-t__cab { display: flex; align-items: center; gap: 10px; }
    .ek-medalla { width: 36px; height: 36px; border-radius: 50%; display: grid; place-items: center; font-weight: 800; font-size: 14px; border: 2px solid; flex: none; }
    .ek-nombre { font-weight: 800; color: var(--tn-tinta); font-size: 14.5px; line-height: 1.2; }
    .ek-meta { font-size: 11.5px; color: var(--tn-tenue); }
    .ek-punt { margin-left: auto; font-size: 28px; font-weight: 800; line-height: 1; text-align: right; }
    .ek-punt small { display: block; font-size: 10px; color: var(--tn-tenue); font-weight: 600; }
    .ek-m { display: grid; grid-template-columns: 80px 1fr 34px; gap: 6px; align-items: center; font-size: 11.5px; color: var(--tn-suave); margin-top: 6px; }
    .ek-m b { text-align: right; color: var(--tn-tinta); }
    .ek-bar { height: 7px; border-radius: 4px; background: #E5EBEB; overflow: hidden; }
    .ek-bar span { display: block; height: 7px; border-radius: 4px; }
    .ek-porque { margin: 10px 0 0; padding-left: 18px; font-size: 12.5px; color: var(--tn-tinta); }
    .ek-porque li { margin-bottom: 3px; }
    .ek-cita { margin-top: 8px; padding: 6px 10px; border-left: 3px solid #8FA7A5; background: #F4F7F7; font-size: 12px; font-style: italic; color: var(--tn-suave); }
    .is-mal .ek-cita { border-left-color: #9A3A22; background: #FBEFEC; }
    .ek-graf { position: relative; height: 260px; }
    tr.ek-bien td { background: #F1F8F3 !important; }
    tr.ek-malr td { background: #FBEFEC !important; }
</style>

<div class="tn-tarjeta ea-bloque" id="ranking">
    <div class="ea-cabeza">
        <div>
            <h4 class="ea-titulo"><i class="bi bi-trophy" style="color:#CEA845"></i> Ranking de conciliadores</h4>
            <span class="ea-sub">Puntaje de 0 a 100: trato {{ $rk['pesos']['trato'] }} % · parejo con las dos partes {{ $rk['pesos']['parejo'] }} % · explicó derechos {{ $rk['pesos']['derechos'] }} % · sin presión al firmar {{ $rk['pesos']['sinPresion'] }} %. Sólo con {{ $rk['minimo'] }} respuestas o más.</span>
        </div>
    </div>
    @if (! $rk['todos'])
        <div class="ea-vacio">Ningún conciliador tiene todavía {{ $rk['minimo'] }} respuestas o más en este periodo. Prueba con un periodo más largo.</div>
    @else
        @foreach ([['mejores', 'Los mejor evaluados', false], ['atencion', 'Necesitan acompañamiento', true]] as [$clave, $titulo, $mal])
            <h5 class="ea-etq mt-2 mb-2" style="font-size:13px;color:{{ $mal ? '#9A3A22' : '#1E7B3C' }}">{{ $titulo }}</h5>
            @if (! $rk[$clave])
                <div class="ea-sub mb-2">{{ $mal ? 'Nadie más bajó de '.\App\Support\EstadisticasAtencion::BIEN.' puntos: en este periodo ningún conciliador necesita acompañamiento.' : '—' }}</div>
            @else
                <div class="ek-tarjetas mb-2">
                    @foreach ($rk[$clave] as $c)
                        @php
                            $col = $mal ? '#9A3A22' : ([1 => '#CEA845', 2 => '#8A9899', 3 => '#B7835A'][$c['lugar']] ?? '#496163');
                            $cita = $mal ? ($c['malos'][0] ?? null) : ($c['buenos'][0] ?? null);
                        @endphp
                        <div class="ek-t {{ $mal ? 'is-mal' : '' }}">
                            <div class="ek-t__cab">
                                <span class="ek-medalla" style="color:{{ $col }};border-color:{{ $col }}">{{ $c['lugar'] }}º</span>
                                <div><div class="ek-nombre">{{ $c['nombre'] }}</div><div class="ek-meta">{{ $c['sede'] }} · {{ $c['n'] }} respuestas</div></div>
                                <div class="ek-punt" style="color:{{ $tono($c['puntaje']) }}">{{ $c['puntaje'] }}<small>de 100</small></div>
                            </div>
                            @foreach (['trato' => 'Trato', 'parejo' => 'Parejo', 'derechos' => 'Derechos', 'sinPresion' => 'Sin presión'] as $k => $et)
                                <div class="ek-m"><span>{{ $et }}</span><div class="ek-bar"><span style="width:{{ (int) ($c['m'][$k] ?? 0) }}%;background:{{ $tono($c['m'][$k]) }}"></span></div><b>{{ $c['m'][$k] === null ? '—' : (int) round($c['m'][$k]) }}</b></div>
                            @endforeach
                            <ul class="ek-porque">@foreach ($mal ? $c['debiles'] : $c['fuertes'] as $t)<li>{{ $t }}</li>@endforeach</ul>
                            @if ($cita)<div class="ek-cita">«{{ \Illuminate\Support\Str::limit($cita, 180) }}»</div>@endif
                        </div>
                    @endforeach
                </div>
            @endif
        @endforeach

        <div class="table-responsive ea-scroll mt-3">
            <table class="table table-hover ea-tabla mb-0">
                <thead><tr><th>#</th><th>Conciliador(a)</th><th>Sede</th><th class="ea-num">Respuestas</th><th style="min-width:150px">Puntaje</th><th class="ea-num">Trato</th><th class="ea-num">Buena / Regular / Mala</th><th class="ea-num">Parejo</th><th class="ea-num">Favoreció T / E</th><th class="ea-num">Derechos</th><th class="ea-num">Presión</th></tr></thead>
                <tbody>
                    @foreach ($rk['todos'] as $c)
                        <tr class="{{ in_array($c['nombre'], $mejN, true) ? 'ek-bien' : (in_array($c['nombre'], $ateN, true) ? 'ek-malr' : '') }}">
                            <td><b>{{ $c['lugar'] }}</b></td>
                            <td><b>{{ $c['nombre'] }}</b></td>
                            <td>{{ $c['sede'] }}</td>
                            <td class="ea-num">{{ $c['n'] }}</td>
                            <td><div class="d-flex align-items-center gap-2"><b style="color:{{ $tono($c['puntaje']) }};width:26px">{{ $c['puntaje'] }}</b><div class="ek-bar flex-grow-1"><span style="width:{{ $c['puntaje'] }}%;background:{{ $tono($c['puntaje']) }}"></span></div></div></td>
                            <td class="ea-num">{{ $c['m']['trato'] ?? '—' }}</td>
                            <td class="ea-num">{{ $c['trato']['buena'] }} / {{ $c['trato']['regular'] }} / <span style="{{ $c['trato']['mala'] ? 'color:#9A3A22;font-weight:800' : '' }}">{{ $c['trato']['mala'] }}</span></td>
                            <td class="ea-num">{{ $pct($c['m']['parejo']) }}</td>
                            <td class="ea-num">{{ $c['alTrab'] }} / {{ $c['alEmp'] }}</td>
                            <td class="ea-num">{{ $pct($c['m']['derechos']) }}</td>
                            <td class="ea-num" style="{{ $c['presion'] ? 'color:#9A3A22;font-weight:800' : '' }}">{{ $c['presion'] }}{{ $c['convenios'] ? ' de '.$c['convenios'] : '' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if ($rk['pocos'])
            <div class="ea-sub mt-2"><b>Con pocas respuestas (fuera del ranking):</b> {{ collect($rk['pocos'])->map(fn ($c) => $c['nombre'].' ('.$c['n'].')')->implode(' · ') }}.</div>
        @endif
    @endif
</div>

<div class="row g-3">
    <div class="col-12 col-xl-7">
        <div class="tn-tarjeta ea-bloque h-100">
            <div class="ea-cabeza"><div><h4 class="ea-titulo">Tendencia</h4><span class="ea-sub">Formularios contestados por día y su índice</span></div></div>
            <div class="ek-graf"><canvas id="ekTendencia"></canvas></div>
        </div>
    </div>
    <div class="col-12 col-xl-5">
        <div class="tn-tarjeta ea-bloque h-100">
            <div class="ea-cabeza"><div><h4 class="ea-titulo">Índice por sede</h4><span class="ea-sub">Recepción, captura y conciliador(a)</span></div></div>
            <div class="ek-graf"><canvas id="ekSedes"></canvas></div>
        </div>
    </div>
</div>

<script>
(function () {
    var t = {!! json_encode($tend) !!};
    var s = {!! json_encode($sedesG, JSON_UNESCAPED_UNICODE) !!};
    function dibujar() {
        var ejes = { x: { grid: { display: false }, ticks: { color: '#5E6E6F', maxRotation: 0, autoSkip: true } } };
        var a = document.getElementById('ekTendencia');
        if (a) {
            new Chart(a.getContext('2d'), {
                data: { labels: t.etiquetas, datasets: [
                    { type: 'bar', label: 'Contestados', data: t.n, backgroundColor: '#C9D3D3', borderRadius: 3, yAxisID: 'n', order: 3 },
                    { type: 'line', label: 'Índice general', data: t.indice, borderColor: '#496163', backgroundColor: '#496163', yAxisID: 'i', spanGaps: true, pointRadius: t.n.length > 40 ? 0 : 3, tension: .3, order: 1 },
                    { type: 'line', label: 'Conciliador(a)', data: t.conc, borderColor: '#CEA845', backgroundColor: '#CEA845', yAxisID: 'i', spanGaps: true, pointRadius: t.n.length > 40 ? 0 : 3, tension: .3, order: 2 }
                ] },
                options: { responsive: true, maintainAspectRatio: false, interaction: { mode: 'index', intersect: false },
                    plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, color: '#5E6E6F' } } },
                    scales: Object.assign({}, ejes, {
                        n: { position: 'right', beginAtZero: true, grid: { display: false }, ticks: { color: '#8A9899', precision: 0 } },
                        i: { position: 'left', min: 0, max: 100, grid: { color: '#EDF1F1' }, ticks: { color: '#5E6E6F' } }
                    }) }
            });
        }
        var b = document.getElementById('ekSedes');
        if (b) {
            new Chart(b.getContext('2d'), {
                type: 'bar',
                data: { labels: s.etiquetas, datasets: [
                    { label: 'Recepción', data: s.recepcion, backgroundColor: '#8FA7A5', borderRadius: 3 },
                    { label: 'Captura', data: s.captura, backgroundColor: '#496163', borderRadius: 3 },
                    { label: 'Conciliador(a)', data: s.conc, backgroundColor: '#CEA845', borderRadius: 3 }
                ] },
                options: { responsive: true, maintainAspectRatio: false, plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, color: '#5E6E6F' } } },
                    scales: Object.assign({}, ejes, { y: { min: 0, max: 100, grid: { color: '#EDF1F1' }, ticks: { color: '#5E6E6F' } } }) }
            });
        }
    }
    function iniciar() {
        if (typeof Chart !== 'undefined') { dibujar(); return; }
        var e = document.createElement('script');
        e.src = 'https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js';
        e.onload = dibujar;
        document.head.appendChild(e);
    }
    if (document.readyState === 'complete') { iniciar(); } else { window.addEventListener('load', iniciar); }
})();
</script>
