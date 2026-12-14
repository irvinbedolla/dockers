<?php

namespace App\Http\Controllers;

use App\Models\BloqueoCita;
use App\Models\Modulo;
use App\Models\Recepcion;
use App\Models\User;
use App\Support\AsignadorModulos;
use App\Support\BloqueoHorarios;
use App\Support\Especialidades;
use App\Support\FolioCita;
use App\Support\LimiteCitas;
use App\Support\ReasignacionCita;
use App\Support\Recepcion as RecepcionRoles;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Administración → Módulos. Sólo Super Usuario.
 *
 * Dos cosas en una pantalla, por sede:
 *   1. El catálogo: qué módulos hay, quién atiende cada uno y qué trámites
 *      recibe. De aquí lee la asignación automática (AsignadorModulos).
 *   2. Las citas de un día repartidas por módulo, en línea y de ventanilla,
 *      con los datos de quien la hizo y la opción de moverla a otro módulo.
 */
class ModulosController extends Controller
{
    /** Roles que pueden atender un módulo. */
    private const ROLES_PERSONAL = [
        'Auxiliar', 'Orientador', 'Orientadores', 'Cumplimientos', 'Turnos', 'Enlace', 'Delegado', 'Excepcion',
        RecepcionRoles::MORELIA_01, RecepcionRoles::MORELIA_02, RecepcionRoles::REGIONAL,
    ];

    /** Estatus en los que una cita todavía se puede mover. */
    private const MOVIBLES = ReasignacionCita::MOVIBLES;

    public function index(Request $request)
    {
        $datos = $request->validate([
            'sede'   => ['nullable', Rule::in(RecepcionRoles::TODAS_LAS_SEDES)],
            'fecha'  => ['nullable', 'date_format:Y-m-d'],
            'origen' => ['nullable', Rule::in(['linea', 'ventanilla'])],
        ]);

        $usuario = $request->user();
        $sede    = $datos['sede']
            ?? (in_array($usuario->delegacion, RecepcionRoles::TODAS_LAS_SEDES, true) ? $usuario->delegacion : 'Morelia');
        $hoy     = Carbon::today()->toDateString();
        $fecha   = $datos['fecha'] ?? $hoy;
        $origen  = $datos['origen'] ?? null;

        $modulos  = AsignadorModulos::deSede($sede);
        $porNombre = $modulos->keyBy('nombre');
        $enLineaMigrado = Modulo::enLineaMigrado();
        if ($enLineaMigrado) {
            $modulos->load('cambioEnLineaPor:id,name');
        }
        if (Modulo::reasignacionMigrada()) {
            $modulos->load('cambioReasignacionPor:id,name');
        }

        // Todas las del día, sin filtro de origen: con ellas se calcula qué
        // módulo está ocupado a qué hora, aunque en pantalla se filtre.
        $delDia = DB::table('recepcion as r')
            ->leftJoin('users as u', 'u.id', '=', 'r.auxiliar')
            ->leftJoin('municipios as mu', 'mu.id', '=', 'r.municipio')
            ->where('r.delegacion', $sede)
            ->where('r.fecha', $fecha)
            ->orderBy('r.hora')
            ->get([
                'r.id', 'r.consecutivo', 'r.codigo', 'r.solicitante', 'r.tipo', 'r.fecha', 'r.hora', 'r.hora_fin',
                'r.estatus', 'r.exepcion', 'r.lugar_auxiliar', 'r.modulo_id', 'r.auxiliar', 'r.origen',
                'r.correo', 'r.telefono', 'r.edad', 'r.sexo', 'r.vulnerables', 'r.tipo_caso',
                'r.conflicto', 'r.observaciones', 'r.created_at', 'mu.nombre as municipio',
                'u.name as atiende',
            ])
            ->map(function ($c) use ($porNombre) {
                // Las citas viejas no tienen modulo_id: se reconocen por nombre.
                $c->modulo_clave = $c->modulo_id ?? optional($porNombre->get($c->lugar_auxiliar))->id;

                return $c;
            });

        $citas = $origen ? $delDia->where('origen', $origen)->values() : $delDia;

        $porModulo = $citas->groupBy(fn ($c) => $c->modulo_clave ?? 'sin');

        // Para el diálogo de reasignar: a cada cita movible, cómo está cada
        // módulo a su hora. El servidor lo vuelve a validar al guardar.
        $opciones = ReasignacionCita::opcionesDelDia($modulos, $delDia, $citas, $hoy);

        $personal = User::whereHas('roles', fn ($q) => $q->whereIn('name', self::ROLES_PERSONAL))
            ->where('estatus', 'Activo')
            ->orderBy('name')
            ->get(['id', 'name', 'delegacion'])
            ->sortBy(fn ($u) => $u->delegacion === $sede ? 0 : 1, SORT_REGULAR, false)
            ->groupBy('delegacion');
        // Para los módulos de casos de excepción: sólo el rol de Conciliación,
        // Género e Igualdad o el distintivo de Enlace de Género e Igualdad.
        $personalExcepcion = \App\Support\CasosExcepcion::personalModulo()
            ->sortBy(fn ($u) => $u->delegacion === $sede ? 0 : 1, SORT_REGULAR, false)
            ->groupBy('delegacion');

        return view('administracion.modulos.index', [
            'sede'      => $sede,
            'sedes'     => RecepcionRoles::TODAS_LAS_SEDES,
            'fecha'     => $fecha,
            'hoy'       => $hoy,
            'origen'    => $origen,
            'modulos'   => $modulos,
            'porModulo' => $porModulo,
            'citas'     => $citas,
            'conteo'    => [
                'total'      => $delDia->count(),
                'linea'      => $delDia->where('origen', 'linea')->count(),
                'ventanilla' => $delDia->where('origen', 'ventanilla')->count(),
            ],
            'opciones'  => $opciones,
            'personal'  => $personal,
            'personalExcepcion' => $personalExcepcion,
            'tramitesApoyo' => AsignadorModulos::TRAMITES_APOYO,
            'apoyoMigrado'  => Modulo::apoyoMigrado(),
            'switchesPorClase' => Modulo::SWITCHES_POR_CLASE,
            'tramites'  => AsignadorModulos::TRAMITES,
            'limite'    => LimiteCitas::config(),
            'limiteHoy' => LimiteCitas::hoy(),
            'enLineaMigrado' => $enLineaMigrado,
            'ventanillaMigrada' => Modulo::pausaVentanillaMigrada(),
            'reasignacionMigrada' => Modulo::reasignacionMigrada(),
            // "Días bloqueados" de cada tarjeta (App\Models\BloqueoCita), por persona.
            'bloqueosMigrado' => BloqueoCita::migrado(),
            'porHorasMigrado' => BloqueoCita::porHorasMigrado(),
            'bloqueos'        => BloqueoCita::proximos($modulos->pluck('user_id')->filter()->map(fn ($id) => (int) $id)->unique()->values()->all()),
            'excepcionSinModulo' => AsignadorModulos::hayModulosExcepcion($sede) ? self::excepcionSinModulo($sede)->count() : 0,
            'sinEnLinea'     => $enLineaMigrado ? self::tramitesEnPausa($sede, 'linea', $modulos) : [],
            'sinVentanilla'  => $enLineaMigrado ? self::tramitesEnPausa($sede, 'ventanilla', $modulos) : [],
        ]);
    }

