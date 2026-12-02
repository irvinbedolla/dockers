<?php

namespace App\Support;

use Barryvdh\DomPDF\Facade\Pdf;

/**
 * PDF de listados del inventario (dispositivos, consumibles, no localizados):
 * carta horizontal, encabezado institucional, firmas y "Página X de Y".
 * Las vistas extienden administracion.inventario.pdf._listado.
 */
class InventarioPdf
{
    public static function listado(string $vista, array $datos, string $archivo)
    {
        $pdf = Pdf::loadView($vista, $datos + [
            'fecha'   => now()->format('d/m/Y'),
            'elaboro' => auth()->user(),
            'logo'    => self::logo(),
        ])->setPaper('letter', 'landscape');

        // dompdf no conoce el total de páginas desde CSS; se escribe ya renderizado.
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $lienzo = $dompdf->getCanvas();
        $lienzo->page_text($lienzo->get_width() - 105, $lienzo->get_height() - 28, 'Página {PAGE_NUM} de {PAGE_COUNT}',
            $dompdf->getFontMetrics()->getFont('Helvetica'), 7, [0.33, 0.33, 0.33]);

        return $pdf->stream($archivo);
    }

    /** Logo institucional embebido (dompdf no siempre puede leer rutas del disco). */
    public static function logo(): ?string
    {
        $ruta = public_path('assets/images/correo/logo-ccl-correo.png');

        return is_file($ruta) ? 'data:image/png;base64,'.base64_encode(file_get_contents($ruta)) : null;
    }
}
