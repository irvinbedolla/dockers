<?php

namespace App\Http\Controllers;

use App\Models\InventarioConsumible;
use App\Models\InventarioConsumibleMovimiento;
use App\Models\InventarioDispositivo;
use App\Models\User;
use App\Support\InventarioPdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Administración → Inventario → Consumibles (sólo Super Usuario; lo pide la ruta).
 *
 * Los datos se corrigen en la tabla mientras no tengan el check, igual que
 * los dispositivos. La existencia sólo cambia con movimientos:
 *  - entrada: llega material (+n),
 *  - salida: se entrega o se usa (−n; no puede quedar en negativo),
 *  - ajuste: se contó y hay otra cantidad (queda la contada; pide motivo).
 * Cualquier movimiento le quita el check, porque la existencia que se
 * verificó ya cambió. Todo queda en inventario_consumibles_movimientos.
 */
class InventarioConsumiblesController extends Controller
{
    /** Campos de texto que se guardan en mayúsculas. */
    private const MAYUSCULAS = ['descripcion', 'marca', 'modelo', 'unidad', 'ubicacion',
        'responsable_nombre', 'responsable_puesto', 'observaciones', 'entregado_a', 'nota'];

    public function index()
    {
        $consumibles = InventarioConsumible::with(['verificador:id,name', 'reportoNoLocalizado:id,name'])->orderBy('id')->get();

        $usuarios = User::whereHas('roles')
            ->where('estatus', 'Activo')
            ->orderBy('name')
            ->get(['id', 'name', 'delegacion']);

        // Puesto más reciente capturado a cada usuario, en dispositivos o consumibles: se propone al elegirlo.
        $dispositivos = InventarioDispositivo::whereNotNull('resguardante_id')->whereNotNull('resguardante_puesto')
            ->get(['resguardante_id as user_id', 'resguardante_puesto as puesto', 'updated_at']);
        $puestos = $consumibles->whereNotNull('responsable_id')->whereNotNull('responsable_puesto')
            ->map(fn ($c) => (object) ['user_id' => $c->responsable_id, 'puesto' => $c->responsable_puesto, 'updated_at' => $c->updated_at])
            ->concat($dispositivos)
            ->sortBy('updated_at')
            ->mapWithKeys(fn ($p) => [$p->user_id => mb_strtoupper($p->puesto)]);

        $ubicaciones = $consumibles->pluck('ubicacion')
            ->merge(InventarioDispositivo::distinct()->pluck('ubicacion'))
            ->filter()->unique()->sort()->values();

        return view('administracion.inventario.consumibles', [
            'consumibles'   => $consumibles,
            'usuarios'      => $usuarios,
            'puestos'       => $puestos,
            'ubicaciones'   => $ubicaciones,
            'descripciones' => collect(InventarioConsumible::DESCRIPCIONES)
                ->merge($consumibles->pluck('descripcion'))->filter()->unique()->sort()->values(),
            'unidades'      => collect(InventarioConsumible::UNIDADES)
                ->merge($consumibles->pluck('unidad'))->filter()->unique()->values(),
        ]);
    }

    public function guardar(Request $request): JsonResponse
    {
        $datos = $this->validar($request, true);

        $consumible = DB::transaction(function () use ($datos) {
            $c = new InventarioConsumible($datos);
            $c->cantidad = $datos['cantidad'];
            $c->creado_por = auth()->id();
            $c->actualizado_por = auth()->id();
            $c->save();

            $this->registrar($c, 'alta', [
                'cantidad'           => $c->cantidad,
                'existencia_antes'   => 0,
                'existencia_despues' => $c->cantidad,
                'datos_despues'      => array_intersect_key($c->fresh()->getRawOriginal(), InventarioConsumible::CAMPOS),
            ]);

            return $c;
        });

        return response()->json(['message' => 'Consumible agregado.', 'id' => $consumible->id]);
    }

    public function actualizar(Request $request, int $id): JsonResponse
    {
        $consumible = InventarioConsumible::findOrFail($id);

        if ($consumible->verificado) {
            return response()->json(['message' => 'Este consumible ya está verificado. Quítale el check para poder corregirlo.'], 423);
        }

        $datos = $this->validar($request);

        DB::transaction(function () use ($consumible, $datos) {
            $antes = $consumible->getRawOriginal();
            $consumible->fill($datos);
            $cambiado = $consumible->getDirty();

            if (empty($cambiado)) {
                return;
            }

            $consumible->actualizado_por = auth()->id();
            $consumible->save();

            $this->registrar($consumible, 'edicion', [
                'datos_antes'   => array_intersect_key($antes, $cambiado),
                'datos_despues' => array_intersect_key($consumible->fresh()->getRawOriginal(), $cambiado),
            ]);
        });

        return response()->json([
            'message'    => 'Cambios guardados.',
            'consumible' => $consumible->fresh(['verificador', 'reportoNoLocalizado'])->paraTabla(),
        ]);
    }

