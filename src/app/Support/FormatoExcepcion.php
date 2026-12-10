<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Formato de atención para casos previstos en el art. 685 Ter LFT y
 * situaciones de violencia laboral (Departamento de Conciliación, Género e
 * Igualdad).
 *
 * Un caso nace de una cita/turno (tipo "cita", recepcion.id) o de una
 * solicitud (tipo "solicitud", seer_general.id). El formato se guarda en
 * seer_casos_excepcion (un renglón por caso) y se puede ir llenando por
 * partes: mientras no se termine es borrador (terminado_at null). El PDF se
 * puede descargar en cualquier momento; lo que falte sale en blanco para
 * llenarse a mano.
 *
 * Al abrirlo se prellena con lo que el sistema ya sabe (cita, solicitud,
 * solicitante y citado); lo que se guardó manda sobre lo prellenado.
 */
class FormatoExcepcion
{
    public const TIPOS_ORIGEN = ['cita', 'solicitud'];

    /** "No es caso de excepción": qué sigue para la persona (reclasificar()). */
    public const SIGUIENTE = [
        'hoy'        => 'Pasar a la fila de hoy (al siguiente horario libre)',
        'otra_fecha' => 'Agendar en otra fecha',
        'levantar'   => 'Levantar la solicitud aquí',
        'terminar'   => 'Sólo terminar la atención',
    ];

    /** Campos del formato (los que viajan del formulario a la tabla). */
    public const CAMPOS = [
        'fecha', 'expediente', 'nombre', 'edad', 'genero', 'genero_otro', 'telefono', 'correo',
        'empresa', 'area_adscripcion', 'puesto', 'conoce_jefe', 'jefe_inmediato',
        'tipos', 'motivos', 'motivo_discriminacion', 'riesgo_lugar', 'frecuencia', 'situacion_laboral', 'situacion_otro',
        'descripcion_persona', 'descripcion_conductas', 'observaciones', 'vulnerables',
        'resultado', 'instituciones', 'domicilio_procuraduria',
    ];

    /**
     * Cita, solicitud y formato guardado de un caso. 404 si no es caso de
     * excepción.
     *
     * @return array{tipo: string, id: int, cita: ?object, solicitud: ?object, caso: ?object}
     */
    public static function origen(string $tipo, int $id): array
    {
        abort_unless(in_array($tipo, self::TIPOS_ORIGEN, true), 404);

        $cita = $solicitud = null;

        if ($tipo === 'cita') {
            $cita = DB::table('recepcion')->where('id', $id)->first();
            // Una que se cerró como "No es caso de excepción" ya no está marcada, pero su formato se sigue viendo.
            abort_unless($cita && ($cita->exepcion === 'Si' || self::tieneFormato($cita->id, null)), 404);
            $solicitud = DB::table('seer_general')->where('recepcion_id', $cita->id)->orderBy('id')->first();
        } else {
            $solicitud = DB::table('seer_general')->where('id', $id)->first();
            abort_unless($solicitud && (CasosExcepcion::solicitudEsCaso($solicitud) || self::tieneFormato($solicitud->recepcion_id, $solicitud->id)), 404);
            $cita = $solicitud->recepcion_id ? DB::table('recepcion')->where('id', $solicitud->recepcion_id)->first() : null;
        }

        // El formato puede estar ligado a la cita o a la solicitud del mismo caso.
        $caso = DB::table('seer_casos_excepcion')
            ->where(function ($q) use ($cita, $solicitud) {
                $q->whereRaw('1 = 0');
                if ($cita) {
                    $q->orWhere('id_turno', $cita->id);
                }
                if ($solicitud && CasosExcepcion::conFormato()) {
                    $q->orWhere('id_solicitud', $solicitud->id);
                }
            })
            ->orderByDesc('id')
            ->first();

        return compact('tipo', 'id', 'cita', 'solicitud', 'caso');
    }

    /** ¿Ya hay formato de esta cita o solicitud? */
    public static function tieneFormato(?int $cita, ?int $solicitud): bool
    {
        if (! $cita && ! $solicitud) {
            return false;
        }

        return DB::table('seer_casos_excepcion')
            ->where(function ($q) use ($cita, $solicitud) {
                $q->whereRaw('1 = 0');
                if ($cita) {
                    $q->orWhere('id_turno', $cita);
                }
                if ($solicitud && CasosExcepcion::conFormato()) {
                    $q->orWhere('id_solicitud', $solicitud);
                }
            })
            ->exists();
    }

