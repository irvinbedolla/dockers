<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $titulo }} · {{ $periodo }}</title>
    {{-- PDF de /estadisticas/cifras (dompdf). Datos: App\Support\CifrasMedida::armar. --}}
    @php use App\Support\CifrasMedida as CM; @endphp
    <style>
        @page { margin: 34px 38px 44px; }
        body { margin: 0; font-family: DejaVu Sans, Arial, sans-serif; color: #2E3C3D; font-size: 10px; }
        .cab { width: 100%; border-collapse: collapse; }
        .cab td { vertical-align: middle; }
        .h1 { font-size: 22px; font-weight: bold; color: #4A6163; }
        .h2 { font-size: 12px; color: #496163; font-weight: bold; margin-top: 3px; }
        .gen { font-size: 8px; color: #8A9899; text-align: right; }
        .franja { height: 4px; background: #496163; margin: 8px 0 14px; }
        .franja span { display: block; width: 110px; height: 4px; background: #CEA845; }
        .tarjetas { width: 100%; border-collapse: separate; border-spacing: 10px 10px; margin: 0 -10px; }
        .tarjetas td { width: 50%; border: 1px solid #DDE4E4; border-radius: 10px; padding: 16px 16px; vertical-align: middle; }
        .num { font-size: 26px; font-weight: bold; color: #B8922F; }
        .etq { font-size: 9.5px; font-weight: bold; color: #4A5658; text-transform: uppercase; margin-top: 3px; }
        .sec { font-size: 11px; font-weight: bold; color: #fff; background: #354647; padding: 4px 8px; margin: 14px 0 6px; }
        .t { width: 100%; border-collapse: collapse; }
        .t th { background: #496163; color: #fff; font-size: 8px; padding: 4px; border: 1px solid #3A4E50; }
        .t td { border: 1px solid #DDE4E4; padding: 4px; font-size: 8.5px; }
        .t .n { text-align: right; }
        .t tr.tot td { font-weight: bold; background: #EEF2F2; }
        .aviso { background: #FBF4E1; color: #6B5310; padding: 6px 8px; margin-bottom: 4px; font-size: 8.5px; }
        .glo td { padding: 2px 4px; vertical-align: top; font-size: 8.5px; color: #4A5658; }
        .glo td.i { font-weight: bold; color: #2E3C3D; width: 150px; }
    </style>
</head>
<body>
    <table class="cab">
        <tr>
            <td style="width: 72px;"><img src="{{ public_path('assets/images/logo-ccl.png') }}" style="width: 62px;" alt=""></td>
            <td>
                <div class="h1">{{ $titulo }}</div>
                <div class="h2">Centro de Conciliación Laboral del Estado de Michoacán · {{ $periodo }} · {{ $sedeTexto }}</div>
            </td>
            <td class="gen">Generado el {{ $generado->format('d/m/Y H:i') }}{{ ! empty($por) ? ' por '.$por : '' }}</td>
        </tr>
    </table>
    <div class="franja"><span></span></div>

    @foreach ($avisos as $a)<div class="aviso">{{ $a }}</div>@endforeach

    <table class="tarjetas">
        @foreach (array_chunk($metricas, 2) as $par)
            <tr>
                @foreach ($par as $k)
                    <td @if (count($par) === 1) colspan="2" @endif><div class="num">{{ CM::formato($total[$k], $k) }}</div><div class="etq">{{ CM::METRICAS[$k][0] }}</div></td>
                @endforeach
            </tr>
        @endforeach
    </table>

    <div class="sec">¿De dónde sale cada cifra?</div>
    <table class="t">
        <tr><th>Parte del periodo</th><th>Fuente</th>@foreach ($metricas as $k)<th>{{ CM::METRICAS[$k][0] }}</th>@endforeach</tr>
        @foreach ($partes as $p)
            @php $c = $p['cifras'] + ['efectividad' => null]; @endphp
            <tr><td>{{ $p['desde']->format('d/m/Y') }} al {{ $p['hasta']->format('d/m/Y') }}</td><td>{{ $p['fuente'] }}</td>
                @foreach ($metricas as $k)<td class="n">{{ $k === 'efectividad' ? '' : CM::formato($c[$k], $k) }}</td>@endforeach</tr>
        @endforeach
        <tr class="tot"><td colspan="2">Total</td>@foreach ($metricas as $k)<td class="n">{{ CM::formato($total[$k], $k) }}</td>@endforeach</tr>
    </table>
    <div style="font-size: 8px; color: #6B7A7B; margin-top: 3px;">Lo anterior al {{ $corte->format('d/m/Y') }} es el histórico del Centro (cifras reales de antes del sistema); desde esa fecha cuenta el SICONCILIO.</div>

    @if ($porDelegacion)
        <div class="sec">Por delegación · lo registrado en el SICONCILIO del {{ $porDelegacionTexto }}</div>
        <table class="t">
            <tr><th>Delegación</th>@foreach ($metricas as $k)<th>{{ CM::METRICAS[$k][0] }}</th>@endforeach</tr>
            @foreach (CM::SEDES as $s => $o)
                <tr><td>{{ $s }} (con {{ $o }})</td>@foreach ($metricas as $k)<td class="n">{{ CM::formato($porDelegacion[$s][$k] ?? null, $k) }}</td>@endforeach</tr>
            @endforeach
            <tr class="tot"><td>Total</td>@foreach ($metricas as $k)<td class="n">{{ CM::formato($porDelegacion['total'][$k] ?? null, $k) }}</td>@endforeach</tr>
        </table>
    @endif

    <div class="sec">Cómo se cuenta cada cifra</div>
    <table class="glo">
        @foreach ($metricas as $k)<tr><td class="i">{{ CM::METRICAS[$k][0] }}</td><td>{{ CM::COMO[$k] }}</td></tr>@endforeach
    </table>

    <script type="text/php">
        if (isset($pdf)) {
            $pdf->page_text($pdf->get_width() - 110, $pdf->get_height() - 26, "Página {PAGE_NUM} de {PAGE_COUNT}", null, 7, [0.45, 0.5, 0.5]);
        }
    </script>
</body>
</html>