    public function verificar(Request $request, int $id): JsonResponse
    {
        $request->validate(['verificado' => 'required|boolean']);
        $consumible = InventarioConsumible::findOrFail($id);
        $verificado = $request->boolean('verificado');

        if ($verificado && $consumible->no_localizado) {
            return response()->json(['message' => 'Está marcado como no localizado. Si ya apareció, márcalo como localizado y luego verifícalo.'], 422);
        }

        if ($consumible->verificado !== $verificado) {
            DB::transaction(function () use ($consumible, $verificado) {
                $this->cambiarVerificacion($consumible, $verificado);
                $consumible->save();
                $this->registrar($consumible, 'verificacion', [
                    'existencia_antes'   => $consumible->cantidad,
                    'existencia_despues' => $consumible->cantidad,
                    'nota'               => $verificado ? 'Verificado con '.$consumible->cantidad.' '.$consumible->unidad : 'Se quitó la verificación',
                ]);
            });
        }

        return response()->json([
            'message'    => $verificado ? 'Consumible verificado.' : 'Se quitó la verificación; ya se puede corregir.',
            'consumible' => $consumible->fresh(['verificador', 'reportoNoLocalizado'])->paraTabla(),
        ]);
    }

    /**
     * Se encontró (o no) en la documentación del SERMICH. Se puede cambiar aunque
     * esté verificado: no altera los datos ni la existencia.
     */
    public function sermich(Request $request, int $id): JsonResponse
    {
        $request->validate(['sermich' => 'required|boolean']);
        $consumible = InventarioConsumible::findOrFail($id);
        $sermich = $request->boolean('sermich');

        if ($consumible->sermich !== $sermich) {
            DB::transaction(function () use ($consumible, $sermich) {
                $consumible->sermich = $sermich;
                $consumible->save();
                $this->registrar($consumible, 'sermich', [
                    'existencia_antes'   => $consumible->cantidad,
                    'existencia_despues' => $consumible->cantidad,
                    'datos_antes'        => ['sermich' => (int) ! $sermich],
                    'datos_despues'      => ['sermich' => (int) $sermich],
                    'nota'               => $sermich ? 'Se encontró en la documentación del SERMICH' : 'Se quitó la marca de documentación del SERMICH',
                ]);
            });
        }

        return response()->json([
            'message'    => $sermich ? 'Marcado: está en la documentación del SERMICH.' : 'Se quitó la marca del SERMICH.',
            'consumible' => $consumible->fresh(['verificador', 'reportoNoLocalizado'])->paraTabla(),
        ]);
    }

    /** No localizado (con su explicación) o, de regreso, localizado. Marcarlo le quita el check, como en dispositivos. */
    public function localizacion(Request $request, int $id): JsonResponse
    {
        $request->merge(['motivo' => is_string($request->input('motivo')) ? mb_strtoupper(trim($request->input('motivo'))) : null]);
        $request->validate([
            'no_localizado' => 'required|boolean',
            'motivo'        => 'nullable|required_if:no_localizado,true,1|string|max:2000',
        ], ['motivo.required_if' => 'Explica por qué no se localizó.']);

        $consumible = InventarioConsumible::findOrFail($id);
        $noLocalizado = $request->boolean('no_localizado');
        $motivo = $request->input('motivo') ?: null;

        DB::transaction(function () use ($consumible, $noLocalizado, $motivo) {
            $antes = ['no_localizado' => (int) $consumible->no_localizado, 'no_localizado_motivo' => $consumible->no_localizado_motivo];
            $quitoCheck = $noLocalizado && $consumible->verificado;

            $consumible->no_localizado = $noLocalizado;
            $consumible->no_localizado_motivo = $noLocalizado ? $motivo : null;
            if (! $consumible->isDirty(['no_localizado', 'no_localizado_motivo'])) {
                return;
            }
            $consumible->no_localizado_at = $noLocalizado ? now() : null;
            $consumible->no_localizado_por = $noLocalizado ? auth()->id() : null;
            if ($quitoCheck) {
                $this->cambiarVerificacion($consumible, false);
            }
            $consumible->save();

            if ($quitoCheck) {
                $this->registrar($consumible, 'verificacion', [
                    'existencia_antes'   => $consumible->cantidad,
                    'existencia_despues' => $consumible->cantidad,
                    'nota'               => 'Se quitó la verificación porque no se localizó',
                ]);
            }
            $this->registrar($consumible, 'localizacion', [
                'existencia_antes'   => $consumible->cantidad,
                'existencia_despues' => $consumible->cantidad,
                'datos_antes'        => $antes,
                'datos_despues'      => ['no_localizado' => (int) $noLocalizado, 'no_localizado_motivo' => $consumible->no_localizado_motivo],
                'nota'               => $noLocalizado ? 'No localizado: '.$motivo : 'Se localizó',
            ]);
        });

        return response()->json([
            'message'    => $noLocalizado ? 'Marcado como no localizado.' : 'Marcado como localizado; ya se puede verificar.',
            'consumible' => $consumible->fresh(['verificador', 'reportoNoLocalizado'])->paraTabla(),
        ]);
    }