    /** Qué se puede hacer si no es caso de excepción: fila u otra fecha sólo con cita y sin solicitud. */
    public static function siguientesPosibles(array $origen): array
    {
        if (! $origen['cita'] || $origen['solicitud']) {
            return ['terminar'];
        }

        // Módulo de excepción con "Puede turnar" apagado: no se pasa a un
        // orientador o auxiliar; quien atiende levanta la solicitud.
        return self::noTurna($origen['cita'])
            ? ['levantar', 'terminar']
            : ['hoy', 'otra_fecha', 'terminar'];
    }

    /** ¿La cita es de un módulo de casos de excepción con "Puede turnar" apagado? */
    public static function noTurna(?object $cita): bool
    {
        if (! $cita || empty($cita->modulo_id) || ! \App\Models\Modulo::turnarMigrado()) {
            return false;
        }
        $modulo = \App\Models\Modulo::find($cita->modulo_id);

        return $modulo !== null && $modulo->esDeExcepcion() && ! $modulo->puedeTurnar();
    }

    /** ¿Ya existe la columna seer_casos_excepcion.siguiente? */
    public static function conSiguiente(): bool
    {
        static $hay = null;

        return $hay ??= Schema::hasColumn('seer_casos_excepcion', 'siguiente');
    }

    /**
     * "Solicitudes por levantar": citas que se cerraron como "No es caso de
     * excepción → Levantar la solicitud aquí" y todavía no tienen su
     * solicitud ligada. Las puede retomar quien atiende excepción.
     */
    public static function porLevantar(): \Illuminate\Database\Query\Builder
    {
        return DB::table('recepcion as r')
            ->join('seer_casos_excepcion as xl', 'xl.id_turno', '=', 'r.id')
            ->where('xl.resultado', 'no_excepcion')
            ->where('xl.siguiente', 'levantar')
            ->whereNotIn('r.estatus', ['cancelada'])
            ->whereNotExists(fn ($q) => $q->select(DB::raw(1))->from('seer_general as g2')->whereColumn('g2.recepcion_id', 'r.id'));
    }

    /**
     * "No es caso de excepción". La cita deja de estar marcada y, según
     * $siguiente:
     *   hoy         entra a la fila de hoy (ya en sala) con un módulo libre de
     *               su trámite (AsignadorModulos);
     *   otra_fecha  se agenda en ese día y horario (con cupo) con un módulo;
     *   terminar    sólo se cierra (si seguía en espera, queda atendida).
     * La solicitud, si hay, deja de estar marcada. Devuelve el aviso.
     *
     * @throws \RuntimeException si no hay módulo o el horario ya no está libre
     */
    public static function reclasificar(array $origen, string $siguiente, ?string $fecha = null, ?string $hora = null): string
    {
        $cita = $origen['cita'];
        $sol  = $origen['solicitud'];

        if (! in_array($siguiente, self::siguientesPosibles($origen), true)) {
            throw new \RuntimeException('Esa opción no aplica a este caso.');
        }

        $cambios = [];
        $aviso   = 'Se cerró la atención: no es caso de excepción.';
        $sede    = (string) ($cita->delegacion ?? '');

        if ($cita) {
            $tipo    = (string) $cita->tipo;
            $cambios = ['exepcion' => 'No'];

            if ($siguiente === 'terminar') {
                if (in_array($cita->estatus, ['pendiente', 'confirmada'], true)) {
                    $cambios['estatus'] = 'atendido';
                }
            } elseif ($siguiente === 'levantar') {
                // Sigue con quien la atiende: levanta la solicitud ahora (o la retoma
                // después quien atienda excepción). Al terminarla se liga a la cita.
                $aviso = 'No es caso de excepción: levanta ahora la solicitud de '.FolioCita::mostrar($cita).'.';
            } else {
                $modulo = null;
                if ($siguiente === 'hoy') {
                    // Antes entraba a la hora exacta (11:37) y quedaba encimada entre
                    // las citas del orientador. Ahora toma el primer horario de hoy de su
                    // trámite con cupo y un módulo libre (el que va empezando, si no
                    // pasaron más de 10 minutos; si no, el siguiente).
                    $dia = now()->toDateString();
                    [$h, $modulo] = self::horarioDeHoy($sede, $tipo);
                } else {
                    $dia = (string) $fecha;
                    $h   = HorarioCitas::normalizarHora((string) $hora);
                    if ($dia === '' || Carbon::parse($dia.' '.$h)->lt(now())) {
                        throw new \RuntimeException('Elige una fecha y un horario que todavía no hayan pasado.');
                    }
                    if (! (new \App\Http\Controllers\RecepcionController())->turnoSlotDisponible($sede, $tipo, $dia, $h, 'No')) {
                        throw new \RuntimeException('Ese horario ya no está disponible. Elige otro.');
                    }
                }

                $modulo ??= AsignadorModulos::elegir($sede, $tipo, $dia, $h);
                if (! $modulo) {
                    throw new \RuntimeException("No hay un módulo libre de {$tipo} en {$sede} para ese horario. Elige otro horario o sólo termina la atención.");
                }

                $cambios += [
                    'fecha'          => $dia,
                    'hora'           => $h,
                    'hora_fin'       => HorarioCitas::horaFin($sede, $tipo, false, $h),
                    'modulo_id'      => $modulo->id,
                    'lugar_auxiliar' => $modulo->nombre,
                    'auxiliar'       => $modulo->user_id,
                    // Hoy ya está aquí: entra a la fila como en sala.
                    'estatus'        => $siguiente === 'hoy' ? 'confirmada' : 'pendiente',
                ];
                if (FlujoCita::migrado()) {
                    $cambios += ['llamado_at' => null, 'atencion_inicio_at' => null];
                }
                if (FlujoCita::conSeguimiento()) {
                    $cambios['confirmada_at'] = $siguiente === 'hoy' ? now() : null;
                }
                if (FlujoCita::conTardias()) {
                    $cambios['llego_tarde'] = false;
                }

                $folio = FolioCita::mostrar($cita);
                $donde = preg_replace('/^m[oó]dulo\b/i', 'Módulo', (string) $modulo->nombre);
                $aviso = $siguiente === 'hoy'
                    ? "No es caso de excepción: {$folio} pasó a la fila de hoy en {$donde}, en el horario de las ".substr($h, 0, 5).'.'
                    : "No es caso de excepción: {$folio} quedó agendada el ".Carbon::parse($dia)->locale('es')->isoFormat('dddd D [de] MMMM').' a las '.substr($h, 0, 5)." en {$donde}.";
            }
        }

        DB::transaction(function () use ($cita, $sol, $cambios) {
            if ($cita) {
                DB::table('recepcion')->where('id', $cita->id)->update($cambios + ['updated_at' => now()]);
            }
            if ($sol) {
                DB::table('seer_general')->where('id', $sol->id)->update(['caso_excepcion' => 'No']);
            }
        });

        if ($sede !== '') {
            PantallaEspera::olvidar($sede);
        }

        return $aviso;
    }

