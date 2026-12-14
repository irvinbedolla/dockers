<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Reporte completo de casos de excepción (art. 685 Ter LFT) para descargar
 * en PDF, Excel o imagen desde /estadisticas/excepciones, y la lista de
 * casos en Excel desde "Descargar reportes" del Panel estadístico.
 *
 * Usa las mismas reglas que la pantalla (App\Support\EstadisticasExcepcion):
 *   - detectados: citas y turnos marcados como excepción por su fecha, más
 *     las solicitudes marcadas que no nacieron de una de esas citas;
 *   - atendidos: formatos terminados, por la fecha del formato.
 *
 * El periodo se agrupa por día, semana, mes o año (agrupar); por omisión se
 * elige según lo largo del rango. Los tipos de situación, instituciones y
 * el perfil (género, grupo vulnerable, frecuencia) se cuentan aquí en PHP,
 * de los formatos atendidos, para no depender de funciones JSON de la base.
 *
 * La lista de casos no lleva nombres ni datos de contacto: cada caso se
 * identifica por su folio o NUE.
 */
class ReporteExcepcion
{
    public const FORMATOS = ['pdf', 'xlsx', 'png'];

    public const AGRUPAR = ['dia' => 'Por día', 'semana' => 'Por semana', 'mes' => 'Por mes', 'anio' => 'Por año'];

    private const VIAS = ['linea' => 'En línea', 'ventanilla' => 'Ventanilla', 'modulo' => 'En módulo', 'solicitud' => 'Solicitud'];

    private const COLORES = ['continua' => '#2F9E5B', 'canaliza' => '#CEA845', 'incompetente' => '#B35A47', 'no_excepcion' => '#8A9899'];

    /** desde, hasta, sede (o null) y agrupar, desde la petición. Acepta también los nombres del formulario del panel. */
    public static function filtros(Request $request): array
    {
        $fecha = fn ($v) => is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) ? $v : null;
        $desde = $fecha($request->input('desde')) ?? $fecha($request->input('fecha_inicial'));
        $hasta = $fecha($request->input('hasta')) ?? $fecha($request->input('fecha_final'));
        $desde ??= $hasta ?? now()->startOfMonth()->toDateString();
        $hasta ??= max($desde, now()->endOfMonth()->toDateString());
        if ($desde > $hasta) {
            [$desde, $hasta] = [$hasta, $desde];
        }
        $sede = (string) $request->input('sede', '');
        $agrupar = (string) $request->input('agrupar', '');

