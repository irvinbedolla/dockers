{{--
    Listados del inventario en PDF (dompdf, A4 vertical), de "Exportar datos":
    App\Http\Controllers\InventarioExportarController y App\Support\InventarioPdf.
    $tablas trae las tablas elegidas (dispositivos, consumibles, no_localizados, consumibles_no_localizados);
    cada una sale en su propia hoja con encabezado institucional, su tabla
    (vista parcial con el mismo nombre) y firmas de Elaboró, Revisó y Vo. Bo.
    El "Página X de Y" lo escribe InventarioPdf.
--}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Inventario · {{ $fecha }}</title>
    <style>
        /* A4 vertical y compacto para que quepan más renglones por hoja. */
        @page { margin: 8mm 7mm 10mm; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 6.8pt; color: #000; margin: 0; }

        .pie { position: fixed; bottom: -6mm; left: 0; right: 0; font-size: 6pt; color: #555; }
        .salto { page-break-before: always; }

        .encabezado { width: 100%; border-collapse: collapse; }
        .encabezado td { vertical-align: middle; padding: 0; }
        .encabezado img { height: 30px; }
        .delegacion { text-align: right; font-size: 10.5pt; font-weight: bold; font-style: italic; }

        .titulos { width: 100%; border-collapse: collapse; margin: 4px 0 3px; }
        .titulos td { text-align: center; font-weight: bold; padding: 2px; }
        .titulos .uno { background: #D9D9D9; font-size: 8.5pt; }
        .titulos .dos { font-size: 7.5pt; }
        .datos { margin-bottom: 4px; font-size: 7pt; }

        table.lista { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .lista th { background: #D9D9D9; font-size: 6pt; padding: 3px 1.5px; border: 1px solid #A6A6A6; }
        .lista td { padding: 2px 1.5px; border: 1px solid #BFBFBF; text-align: center; vertical-align: middle; word-wrap: break-word; line-height: 1.15; }
        .lista tr:nth-child(even) td { background: #F2F2F2; }
        .lista td.texto { text-align: left; }
        .lista .chico { font-size: 5.6pt; }
        .vacio { padding: 12px !important; color: #555; }

        table.firmas { width: 100%; margin-top: 30px; border-collapse: collapse; page-break-inside: avoid; }
        .firmas td { width: 33.3%; text-align: center; padding: 0 14px; vertical-align: top; font-size: 7pt; }
        .firmas .linea { border-top: 1px solid #000; padding-top: 3px; }
    </style>
</head>
<body>
    <div class="pie">
        <span>Generado el {{ now()->format('d/m/Y H:i') }}</span>
    </div>

    @foreach ($tablas as $tabla)
        <div @if (! $loop->first) class="salto" @endif>
            <table class="encabezado">
                <tr>
                    <td style="width: 45%;">@if ($logo)<img src="{{ $logo }}" alt="Centro de Conciliación Laboral de Michoacán">@endif</td>
                    <td class="delegacion">DELEGACIÓN ADMINISTRATIVA</td>
                </tr>
            </table>

            @include('administracion.inventario.pdf.'.$tabla)

            <table class="firmas">
                <tr>
                    <td><div class="linea">ELABORÓ<br>{{ mb_strtoupper($elaboro->name ?? '') }}</div></td>
                    <td><div class="linea">REVISÓ<br>{{ $reviso ?? '' }}&nbsp;</div></td>
                    <td><div class="linea">Vo. Bo.<br>&nbsp;</div></td>
                </tr>
            </table>
        </div>
    @endforeach
</body>
</html>
