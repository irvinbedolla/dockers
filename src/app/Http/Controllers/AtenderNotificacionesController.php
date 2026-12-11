<?php

namespace App\Http\Controllers;

use App\Models\SeerCitados;
use App\Models\User;
use App\Services\Sinotifico\Razones;
use App\Support\DesempenoNotificadores;
use App\Support\Sinotifico\Catalogos;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use RuntimeException;
use Throwable;

/**
 * El notificador atiende sus notificaciones por expediente.
 *
 * "Por notificar" lista los expedientes con citados que tiene asignados y
 * siguen pendientes. De cada uno marca qué citados atiende con la misma
 * diligencia (misma visita, mismo domicilio) y el formulario guarda lo mismo
 * en todos ellos. Antes de guardar ve un resumen con la vista previa de los
 * documentos que se generan.
 *
 * Sustituye a SeerController::seer_estatus y update_notificador (las rutas
 * seer.notificador y seer.cambioEstatus conservan su nombre). Lo que cambió:
 *   - Ya no hay "tipo de guardado" (esta notificación / todo el expediente):
 *     se guarda exactamente en los citados que se marcaron.
 *   - La vista previa ya no guarda: escribe dentro de una transacción, genera
 *     el PDF y lo revierte todo, como la de SíNotifico (Razones::vistaPrevia).
 *   - Sólo se atienden citados propios, pendientes, que notifica el Centro y
 *     de un mismo expediente: las mismas reglas que la app (RevisionDiligencia).
 */
class AtenderNotificacionesController extends Controller
{
    /** Finalización de la diligencia (seer_citados.estatus) => texto en el formulario. */
    public const RESULTADOS = [
        'Finalizado exitosamente'     => 'Finalizado exitosamente (persona)',
        'Exitosa por Instructivo'     => 'Exitoso por instructivo (fijado en puerta)',
        'No exitosa se constituye'    => 'No exitoso, se constituye',
        'No exitosa no se constituye' => 'No exitoso, no se constituye (amparo)',
        'Notificada'                  => 'Notificado',
        'Recibe pero no firma'        => 'Recibe pero no firma',
    ];

    /** Columnas de texto del formulario: se guardan tal cual (vacías si su bloque no aplica). */
    private const CAMPOS = [
        'vialidad_notificacion', 'abundar_area', 'abundar_inmueble',
        'nombre_notificacion', 'relacion_notificacion', 'puesto', 'identificacion_notificacion',
        'num_identificacion', 'motivo_identificacion',
        'genero', 'tez', 'edad_filiacion', 'altura', 'complexion', 'cabello', 'ojos', 'particulares',
        'giro_comercial', 'firma', 'problema_diligencia', 'especificar', 'observaciones',
    ];

    /** Fotos de la diligencia: campo del formulario => [columna, sufijo del archivo]. */
    private const FOTOS = [
        'foto'  => ['documento', 'foto1'],
        'foto1' => ['documento1', 'foto2'],
        'foto2' => ['documento2', 'foto3'],
    ];

    /**
     * Audiencia del citado, el límite para notificarlo: la que tiene ligada o,
     * si no, la más reciente de la solicitud (como en AgendaNotificador).
     */
    private const FECHA_AUDIENCIA = 'COALESCE(a.fecha, (SELECT a2.fecha FROM audiencias a2 WHERE a2.id_solicitud = c.id_solicitud ORDER BY a2.id DESC LIMIT 1))';

    private const HORA_AUDIENCIA = 'COALESCE(a.hora, (SELECT a2.hora FROM audiencias a2 WHERE a2.id_solicitud = c.id_solicitud ORDER BY a2.id DESC LIMIT 1))';

    /** El primero es el de entrada: lo último que le asignaron, arriba. */
    private const ORDENES = ['recientes', 'audiencia', 'antiguos', 'nue'];

    /** Mismos cortes que el semáforo de la agenda: 2 días o menos, 5 o menos, más. */
    private const PLAZOS = ['urgentes', 'proximos', 'con_tiempo'];

    private const MAX_CITADOS = 50;

    // ------------------------------------------------------------------
    // Por notificar: expedientes
    // ------------------------------------------------------------------

