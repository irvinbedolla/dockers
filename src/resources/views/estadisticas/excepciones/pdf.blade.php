<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>{{ $titulo }} · {{ $periodo }}</title>
    {{-- PDF de /estadisticas/excepciones (dompdf). Datos: App\Support\ReporteExcepcion::armar. --}}
    <style>
        @page { margin: 26px 28px 34px; }
        body { margin: 0; }
    </style>
</head>
<body>
    @include('estadisticas.excepciones._reporte', ['esPdf' => true, 'conLista' => true])
    <script type="text/php">
        if (isset($pdf)) {
            $pdf->page_text($pdf->get_width() - 110, $pdf->get_height() - 22, "Página {PAGE_NUM} de {PAGE_COUNT}", null, 7, [0.45, 0.5, 0.5]);
        }
    </script>
</body>
</html>