    /**
     * Primer horario de hoy (del calendario normal del trámite en la sede) que
     * todavía se puede tomar, con cupo y con un módulo libre.
     *
     * @return array{0: string, 1: \App\Models\Modulo}
     *
     * @throws \RuntimeException si ya no queda ninguno hoy
     */
    private static function horarioDeHoy(string $sede, string $tipo): array
    {
        $ahora = now();
        $dia   = $ahora->toDateString();
        $recepcion = new \App\Http\Controllers\RecepcionController();

        foreach (HorarioCitas::horarios(HorarioCitas::config($sede, $tipo, false)) as $h) {
            if (Carbon::parse($dia.' '.$h)->addMinutes(HorarioCitas::TOLERANCIA_RESERVA)->lt($ahora)) {
                continue;
            }
            if (! $recepcion->turnoSlotDisponible($sede, $tipo, $dia, $h, 'No')) {
                continue;
            }
            if ($modulo = AsignadorModulos::elegir($sede, $tipo, $dia, $h)) {
                return [$h, $modulo];
            }
        }

        throw new \RuntimeException("Hoy ya no queda un horario libre de {$tipo} en {$sede}. Elige «Agendar en otra fecha» o sólo termina la atención.");
    }

    /** Código de la excepción de pasarAlDepartamento() cuando hoy no queda horario de excepción. */
    public const SIN_HORARIO = 4091;

