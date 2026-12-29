<?php

namespace App\Http\Controllers;

use App\Models\RatificacionMultiplePrueba;
use App\Models\RatificacionMultiplePruebaTrabajador;
use App\Models\User;
use App\Support\FolioCita;
use App\Support\RatificacionMultiple;
use App\Support\RatificacionMultipleSimulacion as Simulacion;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Trámites > Ratificaciones Múltiples (en prueba, sólo Super Usuario).
 *
 * Se sube el Excel de ratificación múltiple, se revisa con las mismas reglas
 * que la solicitud en línea (App\Support\RatificacionMultiple) y se generan
 * los documentos como saldrían al final (RatificacionMultipleSimulacion).
 * Todo vive en las tablas ratificaciones_multiples_pruebas*: no se crea ni
 * se cambia ninguna cita, turno, pago o folio real.
 */
class RatificacionMultiplePruebasController extends Controller
{
    private const CARPETA = 'ratificaciones_multiples_pruebas';

    public function index()
    {
        return view('ratificaciones_multiples_pruebas.index', [
            'pruebas'       => RatificacionMultiplePrueba::with('usuario:id,name')->latest('id')->get(),
            'sedes'         => array_keys(FolioCita::SEDES),
            'conciliadores' => $this->conciliadores(),
        ]);
    }

    public function guardar(Request $request)
    {
        $datos = $request->validate([
            'excel'          => ['required', 'file', 'mimes:xlsx', 'max:10240'],
            'delegacion'     => ['required', Rule::in(array_keys(FolioCita::SEDES))],
            'fecha'          => ['required', 'date_format:Y-m-d'],
            'hora'           => ['required', 'date_format:H:i'],
            'minutos'        => ['required', 'integer', 'between:5,60'],
            'conciliador_id' => ['nullable', 'integer', 'exists:users,id'],
            'poder_folio'    => ['nullable', 'digits_between:1,10'],
        ], [
            'excel.required' => 'Sube el Excel de ratificación múltiple.',
            'excel.mimes'    => 'El archivo debe ser Excel (.xlsx).',
        ]);

        $archivo = $request->file('excel');
        $ruta = $archivo->store(self::CARPETA, 'local');
        $leido = RatificacionMultiple::leer(Storage::disk('local')->path($ruta), $datos['poder_folio'] ?? null);

        if (! $leido['trabajadores']) {
            Storage::disk('local')->delete($ruta);

            return back()->withInput()->withErrors(['excel' => $leido['errores'] ?: ['El archivo no trae trabajadores.']]);
        }

        $conciliador = ! empty($datos['conciliador_id']) ? User::select('id', 'name')->find($datos['conciliador_id']) : null;
        $prueba = DB::transaction(function () use ($datos, $leido, $archivo, $ruta, $conciliador) {
            $prueba = RatificacionMultiplePrueba::create([
                'user_id'            => auth()->id(),
                'delegacion'         => $datos['delegacion'],
                'fecha_audiencia'    => $datos['fecha'],
                'hora_inicio'        => $datos['hora'].':00',
                'minutos'            => $datos['minutos'],
                'conciliador_id'     => $conciliador?->id,
                'conciliador_nombre' => $conciliador?->name,
                'poder_folio'        => $datos['poder_folio'] ?? null,
                'empresa'            => mb_substr($leido['encabezado']['empresa'] ?? '', 0, 255) ?: null,
                'encabezado'         => $leido['encabezado'],
                'errores'            => $leido['errores'],
                'archivo'            => $ruta,
                'archivo_nombre'     => mb_substr($archivo->getClientOriginalName(), 0, 255),
                'trabajadores'       => count($leido['trabajadores']),
                'monto_total'        => array_sum(array_column($leido['trabajadores'], 'neto')),
            ]);
            foreach ($leido['trabajadores'] as $t) {
                $prueba->renglones()->create([
                    'numero'          => $t['numero'],
                    'nombre_completo' => mb_substr($t['nombre_completo'] ?: 'SIN NOMBRE', 0, 255),
                    'datos'           => $t,
                ]);
            }

            return $prueba;
        });

        return redirect()->route('rm_pruebas.ver', $prueba);
    }

    public function ver(RatificacionMultiplePrueba $prueba)
    {
        $prueba->load('renglones', 'usuario:id,name');

        return view('ratificaciones_multiples_pruebas.ver', [
            'prueba'    => $prueba,
            'conErrores' => $prueba->renglones->filter(fn ($r) => ! empty($r->datos['errores']))->count(),
        ]);
    }

    /** Un documento de un trabajador. */
    public function documento(RatificacionMultiplePrueba $prueba, RatificacionMultiplePruebaTrabajador $trabajador, string $tipo)
    {
        abort_unless($trabajador->prueba_id === $prueba->id && isset(Simulacion::DOCUMENTOS[$tipo]), 404);

        return $this->enLinea(Simulacion::documento($prueba, $trabajador, $tipo),
            'PRUEBA '.Simulacion::DOCUMENTOS[$tipo].' - '.$trabajador->nombre_completo);
    }

    /** Los tres documentos de un trabajador juntos. */
    public function trabajador(RatificacionMultiplePrueba $prueba, RatificacionMultiplePruebaTrabajador $trabajador)
    {
        abort_unless($trabajador->prueba_id === $prueba->id, 404);

        return $this->enLinea(Simulacion::trabajador($prueba, $trabajador), 'PRUEBA documentos - '.$trabajador->nombre_completo);
    }

    public function acuse(RatificacionMultiplePrueba $prueba)
    {
        return $this->enLinea(Simulacion::acuse($prueba), 'PRUEBA acuse '.$prueba->folio);
    }

    /** Todo el lote en un PDF: acuse y los documentos de cada trabajador. */
    public function lote(RatificacionMultiplePrueba $prueba)
    {
        @set_time_limit(600);

        return $this->enLinea(Simulacion::lote($prueba), 'PRUEBA lote completo '.$prueba->folio);
    }

    public function borrar(RatificacionMultiplePrueba $prueba)
    {
        Storage::disk('local')->delete($prueba->archivo);
        $prueba->delete(); // los trabajadores se van en cascada

        return redirect()->route('rm_pruebas.index')->with('borrado', 'Se borró la prueba '.$prueba->folio.'.');
    }

    /** Vacía todas las pruebas (sólo estas tablas y sus Excel). */
    public function borrarTodas()
    {
        $n = RatificacionMultiplePrueba::count();
        DB::transaction(function () {
            RatificacionMultiplePruebaTrabajador::query()->delete();
            RatificacionMultiplePrueba::query()->delete();
        });
        Storage::disk('local')->deleteDirectory(self::CARPETA);

        return redirect()->route('rm_pruebas.index')->with('borrado', $n === 1 ? 'Se borró 1 prueba.' : "Se borraron $n pruebas.");
    }

    private function enLinea(string $pdf, string $nombre)
    {
        $nombre = trim(preg_replace('/[^\pL\pN \-_.]+/u', '', $nombre)).'.pdf';

        return response($pdf, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="'.addslashes($nombre).'"',
        ]);
    }

    /** Conciliadores por sede (sólo lectura, para elegir quién "firma"). */
    private function conciliadores(): array
    {
        return User::whereHas('roles', fn ($q) => $q->where('name', 'Conciliador'))
            ->orderBy('name')->get(['id', 'name', 'delegacion'])
            ->groupBy(fn ($u) => $u->delegacion ?: 'Sin sede')
            ->map(fn ($g) => $g->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values())
            ->all();
    }
}