    public function porAtender(Request $request)
    {
        $usuario = $request->user();
        $filtros = $request->validate([
            'buscar' => ['nullable', 'string', 'max:100'],
            'orden'  => ['nullable', Rule::in(self::ORDENES)],
            'plazo'  => ['nullable', Rule::in(self::PLAZOS)],
        ]);
        $orden = $filtros['orden'] ?? self::ORDENES[0];
        $plazo = $filtros['plazo'] ?? null;

        $audiencia = 'MIN('.self::FECHA_AUDIENCIA.')';
        $limite = fn (int $dias) => Carbon::today()->addDays($dias)->toDateString();

        $consulta = $this->pendientes(DB::table('seer_citados as c'), $usuario, 'c')
            ->join('seer_general as g', 'g.id', '=', 'c.id_solicitud')
            ->leftJoin('audiencias as a', 'a.id', '=', 'c.audiencia_id')
            ->when($filtros['buscar'] ?? null, fn (Builder $q, string $texto) => $this->buscar($q, $usuario, $texto))
            ->groupBy('c.id_solicitud', 'g.NUE', 'g.delegacion')
            ->select([
                'c.id_solicitud', 'g.NUE', 'g.delegacion',
                DB::raw('COUNT(*) AS citados_total'),
                DB::raw("{$audiencia} AS audiencia_limite"),
                DB::raw('MAX('.DesempenoNotificadores::fechaAsignacion().') AS asignado_reciente'),
            ]);

        match ($plazo) {
            'urgentes'   => $consulta->havingRaw("{$audiencia} IS NULL OR {$audiencia} <= ?", [$limite(2)]),
            'proximos'   => $consulta->havingRaw("{$audiencia} > ? AND {$audiencia} <= ?", [$limite(2), $limite(5)]),
            'con_tiempo' => $consulta->havingRaw("{$audiencia} > ?", [$limite(5)]),
            default      => null,
        };

        $totalCitados = (int) DB::query()->fromSub(clone $consulta, 't')->sum('citados_total');

        // Empates: el expediente más nuevo primero en "recientes"; en los demás, el más viejo.
        match ($orden) {
            'audiencia' => $consulta->orderByRaw("{$audiencia} IS NULL")->orderByRaw($audiencia)->orderBy('c.id_solicitud'),
            'antiguos'  => $consulta->orderBy('asignado_reciente')->orderBy('c.id_solicitud'),
            'nue'       => $consulta->orderBy('g.NUE')->orderBy('c.id_solicitud'),
            default     => $consulta->orderByDesc('asignado_reciente')->orderByDesc('c.id_solicitud'),
        };

        $expedientes = $consulta->paginate(50)->withQueryString();

        $ids = $expedientes->pluck('id_solicitud')->all() ?: [0];
        $citados = $this->citadosDe($ids, $usuario)->groupBy('id_solicitud');
        $solicitantes = $this->solicitantes($ids);

        $expedientes->through(function ($e) use ($citados, $solicitantes) {
            $e->citados = $citados[$e->id_solicitud] ?? collect();
            $e->solicitante = $solicitantes[$e->id_solicitud] ?? null;
            // La audiencia más próxima de sus citados (con hora) y qué tan urgente es.
            $e->audiencia = $e->citados->whereNotNull('fecha_audiencia')->sortBy('fecha_audiencia')->first();
            $e->plazo = self::plazo($e->audiencia->fecha_audiencia ?? null);

            return $e;
        });

        return view('notificaciones.por_atender', compact('expedientes', 'totalCitados', 'orden', 'plazo'));
    }

    /** Semáforo del expediente: la audiencia es el límite para notificar (AgendaNotificador). */
    public static function plazo(?string $fecha): array
    {
        if (! $fecha) {
            return ['color' => 'rojo', 'texto' => 'Sin audiencia'];
        }
        $dias = (int) Carbon::today()->diffInDays(Carbon::parse($fecha)->startOfDay(), false);

        return match (true) {
            $dias < 0   => ['color' => 'rojo', 'texto' => 'Audiencia vencida'],
            $dias === 0 => ['color' => 'rojo', 'texto' => 'Audiencia hoy'],
            $dias === 1 => ['color' => 'rojo', 'texto' => 'Audiencia mañana'],
            $dias <= 2  => ['color' => 'rojo', 'texto' => "En {$dias} días"],
            $dias <= 5  => ['color' => 'ambar', 'texto' => "En {$dias} días"],
            default     => ['color' => 'verde', 'texto' => "En {$dias} días"],
        };
    }