    /**
     * Mi módulo → "Caso de excepción" → "Retornar al Departamento de Género e
     * Igualdad" (lo contrario de reclasificar('hoy')): la cita en atención pasa
     * a la fila de hoy de un módulo de casos de excepción de su sede, en el
     * primer horario de caso de excepción que todavía se puede tomar, con cupo
     * y con alguien libre (horarioExcepcionDeHoy()). Queda marcada como
     * excepción y en sala, para que la llame quien atiende ese módulo.
     *
     * Llamar dentro de una transacción con la cita bloqueada.
     *
     * @return array{hora: string, hora_fin: string, modulo: string, persona: ?string}
     *
     * @throws \RuntimeException con código SIN_HORARIO si hoy ya no hay horario
     */
    public static function pasarAlDepartamento(object $cita): array
    {
        $sede = (string) $cita->delegacion;

        // $modulo null: sede sin módulo de excepción, va a la persona del
        // Departamento con el calendario compartido (como la ventanilla).
        [$h, $modulo] = self::horarioExcepcionDeHoy($sede, (string) $cita->tipo, (int) $cita->id)
            ?? throw new \RuntimeException('Hoy ya no hay horario de caso de excepción disponible. Tienes que atender tú el caso.', self::SIN_HORARIO);

        $usuarioId = $modulo ? $modulo->user_id : AsignadorModulos::USUARIO_DEPARTAMENTO_EXCEPCION;
        $persona   = $modulo ? $modulo->persona : User::find($usuarioId);

        $horaFin = HorarioCitas::horaFin($sede, $cita->tipo, true, $h);
        $cambios = [
            'exepcion'       => 'Si',
            'hora'           => $h,
            'hora_fin'       => $horaFin,
            'modulo_id'      => $modulo?->id,
            'lugar_auxiliar' => $modulo ? $modulo->nombre : AsignadorModulos::LUGAR_DEPARTAMENTO_EXCEPCION,
            'auxiliar'       => $usuarioId,
            // Ya está aquí: entra a la fila del módulo de excepción como en sala.
            'estatus'        => 'confirmada',
        ];
        if (FlujoCita::migrado()) {
            $cambios += ['llamado_at' => null, 'atencion_inicio_at' => null];
        }
        if (FlujoCita::conFinAtencion()) {
            $cambios['atencion_fin_at'] = null;
        }
        if (FlujoCita::conSeguimiento()) {
            $cambios['confirmada_at'] = now();
        }
        if (FlujoCita::conTardias()) {
            $cambios['llego_tarde'] = false;
        }

        DB::table('recepcion')->where('id', $cita->id)->update($cambios + ['updated_at' => now()]);

        return [
            'hora'     => substr($h, 0, 5),
            'hora_fin' => substr($horaFin, 0, 5),
            'modulo'   => $modulo ? preg_replace('/^m[oó]dulo\b/i', 'Módulo', (string) $modulo->nombre) : 'Departamento de Género e Igualdad',
            'persona'  => $persona ? \Illuminate\Support\Str::title(mb_strtolower(trim((string) $persona->name))) : null,
        ];
    }

    /**
     * Primer horario de caso de excepción de hoy en la sede (Administración →
     * Horarios: Caso de excepción) que todavía se puede tomar (el que va
     * empezando, si no pasaron más de TOLERANCIA_RESERVA minutos), con cupo y
     * con un módulo de excepción libre. Null si ya no queda ninguno.
     *
     * Sede sin módulo de excepción: basta con que quede cupo en el calendario
     * compartido del Departamento (turnoSlotDisponible lo cuenta así); el
     * módulo regresa null y la cita va a su persona, como en la ventanilla.
     *
     * @return array{0: string, 1: ?\App\Models\Modulo}|null
     */
    private static function horarioExcepcionDeHoy(string $sede, string $tipo, int $excepto): ?array
    {
        $ahora = now();
        $dia   = $ahora->toDateString();
        $recepcion = new \App\Http\Controllers\RecepcionController();
        $conModulos = AsignadorModulos::hayModulosExcepcion($sede);

        foreach (HorarioCitas::horarios(HorarioCitas::config($sede, null, true)) as $h) {
            if (Carbon::parse($dia.' '.$h)->addMinutes(HorarioCitas::TOLERANCIA_RESERVA)->lt($ahora)) {
                continue;
            }
            if (! $recepcion->turnoSlotDisponible($sede, $tipo, $dia, $h, 'Si')) {
                continue;
            }
            if (! $conModulos) {
                return [$h, null];
            }
            if ($modulo = AsignadorModulos::elegir($sede, AsignadorModulos::TRAMITE_EXCEPCION, $dia, $h, false, false, $excepto)) {
                return [$h, $modulo];
            }
        }

        return null;
    }

    /** Valores del formato: lo guardado encima de lo prellenado. */
    public static function datos(array $origen): array
    {
        $datos = self::prellenado($origen);

        if ($caso = $origen['caso']) {
            foreach (self::CAMPOS as $campo) {
                $valor = $caso->{$campo} ?? null;
                if (in_array($campo, ['tipos', 'instituciones'], true)) {
                    $valor = $valor ? (json_decode($valor, true) ?: []) : null;
                }
                if ($campo === 'conoce_jefe' && $valor !== null) {
                    $valor = (string) (int) $valor;
                }
                if ($valor !== null && $valor !== '' && $valor !== []) {
                    $datos[$campo] = $valor;
                }
            }
            // Formato del sistema anterior: sólo traía tipo_caso.
            if (empty($caso->tipos ?? null) && ! empty($caso->tipo_caso)) {
                $datos['tipos'] = array_values(array_unique(array_merge($datos['tipos'] ?? [], self::tiposDe($caso->tipo_caso))));
            }
        }

        // Formato de antes: el motivo era texto libre.
        if (! empty($datos['motivos']) && empty($datos['motivo_discriminacion'])) {
            $datos['motivo_discriminacion'] = 'otro';
        }

        $datos['tipos'] ??= [];
        $datos['instituciones'] ??= [];

        return $datos;
    }

