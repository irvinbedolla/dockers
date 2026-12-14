<?php

namespace App\Http\Controllers\Api\Sinotifico;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Sinotifico\Acceso;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * "Ver como": notificadores cuyo panel puede abrir un Super Usuario. Sólo los
 * activos; los dados de baja no aparecen. La vista en sí la resuelve
 * AccesoSinotifico con la cabecera X-Ver-Como.
 */
class VerComoController extends Controller
{
    public function notificadores(Request $request): JsonResponse
    {
        abort_unless(Acceso::puedeVerComo($request->user()), 403, 'Sólo un Super Usuario puede ver el panel de un notificador.');

        $notificadores = User::role('Notificador')
            ->where('estatus', 'Activo')
            ->orderBy('delegacion')->orderBy('name')
            ->get(['id', 'name', 'delegacion']);

        return response()->json([
            'data' => $notificadores->map(fn (User $u) => [
                'id' => $u->id,
                'nombre' => $u->name,
                'sede' => $u->delegacion,
            ])->values(),
        ]);
    }
}