    /**
     * Switch "Recibe citas" de cada módulo. Apagado, desde ese momento y hasta
     * que se prenda otra vez no se le asignan citas nuevas:
     *   linea  sólo las del formulario público; la ventanilla sí.
     *   todas  tampoco las de ventanilla ni la reagenda automática.
     * Las que ya tenía siguen con él y la reasignación manual no cambia.
     */
    public function enLinea(Request $request, Modulo $modulo)
    {
        if (! Modulo::enLineaMigrado()) {
            $mensaje = 'Falta correr la migración de módulos (php artisan migrate) para poder pausar las citas en línea.';

            return $request->expectsJson()
                ? response()->json(['message' => $mensaje], 409)
                : $this->volver($request, $modulo->delegacion)->with('error', $mensaje);
        }

        // 'pausa' (ninguna | linea | todas); 'en_linea' se acepta por si una
        // pestaña quedó abierta con la versión anterior del switch.
        $request->validate([
            'pausa'    => ['required_without:en_linea', Rule::in(['ninguna', 'linea', 'todas'])],
            'en_linea' => ['required_without:pausa', 'boolean'],
        ]);
        $pausa = $request->filled('pausa') ? $request->input('pausa') : ($request->boolean('en_linea') ? 'ninguna' : 'linea');

        if ($pausa === 'todas' && ! Modulo::pausaVentanillaMigrada()) {
            $mensaje = 'Falta correr la migración de módulos (php artisan migrate) para poder pausar también la ventanilla.';

            return $request->expectsJson()
                ? response()->json(['message' => $mensaje], 409)
                : $this->volver($request, $modulo->delegacion)->with('error', $mensaje);
        }

        if (($modulo->pausa() ?? 'ninguna') !== $pausa) {
            $antes = $modulo->pausa() ?? 'ninguna';
            $modulo->forceFill(array_merge([
                'en_linea'            => $pausa === 'ninguna',
                'en_linea_cambio_at'  => now(),
                'en_linea_cambio_por' => $request->user()->id,
            ], Modulo::pausaVentanillaMigrada() ? ['pausa_ventanilla' => $pausa === 'todas'] : []))->save();

            Log::info('Pausa de citas del módulo', [
                'modulo' => $modulo->id, 'nombre' => $modulo->nombre, 'sede' => $modulo->delegacion,
                'persona' => $modulo->user_id, 'antes' => $antes, 'ahora' => $pausa, 'por' => $request->user()->id,
            ]);
        }

        $modulo->load(['persona:id,name', 'cambioEnLineaPor:id,name']);
        $quien = $modulo->persona ? ' ('.$modulo->persona->name.')' : '';
        $mensaje = match ($pausa) {
            'todas' => "{$modulo->nombre}{$quien} ya no recibe citas nuevas, ni en línea ni de ventanilla, desde ahora. Las que ya tenía siguen con él.",
            'linea' => "{$modulo->nombre}{$quien} ya no recibe citas en línea desde ahora; la ventanilla sí le sigue asignando. Las que ya tenía siguen con él.",
            default => "{$modulo->nombre}{$quien} vuelve a recibir citas en línea y de ventanilla.",
        };

        if ($request->expectsJson()) {
            return response()->json([
                'pausa'         => $pausa,
                'en_linea'      => $pausa === 'ninguna',
                'nota'          => $modulo->notaPausa(),
                'notaReasignacion' => Modulo::reasignacionMigrada() ? $modulo->notaReasignacion() : null,
                'message'       => $mensaje,
                'sinEnLinea'    => self::tramitesEnPausa($modulo->delegacion, 'linea'),
                'sinVentanilla' => self::tramitesEnPausa($modulo->delegacion, 'ventanilla'),
            ]);
        }

        return $this->volver($request, $modulo->delegacion)->with('success', $mensaje);
    }

