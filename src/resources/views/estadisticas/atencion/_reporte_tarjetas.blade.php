{{-- Tarjetas de los mejores evaluados ($clase = 'bien') o de los que necesitan atención ('mal'). Las usa estadisticas.atencion._reporte. --}}
<table class="ra-cards">
    <tr>
        @foreach ($lista as $c)
            @php
                [$color, $fondo] = $clase === 'bien' ? ($medallas[$c['lugar']] ?? ['#496163', '#EEF2F2']) : ['#B35A47', '#FBEFEC'];
                $razones = $clase === 'bien' ? $c['fuertes'] : $c['debiles'];
                $cita = $clase === 'bien' ? ($c['buenos'][0] ?? null) : ($c['malos'][0] ?? null);
            @endphp
            <td class="ra-card {{ $clase }}">
                <table style="width: 100%; border-collapse: collapse;">
                    <tr>
                        <td style="width: 36px; vertical-align: top;"><div class="ra-medalla" style="background: {{ $fondo }}; color: {{ $color }}; border: 2px solid {{ $color }};">{{ $c['lugar'] }}º</div></td>
                        <td style="vertical-align: top;">
                            <div class="ra-nombre">{{ $c['nombre'] }}</div>
                            <div class="ra-meta">{{ $c['sede'] }} · lo calificaron {{ $c['n'] }} personas</div>
                        </td>
                        <td class="ra-punt" style="color: {{ $tono($c['puntaje']) }};">{{ $c['puntaje'] }}<small>calificación de 100</small></td>
                    </tr>
                </table>
                <table class="ra-met">
                    @foreach (['trato' => 'Trato', 'parejo' => 'Imparcial', 'derechos' => 'Explicó derechos', 'sinPresion' => 'Firmó sin presión'] as $k => $et)
                        <tr><td class="e">{{ $et }}</td><td>{!! $barra($c['m'][$k]) !!}</td><td class="v">{{ $c['m'][$k] === null ? '—' : (int) round($c['m'][$k]) }}</td></tr>
                    @endforeach
                </table>
                <b style="font-size: 8px; color: {{ $clase === 'bien' ? '#1E6B3A' : '#9A3A22' }};">{{ $clase === 'bien' ? '¿Por qué destaca?' : '¿Qué lo bajó?' }}</b>
                <ul class="ra-porque">
                    @foreach ($razones as $t)<li>{{ $t }}</li>@endforeach
                </ul>
                @if ($cita)
                    <div class="ra-cita">«{{ \Illuminate\Support\Str::limit($cita, 160) }}»</div>
                @endif
            </td>
        @endforeach
        @for ($i = count($lista); $i < \App\Support\EstadisticasAtencion::DESTACADOS; $i++)
            <td style="width: 33.3%;"></td>
        @endfor
    </tr>
</table>