        return [
            'desde'   => $desde,
            'hasta'   => $hasta,
            'sede'    => in_array($sede, CasosExcepcion::SEDES, true) ? $sede : null,
            'agrupar' => array_key_exists($agrupar, self::AGRUPAR) ? $agrupar : self::agruparPara($desde, $hasta),
        ];
    }

    /** Agrupación que se lee bien para lo largo del rango. */
    public static function agruparPara(string $desde, string $hasta): string
    {
        $dias = Carbon::parse($desde)->diffInDays(Carbon::parse($hasta)) + 1;

        return $dias <= 31 ? 'dia' : ($dias <= 120 ? 'semana' : ($dias <= 730 ? 'mes' : 'anio'));
    }

    /** Todo lo que necesitan el PDF, la imagen y el Excel. */
    public static function armar(array $f, ?string $por = null): array
    {
        $rango = EstadisticasExcepcion::rango($f['desde'], $f['hasta']);
        $sede  = $f['sede'];

        $resumen   = EstadisticasExcepcion::resumen($rango, $sede);
        $casos     = self::casos($rango, $sede);
        $atendidos = self::atendidosDetalle($rango, $sede);
        $serie     = self::serie($f, $casos, $atendidos);
        $perfil    = self::perfil($atendidos);
        $motivos   = EstadisticasExcepcion::porMotivo($rango, $sede);
        $porSede   = $sede ? collect() : EstadisticasExcepcion::porSede($rango);

        $corta = fn ($d) => Carbon::parse($d)->locale('es')->isoFormat('D [de] MMMM [de] YYYY');
        $periodo = $f['desde'] === $f['hasta'] ? $corta($f['desde']) : 'Del '.$corta($f['desde']).' al '.$corta($f['hasta']);

        return [
            'titulo'       => 'Casos de excepción',
            'periodo'      => $periodo,
            'filtrosTexto' => ($sede ?: 'Todas las sedes').' · '.self::AGRUPAR[$f['agrupar']],
            'generado'     => now(),
            'por'          => $por ? Str::title(mb_strtolower($por)) : null,
            'archivo'      => 'Casos de excepcion '.$f['desde'].' a '.$f['hasta'].($sede ? ' '.Str::ascii($sede) : ''),
            'f'            => $f,
            'resumen'      => $resumen,
            'serie'        => $serie,
            'motivos'      => $motivos,
            'porSede'      => $porSede,
            'perfil'       => $perfil,
            'casos'        => $casos,
            'graficas'     => self::graficas($resumen, $serie, $porSede),
            'glosario'     => self::glosario(),
        ];
    }

    /**
     * Un renglón por caso detectado en el periodo: la cita (o la solicitud) y
     * su formato de atención más reciente, si lo tiene.
     */
    public static function casos(array $rango, ?string $sede): Collection
    {
        $conFormato = CasosExcepcion::conFormato();
        $ultimo = fn (string $col, string $ref) => DB::raw("(SELECT MAX(x2.id) FROM seer_casos_excepcion x2 WHERE x2.{$col} = {$ref})");

        $q = EstadisticasExcepcion::citasDetectadas($rango, $sede)
            ->select('r.id', 'r.codigo', 'r.consecutivo', 'r.fecha', 'r.hora', 'r.delegacion', 'r.tipo', 'r.estatus', 'r.tipo_caso')
            ->selectRaw(EstadisticasExcepcion::viaSql().' AS via');
        if (CasosExcepcion::conMotivo()) {
            $q->addSelect('r.motivo_excepcion');
        }
        if ($conFormato) {
            $q->leftJoin('seer_casos_excepcion as x', 'x.id', '=', $ultimo('id_turno', 'r.id'))
                ->leftJoin('users as u', 'u.id', '=', 'x.id_user')
                ->addSelect('x.fecha as fecha_atencion', 'x.resultado', 'x.tipos', 'x.instituciones', 'x.genero', 'x.edad',
                    'x.vulnerables', 'x.frecuencia', 'x.terminado_at', 'x.motivo_discriminacion as motivo_formato', 'u.name as atendio');
        }
        $citas = $q->orderBy('r.fecha')->orderBy('r.hora')->get()->map(fn ($c) => self::fila($c, 'cita'));

        $s = EstadisticasExcepcion::solicitudesDetectadas($rango, $sede)->select('g.id', 'g.NUE', 'g.fecha', 'g.delegacion');
        if ($conFormato) {
            $s->leftJoin('seer_casos_excepcion as x', 'x.id', '=', $ultimo('id_solicitud', 'g.id'))
                ->leftJoin('users as u', 'u.id', '=', 'x.id_user')
                ->addSelect('x.fecha as fecha_atencion', 'x.resultado', 'x.tipos', 'x.instituciones', 'x.genero', 'x.edad',
                    'x.vulnerables', 'x.frecuencia', 'x.terminado_at', 'u.name as atendio');
        }
        $solicitudes = $s->orderBy('g.fecha')->get()->map(fn ($g) => self::fila($g, 'solicitud'));

        return $citas->concat($solicitudes)->sortBy(fn ($c) => $c['fecha'].' '.$c['hora'])->values();
    }

    private static function fila(object $c, string $origen): array
    {
        $esCita = $origen === 'cita';
        $clave = $esCita ? EstadisticasExcepcion::claveMotivo($c) : 'solicitud_sin';
        $motivo = isset(CasosExcepcion::MOTIVOS[$clave]) ? CasosExcepcion::MOTIVOS[$clave][3] : (EstadisticasExcepcion::MOTIVOS_EXTRA[$clave][0] ?? 'Sin dato');
        $lista = fn ($json, array $catalogo) => implode(', ', array_map(fn ($k) => $catalogo[$k] ?? $k, array_values(array_filter((array) json_decode((string) $json, true)))));
        $terminado = ! empty($c->terminado_at);
        $tieneFormato = property_exists($c, 'resultado') && ($terminado || ! empty($c->fecha_atencion));

        return [
            'origen'    => $esCita ? 'Cita' : 'Solicitud',
            'folio'     => $esCita ? FolioCita::mostrar($c) : (string) ($c->NUE ?: 'Solicitud '.$c->id),
            'fecha'     => substr((string) $c->fecha, 0, 10),
            'hora'      => $esCita ? substr((string) $c->hora, 0, 5) : '',
            'sede'      => (string) $c->delegacion,
            'tramite'   => $esCita ? (string) $c->tipo : 'Solicitud',
            'via'       => self::VIAS[$esCita ? ($c->via ?? '') : 'solicitud'] ?? Str::ucfirst((string) ($c->via ?? '')),
            'motivo'    => $motivo,
            'estatus'   => $esCita ? Str::ucfirst((string) $c->estatus) : '',
            'formato'   => $terminado ? 'Terminado' : ($tieneFormato ? 'Borrador' : 'Sin formato'),
            'atencion'  => $terminado && ! empty($c->fecha_atencion) ? substr((string) $c->fecha_atencion, 0, 10) : '',
            'resultado' => $terminado ? (CasosExcepcion::RESULTADOS[$c->resultado ?? ''] ?? '') : '',
            'tipos'     => $terminado ? $lista($c->tipos ?? null, CasosExcepcion::TIPOS) : '',
            'instituciones' => $terminado ? $lista($c->instituciones ?? null, CasosExcepcion::INSTITUCIONES) : '',
            'genero'    => $terminado ? (['M' => 'Masculino', 'F' => 'Femenino', 'Otro' => 'Otro'][$c->genero ?? ''] ?? '') : '',
            'edad'      => $terminado && ! empty($c->edad) ? (int) $c->edad : '',
            'vulnerable' => $terminado ? (string) ($c->vulnerables ?? '') : '',
            'frecuencia' => $terminado ? (string) ($c->frecuencia ?? '') : '',
            'atendio'   => $terminado && ! empty($c->atendio) ? Str::title(mb_strtolower((string) $c->atendio)) : '',
        ];
    }

    /** Formatos terminados del periodo con lo que se cuenta del perfil. */
    private static function atendidosDetalle(array $rango, ?string $sede): Collection
    {
        if (! CasosExcepcion::conFormato()) {
            return collect();
        }

        return EstadisticasExcepcion::atendidos($rango, $sede)
            ->get(['x.fecha', 'x.resultado', 'x.tipos', 'x.instituciones', 'x.genero', 'x.vulnerables', 'x.frecuencia']);
    }

    /** Detectados y atendidos (por resultado) en cada día, semana, mes o año del periodo. */
    private static function serie(array $f, Collection $casos, Collection $atendidos): array
    {
        $clave = function ($fecha) use ($f) {
            $d = Carbon::parse($fecha);

            return match ($f['agrupar']) {
                'semana' => $d->copy()->startOfWeek()->toDateString(),
                'mes'    => $d->format('Y-m'),
                'anio'   => $d->format('Y'),
                default  => $d->toDateString(),
            };
        };

        $filas = [];
        $cursor = Carbon::parse($f['desde']);
        $fin = Carbon::parse($f['hasta']);
        match ($f['agrupar']) {
            'semana' => $cursor->startOfWeek(),
            'mes'    => $cursor->startOfMonth(),
            'anio'   => $cursor->startOfYear(),
            default  => null,
        };
        while ($cursor->lte($fin)) {
            $k = $clave($cursor);
            $etiqueta = match ($f['agrupar']) {
                'semana' => 'Semana del '.$cursor->locale('es')->isoFormat('D MMM YY'),
                'mes'    => Str::ucfirst($cursor->locale('es')->isoFormat('MMMM YYYY')),
                'anio'   => $cursor->format('Y'),
                default  => $cursor->locale('es')->isoFormat('ddd D MMM YY'),
            };
            $corta = match ($f['agrupar']) {
                'semana' => $cursor->locale('es')->isoFormat('D MMM'),
                'mes'    => $cursor->locale('es')->isoFormat('MMM YY'),
                'anio'   => $cursor->format('Y'),
                default  => $cursor->locale('es')->isoFormat('D MMM'),
            };
            $filas[$k] = ['etiqueta' => $etiqueta, 'corta' => $corta, 'detectados' => 0, 'atendidos' => 0, 'continua' => 0, 'canaliza' => 0, 'incompetente' => 0, 'no_excepcion' => 0];
            match ($f['agrupar']) {
                'semana' => $cursor->addWeek(),
                'mes'    => $cursor->addMonthNoOverflow(),
                'anio'   => $cursor->addYear(),
                default  => $cursor->addDay(),
            };
        }

        foreach ($casos as $c) {
            $k = $clave($c['fecha']);
            if (isset($filas[$k])) {
                $filas[$k]['detectados']++;
            }
        }
        foreach ($atendidos as $a) {
            $k = $clave($a->fecha);
            if (isset($filas[$k])) {
                $filas[$k]['atendidos']++;
                if (isset($filas[$k][$a->resultado])) {
                    $filas[$k][$a->resultado]++;
                }
            }
        }

        return [
            'unidad' => Str::of(self::AGRUPAR[$f['agrupar']])->after('Por ')->ucfirst()->toString(),
            'texto'  => self::AGRUPAR[$f['agrupar']],
            'filas'  => array_values($filas),
        ];
    }

    /** Tipos de situación, instituciones, género, grupo vulnerable y frecuencia de los atendidos. */
    private static function perfil(Collection $atendidos): array
    {
        $contarJson = function (string $col, array $catalogo) use ($atendidos) {
            $n = array_fill_keys(array_keys($catalogo), 0);
            foreach ($atendidos as $a) {
                foreach ((array) json_decode((string) ($a->{$col} ?? '[]'), true) as $k) {
                    if (isset($n[$k])) {
                        $n[$k]++;
                    }
                }
            }
            arsort($n);

            return array_map(fn ($k, $v) => ['etiqueta' => $catalogo[$k], 'total' => $v], array_keys($n), $n);
        };
        $contar = function (string $col, array $etiquetas = []) use ($atendidos) {
            $n = [];
            foreach ($atendidos as $a) {
                $v = trim((string) ($a->{$col} ?? ''));
                $e = $v === '' ? 'Sin dato' : rtrim($etiquetas[$v] ?? $v, '.');
                $n[$e] = ($n[$e] ?? 0) + 1;
            }
            arsort($n);

            return array_map(fn ($k, $v) => ['etiqueta' => $k, 'total' => $v], array_keys($n), $n);
        };

        return [
            'Tipos de situación'        => ['nota' => 'Un caso puede tener varios', 'filas' => $contarJson('tipos', CasosExcepcion::TIPOS)],
            'Canalizados a'             => ['nota' => 'Un caso puede ir a varias', 'filas' => $contarJson('instituciones', CasosExcepcion::INSTITUCIONES)],
            'Género'                    => ['nota' => 'Casos atendidos', 'filas' => $contar('genero', ['M' => 'Masculino', 'F' => 'Femenino', 'Otro' => 'Otro'])],
            'Grupo de atención prioritaria' => ['nota' => 'Casos atendidos', 'filas' => $contar('vulnerables', ['LGBTTTIQ' => 'LGBTTTIQ+'])],
            'Frecuencia de los hechos'  => ['nota' => 'Casos atendidos', 'filas' => $contar('frecuencia', CasosExcepcion::FRECUENCIAS)],
        ];
    }

    private static function graficas(array $r, array $serie, Collection $porSede): array
    {
        $filas = $serie['filas'];
        $muchas = count($filas) > 16;
        $g = [
            'serie' => GraficaSvg::barras(array_column($filas, 'corta'), [
                ['nombre' => 'Detectados', 'color' => '#496163', 'valores' => array_column($filas, 'detectados')],
                ['nombre' => 'Atendidos', 'color' => '#CEA845', 'valores' => array_column($filas, 'atendidos')],
            ], ['ancho' => 1000, 'alto' => 250, 'rotar' => $muchas, 'valor' => count($filas) > 24 ? null : fn ($v) => $v ? number_format($v) : '', 'etiquetas_chicas' => true]),
            'resultados' => GraficaSvg::pastel(array_values(array_filter([
                ['nombre' => 'Continúan', 'valor' => $r['continua'], 'color' => self::COLORES['continua']],
                ['nombre' => 'Canalizados', 'valor' => $r['canaliza'], 'color' => self::COLORES['canaliza']],
                ['nombre' => 'No competentes', 'valor' => $r['incompetente'], 'color' => self::COLORES['incompetente']],
                ['nombre' => 'No eran excepción', 'valor' => $r['noExcepcion'], 'color' => self::COLORES['no_excepcion']],
            ], fn ($p) => $p['valor'] > 0)), ['alto' => 200, 'centro' => number_format($r['atendidos']), 'centro_sub' => 'atendidos']),
            'via' => GraficaSvg::pastel(array_values(array_filter([
                ['nombre' => 'En línea', 'valor' => $r['enLinea'], 'color' => '#496163'],
                ['nombre' => 'Ventanilla', 'valor' => $r['ventanilla'], 'color' => '#CEA845'],
                ['nombre' => 'En módulo', 'valor' => $r['modulo'], 'color' => '#8FA7A5'],
                ['nombre' => 'Solicitud', 'valor' => $r['solicitudes'], 'color' => '#B35A47'],
            ], fn ($p) => $p['valor'] > 0)), ['alto' => 200, 'centro' => number_format($r['detectados']), 'centro_sub' => 'detectados']),
        ];
        if ($porSede->isNotEmpty()) {
            $g['sedes'] = GraficaSvg::barras($porSede->pluck('sede')->all(), [
                ['nombre' => 'Detectados', 'color' => '#496163', 'valores' => $porSede->pluck('detectados')->all()],
                ['nombre' => 'Atendidos', 'color' => '#CEA845', 'valores' => $porSede->pluck('atendidos')->all()],
            ], ['ancho' => 1000, 'alto' => 230, 'valor' => fn ($v) => $v ? number_format($v) : '', 'etiquetas_chicas' => true]);
        }

        return $g;
    }

    private static function glosario(): array
    {
        return [
            'Detectados'        => 'Citas y turnos marcados como caso de excepción (por la fecha de la cita), más las solicitudes marcadas que no vienen de una de esas citas.',
            'Vía'               => 'En línea y ventanilla: los marcó recepción al agendar. En módulo: los detectó y envió el orientador o auxiliar que atendía la cita. Solicitud: se marcó en la solicitud.',
            'Atendidos'         => 'Formatos de atención terminados, por la fecha del formato (puede ser de una cita de otro periodo).',
            'Continúan'         => 'La persona sigue con la conciliación (algunos además se canalizaron para atención integral).',
            'Canalizados'       => 'Se canalizaron a otra institución.',
            'No competentes'    => 'Se cerraron con «No somos competentes»: no siguen con la conciliación ni se canalizan.',
            'No eran excepción' => 'Se cerraron con «No es caso de excepción» y siguen como cita normal; ya no cuentan como detectados.',
            'Por atender'       => 'Citas de excepción de los últimos 30 días sin formato terminado (al día de hoy, no depende del periodo).',
            'Motivo'            => 'El elegido en el formato para la discriminación; si no, el de la cita; si la cita es anterior a que se guardara el motivo, sólo se sabe su grupo.',
        ];
    }
}
