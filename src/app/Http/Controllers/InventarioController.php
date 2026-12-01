<?php

namespace App\Http\Controllers;

use App\Exports\InventarioExport;
use App\Models\InventarioDispositivo;
use App\Models\InventarioHistorial;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Administración → Inventario (sólo Super Usuario; lo pide la ruta).
 *
 * La tabla se corrige en el momento: cada renglón sin verificar es editable y
 * se guarda solo; con el check puesto queda bloqueado, también aquí en el
 * servidor. Cada alta, corrección, verificación, bandera de revisión,
 * disponibilidad, no localizado y baja queda en su propia tabla,
 * inventario_historial (App\Models\InventarioHistorial).
 *
 * Un dispositivo dado de baja (no pertenece al inventario) no se borra: queda
 * de sólo lectura, fuera de los Excel y PDF, y se puede reactivar.
 */
class InventarioController extends Controller
{
    public function index()
    {
        $dispositivos = InventarioDispositivo::with(['verificador:id,name', 'reportoNoLocalizado:id,name', 'dioDeBaja:id,name'])
            ->orderBy('id')->get();

        // Personal que puede quedar como resguardante
        $usuarios = User::whereHas('roles')
            ->where('estatus', 'Activo')
            ->orderBy('name')
            ->get(['id', 'name', 'delegacion']);

        // Último cargo capturado para cada nombre (resguardante, titular o Vo. Bo.): se propone al escribir ese nombre.
        $puestos = [];
        foreach ($dispositivos->sortBy('updated_at') as $d) {
            foreach (['resguardante', 'titular', 'vobo'] as $p) {
                if ($d->{$p.'_nombre'} && $d->{$p.'_puesto'}) {
                    $puestos[mb_strtoupper($d->{$p.'_nombre'})] = mb_strtoupper($d->{$p.'_puesto'});
                }
            }
        }

        // Para titular y Vo. Bo.: los usuarios más los nombres que ya se hayan capturado (personal sin cuenta).
        $personas = $usuarios->pluck('name')->map(fn ($n) => mb_strtoupper($n))
            ->merge($dispositivos->pluck('titular_nombre'))
            ->merge($dispositivos->pluck('vobo_nombre'))
            ->filter()->unique()->sort()->values();

        // El Vo. Bo. suele ser siempre el mismo: el último capturado se propone en el alta.
        $ultimoVobo = $dispositivos->whereNotNull('vobo_nombre')->sortByDesc('updated_at')->first();

        return view('administracion.inventario.index', [
            'dispositivos'  => $dispositivos,
            'usuarios'      => $usuarios,
            'personas'      => $personas,
            'puestos'       => $puestos,
            'ultimoVobo'    => $ultimoVobo ? ['nombre' => $ultimoVobo->vobo_nombre, 'puesto' => $ultimoVobo->vobo_puesto] : null,
            'descripciones' => collect(InventarioDispositivo::DESCRIPCIONES)
                ->merge($dispositivos->pluck('descripcion'))->filter()->unique()->sort()->values(),
            'ubicaciones'   => $dispositivos->pluck('ubicacion')->filter()->unique()->sort()->values(),
        ]);
    }

    public function guardar(Request $request): JsonResponse
    {
        $datos = $this->validar($request);

        $dispositivo = DB::transaction(function () use ($datos) {
            $d = new InventarioDispositivo($datos);
            $d->creado_por = auth()->id();
            $d->actualizado_por = auth()->id();
            $d->save();

            $this->registrar('alta', $d, null, $this->soloCampos($d->fresh()->getRawOriginal()));

            return $d;
        });

        return response()->json([
            'message' => 'Dispositivo agregado.',
            'id'      => $dispositivo->id,
        ]);
    }

    public function actualizar(Request $request, int $id): JsonResponse
    {
        $dispositivo = InventarioDispositivo::findOrFail($id);

        if ($respuesta = $this->siDeBaja($dispositivo)) {
            return $respuesta;
        }
        if ($dispositivo->verificado) {
            return response()->json(['message' => 'Este dispositivo ya está verificado. Quítale el check para poder corregirlo.'], 423);
        }

        $datos = $this->validar($request, $dispositivo);

        DB::transaction(function () use ($dispositivo, $datos) {
            $antes = $dispositivo->getRawOriginal();
            $dispositivo->fill($datos);
            $cambiado = $dispositivo->getDirty();

            if (empty($cambiado)) {
                return;
            }

            $dispositivo->actualizado_por = auth()->id();
            $dispositivo->save();

            $this->registrar('edicion', $dispositivo,
                array_intersect_key($antes, $cambiado),
                array_intersect_key($dispositivo->fresh()->getRawOriginal(), $cambiado));
        });

        return $this->respuesta($dispositivo, 'Cambios guardados.');
    }