    /** Entrada, salida o ajuste de la existencia. */
    public function movimiento(Request $request, int $id): JsonResponse
    {
        $this->aMayusculas($request);

        $datos = $request->validate([
            'movimiento'  => 'required|in:entrada,salida,ajuste',
            'cantidad'    => 'required|integer|min:0|max:1000000',
            'entregado_a' => 'nullable|string|max:191',
            'nota'        => 'nullable|required_if:movimiento,ajuste|string|max:1000',
        ], [
            'cantidad.required'   => 'Falta la cantidad.',
            'cantidad.integer'    => 'La cantidad debe ser un número entero.',
            'cantidad.min'        => 'La cantidad no puede ser negativa.',
            'nota.required_if'    => 'Explica el motivo del ajuste.',
        ]);

        $n = (int) $datos['cantidad'];
        if ($datos['movimiento'] !== 'ajuste' && $n < 1) {
            throw ValidationException::withMessages(['cantidad' => 'La cantidad debe ser mayor a 0.']);
        }

        $quitoCheck = false;
        $consumible = DB::transaction(function () use ($id, $datos, $n, &$quitoCheck) {
            // Bloqueado mientras se calcula, para que dos salidas a la vez no dejen la existencia en negativo.
            $c = InventarioConsumible::lockForUpdate()->findOrFail($id);
            $antes = $c->cantidad;

            switch ($datos['movimiento']) {
                case 'entrada':
                    $despues = $antes + $n;
                    break;
                case 'salida':
                    if ($n > $antes) {
                        throw ValidationException::withMessages(['cantidad' => "Sólo hay {$antes} {$c->unidad}; no puede salir más de eso."]);
                    }
                    $despues = $antes - $n;
                    break;
                default: // ajuste: queda lo que se contó
                    if ($n === $antes) {
                        throw ValidationException::withMessages(['cantidad' => 'La existencia contada es igual a la actual. Si está bien, ponle el check.']);
                    }
                    $despues = $n;
            }

            $c->cantidad = $despues;
            $c->actualizado_por = auth()->id();
            if ($c->verificado) {
                $this->cambiarVerificacion($c, false);
                $quitoCheck = true;
            }
            $c->save();

            $this->registrar($c, $datos['movimiento'], [
                'cantidad'           => $despues - $antes,
                'existencia_antes'   => $antes,
                'existencia_despues' => $despues,
                'entregado_a'        => $datos['movimiento'] === 'salida' ? ($datos['entregado_a'] ?? null) : null,
                'nota'               => $datos['nota'] ?? null,
            ]);

            if ($quitoCheck) {
                $this->registrar($c, 'verificacion', [
                    'existencia_antes'   => $despues,
                    'existencia_despues' => $despues,
                    'nota'               => 'Se quitó la verificación porque cambió la existencia',
                ]);
            }

            return $c;
        });

        $textos = ['entrada' => 'Entrada registrada.', 'salida' => 'Salida registrada.', 'ajuste' => 'Existencia ajustada.'];

        return response()->json([
            'message'    => $textos[$datos['movimiento']].($quitoCheck ? ' Se quitó el check: hay que volver a verificarlo.' : ''),
            'consumible' => $consumible->fresh(['verificador', 'reportoNoLocalizado'])->paraTabla(),
        ]);
    }

