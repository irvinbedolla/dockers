<?php

namespace App\Http\Controllers;

use App\Models\CitadoBorrado;

/**
 * Historial de citados borrados de una solicitud.
 * Sólo Super Usuario (ver routes/web.php).
 */
class CitadosBorradosController extends Controller
{
    /** Lista de la solicitud, para el modal (se carga con fetch). */
    public function lista(int $idSolicitud)
    {
        $registros = CitadoBorrado::where('id_solicitud', $idSolicitud)
            ->orderByDesc('borrado_at')
            ->orderByDesc('id')
            ->get();

        return view('solicitudes.partials.citados_borrados_lista', compact('registros'));
    }
}