    public function verificar(Request $request, int $id): JsonResponse
    {
        $request->validate(['verificado' => 'required|boolean']);
        $dispositivo = InventarioDispositivo::findOrFail($id);
        $verificado = $request->boolean('verificado');

        if ($respuesta = $this->siDeBaja($dispositivo)) {
            return $respuesta;
        }
        if ($verificado && $dispositivo->no_localizado) {
            return response()->json(['message' => 'Está marcado como no localizado. Si ya apareció, márcalo como localizado y luego verifícalo.'], 422);
        }

        if ($dispositivo->verificado !== $verificado) {
            DB::transaction(function () use ($dispositivo, $verificado) {
                $this->cambiarVerificacion($dispositivo, $verificado, $verificado ? 'Verificado' : 'Se quitó la verificación');
            });
        }

        return $this->respuesta($dispositivo, $verificado ? 'Dispositivo verificado.' : 'Se quitó la verificación; ya se puede corregir.');
    }

    public function revision(Request $request, int $id): JsonResponse
    {
        $request->validate([
            'revisar' => 'required|boolean',
            'nota'    => 'nullable|string|max:500',
        ]);
        $dispositivo = InventarioDispositivo::findOrFail($id);
        if ($respuesta = $this->siDeBaja($dispositivo)) {
            return $respuesta;
        }
        $revisar = $request->boolean('revisar');
        $nota = $revisar ? $request->input('nota') : null;

        DB::transaction(function () use ($dispositivo, $revisar, $nota) {
            $antes = ['revisar' => (int) $dispositivo->revisar, 'revisar_nota' => $dispositivo->revisar_nota];

            $dispositivo->revisar = $revisar;
            $dispositivo->revisar_nota = $nota;
            if (! $dispositivo->isDirty()) {
                return;
            }
            $dispositivo->save();

            $this->registrar('revision', $dispositivo, $antes, ['revisar' => (int) $revisar, 'revisar_nota' => $nota],
                $revisar ? 'Marcado para revisión'.($nota ? ': '.$nota : '') : 'Revisión atendida');
        });

        return $this->respuesta($dispositivo, $revisar ? 'Marcado para revisión.' : 'Se quitó la bandera de revisión.');
    }

    /** Disponible para entregarse a un resguardante. Se puede cambiar aunque esté verificado: no altera los datos del equipo. */
    public function disponible(Request $request, int $id): JsonResponse
    {
        $request->validate(['disponible' => 'required|boolean']);
        $dispositivo = InventarioDispositivo::findOrFail($id);
        if ($respuesta = $this->siDeBaja($dispositivo)) {
            return $respuesta;
        }
        $disponible = $request->boolean('disponible');

        if ($dispositivo->disponible !== $disponible) {
            DB::transaction(function () use ($dispositivo, $disponible) {
                $dispositivo->disponible = $disponible;
                $dispositivo->save();
                $this->registrar('disponible', $dispositivo, ['disponible' => (int) ! $disponible], ['disponible' => (int) $disponible],
                    $disponible ? 'Disponible para asignar' : 'Ya no está disponible');
            });
        }

        return $this->respuesta($dispositivo, $disponible ? 'Marcado como disponible.' : 'Marcado como no disponible.');
    }

