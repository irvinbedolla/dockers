<?php

namespace App\Http\Middleware\Sinotifico;

use App\Models\User;
use App\Support\Sinotifico\Acceso;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Revisa en cada petición, no solo al iniciar sesión, que la cuenta siga
 * pudiendo usar SíNotifico: si la desactivan o le quitan el permiso mientras
 * tiene un token vigente, el siguiente intento se rechaza.
 *
 * Con parámetro limita la ruta a una parte de la app:
 *   AccesoSinotifico::class.':notificar'   sólo quien tiene lista de campo;
 *   AccesoSinotifico::class.':supervisar'  sólo quien supervisa (su sede o todas).
 *
 * Con la cabecera X-Ver-Como: {id}, un Super Usuario consulta (sólo GET) lo que
 * ve ese notificador activo: la petición corre como si fuera él.
 */
class AccesoSinotifico
{
    public function handle(Request $request, Closure $next, ?string $parte = null)
    {
        $usuario = $request->user();

        if (! $usuario) {
            return response()->json(['message' => 'Inicia sesión para continuar.'], 401);
        }

        if ($usuario->estatus === 'Inactivo') {
            $usuario->currentAccessToken()?->delete();

            return response()->json([
                'message' => 'Tu cuenta se encuentra inactiva. Contacta al administrador.',
            ], 401);
        }

        if (! $usuario->tokenCan(config('sinotifico.ability'))) {
            return response()->json(['message' => 'Este acceso no es válido para SíNotifico.'], 403);
        }

        // Le quitaron el permiso con la sesión abierta: se cierra (401 = la app lo saca al login).
        if (! Acceso::puedeEntrar($usuario)) {
            $usuario->currentAccessToken()?->delete();

            return response()->json(['message' => Acceso::SIN_PERMISO], 401);
        }

        // "Ver como": un Super Usuario abre el panel de un notificador activo.
        // Sólo lectura; la sesión y su perfil siguen siendo los suyos.
        if ($parte === null && $request->hasHeader(Acceso::CABECERA_VER_COMO)
            && ! $request->attributes->has('sinotifico.ver_como_por')
            && ! $request->routeIs('sinotifico.auth.*', 'sinotifico.ver-como.*')) {
            $respuesta = $this->verComo($request, $usuario);
            if ($respuesta) {
                return $respuesta;
            }
            $usuario = $request->user();
        }

        if ($parte === 'notificar' && ! Acceso::notifica($usuario)) {
            return response()->json(['message' => 'Esta sección es sólo para notificadores.'], 403);
        }

        if ($parte === 'supervisar' && Acceso::supervisa($usuario) === null) {
            return response()->json(['message' => 'Esta sección es sólo para supervisores.'], 403);
        }

        return $next($request);
    }

    /** Cambia, sólo para esta petición, al notificador elegido; o regresa por qué no se puede. */
    private function verComo(Request $request, User $usuario): ?JsonResponse
    {
        if (! Acceso::puedeVerComo($usuario)) {
            return response()->json(['message' => 'Sólo un Super Usuario puede ver el panel de un notificador.'], 403);
        }
        if (! $request->isMethodSafe()) {
            return response()->json(['message' => 'Estás viendo el panel de otro notificador: sólo se puede consultar.'], 403);
        }

        $notificador = User::role('Notificador')->where('estatus', 'Activo')
            ->find((int) $request->header(Acceso::CABECERA_VER_COMO));
        if (! $notificador) {
            return response()->json(['message' => 'Ese notificador no existe o está dado de baja.'], 404);
        }

        // Con el mismo token (misma habilidad) para que las demás revisiones pasen igual.
        $notificador->withAccessToken($usuario->currentAccessToken());
        $request->attributes->set('sinotifico.ver_como_por', $usuario->id);
        // Sólo esta petición: la sesión del guard sigue siendo la del Super Usuario.
        $request->setUserResolver(fn () => $notificador);

        return null;
    }
}
