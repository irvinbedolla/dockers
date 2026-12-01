<?php

namespace App\Http\Controllers;

use App\Support\ResumenAnual;
use App\Support\VerComo;
use Illuminate\Http\Request;

/**
 * "Tu año en el CCL" (App\Support\ResumenAnual): las pantallas de la historia
 * y la marca de "vista".
 */
class ResumenAnualController extends Controller
{
    public function datos(Request $request)
    {
        $usuario = $request->user();
        abort_unless(ResumenAnual::disponible($usuario), 404);

        return response()->json(ResumenAnual::historia($usuario))->header('Cache-Control', 'no-store');
    }

    /** Sólo cuando la ve la propia persona: con "Ver como" no se guarda. */
    public function visto(Request $request)
    {
        $usuario = $request->user();
        abort_unless(ResumenAnual::disponible($usuario), 404);

        if (VerComo::activo()) {
            return response()->json(['guardado' => false]);
        }

        return response()->json(['guardado' => ResumenAnual::marcarVisto($usuario)]);
    }
}