    /** No localizado (con su explicación) o, de regreso, localizado. Marcarlo le quita el check. */
    public function localizacion(Request $request, int $id): JsonResponse
    {
        $request->merge(['motivo' => is_string($request->input('motivo')) ? mb_strtoupper(trim($request->input('motivo'))) : null]);
        $request->validate([
            'no_localizado' => 'required|boolean',
            'motivo'        => 'nullable|required_if:no_localizado,true,1|string|max:2000',
        ], ['motivo.required_if' => 'Explica por qué no se localizó.']);

        $dispositivo = InventarioDispositivo::findOrFail($id);
        if ($respuesta = $this->siDeBaja($dispositivo)) {
            return $respuesta;
        }
        $noLocalizado = $request->boolean('no_localizado');
        $motivo = $request->input('motivo') ?: null;

        DB::transaction(function () use ($dispositivo, $noLocalizado, $motivo) {
            $antes = ['no_localizado' => (int) $dispositivo->no_localizado, 'no_localizado_motivo' => $dispositivo->no_localizado_motivo];

            if ($noLocalizado && $dispositivo->verificado) {
                $this->cambiarVerificacion($dispositivo, false, 'Se quitó la verificación porque no se localizó');
            }

            $dispositivo->no_localizado = $noLocalizado;
            $dispositivo->no_localizado_motivo = $noLocalizado ? $motivo : null;
            $dispositivo->no_localizado_at = $noLocalizado ? now() : null;
            $dispositivo->no_localizado_por = $noLocalizado ? auth()->id() : null;
            if (! $dispositivo->isDirty(['no_localizado', 'no_localizado_motivo'])) {
                return;
            }
            $dispositivo->save();

            $this->registrar('localizacion', $dispositivo, $antes,
                ['no_localizado' => (int) $noLocalizado, 'no_localizado_motivo' => $dispositivo->no_localizado_motivo],
                $noLocalizado ? 'No localizado: '.$motivo : 'Se localizó'.($motivo ? ': '.$motivo : ''));
        });

        return $this->respuesta($dispositivo, $noLocalizado ? 'Marcado como no localizado.' : 'Marcado como localizado; ya se puede verificar.');
    }

    /**
     * Baja: el registro no pertenece al inventario (p. ej. un bien personal
     * capturado por error). No se borra; se puede reactivar.
     */
    public function baja(Request $request, int $id): JsonResponse
    {
        $request->merge(['motivo' => is_string($request->input('motivo')) ? mb_strtoupper(trim($request->input('motivo'))) : null]);
        $request->validate([
            'baja'   => 'required|boolean',
            'motivo' => 'nullable|required_if:baja,true,1|string|max:2000',
        ], ['motivo.required_if' => 'Escribe el motivo de la baja.']);

        $dispositivo = InventarioDispositivo::findOrFail($id);
        $baja = $request->boolean('baja');
        $motivo = $request->input('motivo') ?: null;

        if ($baja !== $dispositivo->dadoDeBaja()) {
            DB::transaction(function () use ($dispositivo, $baja, $motivo) {
                if ($baja && $dispositivo->verificado) {
                    $this->cambiarVerificacion($dispositivo, false, 'Se quitó la verificación por la baja');
                }

                $antes = ['baja_motivo' => $dispositivo->baja_motivo];
                $dispositivo->baja_at = $baja ? now() : null;
                $dispositivo->baja_motivo = $baja ? $motivo : null;
                $dispositivo->baja_por = $baja ? auth()->id() : null;
                if ($baja) {
                    $dispositivo->disponible = false;
                    $dispositivo->revisar = false;
                    $dispositivo->revisar_nota = null;
                }
                $dispositivo->save();

                $this->registrar('baja', $dispositivo, $antes, ['baja_motivo' => $dispositivo->baja_motivo],
                    $baja ? 'Dado de baja: '.$motivo : 'Se reactivó'.($motivo ? ': '.$motivo : ''));
            });
        }

        return $this->respuesta($dispositivo, $baja ? 'Dispositivo dado de baja.' : 'Dispositivo reactivado; vuelve a verificarlo.');
    }

    /** Movimientos de un dispositivo (?dispositivo=id) o de todo el inventario, más recientes primero. */
    public function historial(Request $request): JsonResponse
    {
        $request->validate(['dispositivo' => 'nullable|integer']);

        $movimientos = InventarioHistorial::with('dispositivo:id,descripcion,marca,modelo,numero_serie')
            ->when($request->filled('dispositivo'), fn ($q) => $q->where('dispositivo_id', $request->integer('dispositivo')))
            ->orderByDesc('id')
            ->limit(300)
            ->get();

        // Se leen mejor en el texto del movimiento (o con el nombre del resguardante).
        $ocultos = ['resguardante_id', 'verificado', 'revisar', 'revisar_nota', 'disponible',
            'no_localizado', 'no_localizado_motivo', 'baja_motivo'];

        return response()->json($movimientos->map(function (InventarioHistorial $m) use ($ocultos) {
            $antes = $m->datos_antes ?? [];
            $despues = $m->datos_despues ?? [];
            $d = $m->dispositivo;

            $cambios = [];
            foreach ($despues as $campo => $valor) {
                if (in_array($campo, $ocultos, true)) {
                    continue;
                }
                if ($m->movimiento === 'alta' && ($valor === null || $valor === '')) {
                    continue; // en el alta sólo lo que se capturó
                }
                $cambios[] = [
                    'campo'   => InventarioDispositivo::CAMPOS[$campo] ?? $campo,
                    'antes'   => $this->legible($campo, $antes[$campo] ?? null),
                    'despues' => $this->legible($campo, $valor),
                ];
            }

            return [
                'cuando'      => $m->created_at->format('d/m/Y H:i'),
                'movimiento'  => InventarioHistorial::MOVIMIENTOS[$m->movimiento] ?? $m->movimiento,
                'tipo'        => $m->movimiento,
                'dispositivo' => $d ? $d->nombreCorto() : '#'.$m->dispositivo_id,
                'nota'        => $m->nota,
                'quien'       => $m->user_nombre ?? '—',
                'alta'        => $m->movimiento === 'alta',
                'cambios'     => $cambios,
            ];
        }));
    }

