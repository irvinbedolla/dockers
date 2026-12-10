<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;

/**
 * PDF de listados del inventario (dispositivos, consumibles, no localizados):
 * A4 vertical; cada tabla en su propia hoja, con encabezado institucional y
 * firmas; "Página X de Y" en todo el documento.
 * Documento: administracion.inventario.pdf.listado; una vista parcial por tabla.
 */
class InventarioPdf
{
    /**
     * @param  string[]  $tablas  dispositivos, consumibles, no_localizados y/o consumibles_no_localizados, en el orden en que salen
     * @param  array  $datos  colecciones que usan esas vistas (dispositivos, consumibles, noLocalizados, consumiblesNoLocalizados)
     */
    public static function listado(array $tablas, array $datos, string $archivo)
    {
        $pdf = Pdf::loadView('administracion.inventario.pdf.listado', $datos + [
            'tablas'  => $tablas,
            'fecha'   => now()->format('d/m/Y'),
            'elaboro' => auth()->user(),
            'logo'    => self::logo(),
        ])->setPaper('a4', 'portrait');

        // dompdf no conoce el total de páginas desde CSS; se escribe ya renderizado.
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $lienzo = $dompdf->getCanvas();
        $lienzo->page_text($lienzo->get_width() - 80, $lienzo->get_height() - 19, 'Página {PAGE_NUM} de {PAGE_COUNT}',
            $dompdf->getFontMetrics()->getFont('Helvetica'), 6, [0.33, 0.33, 0.33]);

        return $pdf->stream($archivo);
    }

    /** Logo institucional embebido (dompdf no siempre puede leer rutas del disco). */
    public static function logo(): ?string
    {
        $ruta = public_path('assets/images/correo/logo-ccl-correo.png');

        return is_file($ruta) ? 'data:image/png;base64,'.base64_encode(file_get_contents($ruta)) : null;
    }
}
