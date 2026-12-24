{{--
    Panel estadístico → Cifras del mes: reconocimientos del mes en curso
    (App\Support\Reconocimientos) y el botón para ver y descargar la imagen.
--}}
@if (! empty($reconocimientos))
    @php $rc = $reconocimientos; @endphp
    <style>
        .rc-tarjeta { display: grid; grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr) minmax(0, 1fr) auto; gap: 14px 22px; align-items: center; margin-top: 16px; }
        @media (max-width: 1100px) { .rc-tarjeta { grid-template-columns: 1fr; } }
        .rc-tarjeta h4 { margin: 0 0 6px; font-size: 15px; font-weight: 800; color: var(--tn-tinta, #2E3C3D); }
        .rc-etq { font-size: 11.5px; font-weight: 700; letter-spacing: .03em; color: var(--tn-suave, #5E6E6F); text-transform: uppercase; margin-bottom: 4px; }
        .rc-lista { list-style: none; margin: 0; padding: 0; font-size: 13.5px; }
        .rc-lista li { display: flex; align-items: center; gap: 8px; padding: 2px 0; }
        .rc-lista .m { width: 20px; height: 20px; border-radius: 50%; display: inline-grid; place-items: center; font-size: 11px; font-weight: 800; color: #fff; flex: none; }
        .rc-lista small { color: var(--tn-tenue, #8A9899); margin-left: auto; white-space: nowrap; }
        .rc-dato { font-size: 14px; font-weight: 700; color: var(--tn-tinta, #2E3C3D); }
        .rc-dato small { display: block; font-weight: 500; color: var(--tn-tenue, #8A9899); font-size: 12px; }
        .rc-boton { display: inline-flex; align-items: center; gap: 8px; padding: 10px 16px; border-radius: 10px; background: #CEA845; color: #2E3C3D; font-weight: 800; text-decoration: none; white-space: nowrap; }
        .rc-boton:hover { color: #2E3C3D; filter: brightness(.96); }
    </style>
    <div class="tn-tarjeta rc-tarjeta">
        <div>
            <h4><i class="bi bi-award" style="color:#CEA845"></i> Reconocimientos de {{ $rc['mes'] }}</h4>
            <div class="rc-etq">Conciliadores (tabla de posiciones)</div>
            @if ($rc['conciliadores'])
                <ol class="rc-lista">
                    @foreach ($rc['conciliadores'] as $c)
                        <li><span class="m" style="background: {{ [1 => '#C9961A', 2 => '#9AA3A8', 3 => '#B0683A'][$c['lugar']] ?? '#496163' }}">{{ $c['lugar'] }}</span>{{ $c['nombre'] }}<small>{{ $c['convenios'] }} convenios{{ $c['tasa'] !== null ? ' · '.rtrim(rtrim(number_format($c['tasa'], 1), '0'), '.').' % efectividad' : '' }}</small></li>
                    @endforeach
                </ol>
            @else
                <div class="rc-dato"><small>Todavía no hay convenios en audiencia este mes.</small></div>
            @endif
        </div>
        <div>
            <div class="rc-etq">Auxiliar del mes</div>
            <div class="rc-dato">{{ $rc['auxiliar']['nombre'] ?? '—' }}@if ($rc['auxiliar'])<small>{{ $rc['auxiliar']['valor'] }} trámites · {{ $rc['auxiliar']['sede'] }}</small>@endif</div>
        </div>
        <div>
            <div class="rc-etq">Sede con mejores resultados</div>
            <div class="rc-dato">{{ $rc['sede']['sede'] ?? '—' }}@if ($rc['sede'])<small>{{ rtrim(rtrim(number_format($rc['sede']['tasaConciliacion'], 1), '0'), '.') }} % conciliación · {{ rtrim(rtrim(number_format($rc['sede']['tasaResueltos'], 1), '0'), '.') }} % resueltos</small>@endif</div>
        </div>
        <div>
            <a class="rc-boton" href="{{ route('estadisticas.reconocimientos') }}" target="_blank" rel="noopener"><i class="bi bi-image"></i> Ver y descargar la imagen</a>
            <div class="rc-dato" style="margin-top:4px"><small>Lo que va del mes · también meses anteriores</small></div>
        </div>
    </div>
@endif