    public function exportar()
    {
        // Sólo lo verificado: el Excel es el inventario oficial, lo pendiente de revisar no sale.
        $dispositivos = InventarioDispositivo::activos()->where('verificado', true)->orderBy('id')->get();

        return Excel::download(new InventarioExport($dispositivos), 'inventario_'.now()->format('Y-m-d_His').'.xlsx');
    }

    /** Tarjeta de resguardo interno de un dispositivo, en PDF para imprimir y firmar. */
    public function resguardo(int $id)
    {
        $dispositivo = InventarioDispositivo::findOrFail($id);
        abort_if($dispositivo->dadoDeBaja(), 409, 'Este dispositivo está dado de baja.');

        return Pdf::loadView('administracion.inventario.pdf.resguardo', [
            'd'     => $dispositivo,
            'fecha' => $this->fechaCorta(now()),
            'logo'  => $this->logo(),
        ])->setPaper('letter', 'landscape')
            ->stream('resguardo_'.$dispositivo->id.'.pdf');
    }

    /** Relación de dispositivos no localizados, con la explicación de cada uno. */
    public function noLocalizadosPdf()
    {
        $dispositivos = InventarioDispositivo::activos()->where('no_localizado', true)
            ->with('reportoNoLocalizado:id,name')
            ->orderBy('no_localizado_at')->orderBy('id')->get();

        $pdf = Pdf::loadView('administracion.inventario.pdf.no_localizados', [
            'dispositivos' => $dispositivos,
            'fecha'        => now()->format('d/m/Y'),
            'elaboro'      => auth()->user(),
            'logo'         => $this->logo(),
        ])->setPaper('letter', 'landscape');

        // "Página X de Y": dompdf no conoce el total de páginas desde CSS; se escribe ya renderizado.
        $pdf->render();
        $dompdf = $pdf->getDomPDF();
        $lienzo = $dompdf->getCanvas();
        $lienzo->page_text($lienzo->get_width() - 105, $lienzo->get_height() - 28, 'Página {PAGE_NUM} de {PAGE_COUNT}',
            $dompdf->getFontMetrics()->getFont('Helvetica'), 7, [0.33, 0.33, 0.33]);

        return $pdf->stream('no_localizados_'.now()->format('Y-m-d').'.pdf');
    }

    /** Campos de texto que se guardan en mayúsculas. */
    private const MAYUSCULAS = ['descripcion', 'marca', 'modelo', 'numero_serie', 'razon_malo', 'ubicacion',
        'resguardante_nombre', 'resguardante_puesto', 'titular_nombre', 'titular_puesto', 'vobo_nombre', 'vobo_puesto',
        'caracteristicas', 'observaciones'];

