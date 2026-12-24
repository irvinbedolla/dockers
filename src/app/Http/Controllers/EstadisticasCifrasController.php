<?php

namespace App\Http\Controllers;

use App\Support\CifrasMedida;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;

/**
 * /estadisticas/cifras: cifras a la medida (App\Support\CifrasMedida) en
 * pantalla, en imagen (se genera en el navegador) y en PDF.
 */
class EstadisticasCifrasController extends Controller
{
    public function index(Request $request)
    {
        return view('estadisticas.cifras.index', CifrasMedida::armar(CifrasMedida::filtros($request)));
    }

    public function pdf(Request $request)
    {
        $datos = CifrasMedida::armar(CifrasMedida::filtros($request)) + ['por' => $request->user()->name];

        return Pdf::loadView('estadisticas.cifras.pdf', $datos)
            ->setPaper('letter', 'portrait')
            ->setOption('isPhpEnabled', true)
            ->download($datos['archivo'].'.pdf');
    }
}