    /**
     * Switch "Puede turnar" de los módulos de casos de excepción. Apagado,
     * quien atiende ya no puede pasar a la persona a un orientador o auxiliar
     * (fila de hoy u otra fecha) cuando no es caso de excepción: levanta ella
     * misma la solicitud (FormatoExcepcion::siguientesPosibles).
     */
    /**
     * "Días bloqueados" en la tarjeta del módulo. Dos modos:
     *  - dia:   un día o un rango (sin sábados ni domingos), el día entero.
     *  - horas: un día y uno o varios de sus horarios (los de Horarios de
     *           citas de los trámites del módulo, BloqueoHorarios::horarios).
     * En lo bloqueado no se le asignan citas en línea ni de ventanilla ni se
     * le mueven citas.
     *
     * Si la persona ya tiene citas en lo que se bloquea, no se guarda hasta
     * que cada una tenga a quién pasar (reasignar[id_cita] = id_modulo): se
     * mueven y se guarda el bloqueo en la misma transacción, todo o nada.
     * La pantalla las pregunta antes con verificarBloqueo().
     */
    public function bloquearDias(Request $request, Modulo $modulo)
    {
        $leido = $this->leerBloqueo($request, $modulo);
        if (is_string($leido)) {
            return $this->volver($request, $modulo->delegacion)->with('error', $leido);
        }
        ['dias' => $dias, 'rangos' => $rangos, 'motivo' => $motivo] = $leido;

        $elegidos = collect((array) $request->input('reasignar', []))
            ->filter(fn ($m, $c) => ctype_digit((string) $c) && ctype_digit((string) $m))
            ->mapWithKeys(fn ($m, $c) => [(int) $c => (int) $m]);

        $movidas = [];
        try {
            DB::transaction(function () use ($modulo, $dias, $rangos, $motivo, $elegidos, $request, &$movidas) {
                // Se vuelven a buscar con candado: lo que se vio en el diálogo pudo cambiar.
                $conflictos = BloqueoHorarios::conflictos($modulo, $dias, $rangos, true);
                $faltan = $conflictos->reject(fn ($c) => $elegidos->has($c->id));
                if ($faltan->isNotEmpty()) {
                    throw new \DomainException(($faltan->count() === 1 ? 'Ya tiene la cita ' : 'Ya tiene las citas ')
                        .$faltan->map(fn ($c) => FolioCita::mostrar($c).' ('.$c->fecha->format('d/m').' '.substr($c->getRawOriginal('hora'), 0, 5).')')->implode(', ')
                        .' en lo que se quiere bloquear. Hay que reasignarlas a alguien más antes de guardar el bloqueo.');
                }

                foreach ($conflictos as $cita) {
                    $destino = Modulo::find($elegidos[$cita->id]);
                    if (! $destino || (int) $destino->user_id === (int) $modulo->user_id) {
                        throw new \DomainException('La cita '.FolioCita::mostrar($cita).' tiene que pasar a otra persona, no a la que se le bloquea el horario.');
                    }
                    $r = ReasignacionCita::mover($cita, $destino, $request->user()->id, false);
                    if ($r['error']) {
                        throw new \DomainException('No se pudo mover la cita '.FolioCita::mostrar($cita).': '.$r['error'].' No se guardó nada.');
                    }
                    $movidas[] = ['cita' => $cita, 'antes' => $r['antes'], 'era_excepcion' => $r['era_excepcion'], 'aviso' => $r['success']];
                }

                $this->guardarBloqueo($modulo, $dias, $rangos, $motivo, $request->user()->id);
            });
        } catch (\DomainException $e) {
            BloqueoCita::olvidar();

            return $this->volver($request, $modulo->delegacion)->with('error', $e->getMessage());
        }
        BloqueoCita::olvidar();

        Log::info('Bloqueo de calendario (citas)', [
            'modulo' => $modulo->id, 'persona' => $modulo->user_id, 'dias' => $dias,
            'horas' => $rangos ? array_map(fn ($r) => $r['inicio'].'-'.$r['fin'], $rangos) : 'dia',
            'motivo' => $motivo, 'reasignadas' => array_map(fn ($m) => $m['cita']->id, $movidas), 'por' => $request->user()->id,
        ]);

        // Los acuses de las citas en línea que se movieron, ya confirmado todo.
        $sinCorreo = [];
        foreach ($movidas as $m) {
            if (ReasignacionCita::avisarPorCorreo($m['cita'], $m['antes'], $m['era_excepcion']) === false) {
                $sinCorreo[] = FolioCita::mostrar($m['cita']);
            }
        }

        $persona = optional($modulo->persona)->name ?? $modulo->nombre;
        $texto = self::textoBloqueo($dias, $rangos);
        $respuesta = $this->volver($request, $modulo->delegacion)
            ->with('success', "Se bloqueó {$texto} a {$persona}: no recibe citas en línea ni de ventanilla, ni reasignaciones."
                .($movidas ? ' '.(count($movidas) === 1 ? 'Se reasignó 1 cita' : 'Se reasignaron '.count($movidas).' citas').': '.collect($movidas)->pluck('aviso')->implode(' ') : ''));

        return $sinCorreo
            ? $respuesta->with('warning', 'No se pudo enviar el acuse actualizado de '.implode(', ', $sinCorreo).'. Avísales por teléfono.')
            : $respuesta;
    }

    /**
     * Antes de bloquear (fetch desde la tarjeta): las citas que la persona ya
     * tiene en lo que se quiere bloquear y, para cada una, a qué módulos se
     * puede pasar (las mismas opciones del diálogo "Reasignar módulo").
     */
    public function verificarBloqueo(Request $request, Modulo $modulo)
    {
        $leido = $this->leerBloqueo($request, $modulo);
        if (is_string($leido)) {
            return response()->json(['message' => $leido], 422);
        }

        $conflictos = BloqueoHorarios::conflictos($modulo, $leido['dias'], $leido['rangos']);
        $opciones = $conflictos->isEmpty() ? [] : ReasignacionCita::opciones($conflictos->map(fn (Recepcion $c) => (object) [
            'id' => $c->id, 'delegacion' => $c->delegacion, 'fecha' => $c->fecha->format('Y-m-d'), 'hora' => $c->getRawOriginal('hora'),
            'hora_fin' => $c->getRawOriginal('hora_fin'), 'estatus' => $c->estatus, 'tipo' => $c->tipo, 'exepcion' => $c->exepcion,
            'modulo_id' => $c->modulo_id, 'lugar_auxiliar' => $c->lugar_auxiliar, 'auxiliar' => $c->auxiliar,
        ]));

        // Otro módulo de la misma persona no sirve: a ella es a quien se le bloquea.
        $deLaPersona = $modulo->user_id
            ? Modulo::where('user_id', $modulo->user_id)->pluck('id')->map(fn ($id) => (int) $id)->all()
            : [$modulo->id];
        foreach ($opciones as $id => $lista) {
            $opciones[$id] = collect($lista)->map(function ($op) use ($deLaPersona) {
                if (in_array((int) $op['id'], $deLaPersona, true) && $op['estado'] === 'libre') {
                    $op['estado'] = 'misma_persona';
                }

                return $op;
            })->values();
        }

        return response()->json([
            'texto'      => self::textoBloqueo($leido['dias'], $leido['rangos']),
            'persona'    => optional($modulo->persona)->name ?? $modulo->nombre,
            'conflictos' => $conflictos->map(fn (Recepcion $c) => [
                'id'          => $c->id,
                'folio'       => FolioCita::mostrar($c),
                'solicitante' => $c->solicitante,
                'tipo'        => $c->tipo,
                'fecha'       => Str::ucfirst($c->fecha->locale('es')->isoFormat('ddd D [de] MMM')),
                'hora'        => substr($c->getRawOriginal('hora'), 0, 5),
                'linea'       => $c->origen === 'linea',
            ])->values(),
            'opciones'   => $opciones,
        ]);
    }