    /** Lo que el sistema ya sabe del caso. */
    public static function prellenado(array $origen): array
    {
        $cita = $origen['cita'];
        $sol  = $origen['solicitud'];

        $solicitante = $sol ? DB::table('seer_solicitante')->where('id_solicitud', $sol->id)->orderBy('id')->first() : null;
        $citado = $sol ? DB::table('seer_citados')->where('id_solicitud', $sol->id)->orderBy('id')->first() : null;

        $sexo = $solicitante->sexo ?? $cita->sexo ?? null;
        $genero = match ($sexo) {
            'M', 'Mujer', 'Femenino'   => 'F',
            'H', 'Hombre', 'Masculino' => 'M',
            null, ''                   => null,
            default                    => 'Otro',
        };

        $tipoCaso = $cita->tipo_caso ?? null;
        $motivoCita = CasosExcepcion::motivoValido($cita->motivo_excepcion ?? null);
        $tipos = self::tiposDe($tipoCaso);
        $motivoDisc = null;
        if ($motivoCita) {
            $tipos = match (true) {
                in_array($motivoCita, CasosExcepcion::MOTIVOS_DISCRIMINACION, true) => ['discriminacion'],
                $motivoCita === 'acoso_laboral'                                    => ['acoso_laboral'],
                $motivoCita === 'acoso_sexual'                                     => ['acoso_sexual'],
                in_array($motivoCita, ['riesgos', 'accidentes', 'enfermedades'], true) => ['riesgo_trabajo'],
                default                                                            => $tipos,
            };
            $motivoDisc = in_array($motivoCita, CasosExcepcion::MOTIVOS_DISCRIMINACION, true) ? $motivoCita : null;
        }

        return array_filter([
            'fecha'                 => now()->toDateString(),
            'expediente'            => ($sol->NUE ?? null) ?: ($cita ? FolioCita::mostrar($cita) : null),
            'nombre'                => self::texto($solicitante->nombre ?? $cita->solicitante ?? null),
            'edad'                  => $solicitante->edad ?? $cita->edad ?? null,
            'genero'                => $genero,
            'genero_otro'           => $genero === 'Otro' ? ($sexo === 'NB' ? 'No binario' : $sexo) : null,
            'telefono'              => $solicitante->telefono1 ?? $cita->telefono ?? null,
            'correo'                => $solicitante->email ?? $cita->correo ?? null,
            'empresa'               => $citado ? trim($citado->nombre.' '.$citado->primer_apellido.' '.$citado->segundo_apellido) : null,
            'puesto'                => $solicitante->puesto ?? null,
            'tipos'                 => $tipos,
            'motivo_discriminacion' => $motivoDisc,
            'descripcion_conductas' => self::texto(($solicitante->descripcionSolicitud ?? null) ?: ($cita->conflicto ?? null)),
            'vulnerables'           => in_array($cita->vulnerables ?? null, CasosExcepcion::GRUPOS_VULNERABLES, true) ? $cita->vulnerables : null,
            'domicilio_procuraduria'=> self::domicilioSugerido(self::sede($origen)),
        ], fn ($v) => $v !== null && $v !== '' && $v !== []);
    }

    /** Sede del caso: la de la solicitud o la de la cita. */
    public static function sede(array $origen): ?string
    {
        return $origen['solicitud']->delegacion ?? $origen['cita']->delegacion ?? null;
    }

    /** El último domicilio de la Procuraduría que se usó en la sede. */
    public static function domicilioSugerido(?string $sede): ?string
    {
        if (! $sede || ! CasosExcepcion::conFormato()) {
            return null;
        }

        return DB::table('seer_casos_excepcion')
            ->where('delegacion', $sede)
            ->whereNotNull('domicilio_procuraduria')
            ->orderByDesc('id')
            ->value('domicilio_procuraduria');
    }

