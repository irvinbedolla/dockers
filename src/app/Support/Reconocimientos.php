<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Reconocimientos del mes (imagen para redes y grupos, en /estadisticas):
 *
 *   conciliadores → los 3 primeros de la tabla de posiciones del Inicio
 *                   (TablaPosiciones: convenios logrados en audiencia), con el
 *                   mismo lugar; los empatados comparten lugar y medalla. Junto
 *                   a cada uno va su efectividad (convenios ÷ audiencias resueltas).
 *   auxiliar      → el primer lugar de los auxiliares en la tabla de
 *                   posiciones (solicitudes capturadas + ratificaciones hechas).
 *   sede          → el mejor promedio de dos tasas: conciliación (convenios ÷
 *                   resueltas) y asuntos resueltos (audiencias que cerraron el
 *                   asunto ÷ audiencias celebradas hasta hoy).
 *
 * Se puede consultar en cualquier momento del mes: lleva lo que va del mes.
 */
class Reconocimientos
{
    public const MESES = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    /** Lo que cierra el asunto en audiencia (= TasaConciliacion::CONCLUIDAS). */
    private const CONCLUIDAS = ['Conciliacion', 'No conciliacion', 'Archivado por incomparecencia', 'Incompetencia', 'Desistimiento', 'Archivada en Audiencia'];

    public static function armar(Carbon $inicio): array
    {
        $inicio = $inicio->copy()->startOfMonth();

        // El mes en curso no lleva caché propio: lee la tabla de posiciones
        // del Inicio (que ya se recalcula cada 15 min), así los lugares
        // siempre coinciden con los del Inicio y cambian conforme avanza el mes.
        if ($inicio->isSameMonth(now())) {
            return self::calcular($inicio);
        }

        return Cache::remember('estadisticas.reconocimientos.v3.'.$inicio->format('Y-m'), now()->addDay(), fn () => self::calcular($inicio));
    }

    private static function calcular(Carbon $inicio): array
    {
        $desde = $inicio->toDateString();
        $hasta = $inicio->copy()->addMonth()->toDateString();
        $corte = min($hasta, now()->addDay()->toDateString());

        $tabla = collect(TablaPosiciones::delMes($inicio)['grupos'] ?? []);
        $grupoConc = $tabla->firstWhere('clave', 'conciliadores') ?? [];
        $conciliadores = self::conciliadores($grupoConc['gente'] ?? []);
        $sedes = self::sedes($desde, $hasta, $corte);

        $auxiliares = $tabla->firstWhere('clave', 'auxiliares')['gente'] ?? [];
        $auxiliar = collect($auxiliares)->first(fn ($p) => $p['valor'] > 0);
        if ($auxiliar) {
            $auxiliar['sede'] = self::sede($auxiliar['sede']) ?? $auxiliar['sede'];
            $auxiliar['articulo'] = self::articulo($auxiliar['nombre'], null);
        }

        return [
            'mes'           => self::MESES[$inicio->month],
            'anio'          => $inicio->year,
            'clave'         => $inicio->format('Y-m'),
            'enCurso'       => $inicio->isSameMonth(now()),
            'corte'         => now()->format('d/m/Y H:i'),
            // Lo que mide la tabla de posiciones (hoy: convenios logrados en audiencia), para el texto de la imagen.
            'criterio'      => self::criterio($grupoConc['unidad'] ?? 'convenios'),
            'criterioTexto' => $grupoConc['cuenta'] ?? '',
            'conciliadores' => array_slice($conciliadores, 0, 3),
            'otros'         => array_slice($conciliadores, 3),
            'auxiliar'      => $auxiliar,
            'auxiliares'    => array_slice(array_values(array_filter($auxiliares, fn ($p) => $p['valor'] > 0)), 0, 5),
            'sede'          => $sedes[0] ?? null,
            'sedes'         => $sedes,
        ];
    }

    /**
     * Conciliadores en el orden y con el lugar de la tabla de posiciones
     * (convenios logrados en audiencia); se agrega su efectividad.
     */
    private static function conciliadores(array $gente): array
    {
        $lista = [];
        foreach ($gente as $p) {
            if ((int) $p['valor'] <= 0) {
                continue;
            }
            $lista[] = [
                'nombre'    => $p['nombre'],
                'sede'      => self::sede($p['sede']) ?? ($p['sede'] ? Str::title(mb_strtolower($p['sede'])) : null),
                'foto'      => $p['foto'],
                'convenios' => (int) $p['valor'],
                'resueltas' => (int) $p['resueltas'],
                'tasa'      => $p['resueltas'] ? round($p['valor'] * 100 / $p['resueltas'], 1) : null,
                'lugar'     => (int) $p['puesto'],
            ];
        }

        return $lista;
    }

