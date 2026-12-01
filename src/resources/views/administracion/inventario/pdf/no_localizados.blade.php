{{--
    Relación de dispositivos no localizados, con la explicación de cada uno
    (dompdf, carta horizontal). El "Página X de Y" lo escribe el controlador.
    Ver InventarioController::noLocalizadosPdf.
--}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Bienes no localizados · {{ $fecha }}</title>
    <style>
        @page { margin: 14mm 12mm 16mm; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 8pt; color: #000; margin: 0; }

        .pie { position: fixed; bottom: -9mm; left: 0; right: 0; font-size: 7pt; color: #555; }

        .encabezado { width: 100%; border-collapse: collapse; }
        .encabezado td { vertical-align: middle; padding: 0; }
        .encabezado img { height: 46px; }
        .delegacion { text-align: right; font-size: 14pt; font-weight: bold; font-style: italic; }

        .titulos { width: 100%; border-collapse: collapse; margin: 8px 0 6px; }
        .titulos td { text-align: center; font-weight: bold; padding: 4px; }
        .titulos .uno { background: #D9D9D9; font-size: 10.5pt; }
        .titulos .dos { font-size: 9pt; }
        .datos { margin-bottom: 6px; font-size: 8.5pt; }

        table.lista { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .lista th { background: #D9D9D9; font-size: 7.5pt; padding: 6px 3px; border: 1px solid #A6A6A6; }
        .lista td { padding: 4px 3px; border: 1px solid #BFBFBF; text-align: center; vertical-align: middle; word-wrap: break-word; }
        .lista tr:nth-child(even) td { background: #F2F2F2; }
        .lista td.explicacion { text-align: justify; }
        .vacio { padding: 18px !important; color: #555; }

        table.firmas { width: 100%; margin-top: 44px; border-collapse: collapse; page-break-inside: avoid; }
        .firmas td { width: 33.3%; text-align: center; padding: 0 22px; vertical-align: top; font-size: 8.5pt; }
        .firmas .linea { border-top: 1px solid #000; padding-top: 4px; }
    </style>
</head>
<body>
    <div class="pie">
        <span>Generado el {{ now()->format('d/m/Y H:i') }}</span>
    </div>

    <table class="encabezado">
        <tr>
            <td style="width: 45%;">@if ($logo)<img src="{{ $logo }}" alt="Centro de Conciliación Laboral de Michoacán">@endif</td>
            <td class="delegacion">DELEGACIÓN ADMINISTRATIVA</td>
        </tr>
    </table>

    <table class="titulos">
        <tr><td class="uno">CENTRO DE CONCILIACIÓN LABORAL DEL ESTADO DE MICHOACÁN DE OCAMPO</td></tr>
        <tr><td class="dos">RELACIÓN DE BIENES NO LOCALIZADOS</td></tr>
    </table>

    <div class="datos">
        <strong>FECHA:</strong> {{ $fecha }} &nbsp;&nbsp;&nbsp;
        <strong>TOTAL DE BIENES NO LOCALIZADOS:</strong> {{ $dispositivos->count() }}
    </div>

    <table class="lista">
        <thead>
            <tr>
                <th style="width: 4%;">NUM.</th>
                <th style="width: 11%;">DESCRIPCIÓN</th>
                <th style="width: 8%;">MARCA</th>
                <th style="width: 9%;">MODELO</th>
                <th style="width: 9%;">NO. DE SERIE</th>
                <th style="width: 10%;">ÚLTIMA UBICACIÓN REGISTRADA</th>
                <th style="width: 15%;">RESGUARDANTE</th>
                <th style="width: 22%;">EXPLICACIÓN</th>
                <th style="width: 12%;">REPORTADO</th>
            </tr>
        </thead>
        <tbody>
            @forelse ($dispositivos as $i => $d)
                <tr>
                    <td>{{ $i + 1 }}</td>
                    <td>{{ $d->descripcion }}</td>
                    <td>{{ $d->marca }}</td>
                    <td>{{ $d->modelo }}</td>
                    <td>{{ $d->numero_serie ?: 'SN' }}</td>
                    <td>{{ $d->ubicacion }}</td>
                    <td>
                        {{ $d->resguardante_nombre ?: 'SIN RESGUARDANTE' }}
                        @if ($d->resguardante_puesto)<br><span style="font-size: 6.8pt;">{{ $d->resguardante_puesto }}</span>@endif
                    </td>
                    <td class="explicacion">{{ $d->no_localizado_motivo }}</td>
                    <td>
                        {{ $d->no_localizado_at?->format('d/m/Y') }}
                        @if ($d->reportoNoLocalizado)<br><span style="font-size: 6.8pt;">{{ mb_strtoupper($d->reportoNoLocalizado->name) }}</span>@endif
                    </td>
                </tr>
            @empty
                <tr><td colspan="9" class="vacio">No hay bienes marcados como no localizados.</td></tr>
            @endforelse
        </tbody>
    </table>

    <table class="firmas">
        <tr>
            <td><div class="linea">ELABORÓ<br>{{ mb_strtoupper($elaboro->name ?? '') }}</div></td>
            <td><div class="linea">REVISÓ<br>&nbsp;</div></td>
            <td><div class="linea">Vo. Bo.<br>&nbsp;</div></td>
        </tr>
    </table>
</body>
</html>
