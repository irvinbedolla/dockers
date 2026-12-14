<?php

namespace App\Http\Controllers;

use App\Exports\EstadisticasAtencionExport;
use App\Support\EstadisticasAtencion;
use App\Support\ReporteAtencion;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

/**
 * /estadisticas/atencion: resultados del formulario de atención del trámite
 * de conciliación (App\Support\EstadisticasAtencion), su descarga en Excel y
 * el seguimiento de las alertas.
 */
class EstadisticasAtencionController extends Controller
{
    public function index(Request $request)
    {
        return view('estadisticas.atencion.index', EstadisticasAtencion::armar(EstadisticasAtencion::filtros($request), $request->user()->name));
    }

    public function descargar(Request $request)
    {
        $datos = EstadisticasAtencion::armar(EstadisticasAtencion::filtros($request), $request->user()->name);

        return Excel::download(new EstadisticasAtencionExport($datos), $datos['archivo'].'.xlsx');
    }

    /**
     * Reporte por día, mes, año o rango, una o varias sedes, en PDF (gráfico,
     * con mejores y peores evaluados), Excel o imagen (App\Support\ReporteAtencion).
     */
    public function reporte(Request $request)
    {
        $formato = $request->validate(['formato' => ['required', Rule::in(ReporteAtencion::FORMATOS)]])['formato'];
        $datos = ReporteAtencion::armar(ReporteAtencion::filtros($request), $request->user()->name);

        return match ($formato) {
            'xlsx' => Excel::download(new EstadisticasAtencionExport($datos), $datos['archivo'].'.xlsx'),
            'pdf'  => Pdf::loadView('estadisticas.atencion.reporte_pdf', $datos)
                ->setPaper('letter', 'landscape')
                ->setOption('isPhpEnabled', true)
                ->download($datos['archivo'].'.pdf'),
            'png'  => view('estadisticas.atencion.reporte_imagen', $datos),
        };
    }

    /** Marca una alerta (presión al firmar o calificación mala con comentario) como atendida. */
    public function atender(Request $request, int $id)
    {
        $datos = $request->validate(['nota' => ['nullable', 'string', 'max:1000']]);
        $ok = EstadisticasAtencion::atender($id, $datos['nota'] ?? null, $request->user()->id);

        return redirect()->to(url()->previous().'#alertas')
            ->with($ok ? 'success' : 'error', $ok ? 'Se marcó la alerta como atendida.' : 'No se encontró la alerta.');
    }
}