    private function validar(Request $request, ?InventarioDispositivo $dispositivo = null): array
    {
        // Antes de validar, para que la serie única también compare en mayúsculas.
        $request->merge(collect($request->only(self::MAYUSCULAS))
            ->map(fn ($v) => is_string($v) ? mb_strtoupper($v) : $v)
            ->all());

        $datos = $request->validate([
            'descripcion'         => 'required|string|max:120',
            'marca'               => 'required|string|max:80',
            'modelo'              => 'required|string|max:120',
            'numero_serie'        => ['nullable', 'string', 'max:120', Rule::unique('inventario_dispositivos', 'numero_serie')->ignore($dispositivo?->id)],
            'estado_uso'          => 'required|in:bueno,regular,malo',
            'razon_malo'          => 'nullable|required_if:estado_uso,malo|string|max:1000',
            'ubicacion'           => 'required|string|max:150',
            'resguardante_id'     => 'nullable|integer|exists:users,id',
            'resguardante_nombre' => 'nullable|string|max:191',
            'resguardante_puesto' => 'nullable|string|max:150',
            'titular_nombre'      => 'nullable|string|max:191',
            'titular_puesto'      => 'nullable|string|max:150',
            'vobo_nombre'         => 'nullable|string|max:191',
            'vobo_puesto'         => 'nullable|string|max:150',
            'caracteristicas'     => 'nullable|string|max:2000',
            'observaciones'       => 'nullable|string|max:2000',
        ], [
            'descripcion.required'   => 'Falta la descripción (qué es el dispositivo).',
            'marca.required'         => 'Falta la marca.',
            'modelo.required'        => 'Falta el modelo.',
            'numero_serie.unique'    => 'Ya hay otro dispositivo con ese número de serie.',
            'estado_uso.required'    => 'Falta el estado de uso.',
            'estado_uso.in'          => 'El estado de uso debe ser bueno, regular o malo.',
            'razon_malo.required_if' => 'Explica por qué el dispositivo está en mal estado.',
            'ubicacion.required'     => 'Falta la ubicación física.',
            'resguardante_id.exists' => 'El usuario resguardante no existe.',
        ]);

        // El nombre del usuario elegido manda sobre lo escrito; sin usuario se
        // acepta un nombre libre (personal que no tiene cuenta).
        if (! empty($datos['resguardante_id'])) {
            $datos['resguardante_nombre'] = mb_strtoupper((string) User::whereKey($datos['resguardante_id'])->value('name'));
        }
        if ($datos['estado_uso'] !== 'malo') {
            $datos['razon_malo'] = null;
        }

        return $datos;
    }

    /** Un dispositivo dado de baja es de sólo lectura hasta que se reactive. */
    private function siDeBaja(InventarioDispositivo $d): ?JsonResponse
    {
        return $d->dadoDeBaja()
            ? response()->json(['message' => 'Este dispositivo está dado de baja. Reactívalo para poder modificarlo.'], 423)
            : null;
    }

    private function cambiarVerificacion(InventarioDispositivo $d, bool $verificado, string $nota): void
    {
        $antes = ['verificado' => (int) $d->verificado];
        $d->verificado = $verificado;
        $d->verificado_por = $verificado ? auth()->id() : null;
        $d->verificado_at = $verificado ? now() : null;
        $d->save();

        $this->registrar('verificacion', $d, $antes, ['verificado' => (int) $verificado], $nota);
    }

    private function respuesta(InventarioDispositivo $d, string $mensaje): JsonResponse
    {
        return response()->json([
            'message'     => $mensaje,
            'dispositivo' => $d->fresh(['verificador', 'reportoNoLocalizado', 'dioDeBaja'])->paraTabla(),
        ]);
    }

    /** "15-ago-25", como en la tarjeta de resguardo en papel. */
    private function fechaCorta(\DateTimeInterface $f): string
    {
        $meses = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

        return $f->format('d').'-'.$meses[(int) $f->format('n') - 1].'-'.$f->format('y');
    }

    /** Logo institucional embebido (dompdf no siempre puede leer rutas del disco). */
    private function logo(): ?string
    {
        $ruta = public_path('assets/images/correo/logo-ccl-correo.png');

        return is_file($ruta) ? 'data:image/png;base64,'.base64_encode(file_get_contents($ruta)) : null;
    }

    private function soloCampos(array $fila): array
    {
        return array_intersect_key($fila, InventarioDispositivo::CAMPOS);
    }

    private function legible(string $campo, $valor): string
    {
        if ($valor === null || $valor === '') {
            return '—';
        }

        return $campo === 'estado_uso' ? (InventarioDispositivo::ESTADOS[$valor] ?? $valor) : (string) $valor;
    }

    private function registrar(string $movimiento, InventarioDispositivo $d, ?array $antes, ?array $despues, ?string $nota = null): void
    {
        InventarioHistorial::create([
            'dispositivo_id' => $d->id,
            'movimiento'     => $movimiento,
            'datos_antes'    => $antes,
            'datos_despues'  => $despues,
            'nota'           => $nota,
            'user_id'        => auth()->id(),
            'user_nombre'    => auth()->user()->name ?? null,
            'ip'             => request()->ip(),
        ]);
    }
}