    // ------------------------------------------------------------------
    // Formulario de la diligencia
    // ------------------------------------------------------------------

    /** Ruta de siempre (seer.notificador): un solo citado, p. ej. desde la agenda. */
    public function citado(int $id)
    {
        return redirect()->route('notificaciones.atender', ['citados' => [$id]]);
    }

    public function formulario(Request $request)
    {
        $citados = $this->citadosParaAtender($request->input('citados'), $request->user());
        if (! $citados) {
            return redirect()->route('notificaciones.por_atender')
                ->with('error', 'Elige al menos un citado. Deben ser de un mismo expediente, seguir pendientes y estar asignados a ti.');
        }

        $idSolicitud = $citados->first()->id_solicitud;

        return view('notificaciones.actualizarCitado', [
            'expediente'  => DB::table('seer_general')->where('id', $idSolicitud)->first(['id', 'NUE', 'delegacion']),
            'solicitante' => $this->solicitantes([$idSolicitud])[$idSolicitud] ?? null,
            'citados'     => $this->citadosDe([$idSolicitud], $request->user())->whereIn('id', $citados->modelKeys())->values(),
            'resultados'  => self::RESULTADOS,
            // Para el resumen: qué documento genera cada resultado según el tipo de notificación.
            'documentos'  => array_map(fn ($porTipo) => array_map(fn ($doc) => $doc[1], $porTipo), self::documentos()),
        ]);
    }

    public function guardar(Request $request)
    {
        $usuario = $request->user();
        $this->validar($request);
        $datos = $this->datosDiligencia($request);
        $subidas = [];

        try {
            $citados = DB::transaction(function () use ($request, $usuario, $datos, &$subidas) {
                // Bloqueados: un doble clic o dos pestañas no guardan dos veces.
                $citados = $this->citadosParaAtender($request->input('citados'), $usuario, bloquear: true);
                if (! $citados) {
                    return null;
                }
                $fotos = $this->subirFotos($request, $citados->first(), null, $subidas);
                $this->escribir($citados, $datos + $fotos, $usuario);

                return $citados;
            });
        } catch (Throwable $e) {
            Storage::disk('s3')->delete($subidas);
            throw $e;
        }

        if (! $citados) {
            return redirect()->route('notificaciones.por_atender')
                ->with('error', 'No se guardó: alguno de los citados ya fue atendido o ya no lo tienes asignado. Revisa el expediente.');
        }

        // Ya guardado: los documentos se abren de sus rutas de siempre.
        $documentos = $citados->map(function (SeerCitados $c) use ($datos) {
            $doc = self::documento($datos['estatus'], $c->tipo_notificacion);
            $url = $doc ? self::urlDocumento($doc[0], $c) : null;

            return $url ? ['nombre' => $doc[1].' · '.self::nombre($c), 'url' => $url] : null;
        })->filter()->values()->all();

        $nue = DB::table('seer_general')->where('id', $citados->first()->id_solicitud)->value('NUE');
        $cuantos = $citados->count() === 1 ? 'el citado' : "los {$citados->count()} citados";
        $mensaje = $datos['estatus'] === 'Exhorto'
            ? "Se turnó a exhorto {$cuantos} del expediente {$nue}."
            : "Se guardó la diligencia de {$cuantos} del expediente {$nue}.";

        return redirect()->route('notificaciones.por_atender')
            ->with('success', $mensaje)
            ->with('documentos_notificacion', $documentos);
    }

