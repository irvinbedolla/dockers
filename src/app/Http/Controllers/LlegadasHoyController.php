<?php

namespace App\Http\Controllers;

use App\Support\LlegadasHoy;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * "Llegadas hoy" (App\Support\LlegadasHoy): audiencias, ratificaciones y
 * cumplimientos del día con quién ya llegó.
 *
 *   - La recepción (Morelia 02 y la General, cada una en sus sedes) y el
 *     Super Usuario marcan.
 *   - El conciliador consulta (por omisión ve lo suyo, sin ratificaciones,
 *     que no lleva) y anota sus propias observaciones en sus audiencias.
 *   - Al conciliador asignado le llega el aviso con sonido (avisos(), que
 *     consulta llegadas/_avisos desde el layout).
 */
class LlegadasHoyController extends Controller
{
    public function index(Request $request)
    {
        $usuario = $request->user();
        abort_unless(LlegadasHoy::puedeVer($usuario), 403);

        $sedes = LlegadasHoy::sedes($usuario);
        $sede  = $this->sede($request, $sedes);
        $tipos = LlegadasHoy::tiposPara($usuario);
        $tipo  = array_key_exists((string) $request->query('tipo'), $tipos) ? (string) $request->query('tipo') : 'todas';

        return view('llegadas.index', [
            'sedes'     => $sedes,
            'sede'      => $sede,
            'tipo'      => $tipo,
            'tipos'     => $tipos,
            'marca'     => LlegadasHoy::puedeMarcar($usuario),
            'autorObs'  => LlegadasHoy::autorObservaciones($usuario),
            'yo'        => $usuario->id,
            'soloMias'  => ! LlegadasHoy::puedeMarcar($usuario),
            'datos'     => $this->armar($sede, $tipos),
            'urlDatos'  => route('llegadas.datos', ['sede' => $sede]),
            'buscaPoderes' => LlegadasHoy::puedeBuscarPoderes($usuario),
        ]);
    }

    public function datos(Request $request)
    {
        abort_unless(LlegadasHoy::puedeVer($request->user()), 403);

        $sede = $this->sede($request, LlegadasHoy::sedes($request->user()));

        return response()->json($this->armar($sede, LlegadasHoy::tiposPara($request->user())))->header('Cache-Control', 'no-store');
    }

    public function marcar(Request $request, string $tipo, int $id)
    {
        $usuario = $request->user();
        abort_unless(LlegadasHoy::puedeMarcar($usuario), 403);

        $datos = $request->validate([
            'clave' => ['required', 'string', 'max:60'],
            'llego' => ['required', 'boolean'],
        ]);
        abort_unless(array_key_exists($tipo, LlegadasHoy::TIPOS), 404);

        $error = LlegadasHoy::marcar($tipo, $id, $datos['clave'], (bool) $datos['llego'], $usuario);
        if ($error) {
            return response()->json(['message' => $error], 422);
        }

        Log::info('llegada', ['tipo' => $tipo, 'id' => $id, 'clave' => $datos['clave'], 'llego' => (bool) $datos['llego'], 'por' => $usuario->id]);

        return response()->json(['ok' => true]);
    }

    /**
     * Observaciones de la recepción (audiencia o ratificación de hoy) o del
     * conciliador (sus audiencias de hoy); cada quien guarda las suyas.
     */
    public function observaciones(Request $request, string $tipo, int $id)
    {
        $usuario = $request->user();
        abort_unless(LlegadasHoy::autorObservaciones($usuario) !== null, 403);

        $datos = $request->validate([
            'silla_ruedas' => ['nullable', 'boolean'],
            'traductor'    => ['nullable', 'boolean'],
            'menor_edad'   => ['nullable', 'boolean'],
            'texto'        => ['nullable', 'string', 'max:1000'],
        ]);

        $error = LlegadasHoy::guardarObservaciones($tipo, $id, $datos, $usuario);
        if ($error) {
            return response()->json(['message' => $error], 422);
        }

        Log::info('llegada.observaciones', ['tipo' => $tipo, 'id' => $id, 'autor' => LlegadasHoy::autorObservaciones($usuario), 'por' => $usuario->id]);

        return response()->json(['ok' => true]);
    }

    /** El poder de la empresa de una ratificación (sólo lectura, sin los archivos). */
    public function poder(Request $request, int $id)
    {
        $usuario = $request->user();
        abort_unless(LlegadasHoy::puedeVer($usuario), 403);

        $datos = LlegadasHoy::poderDeRatificacion($id, $usuario);
        if (is_string($datos)) {
            return response()->json(['message' => $datos], 422);
        }

        return response()->json($datos)->header('Cache-Control', 'no-store');
    }

    /**
     * Buscador de poderes (sólo lectura): por nombre o razón social del
     * patrón, nombre del representante, RFC o folio. Desde la 3a letra.
     */
    public function buscarPoderes(Request $request)
    {
        abort_unless(LlegadasHoy::puedeBuscarPoderes($request->user()), 403);
        $texto = mb_substr((string) $request->query('q', ''), 0, 80);

        return response()->json(['poderes' => LlegadasHoy::buscarPoderes($texto)])->header('Cache-Control', 'no-store');
    }

    /** Un poder del buscador, para consultar (sin los archivos). Queda en el log quién lo consultó. */
    public function verPoder(Request $request, int $folio)
    {
        $usuario = $request->user();
        abort_unless(LlegadasHoy::puedeBuscarPoderes($usuario), 403);

        $poder = LlegadasHoy::poderPorFolio($folio);
        if (! $poder) {
            return response()->json(['message' => 'Ese poder ya no existe.'], 404);
        }
        Log::info('llegadas.poder_consultado', ['folio' => $folio, 'usuario' => $usuario->id]);

        return response()->json(['poder' => $poder])->header('Cache-Control', 'no-store');
    }

    /** Para el conciliador: quién llegó a lo que tiene hoy. */
    public function avisos(Request $request)
    {
        return response()->json(['avisos' => LlegadasHoy::avisosPara($request->user())])
            ->header('Cache-Control', 'no-store');
    }

    private function sede(Request $request, array $sedes): string
    {
        $pedida = (string) $request->query('sede', '');

        return in_array($pedida, $sedes, true) ? $pedida : ($sedes[0] ?? '');
    }

    private function armar(string $sede, array $tipos): array
    {
        $registros = $sede === '' ? collect() : LlegadasHoy::delDia([$sede], now()->toDateString())
            ->filter(fn ($r) => array_key_exists($r['tipo'], $tipos))->values();

        return [
            'sede'      => $sede,
            'generado'  => now()->toIso8601String(),
            'registros' => $registros->all(),
        ];
    }
}