    /** Del tipo de caso de la cita (texto libre de antes) a las claves del formato. */
    public static function tiposDe(?string $tipoCaso): array
    {
        $t = mb_strtolower(trim((string) $tipoCaso));

        return match (true) {
            $t === ''                                                           => [],
            // Antes que "acoso": "Acoso u hostigamiento laboral" no es sexual.
            str_contains($t, 'laboral') && (str_contains($t, 'acoso') || str_contains($t, 'hostigamiento')) => ['acoso_laboral'],
            str_contains($t, 'acoso') || str_contains($t, 'hostigamiento')     => ['acoso_sexual'],
            str_contains($t, 'riesgo') || str_contains($t, 'accidente') || str_contains($t, 'enfermedad') => ['riesgo_trabajo'],
            str_contains($t, 'malos tratos') || str_contains($t, 'violencia')  => ['violencia_laboral'],
            str_contains($t, 'discrimina') || in_array($t, ['condición social', 'embarazo', 'raza', 'razones de sexo', 'religión', 'orientación sexual', 'origen étnico'], true) => ['discriminacion'],
            default                                                             => [],
        };
    }

    /**
     * Guarda el formato. $terminar cierra la atención (terminado_at); si no,
     * queda como borrador.
     */
    public static function guardar(array $origen, array $datos, bool $terminar, User $usuario): int
    {
        $cita = $origen['cita'];
        $sol  = $origen['solicitud'];

        $tipos = array_values(array_intersect(array_keys(CasosExcepcion::TIPOS), Arr::wrap($datos['tipos'] ?? [])));
        // También se canaliza "para atención integral" cuando la persona sí
        // continúa con la conciliación (el oficio lo contempla).
        $instituciones = array_values(array_intersect(array_keys(CasosExcepcion::INSTITUCIONES), Arr::wrap($datos['instituciones'] ?? [])));
        // "No somos competentes": se cierra sin canalizar a ninguna institución.
        $incompetente = ($datos['resultado'] ?? null) === 'incompetente';
        if ($incompetente) {
            $instituciones = [];
        }

        // "Señale el motivo": del catálogo (se guarda la clave y el texto) u "otro" con texto libre.
        $claveDisc = in_array('discriminacion', $tipos, true) ? ($datos['motivo_discriminacion'] ?? null) : null;
        $claveDisc = $claveDisc === 'otro' || in_array($claveDisc, CasosExcepcion::MOTIVOS_DISCRIMINACION, true) ? $claveDisc : null;
        $motivos = match (true) {
            $claveDisc === null && in_array('discriminacion', $tipos, true) => $datos['motivos'] ?? null,
            $claveDisc === null                                             => null,
            $claveDisc === 'otro'                                           => $datos['motivos'] ?? null,
            default                                                         => CasosExcepcion::MOTIVOS[$claveDisc][0],
        };

        $conoce = isset($datos['conoce_jefe']) && $datos['conoce_jefe'] !== '' ? (string) (int) $datos['conoce_jefe'] : null;

        $fila = [
            'id_turno'               => $cita->id ?? null,
            'id_solicitud'           => $sol->id ?? null,
            'delegacion'             => self::sede($origen),
            'fecha'                  => $datos['fecha'] ?? now()->toDateString(),
            'expediente'             => $datos['expediente'] ?? null,
            'nombre'                 => $datos['nombre'] ?? null,
            'edad'                   => $datos['edad'] ?? null,
            'genero'                 => $datos['genero'] ?? null,
            'genero_otro'            => ($datos['genero'] ?? null) === 'Otro' ? ($datos['genero_otro'] ?? null) : null,
            'telefono'               => $datos['telefono'] ?? null,
            'correo'                 => $datos['correo'] ?? null,
            'empresa'                => $datos['empresa'] ?? null,
            'area_adscripcion'       => $datos['area_adscripcion'] ?? null,
            'puesto'                 => $datos['puesto'] ?? null,
            'conoce_jefe'            => $conoce === null ? null : (int) $conoce,
            'jefe_inmediato'         => $conoce === '1' ? ($datos['jefe_inmediato'] ?? null) : null,
            'tipos'                  => json_encode($tipos),
            // Para lo que todavía lee tipo_caso (reportes anteriores): el primero.
            'tipo_caso'              => $tipos ? CasosExcepcion::TIPOS[$tipos[0]] : null,
            'motivos'                => $motivos,
            'riesgo_lugar'           => in_array('riesgo_trabajo', $tipos, true) ? ($datos['riesgo_lugar'] ?? null) : null,
            'frecuencia'             => $datos['frecuencia'] ?? null,
            'situacion_laboral'      => $datos['situacion_laboral'] ?? null,
            'situacion_otro'         => ($datos['situacion_laboral'] ?? null) === 'otro' ? ($datos['situacion_otro'] ?? null) : null,
            'descripcion_persona'    => $datos['descripcion_persona'] ?? null,
            'descripcion_conductas'  => $datos['descripcion_conductas'] ?? null,
            'observaciones'          => $datos['observaciones'] ?? null,
            'vulnerables'            => $datos['vulnerables'] ?? null,
            'resultado'              => $datos['resultado'] ?? null,
            ...(self::conSiguiente() ? ['siguiente' => ($datos['resultado'] ?? null) === 'no_excepcion' ? ($datos['siguiente'] ?? null) : null] : []),
            'instituciones'          => json_encode($instituciones),
            // Para lo que todavía lee "dependencia".
            'dependencia'            => $instituciones ? implode(', ', array_map(fn ($k) => CasosExcepcion::INSTITUCIONES[$k], $instituciones)) : null,
            'domicilio_procuraduria' => in_array('procuraduria', $instituciones, true) ? ($datos['domicilio_procuraduria'] ?? null) : null,
            'id_user'                => $usuario->id,
            'updated_at'             => now(),
        ];

        if (Schema::hasColumn('seer_casos_excepcion', 'motivo_discriminacion')) {
            $fila['motivo_discriminacion'] = $claveDisc;
        }

        if ($terminar) {
            $fila['terminado_at'] = $origen['caso']->terminado_at ?? now();
            $fila['hora'] = now()->format('H:i');
        }

        if ($origen['caso']) {
            DB::table('seer_casos_excepcion')->where('id', $origen['caso']->id)->update($fila);
            $id = (int) $origen['caso']->id;
        } else {
            $id = (int) DB::table('seer_casos_excepcion')->insertGetId($fila + ['created_at' => now(), 'hora' => now()->format('H:i')]);
        }

        // No continúa: si ya hay solicitud y así se pidió, se cierra como
        // "Canalizada" (o "Incompetencia" si el Centro no es competente).
        if ($terminar && in_array($datos['resultado'] ?? null, ['canaliza', 'incompetente'], true) && $sol && ($datos['cerrar_solicitud'] ?? null) === '1') {
            self::cerrarSolicitud($sol, $instituciones, $usuario, $incompetente);
        }

        return $id;
    }