    /** Tasa de conciliación y de asuntos resueltos por sede, de la mejor a la peor (promedio de las dos). */
    private static function sedes(string $desde, string $hasta, string $corte): array
    {
        $concluidas = implode(',', array_map(fn ($v) => DB::getPdo()->quote($v), self::CONCLUIDAS));
        $filas = DB::select("
            SELECT COALESCE(NULLIF(a.delegacion, ''), g.delegacion) AS delegacion,
                   SUM(sc.estatus_conciliacion = 'Conciliacion') AS convenios,
                   SUM(sc.estatus_conciliacion IN ('Conciliacion', 'No conciliacion')) AS resueltas,
                   SUM(sc.estatus_conciliacion IN ($concluidas)) AS concluidas,
                   SUM(sc.fecha < ?) AS celebradas
              FROM seer_conciliadores sc
              LEFT JOIN audiencias   a ON a.id = sc.audiencia_id
              LEFT JOIN seer_general g ON g.id = sc.id_solicitud
             WHERE sc.fecha >= ? AND sc.fecha < ?
             GROUP BY 1
        ", [$corte, $desde, $hasta]);

        $acum = [];
        foreach ($filas as $f) {
            $sede = self::sede($f->delegacion);
            if ($sede === null) {
                continue;
            }
            foreach (['convenios', 'resueltas', 'concluidas', 'celebradas'] as $k) {
                $acum[$sede][$k] = ($acum[$sede][$k] ?? 0) + (int) $f->{$k};
            }
        }

        $sedes = [];
        foreach ($acum as $sede => $v) {
            if (! $v['resueltas'] || ! $v['celebradas']) {
                continue;
            }
            $conc = round($v['convenios'] * 100 / $v['resueltas'], 1);
            $res = round(min($v['concluidas'], $v['celebradas']) * 100 / $v['celebradas'], 1);
            $sedes[] = $v + ['sede' => $sede, 'tasaConciliacion' => $conc, 'tasaResueltos' => $res, 'promedio' => round(($conc + $res) / 2, 1)];
        }
        usort($sedes, fn ($a, $b) => [$b['promedio'], $b['convenios']] <=> [$a['promedio'], $a['convenios']]);

        if ($sedes) {
            $maxConc = max(array_column($sedes, 'tasaConciliacion'));
            $maxRes = max(array_column($sedes, 'tasaResueltos'));
            $s = &$sedes[0];
            $s['texto'] = match (true) {
                $s['tasaConciliacion'] >= $maxConc && $s['tasaResueltos'] >= $maxRes => 'Mayor tasa de asuntos resueltos y mayor tasa de conciliación.',
                $s['tasaConciliacion'] >= $maxConc => 'Mayor tasa de conciliación y mejor promedio de resultados.',
                $s['tasaResueltos'] >= $maxRes     => 'Mayor tasa de asuntos resueltos y mejor promedio de resultados.',
                default                            => 'Mejor promedio entre asuntos resueltos y conciliación.',
            };
            unset($s);
        }

        return $sedes;
    }

    /** «convenios» → «convenios logrados»: lo que se lee en la franja de la imagen. */
    private static function criterio(string $unidad): string
    {
        return match ($unidad) {
            'convenios' => 'convenios logrados',
            default     => $unidad,
        };
    }

    /** Nombre oficial de la sede (sin importar mayúsculas ni acentos). */
    public static function sede(?string $delegacion): ?string
    {
        $buscado = Str::lower(Str::ascii(trim((string) $delegacion)));
        foreach (TasaConciliacion::SEDES as $sede) {
            if (Str::lower(Str::ascii($sede)) === $buscado) {
                return $sede;
            }
        }

        return null;
    }

    /** «La» o «El»: por el sexo registrado o, si no hay, por el primer nombre. */
    public static function articulo(string $nombre, ?string $sexo): string
    {
        if ($sexo === 'M') {
            return 'La';
        }
        if ($sexo === 'H') {
            return 'El';
        }
        $primero = Str::lower(Str::ascii(strtok($nombre, ' ') ?: ''));
        $hombres = ['luca', 'joshua', 'elias', 'tobias', 'matias', 'jonas', 'nicolas', 'andreas'];

        return str_ends_with($primero, 'a') && ! in_array($primero, $hombres, true) ? 'La' : 'El';
    }
}