    /**
     * PDF de un citado con lo capturado, sin guardar nada: se escribe dentro de
     * una transacción, se genera el PDF y se revierte (también las fotos, que
     * suben con nombre propio y se borran).
     */
    public function vistaPrevia(Request $request)
    {
        $usuario = $request->user();
        $this->validar($request);
        $request->validate(['citado_documento' => ['required', 'integer']]);

        $citados = $this->citadosParaAtender($request->input('citados'), $usuario);
        abort_unless($citados, 409, 'Alguno de los citados ya fue atendido o ya no lo tienes asignado.');
        $citado = $citados->firstWhere('id', (int) $request->input('citado_documento'));
        abort_unless($citado, 404);

        $datos = $this->datosDiligencia($request);
        $documento = self::documento($datos['estatus'], $citado->tipo_notificacion);
        abort_unless($documento, 422, 'Con este resultado no se genera documento para este citado.');

        $escritas = [];
        DB::beginTransaction();
        try {
            $fotos = $this->subirFotos($request, $citados->first(), 'vp'.Str::lower(Str::random(4)), $escritas);
            $this->escribir(new EloquentCollection([$citado]), $datos + $fotos, $usuario);
            $pdf = app(SeerController::class)->{$documento[0]}($citado->id, $citado->id_solicitud)->getContent();
        } finally {
            DB::rollBack();
            Storage::disk('s3')->delete($escritas);
        }
        abort_unless(is_string($pdf) && str_starts_with($pdf, '%PDF'), 500, 'No se pudo generar el documento.');

        return response($pdf, 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="vista-previa.pdf"',
            'Cache-Control'       => 'no-store, private',
        ]);
    }

    // ------------------------------------------------------------------
    // Reglas
    // ------------------------------------------------------------------

    /**
     * Estatus → tipo de notificación → [método de SeerController, nombre]. Las
     * de SíNotifico más el "Exitosa por Instructivo" de este formulario, que
     * lleva la misma razón que "No notificada" (como en Mis notificaciones).
     */
    private static function documentos(): array
    {
        return Razones::DOCUMENTOS + ['Exitosa por Instructivo' => Razones::DOCUMENTOS['No notificada']];
    }

    private static function documento(?string $estatus, ?string $tipo): ?array
    {
        return self::documentos()[$estatus][$tipo] ?? null;
    }

    private static function urlDocumento(string $metodo, SeerCitados $c): ?string
    {
        try {
            return action([SeerController::class, $metodo], ['id' => $c->id, 'id_solicitud' => $c->id_solicitud]);
        } catch (\InvalidArgumentException) {
            return null; // método sin ruta: no se ofrece el enlace
        }
    }

    /** Citados del notificador que siguen por notificar y que notifica el Centro (config/sinotifico.php). */
    private function pendientes($consulta, User $usuario, string $tabla)
    {
        return $consulta
            ->where("{$tabla}.id_notificador", $usuario->id)
            ->whereIn("{$tabla}.estatus", config('sinotifico.estatus_pendientes'))
            ->whereIn("{$tabla}.notificacion", config('sinotifico.notifica_el_centro'));
    }

    /**
     * Los citados que se pueden atender juntos, o null si alguno no se puede:
     * propios, pendientes y todos del mismo expediente.
     */
    private function citadosParaAtender(mixed $ids, User $usuario, bool $bloquear = false): ?EloquentCollection
    {
        $ids = collect(is_array($ids) ? $ids : [])->map(fn ($id) => (int) $id)->filter(fn ($id) => $id > 0)->unique()->values();
        if ($ids->isEmpty() || $ids->count() > self::MAX_CITADOS) {
            return null;
        }

        $citados = $this->pendientes(SeerCitados::query(), $usuario, 'seer_citados')
            ->whereIn('id', $ids)
            ->when($bloquear, fn ($q) => $q->lockForUpdate())
            ->orderBy('id')
            ->get();

        $completos = $citados->count() === $ids->count() && $citados->pluck('id_solicitud')->unique()->count() === 1;

        return $completos ? $citados : null;
    }

    /** Lo que se muestra de cada citado pendiente: domicilio, referencia y audiencia. */
    private function citadosDe(array $solicitudes, User $usuario)
    {
        return $this->pendientes(DB::table('seer_citados as c'), $usuario, 'c')
            ->whereIn('c.id_solicitud', $solicitudes)
            ->leftJoin('audiencias as a', 'a.id', '=', 'c.audiencia_id')
            ->leftJoin('municipios as m', 'm.id', '=', 'c.municipio_citado')
            ->leftJoin('estados as e', 'e.id', '=', 'c.estado_citado')
            ->orderBy('c.id')
            ->get([
                'c.id', 'c.id_solicitud', 'c.nombre', 'c.primer_apellido', 'c.segundo_apellido', 'c.estatus',
                'c.tipo_notificacion', 'c.tipo_vialidad', 'c.calle', 'c.n_ext', 'c.n_int', 'c.colonia', 'c.cp',
                'c.referencia', 'c.imagen_domicilio1', 'c.imagen_domicilio2',
                'm.nombre as municipio', 'e.nombre as estado',
                DB::raw(self::FECHA_AUDIENCIA.' AS fecha_audiencia'),
                DB::raw(self::HORA_AUDIENCIA.' AS hora_audiencia'),
            ])
            ->each(function ($c) {
                $c->nombre_completo = self::nombre($c);
            });
    }

    /** Nombre del solicitante por solicitud (puede haber más de uno). */
    private function solicitantes(array $solicitudes)
    {
        return DB::table('seer_solicitante')->whereIn('id_solicitud', $solicitudes)->orderBy('id')
            ->get(['id_solicitud', 'nombre'])
            ->groupBy('id_solicitud')
            ->map(fn ($s) => $s->pluck('nombre')->filter()->unique()->implode(', '));
    }

    /** Búsqueda por expediente, solicitante, citado o domicilio (el expediente completo, no sólo la fila). */
    private function buscar(Builder $consulta, User $usuario, string $texto): void
    {
        $like = "%{$texto}%";
        $consulta->where(function (Builder $w) use ($like, $usuario) {
            $w->where('g.NUE', 'like', $like)
                ->orWhereExists(fn (Builder $s) => $s->from('seer_solicitante as s')
                    ->whereColumn('s.id_solicitud', 'c.id_solicitud')
                    ->where('s.nombre', 'like', $like))
                ->orWhereIn('c.id_solicitud', fn (Builder $s) => $s->select('c2.id_solicitud')->from('seer_citados as c2')
                    ->leftJoin('municipios as m2', 'm2.id', '=', 'c2.municipio_citado')
                    ->where('c2.id_notificador', $usuario->id)
                    ->where(fn (Builder $x) => $x
                        ->whereRaw("CONCAT_WS(' ', c2.nombre, c2.primer_apellido, c2.segundo_apellido) LIKE ?", [$like])
                        ->orWhere('c2.calle', 'like', $like)
                        ->orWhere('c2.colonia', 'like', $like)
                        ->orWhere('m2.nombre', 'like', $like)));
        });
    }

    /**
     * Mismas reglas que muestra el formulario: lo que no aplica a un exhorto no
     * se pide, y cada lista sólo acepta sus opciones (Sinotifico\Catalogos).
     */
    private function validar(Request $request): void
    {
        $siNoEsExhorto = Rule::requiredIf($request->input('quien_atiende') !== 'EXHORTO');
        $hora = 'regex:/^([01]\d|2[0-3]):[0-5]\d(:[0-5]\d)?$/';

        $reglas = [
            'citados'                     => ['required', 'array', 'max:'.self::MAX_CITADOS],
            'citados.*'                   => ['integer'],
            'quien_atiende'               => ['required', Rule::in(Catalogos::QUIEN_ATIENDE)],
            'estatus'                     => [$siNoEsExhorto, 'nullable', Rule::in(array_keys(self::RESULTADOS))],
            'medio'                       => [$siNoEsExhorto, 'nullable', 'array'],
            'medio.*'                     => [Rule::in(Catalogos::MEDIOS)],
            'vialidad_notificacion'       => [$siNoEsExhorto, 'nullable', Rule::in(Catalogos::VIALIDADES)],
            'abundar_area'                => [$siNoEsExhorto, 'nullable', 'string'],
            'abundar_inmueble'            => [$siNoEsExhorto, 'nullable', 'string'],
            'giro_comercial'              => [$siNoEsExhorto, 'nullable', 'string', 'max:255'],
            'relacion_notificacion'       => ['nullable', Rule::in(Catalogos::RELACION)],
            'identificacion_notificacion' => ['nullable', Rule::in(Catalogos::IDENTIFICACION)],
            'genero'                      => ['nullable', Rule::in(Catalogos::GENERO)],
            'firma'                       => ['nullable', Rule::in(Catalogos::FIRMA)],
            'problema_diligencia'         => ['nullable', Rule::in([...Catalogos::PROBLEMAS_SE_CONSTITUYE, ...Catalogos::PROBLEMAS_NO_SE_CONSTITUYE])],
            'observaciones'               => ['required_if:estatus,Exitosa por Instructivo', 'nullable', 'string'],
            'fecha_notificacion'          => [$siNoEsExhorto, 'nullable', 'date_format:Y-m-d', 'before_or_equal:today'],
            'hora_notificacion'           => [$siNoEsExhorto, 'nullable', $hora],
            'foto'                        => [$siNoEsExhorto, 'nullable', 'file'],
            'foto1'                       => ['nullable', 'file'],
            'foto2'                       => ['nullable', 'file'],
        ];
        foreach (self::CAMPOS as $campo) {
            $reglas[$campo] ??= ['nullable', 'string', 'max:2000'];
        }

        $request->validate($reglas, [
            'fecha_notificacion.before_or_equal' => 'La fecha de notificación no puede ser posterior a hoy.',
            'hora_notificacion.regex'            => 'La hora de notificación no es válida.',
        ], [
            'citados'               => 'citados',
            'quien_atiende'         => '¿quién atiende?',
            'estatus'               => 'finalización de la diligencia',
            'medio'                 => 'medio de cercioramiento',
            'vialidad_notificacion' => 'tipo de vialidad',
            'abundar_area'          => 'abundar área',
            'abundar_inmueble'      => 'abundar inmueble',
            'giro_comercial'        => 'giro comercial',
            'observaciones'         => 'especificar motivo',
            'fecha_notificacion'    => 'fecha de notificación',
            'hora_notificacion'     => 'hora de notificación',
            'foto'                  => 'imagen 1',
            'foto1'                 => 'imagen 2',
            'foto2'                 => 'imagen 3',
        ]);
    }

    /** Lo que se escribe en cada citado (sin fotos ni notificador). */
    private function datosDiligencia(Request $request): array
    {
        $exhorto = $request->input('quien_atiende') === 'EXHORTO';
        $fecha = $request->filled('fecha_notificacion')
            ? Carbon::parse($request->input('fecha_notificacion').' '.($request->input('hora_notificacion') ?: '00:00'))
            : now();
        $medio = array_values(array_filter((array) $request->input('medio', [])));

        return [
            'quien_atiende' => $request->input('quien_atiende'),
            'estatus'       => $exhorto ? 'Exhorto' : $request->input('estatus'),
            'fecha'         => $fecha,
            'medio'         => $exhorto || ! $medio ? null : $medio,
        ] + array_combine(self::CAMPOS, array_map(fn ($campo) => $request->input($campo), self::CAMPOS));
    }

    /**
     * Sube las fotos una vez para todos los citados (como el formulario anterior).
     * Sin foto, "Sin documento". $escritas acumula lo subido.
     *
     * documento/documento1/documento2 son varchar(20): al guardar, el nombre de
     * siempre (123-foto1.jpg, el mismo que usa SíNotifico); en la vista previa,
     * uno temporal corto que no choca con él (123-vpab3x1.jpg).
     */
    private function subirFotos(Request $request, SeerCitados $primero, ?string $previa, array &$escritas): array
    {
        $columnas = [];
        $n = 0;
        foreach (self::FOTOS as $campo => [$columna, $sufijo]) {
            $n++;
            $columnas[$columna] = 'Sin documento';
            if (! $request->hasFile($campo)) {
                continue;
            }
            $nombre = $previa === null ? "{$primero->id}-{$sufijo}.jpg" : "{$primero->id}-{$previa}{$n}.jpg";
            $ruta = Storage::disk('s3')->putFileAs('documentos_notificacion/'.$primero->id_solicitud, $request->file($campo), $nombre);
            if ($ruta === false) {
                throw new RuntimeException("No se pudo guardar la foto {$nombre}.");
            }
            $escritas[] = $ruta;
            $columnas[$columna] = $nombre;
        }

        return $columnas;
    }

    /** Escribe la diligencia; un exhorto pasa al notificador de exhortos de la sede del citado. */
    private function escribir(EloquentCollection $citados, array $datos, User $usuario): void
    {
        $exhorto = $datos['quien_atiende'] === 'EXHORTO';
        $municipios = $exhorto
            ? DB::table('municipios')->whereIn('id', $citados->pluck('municipio_citado')->filter())->pluck('nombre', 'id')
            : collect();

        foreach ($citados as $c) {
            $c->update($datos + ($exhorto
                ? [
                    'notificacion'   => 'Exhorto',
                    'id_notificador' => Catalogos::NOTIFICADOR_EXHORTO_POR_MUNICIPIO[$municipios[$c->municipio_citado] ?? ''] ?? $usuario->id,
                ]
                : ['id_notificador' => $usuario->id]));
        }
    }

    private static function nombre(object $c): string
    {
        return trim(preg_replace('/\s+/', ' ', "{$c->nombre} {$c->primer_apellido} {$c->segundo_apellido}")) ?: 'Sin nombre';
    }
}