    /**
     * "Enviar a casos de excepción" desde Mi módulo: deja un borrador del
     * formato ligado a la cita (id_turno) con lo poco que sabe quien atiende:
     * tipos de situación, qué pasó, una nota para el departamento y, si los
     * conoce, los datos laborales ($laborales: empresa, área de adscripción,
     * puesto, jefe inmediato, frecuencia, cambios en la situación laboral y
     * si la persona desea continuar con la conciliación).
     * El resto lo prellena prellenado() al abrirlo.
     *
     * La cita queda marcada como caso de excepción (recepcion.exepcion = 'Si',
     * y su solicitud, si ya hay, caso_excepcion = 'Si'), como si recepción la
     * hubiera canalizado: entra a la bandeja, a "Por atender" y a las
     * estadísticas, y "No es caso de excepción" (reclasificar) la regresa. Se
     * queda en el módulo donde se atiende: "Pasar a excepción" no mueve citas
     * en atención (ModulosController::excepcionSinModulo).
     *
     * id_user (quien atendió, sale en el PDF) queda vacío: lo pone el
     * departamento al guardar. Va dentro de la transacción de quien llama.
     */
    public static function enviarDesdeModulo(object $cita, array $tipos, ?string $descripcion, ?string $nota, User $usuario, array $laborales = []): int
    {
        $tipos = array_values(array_intersect(array_keys(CasosExcepcion::TIPOS), $tipos));
        $conoce = isset($laborales['conoce_jefe']) && $laborales['conoce_jefe'] !== '' ? (int) $laborales['conoce_jefe'] : null;
        $frecuencia = $laborales['frecuencia'] ?? null;
        $situacion = $laborales['situacion_laboral'] ?? null;
        $resultado = $laborales['resultado'] ?? null;
        $nombre = self::prellenado(['cita' => $cita, 'solicitud' => null, 'caso' => null])['nombre'] ?? null;

        DB::table('recepcion')->where('id', $cita->id)->update(array_filter([
            'exepcion'   => 'Si',
            // La bandeja muestra el tipo de caso de la cita; sólo si recepción no lo puso.
            'tipo_caso'  => empty($cita->tipo_caso) && $tipos ? CasosExcepcion::TIPOS[$tipos[0]] : null,
            'updated_at' => now(),
        ]));
        DB::table('seer_general')->where('recepcion_id', $cita->id)->update(['caso_excepcion' => 'Si']);
        PantallaEspera::olvidar((string) $cita->delegacion);

        return (int) DB::table('seer_casos_excepcion')->insertGetId([
            'id_turno'              => $cita->id,
            'delegacion'            => $cita->delegacion,
            'fecha'                 => now()->toDateString(),
            'hora'                  => now()->format('H:i'),
            'nombre'                => $nombre,
            'tipos'                 => json_encode($tipos),
            'tipo_caso'             => $tipos ? CasosExcepcion::TIPOS[$tipos[0]] : null,
            'descripcion_conductas' => self::texto($descripcion),
            'empresa'               => self::texto($laborales['empresa'] ?? null),
            'area_adscripcion'      => self::texto($laborales['area_adscripcion'] ?? null),
            'puesto'                => self::texto($laborales['puesto'] ?? null),
            'conoce_jefe'           => $conoce,
            'jefe_inmediato'        => $conoce === 1 ? self::texto($laborales['jefe_inmediato'] ?? null) : null,
            'frecuencia'            => isset(CasosExcepcion::FRECUENCIAS[$frecuencia]) ? $frecuencia : null,
            'situacion_laboral'     => isset(CasosExcepcion::SITUACIONES[$situacion]) ? $situacion : null,
            'situacion_otro'        => $situacion === 'otro' ? self::texto($laborales['situacion_otro'] ?? null) : null,
            // Lo que dijo la persona en el módulo. No cuenta como atendido en
            // estadísticas hasta que el departamento termina el formato (terminado_at).
            'resultado'             => in_array($resultado, ['continua', 'canaliza'], true) ? $resultado : null,
            'enviado_por'           => $usuario->id,
            'enviado_at'            => now(),
            'nota_envio'            => self::texto($nota),
            'created_at'            => now(),
            'updated_at'            => now(),
        ]);
    }