    /** Movimientos de un consumible (?consumible=id) o de todos, más recientes primero. */
    public function historial(Request $request): JsonResponse
    {
        $request->validate(['consumible' => 'nullable|integer']);

        $movimientos = InventarioConsumibleMovimiento::with('consumible:id,descripcion,marca,modelo,unidad')
            ->when($request->filled('consumible'), fn ($q) => $q->where('consumible_id', $request->integer('consumible')))
            ->orderByDesc('id')
            ->limit(300)
            ->get();

        return response()->json($movimientos->map(function (InventarioConsumibleMovimiento $m) {
            $c = $m->consumible;
            $antes = $m->datos_antes ?? [];

            $cambios = [];
            foreach ($m->datos_despues ?? [] as $campo => $valor) {
                if (in_array($campo, ['responsable_id', 'cantidad', 'sermich', 'no_localizado', 'no_localizado_motivo'], true)) {
                    continue; // el nombre del responsable, la existencia, el SERMICH y la localización ya se leen aparte
                }
                if ($m->movimiento === 'alta' && ($valor === null || $valor === '')) {
                    continue;
                }
                $cambios[] = [
                    'campo'   => InventarioConsumible::CAMPOS[$campo] ?? $campo,
                    'antes'   => $this->legible($antes[$campo] ?? null),
                    'despues' => $this->legible($valor),
                ];
            }

            return [
                'cuando'      => $m->created_at->format('d/m/Y H:i'),
                'movimiento'  => InventarioConsumibleMovimiento::MOVIMIENTOS[$m->movimiento] ?? $m->movimiento,
                'tipo'        => $m->movimiento,
                'consumible'  => $c ? trim($c->descripcion.' '.$c->marca.' '.$c->modelo) : '#'.$m->consumible_id,
                'unidad'      => $c->unidad ?? '',
                'cantidad'    => in_array($m->movimiento, ['entrada', 'salida', 'ajuste'], true) ? $m->cantidad : null,
                'antes'       => $m->existencia_antes,
                'despues'     => $m->existencia_despues,
                'entregado_a' => $m->entregado_a,
                'nota'        => $m->nota,
                'quien'       => $m->user_nombre ?? '—',
                'alta'        => $m->movimiento === 'alta',
                'cambios'     => $cambios,
            ];
        }));
    }

    private function aMayusculas(Request $request): void
    {
        $request->merge(collect($request->only(self::MAYUSCULAS))
            ->map(fn ($v) => is_string($v) ? mb_strtoupper($v) : $v)
            ->all());
    }

    private function validar(Request $request, bool $alta = false): array
    {
        $this->aMayusculas($request);

        $reglas = [
            'descripcion'        => 'required|string|max:120',
            'marca'              => 'nullable|string|max:80',
            'modelo'             => 'nullable|string|max:120',
            'unidad'             => 'required|string|max:40',
            'minimo'             => 'nullable|integer|min:0|max:1000000',
            'ubicacion'          => 'required|string|max:150',
            'delegacion'         => ['required', Rule::in(InventarioDispositivo::DELEGACIONES)],
            'departamento'       => ['required', Rule::in(InventarioDispositivo::DEPARTAMENTOS)],
            'responsable_id'    => 'nullable|integer|exists:users,id',
            'responsable_nombre' => 'nullable|string|max:191',
            'responsable_puesto' => 'nullable|string|max:150',
            'observaciones'      => 'nullable|string|max:2000',
        ];
        if ($alta) {
            $reglas['cantidad'] = 'required|integer|min:0|max:1000000';
        }

        $datos = $request->validate($reglas, [
            'descripcion.required'  => 'Falta la descripción (qué es: pilas, tóner, hojas…).',
            'unidad.required'       => 'Falta la unidad (piezas, cajas, paquetes…).',
            'minimo.integer'        => 'El mínimo debe ser un número entero.',
            'minimo.min'            => 'El mínimo no puede ser negativo.',
            'ubicacion.required'    => 'Falta la ubicación física.',
            'delegacion.required'   => 'Elige la delegación.',
            'delegacion.in'         => 'Elige una delegación de la lista.',
            'departamento.required' => 'Elige el departamento (Sistemas o Administrativo).',
            'departamento.in'       => 'El departamento debe ser Sistemas o Administrativo.',
            'responsable_id.exists' => 'El usuario a cargo no existe.',
            'cantidad.required'     => 'Falta la cantidad con la que se da de alta.',
            'cantidad.integer'      => 'La cantidad debe ser un número entero.',
            'cantidad.min'          => 'La cantidad no puede ser negativa.',
        ]);

        // El nombre del usuario elegido manda sobre lo escrito; sin usuario se acepta un nombre libre.
        if (! empty($datos['responsable_id'])) {
            $datos['responsable_nombre'] = mb_strtoupper((string) User::whereKey($datos['responsable_id'])->value('name'));
        }

        return $datos;
    }

    private function cambiarVerificacion(InventarioConsumible $c, bool $verificado): void
    {
        $c->verificado = $verificado;
        $c->verificado_por = $verificado ? auth()->id() : null;
        $c->verificado_at = $verificado ? now() : null;
    }

    private function legible($valor): string
    {
        return $valor === null || $valor === '' ? '—' : (string) $valor;
    }

    private function registrar(InventarioConsumible $c, string $movimiento, array $datos): void
    {
        InventarioConsumibleMovimiento::create($datos + [
            'consumible_id' => $c->id,
            'movimiento'    => $movimiento,
            'user_id'       => auth()->id(),
            'user_nombre'   => auth()->user()->name ?? null,
            'ip'            => request()->ip(),
        ]);
    }
}