    /**
     * Lee y valida el formulario de bloqueo. Regresa el mensaje de error
     * (string) o ['dias' => [...], 'rangos' => null|[...], 'motivo' => ?string].
     * Los errores de formato salen como ValidationException (422 en fetch).
     */
    private function leerBloqueo(Request $request, Modulo $modulo): array|string
    {
        if (! BloqueoCita::migrado()) {
            return 'Falta correr la migración de días bloqueados (php artisan migrate).';
        }
        if (! $modulo->user_id) {
            return "{$modulo->nombre} no tiene persona asignada: no hay a quién bloquearle días.";
        }

        $hoy = Carbon::today()->toDateString();
        $porHoras = $request->input('bloqueo_modo') === 'horas';
        if ($porHoras && ! BloqueoCita::porHorasMigrado()) {
            return 'Falta correr la migración del bloqueo por horas (php artisan migrate).';
        }

        $d = $request->validate($porHoras ? [
            'bloqueo_fecha'   => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$hoy],
            'bloqueo_horas'   => ['required', 'array', 'min:1'],
            'bloqueo_horas.*' => ['string'],
            'bloqueo_motivo'  => ['nullable', 'string', 'max:120'],
        ] : [
            'bloqueo_desde'  => ['required', 'date_format:Y-m-d', 'after_or_equal:'.$hoy],
            'bloqueo_hasta'  => ['nullable', 'date_format:Y-m-d', 'after_or_equal:bloqueo_desde'],
            'bloqueo_motivo' => ['nullable', 'string', 'max:120'],
        ], [
            'bloqueo_desde.required'        => 'Elige el día que se bloquea.',
            'bloqueo_desde.after_or_equal'  => 'No se puede bloquear un día que ya pasó.',
            'bloqueo_hasta.after_or_equal'  => 'La fecha "hasta" no puede ser antes de "desde".',
            'bloqueo_fecha.required'        => 'Elige el día que se bloquea.',
            'bloqueo_fecha.after_or_equal'  => 'No se puede bloquear un día que ya pasó.',
            'bloqueo_horas.required'        => 'Elige al menos un horario.',
        ]);
        $motivo = filled($d['bloqueo_motivo'] ?? null) ? trim($d['bloqueo_motivo']) : null;

        if ($porHoras) {
            $dia = Carbon::parse($d['bloqueo_fecha']);
            if ($dia->isWeekend()) {
                return 'Ese día es sábado o domingo: no hay citas que bloquear.';
            }
            $rangos = BloqueoHorarios::rangosElegidos($modulo, $d['bloqueo_horas']);
            if (! $rangos) {
                return 'Alguno de los horarios no es de este módulo. Recarga la página e intenta de nuevo.';
            }
            if (BloqueoCita::bloqueado((int) $modulo->user_id, $dia->toDateString())) {
                return 'Ese día ya está bloqueado completo: no hace falta bloquear horas.';
            }

            return ['dias' => [$dia->toDateString()], 'rangos' => $rangos, 'motivo' => $motivo];
        }

        $desde = Carbon::parse($d['bloqueo_desde']);
        $hasta = Carbon::parse($d['bloqueo_hasta'] ?? $d['bloqueo_desde']);
        if ($desde->diffInDays($hasta) >= BloqueoCita::MAX_DIAS) {
            return 'Se pueden bloquear hasta '.BloqueoCita::MAX_DIAS.' días de una vez.';
        }

        $dias = [];
        for ($dia = $desde->copy(); $dia->lte($hasta); $dia->addDay()) {
            if (! $dia->isWeekend()) {
                $dias[] = $dia->toDateString();
            }
        }
        if (! $dias) {
            return 'En esas fechas sólo hay sábado y domingo: no hay citas que bloquear.';
        }

