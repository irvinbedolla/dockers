<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Reconocimientos del mes (imagen para redes y grupos, en /estadisticas):
 *
 *   conciliadores → los 3 con mayor tasa de efectividad: convenios logrados
 *                   en audiencia ÷ audiencias resueltas (con convenio o con
 *                   constancia de no conciliación). Sólo entra quien tiene
 *                   MINIMO audiencias resueltas en el mes, para que pocas
 *                   audiencias no decidan; el empate se rompe por más convenios.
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
    /** Audiencias resueltas mínimas para competir por efectividad. */
    public const MINIMO = 10;

    public const MESES = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    /** Lo que cierra el asunto en audiencia (= TasaConciliacion::CONCLUIDAS). */
    private const CONCLUIDAS = ['Conciliacion', 'No conciliacion', 'Archivado por incomparecencia', 'Incompetencia', 'Desistimiento', 'Archivada en Audiencia'];

    public static function armar(Carbon $inicio): array
    {
        $inicio = $inicio->copy()->startOfMonth();
        $actual = $inicio->isSameMonth(now());

        return Cache::remember(
            'estadisticas.reconocimientos.v1.'.$inicio->format('Y-m'),
            $actual ? now()->addMinutes(15) : now()->addDay(),
            fn () => self::calcular($inicio)
        );
    }

    private static function calcular(Carbon $inicio): array
    {
        $desde = $inicio->toDateString();
        $hasta = $inicio->copy()->addMonth()->toDateString();
        $corte = min($hasta, now()->addDay()->toDateString());

        $conciliadores = self::conciliadores($desde, $hasta);
        $sedes = self::sedes($desde, $hasta, $corte);

        $auxiliares = collect(TablaPosiciones::delMes($inicio)['grupos'] ?? [])->firstWhere('clave', 'auxiliares')['gente'] ?? [];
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
            'conciliadores' => array_slice($conciliadores['lista'], 0, 3),
            'otros'         => array_slice($conciliadores['lista'], 3),
            'pocas'         => $conciliadores['pocas'],
            'auxiliar'      => $auxiliar,
            'auxiliares'    => array_slice(array_values(array_filter($auxiliares, fn ($p) => $p['valor'] > 0)), 0, 5),
            'sede'          => $sedes[0] ?? null,
            'sedes'         => $sedes,
            'minimo'        => self::MINIMO,
        ];
    }

    /** Conciliadores con su tasa de efectividad; las cuentas duplicadas se suman por nombre. */
    private static function conciliadores(string $desde, string $hasta): array
    {
        $filas = DB::select("
            SELECT u.id, u.name, u.delegacion, u.foto_perfil, u.sexo,
                   COALESCE(s.convenios, 0) AS convenios,
                   COALESCE(s.resueltas, 0) AS resueltas
              FROM users u
              JOIN (
                    SELECT COALESCE(NULLIF(a.id_conciliador, 0), NULLIF(g.conciliador_id, 0)) AS user_id,
                           SUM(sc.estatus_conciliacion = 'Conciliacion') AS convenios,
                           SUM(sc.estatus_conciliacion IN ('Conciliacion', 'No conciliacion')) AS resueltas
                      FROM seer_conciliadores sc
                      LEFT JOIN audiencias   a ON a.id = sc.audiencia_id
                      LEFT JOIN seer_general g ON g.id = sc.id_solicitud
                     WHERE sc.fecha >= ? AND sc.fecha < ?
                     GROUP BY 1
                   ) s ON s.user_id = u.id
             WHERE u.estatus = 'Activo'
               AND u.email NOT LIKE '%temporal%'
               AND u.name  NOT LIKE '%temporal%'
               AND u.name  NOT LIKE '%prueba%'
               AND EXISTS (
                    SELECT 1 FROM model_has_roles mr JOIN roles r ON r.id = mr.role_id
                     WHERE mr.model_id = u.id AND mr.model_type = ? AND r.name = 'Conciliador'
                   )
        ", [$desde, $hasta, \App\Models\User::class]);

        $gente = [];
        foreach ($filas as $f) {
            $nombre = preg_replace('/\s+/', ' ', trim((string) $f->name));
            $llave = Str::lower(Str::ascii($nombre));
            $g = &$gente[$llave];
            $g ??= ['nombre' => Str::title(mb_strtolower($nombre)), 'sede' => null, 'foto' => null, 'sexo' => null, 'convenios' => 0, 'resueltas' => 0, 'mayor' => -1];
            $g['convenios'] += (int) $f->convenios;
            $g['resueltas'] += (int) $f->resueltas;
            $g['sexo'] ??= $f->sexo ?: null;
            if ($g['foto'] === null && trim((string) $f->foto_perfil) !== '') {
                $g['foto'] = $f->foto_perfil;
                $g['sede'] = $f->delegacion;
            }
            if ((int) $f->resueltas > $g['mayor']) {
                $g['mayor'] = (int) $f->resueltas;
                $g['sede'] = $g['foto'] === null || $g['sede'] === null ? $f->delegacion : $g['sede'];
            }
            unset($g);
        }

        $lista = $pocas = [];
        foreach ($gente as $g) {
            $g['sede'] = self::sede($g['sede']) ?? ($g['sede'] ? Str::title(mb_strtolower($g['sede'])) : null);
            $g['tasa'] = $g['resueltas'] ? round($g['convenios'] * 100 / $g['resueltas'], 1) : null;
            $g['articulo'] = self::articulo($g['nombre'], $g['sexo']);
            unset($g['mayor']);
            if ($g['resueltas'] >= self::MINIMO) {
                $lista[] = $g;
            } elseif ($g['resueltas'] > 0) {
                $pocas[] = $g;
            }
        }
        usort($lista, fn ($a, $b) => [$b['tasa'], $b['convenios'], $a['nombre']] <=> [$a['tasa'], $a['convenios'], $b['nombre']]);
        foreach ($lista as $i => &$g) {
            $g['lugar'] = $i + 1;
        }
        unset($g);
        usort($pocas, fn ($a, $b) => $b['resueltas'] <=> $a['resueltas']);

        return ['lista' => $lista, 'pocas' => $pocas];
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