    /**
     * El formato 685 Ter en PDF (prellenado; lo que falte sale en blanco).
     * Lo usan la bandeja del departamento y Mi módulo.
     */
    public static function pdf(array $origen, int $id)
    {
        $datos = self::datos($origen);
        $atendio = ($origen['caso']->id_user ?? null) ? DB::table('users')->where('id', $origen['caso']->id_user)->value('name') : auth()->user()->name;

        $html = view('PDF.Recepcion.FormatoExcepcion', compact('datos', 'atendio'))->render();

        return \PDF::loadHTML($html)
            ->setPaper('a4', 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->stream('formato_685_ter_'.preg_replace('/[^A-Za-z0-9\-]/', '_', (string) ($datos['expediente'] ?? $id)).'.pdf', ['Attachment' => false]);
    }

    /** Estatus de solicitud que todavía se pueden cerrar como canalizada. */
    public const SOLICITUD_ABIERTA = ['Pendiente', 'Aceptado', 'Confirmado', 'Reagendada', 'Prevencion'];

    public static function puedeCerrar(?object $solicitud): bool
    {
        return $solicitud !== null
            && OficioCanalizacion::migrado()
            && in_array($solicitud->estatus, self::SOLICITUD_ABIERTA, true);
    }

    /**
     * La persona no sigue con la conciliación (art. 685 Ter): la solicitud y
     * sus audiencias pendientes quedan "Canalizada" (no es desistimiento) o,
     * si el Centro no es competente, "Incompetencia", y se deja constancia en
     * las observaciones. La audiencia libera su horario
     * (AgendaAudiencias::LIBERAN).
     */
    public static function cerrarSolicitud(object $solicitud, array $instituciones, User $usuario, bool $incompetente = false): void
    {
        if (! self::puedeCerrar($solicitud)) {
            return;
        }

        $a = $instituciones ? implode(', ', array_map(fn ($k) => CasosExcepcion::INSTITUCIONES[$k], $instituciones)) : 'otra institución';
        $nota = ($incompetente
            ? 'Cerrada por caso de excepción (art. 685 Ter LFT): el Centro no es competente. '
            : 'Canalizada por caso de excepción (art. 685 Ter LFT) a: '.$a.'. ').now()->format('d/m/Y H:i').', '.trim((string) $usuario->name).'.';
        $estatus = $incompetente ? 'Incompetencia' : 'Canalizada';

        DB::transaction(function () use ($solicitud, $nota, $estatus) {
            DB::table('seer_general')->where('id', $solicitud->id)->update([
                'estatus'           => $estatus,
                'fecha_terminacion' => now()->toDateString(),
                'observaciones'     => trim(trim((string) $solicitud->observaciones)."\n".$nota),
                'updated_at'        => now(),
            ]);

            DB::table('audiencias')->where('id_solicitud', $solicitud->id)->where('estatus', 'Pendiente')
                ->update(['estatus' => $estatus, 'updated_at' => now()]);
        });
    }

    private static function texto(?string $t): ?string
    {
        $t = trim(preg_replace('/\s+/', ' ', (string) $t));

        return $t === '' ? null : $t;
    }
}