        return ['dias' => $dias, 'rangos' => null, 'motivo' => $motivo];
    }

    /** Guarda el bloqueo (dentro de la transacción de bloquearDias). */
    private function guardarBloqueo(Modulo $modulo, array $dias, ?array $rangos, ?string $motivo, int $porUsuario): void
    {
        $datos = ['motivo' => $motivo, 'modulo_id' => $modulo->id, 'creado_por' => $porUsuario];

        if ($rangos === null) {
            foreach ($dias as $dia) {
                if (BloqueoCita::porHorasMigrado()) {
                    // El día entero reemplaza los horarios sueltos de ese día.
                    BloqueoCita::where('user_id', $modulo->user_id)->whereDate('fecha', $dia)->whereNotNull('hora_inicio')->delete();
                    BloqueoCita::updateOrCreate(['user_id' => $modulo->user_id, 'fecha' => $dia, 'hora_inicio' => null], $datos + ['hora_fin' => null]);
                } else {
                    BloqueoCita::updateOrCreate(['user_id' => $modulo->user_id, 'fecha' => $dia], $datos);
                }
            }

            return;
        }

        foreach ($rangos as $r) {
            BloqueoCita::updateOrCreate(
                ['user_id' => $modulo->user_id, 'fecha' => $dias[0], 'hora_inicio' => $r['inicio'].':00'],
                $datos + ['hora_fin' => $r['fin'].':00']
            );
        }
    }

    /** "el martes 16 de diciembre", "3 días (16/12 al 18/12)" o "el martes 16 de diciembre de 08:00 a 08:40 y de 10:00 a 10:40". */
    private static function textoBloqueo(array $dias, ?array $rangos): string
    {
        $texto = count($dias) === 1
            ? 'el '.Carbon::parse($dias[0])->locale('es')->isoFormat('dddd D [de] MMMM')
            : count($dias).' días ('.Carbon::parse($dias[0])->format('d/m').' al '.Carbon::parse(end($dias))->format('d/m').')';

        if ($rangos) {
            $partes = array_map(fn ($r) => "de {$r['inicio']} a {$r['fin']}", $rangos);
            $texto .= ' '.(count($partes) > 1 ? implode(', ', array_slice($partes, 0, -1)).' y '.end($partes) : $partes[0]);
        }

        return $texto;
    }

    /**
     * Quita bloqueos de la persona del módulo: uno solo (id, p. ej. un
     * horario), los de un día (fecha) o todos los próximos (todos=1).
     */
    public function quitarBloqueo(Request $request, Modulo $modulo)
    {
        if (! BloqueoCita::migrado() || ! $modulo->user_id) {
            return $this->volver($request, $modulo->delegacion);
        }
        $d = $request->validate([
            'id'    => ['nullable', 'integer'],
            'fecha' => ['nullable', 'date_format:Y-m-d'],
            'todos' => ['nullable', 'boolean'],
        ]);

        $quitados = BloqueoCita::where('user_id', $modulo->user_id)
            ->when(! empty($d['todos']),
                fn ($q) => $q->where('fecha', '>=', Carbon::today()->toDateString()),
                fn ($q) => ! empty($d['id'])
                    ? $q->whereKey($d['id'])
                    : $q->whereDate('fecha', $d['fecha'] ?? '0000-00-00'))
            ->delete();
        BloqueoCita::olvidar();

        Log::info('Bloqueos quitados (citas)', ['modulo' => $modulo->id, 'persona' => $modulo->user_id,
            'id' => $d['id'] ?? null, 'fecha' => $d['fecha'] ?? null, 'todos' => ! empty($d['todos']), 'quitados' => $quitados, 'por' => $request->user()->id]);

        $persona = optional($modulo->persona)->name ?? $modulo->nombre;

        return $this->volver($request, $modulo->delegacion)->with('success', match (true) {
            ! $quitados              => 'Eso ya no estaba bloqueado.',
            ! empty($d['id'])        => "Se desbloqueó ese horario a {$persona}.",
            ! empty($d['todos'])     => "Se quitaron todos los bloqueos próximos de {$persona}.",
            default                  => "Se desbloqueó ese día a {$persona}.",
        });
    }

    public function turnar(Request $request, Modulo $modulo)
    {
        abort_unless($modulo->esDeExcepcion(), 404);
        if (! Modulo::turnarMigrado()) {
            $mensaje = 'Falta correr la migración de módulos (php artisan migrate) para este switch.';

            return $request->expectsJson()
                ? response()->json(['message' => $mensaje], 409)
                : $this->volver($request, $modulo->delegacion)->with('error', $mensaje);
        }

        $request->validate(['turnar' => ['required', 'boolean']]);
        $turnar = $request->boolean('turnar');

        if ($modulo->puedeTurnar() !== $turnar) {
            $modulo->forceFill(['puede_turnar' => $turnar])->save();
            Log::info('Módulo de excepción: puede turnar', [
                'modulo' => $modulo->id, 'sede' => $modulo->delegacion, 'persona' => $modulo->user_id,
                'turnar' => $turnar, 'por' => $request->user()->id,
            ]);
        }

        $quien = $modulo->persona ? ' ('.$modulo->persona->name.')' : '';
        $mensaje = $turnar
            ? "{$modulo->nombre}{$quien} puede pasar a un orientador o auxiliar a quien no sea caso de excepción."
            : "{$modulo->nombre}{$quien} ya no turna: si no es caso de excepción, levanta la solicitud ella misma.";

        if ($request->expectsJson()) {
            return response()->json(['turnar' => $turnar, 'nota' => self::notaTurnar($turnar), 'message' => $mensaje]);
        }

        return $this->volver($request, $modulo->delegacion)->with('success', $mensaje);
    }

    public static function notaTurnar(bool $turnar): string
    {
        return $turnar
            ? 'Si no es caso de excepción, la pasa a un orientador o auxiliar'
            : 'No turna: si no es caso de excepción, levanta la solicitud';
    }

    /**
     * Switch "Acepta reasignaciones" de cada módulo, aparte de la pausa de
     * citas. Apagado, desde ahora (hoy) o a partir de una fecha ya no se le
     * pueden mover citas de esa fecha en adelante: ni con "Reasignar" ni al
     * reagendar en citas-cancelación. Sí sigue recibiendo citas nuevas, si no
     * tiene pausa.
     */
    public function reasignacion(Request $request, Modulo $modulo)
    {
        if (! Modulo::reasignacionMigrada()) {
            $mensaje = 'Falta correr la migración de módulos (php artisan migrate) para poder bloquear las reasignaciones.';

            return $request->expectsJson()
                ? response()->json(['message' => $mensaje], 409)
                : $this->volver($request, $modulo->delegacion)->with('error', $mensaje);
        }

        $hoy = Carbon::today()->toDateString();
        $request->validate([
            'bloquear' => ['required', 'boolean'],
            'desde'    => ['nullable', 'date_format:Y-m-d', 'after_or_equal:'.$hoy],
        ], [
            'desde.after_or_equal' => 'La fecha no puede ser de un día que ya pasó.',
        ]);
        $desde = $request->boolean('bloquear') ? ($request->input('desde') ?: $hoy) : null;
        $antes = $modulo->no_reasignar_desde?->toDateString();

        if ($antes !== $desde) {
            $modulo->forceFill([
                'no_reasignar_desde' => $desde,
                'no_reasignar_por'   => $request->user()->id,
                'no_reasignar_at'    => now(),
            ])->save();

            Log::info('Reasignaciones del módulo', [
                'modulo' => $modulo->id, 'nombre' => $modulo->nombre, 'sede' => $modulo->delegacion,
                'persona' => $modulo->user_id, 'antes' => $antes, 'desde' => $desde, 'por' => $request->user()->id,
            ]);
        }

        $modulo->load(['persona:id,name', 'cambioReasignacionPor:id,name']);
        $quien = $modulo->persona ? ' ('.$modulo->persona->name.')' : '';
        $mensaje = $desde
            ? "A {$modulo->nombre}{$quien} ya no se le podrán mover citas "
              .($desde === $hoy ? 'desde hoy' : 'a partir del '.Carbon::parse($desde)->locale('es')->isoFormat('dddd D [de] MMMM'))
              .'. Sigue recibiendo citas nuevas si no tiene pausa.'
            : "A {$modulo->nombre}{$quien} se le pueden volver a mover citas.";

        if ($request->expectsJson()) {
            return response()->json([
                'bloqueo' => $modulo->bloqueoReasignacion(),
                'desde'   => $desde,
                'nota'    => $modulo->notaReasignacion(),
                'message' => $mensaje,
            ]);
        }

        return $this->volver($request, $modulo->delegacion)->with('success', $mensaje);
    }

    /**
     * Trámites que en la sede nadie recibe por ese canal ('linea' o
     * 'ventanilla') porque todos los módulos que los atienden tienen la pausa
     * puesta: el calendario de ese canal no da horarios para ellos.
     */
    private static function tramitesEnPausa(string $sede, string $canal, $modulos = null): array
    {
        $modulos ??= AsignadorModulos::deSede($sede);

        return array_values(array_filter(
            array_merge(AsignadorModulos::TRAMITES, [AsignadorModulos::TRAMITE_EXCEPCION]),
            fn ($t) => ($canal === 'ventanilla' || $t !== 'Cumplimiento')
                && AsignadorModulos::enPausa($sede, $t, $canal, $modulos->where('activo', true))
        ));
    }

    /**
     * Tope de citas en línea por conexión (IP), correo, teléfono y nombre,
     * cada uno con su periodo, y las listas blanca y negra de correos, para
     * todas las sedes (App\Support\LimiteCitas). 0 = sin límite.
     */
    public function limite(Request $request)
    {
        abort_unless(LimiteCitas::porCriterio(), 404);

        $numero = ['required', 'integer', 'min:0', 'max:'.LimiteCitas::MAXIMO];
        $periodo = ['required', Rule::in(array_keys(LimiteCitas::PERIODOS))];
        $reglas = [
            'exentas'      => ['nullable', 'string', 'max:2000'],
            'lista_blanca' => ['nullable', 'string', 'max:5000'],
            'lista_negra'  => ['nullable', 'string', 'max:5000'],
        ];
        $nombres = [
            'exentas'      => 'conexiones sin límite',
            'lista_blanca' => 'lista blanca',
            'lista_negra'  => 'lista negra',
        ];
        foreach (LimiteCitas::CRITERIOS as $criterio => [$col, $colPeriodo, $etiqueta]) {
            $reglas[$col] = $numero;
            $reglas[$colPeriodo] = $periodo;
            $nombres[$col] = 'límite por '.mb_strtolower($etiqueta);
            $nombres[$colPeriodo] = 'periodo por '.mb_strtolower($etiqueta);
            if (LimiteCitas::porAlcance()) {
                // Sin ninguna sede marcada = todas.
                $reglas['sedes_'.$criterio] = ['nullable', 'array'];
                $reglas['sedes_'.$criterio.'.*'] = [Rule::in(LimiteCitas::sedes())];
                $reglas['canal_'.$criterio] = ['required', Rule::in(array_keys(LimiteCitas::CANALES))];
                $nombres['sedes_'.$criterio] = 'sedes por '.mb_strtolower($etiqueta);
                $nombres['sedes_'.$criterio.'.*'] = 'sede por '.mb_strtolower($etiqueta);
                $nombres['canal_'.$criterio] = 'dónde aplica por '.mb_strtolower($etiqueta);
            }
            if (LimiteCitas::porTramite()) {
                // Sin ningún trámite marcado = todos.
                $reglas['tramites_'.$criterio] = ['nullable', 'array'];
                $reglas['tramites_'.$criterio.'.*'] = [Rule::in(LimiteCitas::tramites())];
                $nombres['tramites_'.$criterio] = 'trámites por '.mb_strtolower($etiqueta);
                $nombres['tramites_'.$criterio.'.*'] = 'trámite por '.mb_strtolower($etiqueta);
            }
        }
        $datos = $request->validate($reglas, [], $nombres);

        $escritas = preg_split('/[\s,;]+/', trim((string) ($datos['exentas'] ?? '')), -1, PREG_SPLIT_NO_EMPTY);
        $invalidas = array_values(array_diff($escritas, LimiteCitas::listaExentas((string) ($datos['exentas'] ?? ''))));
        if ($invalidas) {
            return back()->withInput()->withErrors(['exentas' => 'Estas no son direcciones IP válidas: '.implode(', ', $invalidas).'.']);
        }

        $listas = [];
        foreach (['lista_blanca', 'lista_negra'] as $campo) {
            $escritos = LimiteCitas::partesLista((string) ($datos[$campo] ?? ''));
            $malos = array_values(array_filter($escritos, fn ($v) => ! LimiteCitas::correoValidoLista($v)));
            if ($malos) {
                return back()->withInput()->withErrors([$campo => 'Estos no son correos ni dominios válidos: '.implode(', ', $malos).'. Escribe el correo completo o @dominio.com.']);
            }
            $listas[$campo] = LimiteCitas::listaCorreos((string) ($datos[$campo] ?? ''));
        }
        if ($enAmbas = array_values(array_intersect($listas['lista_blanca'], $listas['lista_negra']))) {
            return back()->withInput()->withErrors(['lista_negra' => 'Estos correos están en las dos listas: '.implode(', ', $enAmbas).'. Déjalos sólo en una.']);
        }

        $antes = LimiteCitas::config();
        LimiteCitas::guardar($datos, $request->user());
        $ahora = LimiteCitas::config();

        $foto = fn ($c) => [
            'reglas'       => LimiteCitas::resumen($c),
            'lista_blanca' => count(LimiteCitas::listaCorreos($c->lista_blanca)),
            'lista_negra'  => count(LimiteCitas::listaCorreos($c->lista_negra)),
        ];
        Log::info('Límite de citas en línea actualizado', [
            'por'   => $request->user()->id,
            'antes' => $foto($antes),
            'ahora' => $foto($ahora),
        ]);

        return redirect()->route('modulos.index', array_filter([
            'sede'   => $request->input('sede_vista'),
            'fecha'  => $request->input('fecha_vista'),
            'origen' => $request->input('origen_vista'),
        ]))->with('success', LimiteCitas::activo($ahora)
            ? 'Se guardó el límite de citas en línea; aplica desde ahora en todas las sedes.'
            : 'Se quitó el límite: las citas en línea ya no tienen tope.');
    }

    public function guardar(Request $request, ?Modulo $modulo = null)
    {
        $sede = $modulo?->delegacion ?? $request->input('delegacion');
        // Módulo normal, de casos de excepción (en cada sede, aparte de los
        // normales) o de apoyo (no recibe citas nuevas, sólo reasignadas).
        $esExcepcion = $request->input('clase') === 'excepcion';
        $esApoyo     = $request->input('clase') === 'apoyo';

        if (! Modulo::apoyoMigrado() && ($esApoyo || $request->has('asigna_citas') && ! $request->boolean('asigna_citas') || $request->has('acepta_retorno') && ! $request->boolean('acepta_retorno'))) {
            return back()->withInput()->withErrors(['clase' => 'Falta correr la migración de módulos (php artisan migrate) para los módulos de apoyo y los switches «Asignar en línea» y «Retornar».']);
        }

        $datos = $request->validate([
            'clase'       => ['nullable', Rule::in(array_keys(Modulo::SWITCHES_POR_CLASE))],
            'asigna_citas'   => ['nullable', 'boolean'],
            'acepta_retorno' => ['nullable', 'boolean'],
            'delegacion'  => [$modulo ? 'nullable' : 'required', Rule::in(RecepcionRoles::TODAS_LAS_SEDES)],
            'nombre'      => ['required', 'string', 'max:60',
                Rule::unique('modulos', 'nombre')->where('delegacion', $sede)->ignore($modulo?->id)],
            'user_id'     => ['nullable', 'integer', 'exists:users,id'],
            'tramites'    => [$esExcepcion ? 'nullable' : 'required', 'array'],
            // Módulo de apoyo: sólo solicitudes (orientadores) y ratificaciones (auxiliares).
            'tramites.*'  => [Rule::in($esApoyo ? AsignadorModulos::TRAMITES_APOYO : AsignadorModulos::TRAMITES)],
            'respaldo'    => ['nullable', 'array'],
            'respaldo.*'  => [Rule::in($esApoyo ? AsignadorModulos::TRAMITES_APOYO : AsignadorModulos::TRAMITES)],
            'hora_comida' => ['nullable', 'date_format:H:i'],
            'activo'      => ['nullable', 'boolean'],
            'orden'       => ['nullable', 'integer', 'min:0', 'max:999'],
        ], [
            'tramites.required' => 'Marca al menos un trámite que reciba el módulo.',
            'tramites.*.in'     => $esApoyo ? 'Un módulo de apoyo sólo recibe Solicitud y Ratificación.' : 'Ese trámite no lo recibe un módulo normal.',
            'respaldo.*.in'     => $esApoyo ? 'Un módulo de apoyo sólo recibe Solicitud y Ratificación.' : 'Ese trámite no lo recibe un módulo normal.',
            'nombre.unique'     => 'Ya hay un módulo con ese nombre en la sede.',
        ]);

        if ($esExcepcion) {
            // Sólo recibe casos de excepción de su sede, y sólo con quien puede atenderlos.
            $datos['tramites'] = [AsignadorModulos::TRAMITE_EXCEPCION];
            $datos['respaldo'] = [];
            if (! empty($datos['user_id']) && ! \App\Support\CasosExcepcion::puedeModulo(User::find($datos['user_id']))) {
                return back()->withInput()->withErrors(['user_id' => 'Un módulo de casos de excepción sólo lo puede atender quien tiene el rol de Conciliación, Género e Igualdad o el distintivo de Enlace de Género e Igualdad (Usuarios).']);
            }
        }
        AsignadorModulos::olvidarExcepcion();

        // Switches "Asignar en línea" y "Retornar": si el formulario no los manda
        // (pestaña vieja), los que trae el tipo de módulo.
        $clase    = $esExcepcion ? 'excepcion' : ($esApoyo ? 'apoyo' : 'normal');
        $switches = Modulo::SWITCHES_POR_CLASE[$clase];
        $asigna   = $request->has('asigna_citas') ? $request->boolean('asigna_citas') : $switches['asigna_citas'];
        $retorno  = $request->has('acepta_retorno') ? $request->boolean('acepta_retorno') : $switches['acepta_retorno'];
        // Un módulo de apoyo, por definición, no recibe citas nuevas.
        if ($esApoyo) {
            $asigna = false;
        }

        $valores = [
            'nombre'      => trim($datos['nombre']),
            'user_id'     => $datos['user_id'] ?? null,
            'tramites'    => array_values($datos['tramites']),
            // Lo que ya recibe de primera mano no se repite como respaldo.
            'respaldo'    => array_values(array_diff($datos['respaldo'] ?? [], $datos['tramites'])) ?: null,
            'hora_comida' => $datos['hora_comida'] ?? null,
            'activo'      => $request->boolean('activo'),
            'orden'       => $datos['orden'] ?? ($modulo?->orden ?? Modulo::where('delegacion', $sede)->max('orden') + 1),
        ];
        if (Modulo::apoyoMigrado()) {
            $valores += ['apoyo' => $esApoyo, 'asigna_citas' => $asigna, 'acepta_retorno' => $retorno];
        }

        if (! $modulo) {
            $modulo = Modulo::create($valores + ['delegacion' => $sede]);

            return $this->volver($request, $sede)->with('success', "Se creó {$modulo->nombre} en {$sede}.".$this->avisoPermisos($modulo));
        }

        $personaAnterior = $modulo->user_id;
        $nombreAnterior  = $modulo->nombre;
        $modulo->update($valores);

        $aviso = "Se guardó {$modulo->nombre}.";
        $aviso .= $this->avisoPermisos($modulo);

        // Las citas que vienen y aún no se atienden siguen al módulo: si
        // cambió la persona o el nombre, se les actualiza.
        if ($personaAnterior !== $modulo->user_id || $nombreAnterior !== $modulo->nombre) {
            $movidas = DB::table('recepcion')
                ->where('modulo_id', $modulo->id)
                ->where('fecha', '>=', Carbon::today()->toDateString())
                ->whereIn('estatus', self::MOVIBLES)
                ->update(['auxiliar' => $modulo->user_id ?? 0, 'lugar_auxiliar' => $modulo->nombre]);

            if ($movidas > 0) {
                $aviso .= " {$movidas} ".($movidas === 1 ? 'cita pendiente pasó' : 'citas pendientes pasaron')
                    .' a '.($modulo->persona?->name ?? 'nadie (módulo sin persona)').'.';
            }

            Log::info('Módulo actualizado', [
                'modulo' => $modulo->id, 'por' => $request->user()->id,
                'persona_antes' => $personaAnterior, 'persona_ahora' => $modulo->user_id, 'citas' => $movidas,
            ]);
        }

        return $this->volver($request, $modulo->delegacion)->with('success', $aviso);
    }

    /**
     * "Pasar a los módulos de casos de excepción": las citas de excepción de la
     * sede, de hoy en adelante y aún por atender, que no están en un módulo de
     * excepción (las del Departamento, de antes de armar el módulo). Cada una
     * va a una persona libre a SU misma fecha y hora, con las reglas de
     * siempre (horario, comida, pausas, choques). No cambia día ni hora, así
     * que no se le avisa a la persona. Las que no caben se quedan y se dicen.
     */
    public function pasarExcepcion(Request $request)
    {
        $sede = $request->validate(['sede' => ['required', Rule::in(RecepcionRoles::TODAS_LAS_SEDES)]])['sede'];
        if (! AsignadorModulos::hayModulosExcepcion($sede)) {
            return $this->volver($request, $sede)->with('error', "{$sede} todavía no tiene un módulo de casos de excepción activo.");
        }

        $citas = self::excepcionSinModulo($sede)->orderBy('fecha')->orderBy('hora')->get();
        $pasadas = 0;
        $sinLugar = [];
        foreach ($citas as $cita) {
            $hora = $cita->getRawOriginal('hora');
            $fecha = $cita->fecha->format('Y-m-d');
            $modulo = AsignadorModulos::elegir($sede, AsignadorModulos::TRAMITE_EXCEPCION, $fecha, $hora, false, true, $cita->id);
            if (! $modulo) {
                $sinLugar[] = \App\Support\FolioCita::mostrar($cita).' ('.$cita->fecha->format('d/m').' '.substr($hora, 0, 5).')';
                continue;
            }
            $antes = $cita->lugar_auxiliar;
            $cita->update(['modulo_id' => $modulo->id, 'lugar_auxiliar' => $modulo->nombre, 'auxiliar' => $modulo->user_id]);
            Log::info('Cita de excepción pasada al módulo de excepción', [
                'cita' => $cita->id, 'de' => $antes, 'a' => $modulo->nombre, 'por' => $request->user()->id,
            ]);
            $pasadas++;
        }

        $respuesta = $this->volver($request, $sede);
        $total = $citas->count();
        if ($pasadas) {
            $respuesta->with('success', "Se pasaron {$pasadas} de {$total} ".($total === 1 ? 'cita' : 'citas').' de excepción a los módulos de casos de excepción de '.$sede.'. No cambiaron de día ni de hora.');
        }
        if ($sinLugar) {
            $respuesta->with('error', 'No hubo una persona libre a esa hora para: '.implode(', ', $sinLugar).'. Muévelas a mano con «Reasignar» o revisa los horarios y pausas.');
        }
        if (! $total) {
            $respuesta->with('success', 'No hay citas de excepción por pasar.');
        }

        return $respuesta;
    }

    /**
     * Citas de excepción de la sede, de hoy en adelante, por atender y fuera de
     * un módulo de excepción. No las que ya están en atención (p. ej. las que
     * el orientador envió desde Mi módulo): ésas se quedan con quien las atiende.
     */
    private static function excepcionSinModulo(string $sede)
    {
        $ids = AsignadorModulos::idsExcepcion();

        return Recepcion::where('delegacion', $sede)
            ->where('exepcion', 'Si')
            ->where('fecha', '>=', Carbon::today()->toDateString())
            ->whereIn('estatus', self::MOVIBLES)
            ->when(\App\Support\FlujoCita::migrado(), fn ($q) => $q->whereNull('atencion_inicio_at'))
            ->where(fn ($q) => $q->whereNull('modulo_id')->when($ids, fn ($w) => $w->orWhereNotIn('modulo_id', $ids)));
    }

    public function reasignar(Request $request, int $id)
    {
        $datos = $request->validate(['modulo_id' => ['required', 'integer', 'exists:modulos,id']]);

        $cita      = Recepcion::findOrFail($id);
        $resultado = ReasignacionCita::mover($cita, Modulo::findOrFail($datos['modulo_id']), $request->user()->id);

        $respuesta = $this->volver($request, $cita->delegacion, $cita->fecha->format('Y-m-d'));
        foreach (array_filter($resultado) as $tipo => $mensaje) {
            $respuesta->with($tipo, $mensaje);
        }

        return $respuesta;
    }

    private function volver(Request $request, string $sede, ?string $fecha = null)
    {
        return redirect()->route('modulos.index', array_filter([
            'sede'   => $sede,
            'fecha'  => $fecha ?? $request->input('fecha_vista'),
            'origen' => $request->input('origen_vista'),
        ]));
    }

    /**
     * Trámites del módulo (incluido el respaldo) que su persona no puede
     * atender con los permisos de su rol. Se avisa, no se bloquea: puede que
     * primero se arme el módulo y después se ajuste la cuenta en Usuarios.
     */
    public static function tramitesSinPermiso(Modulo $modulo): array
    {
        if (! $modulo->persona) {
            return [];
        }

        if ($modulo->esDeExcepcion()) {
            return \App\Support\CasosExcepcion::puedeModulo($modulo->persona) ? [] : [AsignadorModulos::TRAMITE_EXCEPCION];
        }

        $tramites = array_unique(array_merge($modulo->tramites ?? [], $modulo->respaldo ?? []));

        return array_values(array_filter($tramites, fn ($t) => ! Especialidades::puedeAtender($modulo->persona, $t)));
    }

    private function avisoPermisos(Modulo $modulo): string
    {
        $modulo->load('persona');
        $faltan = self::tramitesSinPermiso($modulo);

        return $faltan
            ? ' Ojo: '.$modulo->persona->name.' no tiene permisos para '.implode(', ', $faltan)
              .'; asígnale la especialidad en Usuarios o esas citas no las podrá atender.'
            : '';
    }
}
