<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * /estadisticas/cifras: cifras a la medida (personas atendidas, convenios,
 * montos convenidos…) desde el inicio, de un año, de un mes o de un rango, de
 * todas las delegaciones o de una, para descargar en imagen o PDF.
 *
 * De dónde sale cada parte del periodo (la fecha de corte está en
 * Datos de referencia → "Fecha de corte"):
 *
 *   - Desde el corte: lo que registra el SICONCILIO
 *     (ReporteEstadistico::cifrasPeriodo, las mismas reglas del Reporte estadístico).
 *   - Antes del corte, "desde el inicio": el histórico capturado
 *     (totales y por delegación).
 *   - Antes del corte, un año completo: el "Histórico por año" capturado; una
 *     celda vacía, un año que no está o sólo una parte del año se toman del
 *     SICONCILIO para esas fechas, y la página lo avisa.
 */
class CifrasMedida
{
    /** clave => [etiqueta, ícono (Bootstrap Icons), formato]. */
    public const METRICAS = [
        'personas'       => ['Personas atendidas', 'bi-people-fill', 'entero'],
        'convenios'      => ['Convenios de conciliación', 'bi-file-earmark-check', 'entero'],
        'montos'         => ['Montos convenidos', 'bi-cash-stack', 'moneda'],
        'ratificaciones' => ['Ratificaciones de convenio', 'bi-pen', 'entero'],
        'efectividad'    => ['Tasa de efectividad', 'bi-percent', 'pct'],
        'asesorias'      => ['Asesorías', 'bi-chat-left-text', 'entero'],
        'solicitudes'    => ['Solicitudes de conciliación', 'bi-file-earmark-plus', 'entero'],
        'audiencias'     => ['Audiencias programadas', 'bi-calendar-check', 'entero'],
        'constancias'    => ['Constancias de no conciliación', 'bi-file-earmark-x', 'entero'],
        'archivadas'     => ['Archivadas por falta de interés', 'bi-archive', 'entero'],
    ];

    /** Cómo se cuenta cada una (en el PDF y en la página). */
    public const COMO = [
        'personas'       => 'Asesorías + solicitudes confirmadas + audiencias programadas + ratificaciones + archivadas, como lo reportan las sedes.',
        'convenios'      => 'Convenios firmados en audiencia (resultado «Conciliación»). Las ratificaciones van aparte.',
        'montos'         => 'Lo pactado en los convenios y ratificaciones del periodo (no lo que ya se cobró).',
        'ratificaciones' => 'Convenios que llegan ya acordados y se ratifican: concluidas, concluidas con pagos o en incumplimiento.',
        'efectividad'    => '(Convenios + ratificaciones) ÷ (convenios + ratificaciones + constancias de no conciliación).',
        'asesorias'      => 'Asesorías registradas.',
        'solicitudes'    => 'Solicitudes confirmadas (sin las pendientes, en prevención ni rechazadas).',
        'audiencias'     => 'Audiencias con fecha en el periodo.',
        'constancias'    => 'Audiencias que terminaron sin acuerdo (constancia de no conciliación).',
        'archivadas'     => 'Asuntos archivados por falta de interés.',
    ];

    public const POR_DEFECTO = ['personas', 'convenios', 'montos'];

    /** Íconos (Bootstrap Icons, MIT) como trazos SVG: se dibujan igual en la imagen sin depender de la fuente de íconos. */
    private const ICONOS = [
        'personas' => ['M7 14s-1 0-1-1 1-4 5-4 5 3 5 4-1 1-1 1zm4-6a3 3 0 1 0 0-6 3 3 0 0 0 0 6m-5.784 6A2.24 2.24 0 0 1 5 13c0-1.355.68-2.75 1.936-3.72A6.3 6.3 0 0 0 5 9c-4 0-5 3-5 4s1 1 1 1zM4.5 8a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5'],
        'convenios' => ['M10.854 7.854a.5.5 0 0 0-.708-.708L7.5 9.793 6.354 8.646a.5.5 0 1 0-.708.708l1.5 1.5a.5.5 0 0 0 .708 0z', 'M14 14V4.5L9.5 0H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2M9.5 3A1.5 1.5 0 0 0 11 4.5h2V14a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V2a1 1 0 0 1 1-1h5.5z'],
        'montos' => ['M1 3a1 1 0 0 1 1-1h12a1 1 0 0 1 1 1zm7 8a2 2 0 1 0 0-4 2 2 0 0 0 0 4', 'M0 5a1 1 0 0 1 1-1h14a1 1 0 0 1 1 1v8a1 1 0 0 1-1 1H1a1 1 0 0 1-1-1zm3 0a2 2 0 0 1-2 2v4a2 2 0 0 1 2 2h10a2 2 0 0 1 2-2V7a2 2 0 0 1-2-2z'],
        'ratificaciones' => ['m13.498.795.149-.149a1.207 1.207 0 1 1 1.707 1.708l-.149.148a1.5 1.5 0 0 1-.059 2.059L4.854 14.854a.5.5 0 0 1-.233.131l-4 1a.5.5 0 0 1-.606-.606l1-4a.5.5 0 0 1 .131-.232l9.642-9.642a.5.5 0 0 0-.642.056L6.854 4.854a.5.5 0 1 1-.708-.708L9.44.854A1.5 1.5 0 0 1 11.5.796a1.5 1.5 0 0 1 1.998-.001m-.644.766a.5.5 0 0 0-.707 0L1.95 11.756l-.764 3.057 3.057-.764L14.44 3.854a.5.5 0 0 0 0-.708z'],
        'efectividad' => ['M13.442 2.558a.625.625 0 0 1 0 .884l-10 10a.625.625 0 1 1-.884-.884l10-10a.625.625 0 0 1 .884 0M4.5 6a1.5 1.5 0 1 1 0-3 1.5 1.5 0 0 1 0 3m0 1a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5m7 6a1.5 1.5 0 1 1 0-3 1.5 1.5 0 0 1 0 3m0 1a2.5 2.5 0 1 0 0-5 2.5 2.5 0 0 0 0 5'],
        'asesorias' => ['M14 1a1 1 0 0 1 1 1v8a1 1 0 0 1-1 1H4.414A2 2 0 0 0 3 11.586l-2 2V2a1 1 0 0 1 1-1zM2 0a2 2 0 0 0-2 2v12.793a.5.5 0 0 0 .854.353l2.853-2.853A1 1 0 0 1 4.414 12H14a2 2 0 0 0 2-2V2a2 2 0 0 0-2-2z', 'M3 3.5a.5.5 0 0 1 .5-.5h9a.5.5 0 0 1 0 1h-9a.5.5 0 0 1-.5-.5M3 6a.5.5 0 0 1 .5-.5h9a.5.5 0 0 1 0 1h-9A.5.5 0 0 1 3 6m0 2.5a.5.5 0 0 1 .5-.5h5a.5.5 0 0 1 0 1h-5a.5.5 0 0 1-.5-.5'],
        'solicitudes' => ['M8 6.5a.5.5 0 0 1 .5.5v1.5H10a.5.5 0 0 1 0 1H8.5V11a.5.5 0 0 1-1 0V9.5H6a.5.5 0 0 1 0-1h1.5V7a.5.5 0 0 1 .5-.5', 'M14 4.5V14a2 2 0 0 1-2 2H4a2 2 0 0 1-2-2V2a2 2 0 0 1 2-2h5.5zm-3 0A1.5 1.5 0 0 1 9.5 3V1H4a1 1 0 0 0-1 1v12a1 1 0 0 0 1 1h8a1 1 0 0 0 1-1V4.5z'],
        'audiencias' => ['M10.854 7.146a.5.5 0 0 1 0 .708l-3 3a.5.5 0 0 1-.708 0l-1.5-1.5a.5.5 0 1 1 .708-.708L7.5 9.793l2.646-2.647a.5.5 0 0 1 .708 0', 'M3.5 0a.5.5 0 0 1 .5.5V1h8V.5a.5.5 0 0 1 1 0V1h1a2 2 0 0 1 2 2v11a2 2 0 0 1-2 2H2a2 2 0 0 1-2-2V3a2 2 0 0 1 2-2h1V.5a.5.5 0 0 1 .5-.5M1 4v10a1 1 0 0 0 1 1h12a1 1 0 0 0 1-1V4z'],
        'constancias' => ['M6.854 7.146a.5.5 0 1 0-.708.708L7.293 9l-1.147 1.146a.5.5 0 0 0 .708.708L8 9.707l1.146 1.147a.5.5 0 0 0 .708-.708L8.707 9l1.147-1.146a.5.5 0 0 0-.708-.708L8 8.293z', 'M14 14V4.5L9.5 0H4a2 2 0 0 0-2 2v12a2 2 0 0 0 2 2h8a2 2 0 0 0 2-2M9.5 3A1.5 1.5 0 0 0 11 4.5h2V14a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V2a1 1 0 0 1 1-1h5.5z'],
        'archivadas' => ['M0 2a1 1 0 0 1 1-1h14a1 1 0 0 1 1 1v2a1 1 0 0 1-1 1v7.5a2.5 2.5 0 0 1-2.5 2.5h-9A2.5 2.5 0 0 1 1 12.5V5a1 1 0 0 1-1-1zm2 3v7.5A1.5 1.5 0 0 0 3.5 14h9a1.5 1.5 0 0 0 1.5-1.5V5zm13-3H1v2h14zM5 7.5a.5.5 0 0 1 .5-.5h5a.5.5 0 0 1 0 1h-5a.5.5 0 0 1-.5-.5'],
    ];

    public const MODOS = ['inicio' => 'Desde el inicio', 'anio' => 'Año', 'mes' => 'Mes', 'rango' => 'Rango'];

    /** Delegaciones (cada una incluye su oficina de apoyo). */
    public const SEDES = ['Morelia' => 'Zitácuaro', 'Uruapan' => 'Lázaro Cárdenas', 'Zamora' => 'Sahuayo'];

    /** Las que se suman (las demás se calculan). */
    private const BASE = ['personas', 'asesorias', 'solicitudes', 'audiencias', 'convenios', 'ratificaciones', 'constancias', 'archivadas', 'montos'];

    private const MESES = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    public static function filtros(Request $request): array
    {
        $hoy = Carbon::today();
        $modo = array_key_exists($m = (string) $request->query('modo'), self::MODOS) ? $m : 'anio';
        $fecha = fn (string $campo, string $formato) => rescue(fn () => Carbon::createFromFormat($formato, (string) $request->query($campo))->startOfDay(), null, false);
        $inicio = self::inicioHistorico();

        switch ($modo) {
            case 'inicio':
                [$desde, $hasta] = [$inicio, $hoy];
                break;
            case 'mes':
                $d = preg_match('/^(\d{4})-(\d{2})$/', (string) $request->query('mes'), $mm) && (int) $mm[2] >= 1 && (int) $mm[2] <= 12
                    ? Carbon::create((int) $mm[1], (int) $mm[2], 1) : $hoy->copy()->startOfMonth();
                [$desde, $hasta] = [$d, $d->copy()->endOfMonth()->startOfDay()];
                break;
            case 'rango':
                $desde = $fecha('desde', 'Y-m-d') ?? $hoy->copy()->startOfYear();
                $hasta = $fecha('hasta', 'Y-m-d') ?? $hoy->copy();
                if ($hasta->lt($desde)) {
                    [$desde, $hasta] = [$hasta, $desde];
                }
                break;
            default:
                $a = (int) $request->query('anio', $hoy->year);
                $a = $a >= $inicio->year && $a <= $hoy->year ? $a : $hoy->year;
                [$desde, $hasta] = [Carbon::create($a, 1, 1), Carbon::create($a, 12, 31)];
        }
        if ($desde->lt($inicio)) {
            $desde = $inicio->copy();
        }

        $metricas = array_values(array_intersect(array_keys(self::METRICAS), (array) $request->query('m', [])));
        $sede = (string) $request->query('sede', '');

        return [
            'modo'     => $modo,
            'desde'    => $desde->toDateString(),
            'hasta'    => max($desde->toDateString(), $hasta->toDateString()),
            'anio'     => $modo === 'anio' ? $desde->year : (int) $request->query('anio', $hoy->year),
            'mes'      => $modo === 'mes' ? $desde->format('Y-m') : (string) $request->query('mes', $hoy->format('Y-m')),
            'sede'     => array_key_exists($sede, self::SEDES) ? $sede : '',
            'metricas' => $metricas ?: self::POR_DEFECTO,
            'titulo'   => mb_substr(trim((string) $request->query('titulo', '')), 0, 80),
        ];
    }

    public static function armar(array $f): array
    {
        $corte = self::corte();
        $desde = Carbon::parse($f['desde']);
        $hasta = Carbon::parse($f['hasta']);
        $hoy = Carbon::today();
        $partes = [];
        $avisos = [];

        // 1) Antes del corte.
        if ($desde->lt($corte)) {
            $finPre = $hasta->copy()->min($corte->copy()->subDay());
            if ($f['modo'] === 'inicio') {
                $partes[] = self::parteHistorica($f['sede'], $desde, $finPre);
            } else {
                for ($a = $desde->year; $a <= $finPre->year; $a++) {
                    $ini = $desde->copy()->max(Carbon::create($a, 1, 1));
                    $fin = $finPre->copy()->min(Carbon::create($a, 12, 31));
                    $partes[] = self::parteAnual($a, $ini, $fin, $f['sede'], $avisos);
                }
            }
        }

        // 2) Desde el corte: el SICONCILIO.
        if ($hasta->gte($corte)) {
            $ini = $desde->copy()->max($corte);
            $fin = $hasta->copy()->min($hoy);
            if ($fin->gte($ini)) {
                $c = ReporteEstadistico::cifrasPeriodo($ini->toDateString(), $fin->toDateString());
                $partes[] = ['desde' => $ini, 'hasta' => $fin, 'fuente' => 'SICONCILIO', 'cifras' => self::soloBase($f['sede'] ? $c[$f['sede']] : $c['total']), 'porDelegacion' => $c];
            }
        }

        // Suma de las partes; null = no hay dato para alguna parte.
        $total = array_fill_keys(self::BASE, 0);
        foreach ($partes as $p) {
            foreach (self::BASE as $k) {
                $total[$k] = ($total[$k] === null || $p['cifras'][$k] === null) ? null : $total[$k] + $p['cifras'][$k];
            }
        }
        $total['efectividad'] = self::efectividad($total);

        $faltan = array_values(array_filter($f['metricas'], fn ($k) => $total[$k] === null));
        if ($faltan) {
            $avisos[] = 'Sin dato para '.implode(', ', array_map(fn ($k) => mb_strtolower(self::METRICAS[$k][0]), $faltan)).' en parte del periodo'
                .($f['sede'] ? ': el histórico anterior al sistema no trae esas cifras por delegación.' : '.');
        }
        if ($hasta->gt($hoy) && $desde->lte($hoy)) {
            $avisos[] = 'El periodo todavía no termina: las cifras llegan hasta hoy, '.$hoy->format('d/m/Y').'.';
        }

        $parteSistema = collect($partes)->first(fn ($p) => isset($p['porDelegacion']));
        $porDelegacion = $parteSistema['porDelegacion'] ?? null;

        return [
            'f'          => $f,
            'titulo'     => $f['titulo'] !== '' ? $f['titulo'] : self::tituloPorDefecto($f, $desde, $hasta),
            'periodo'    => self::textoPeriodo($f, $desde, $hasta->copy()->min($hoy)->max($desde)),
            'sedeTexto'  => $f['sede'] ? 'Delegación '.$f['sede'].' (incluye '.self::SEDES[$f['sede']].')' : 'Todas las sedes',
            'total'      => $total,
            'metricas'   => $f['metricas'],
            'partes'     => $partes,
            'avisos'     => $avisos,
            'corte'      => $corte,
            'porDelegacion' => $f['sede'] ? null : $porDelegacion,
            'porDelegacionTexto' => $parteSistema ? $parteSistema['desde']->format('d/m/Y').' al '.$parteSistema['hasta']->format('d/m/Y') : null,
            'generado'   => now(),
            'archivo'    => 'cifras_'.$f['desde'].'_al_'.$f['hasta'].($f['sede'] ? '_'.strtolower($f['sede']) : ''),
        ];
    }

    /** "117,094", "$1,004,062,582.40", "71.49 %" o "—". */
    public static function formato(?float $v, string $clave): string
    {
        if ($v === null) {
            return '—';
        }

        return match (self::METRICAS[$clave][2]) {
            'moneda' => '$'.number_format($v, 2),
            'pct'    => number_format($v, 2).' %',
            default  => number_format($v),
        };
    }

    /** Ícono de la cifra como imagen SVG (data URI) del color dado. */
    public static function icono(string $clave, string $color = '#4A6163'): string
    {
        $trazos = implode('', array_map(fn ($d) => '<path d="'.$d.'"/>', self::ICONOS[$clave] ?? []));

        return 'data:image/svg+xml;base64,'.base64_encode('<svg xmlns="http://www.w3.org/2000/svg" width="64" height="64" viewBox="0 0 16 16" fill="'.$color.'">'.$trazos.'</svg>');
    }

    public static function corte(): Carbon
    {
        return Carbon::parse(DatosReferencia::valor('corte')['fecha_corte'] ?? '2026-10-01')->startOfDay();
    }

    /** Primer día del histórico ("Octubre 2022" → 2022-10-01). */
    public static function inicioHistorico(): Carbon
    {
        $texto = mb_strtolower((string) (DatosReferencia::valor('corte')['inicio_texto'] ?? 'Octubre 2022'));
        foreach (self::MESES as $n => $mes) {
            if (str_contains($texto, $mes) && preg_match('/(\d{4})/', $texto, $m)) {
                return Carbon::create((int) $m[1], $n, 1);
            }
        }

        return Carbon::create(2022, 10, 1);
    }

    // ------------------------------------------------------------------

    /** Histórico capturado completo (totales o de una delegación). */
    private static function parteHistorica(string $sede, Carbon $desde, Carbon $hasta): array
    {
        $tot = DatosReferencia::valor('historico_totales') ?? [];
        $deleg = collect(DatosReferencia::valor('historico_delegaciones') ?? []);
        $c = array_fill_keys(self::BASE, null);
        if ($sede === '') {
            foreach (['personas', 'asesorias', 'solicitudes', 'audiencias', 'constancias', 'archivadas', 'montos'] as $k) {
                $c[$k] = isset($tot[$k]) ? (float) $tot[$k] : null;
            }
            // El total del histórico junta convenios y ratificaciones; por delegación vienen separados.
            $c['convenios'] = (float) $deleg->sum('convenios');
            $c['ratificaciones'] = (float) $deleg->sum('ratificaciones');
        } elseif ($fila = $deleg->firstWhere('delegacion', $sede)) {
            foreach (['solicitudes', 'convenios', 'ratificaciones', 'constancias', 'archivadas'] as $k) {
                $c[$k] = (float) ($fila[$k] ?? 0);
            }
        }

        return ['desde' => $desde, 'hasta' => $hasta, 'fuente' => 'Histórico capturado', 'cifras' => $c];
    }

    /** Un año antes del corte: lo capturado si se pide completo; si no, el sistema. */
    private static function parteAnual(int $anio, Carbon $ini, Carbon $fin, string $sede, array &$avisos): array
    {
        $inicio = self::inicioHistorico();
        $ventanaIni = Carbon::create($anio, 1, 1)->max($inicio);
        $ventanaFin = Carbon::create($anio, 12, 31)->min(self::corte()->subDay());
        $completo = $ini->equalTo($ventanaIni) && $fin->equalTo($ventanaFin);
        $fila = collect(DatosReferencia::valor('historico_anual') ?? [])->first(fn ($r) => (int) ($r['anio'] ?? 0) === $anio);

        $sistema = null;
        $deSistema = [];
        $c = array_fill_keys(self::BASE, null);
        foreach (self::BASE as $k) {
            $v = $completo && $sede === '' && $fila ? ($fila[$k] ?? null) : null;
            if ($v !== null && $v !== '') {
                $c[$k] = (float) $v;
                continue;
            }
            $sistema ??= ReporteEstadistico::cifrasPeriodo($ini->toDateString(), $fin->toDateString());
            $c[$k] = (float) ($sede ? $sistema[$sede][$k] : $sistema['total'][$k]);
            $deSistema[] = $k;
        }

        $texto = self::rango($ini, $fin);
        if ($deSistema) {
            $motivo = $sede !== '' ? 'el histórico por año no está por delegación'
                : (! $completo ? 'se pidió sólo una parte de '.$anio
                    : (! $fila || count($deSistema) === count(self::BASE) ? $anio.' todavía no está capturado en el histórico por año' : 'faltan celdas de '.$anio.' en el histórico por año'));
            $avisos[] = 'Del '.$texto.' se usó lo que registra el SICONCILIO ('.$motivo.'); puede ser menor que lo reportado entonces. Se corrige en Datos de referencia → Histórico por año.';
        }

        return ['desde' => $ini, 'hasta' => $fin, 'fuente' => count($deSistema) === count(self::BASE) ? 'SICONCILIO' : ($deSistema ? 'Histórico capturado y SICONCILIO' : 'Histórico capturado'), 'cifras' => $c];
    }

    private static function soloBase(array $fila): array
    {
        $c = [];
        foreach (self::BASE as $k) {
            $c[$k] = (float) ($fila[$k] ?? 0);
        }

        return $c;
    }

    private static function efectividad(array $t): ?float
    {
        if ($t['convenios'] === null || $t['ratificaciones'] === null || $t['constancias'] === null) {
            return null;
        }
        $cr = $t['convenios'] + $t['ratificaciones'];

        return $cr + $t['constancias'] > 0 ? round($cr * 100 / ($cr + $t['constancias']), 2) : null;
    }

    private static function tituloPorDefecto(array $f, Carbon $desde, Carbon $hasta): string
    {
        return match ($f['modo']) {
            'inicio' => 'Cifras históricas '.$desde->year.' – '.Carbon::today()->year,
            'anio'   => 'Cifras '.$desde->year,
            'mes'    => 'Cifras de '.self::MESES[$desde->month].' '.$desde->year,
            default  => 'Cifras del periodo',
        };
    }

    private static function textoPeriodo(array $f, Carbon $desde, Carbon $hasta): string
    {
        return match ($f['modo']) {
            'inicio' => ucfirst(self::MESES[$desde->month]).' '.$desde->year.' – '.$hasta->format('d/m/Y'),
            'anio'   => $desde->year.($hasta->year === Carbon::today()->year && $hasta->lt(Carbon::create($desde->year, 12, 31)) ? ' (al '.$hasta->format('d/m/Y').')' : ''),
            'mes'    => ucfirst(self::MESES[$desde->month]).' '.$desde->year,
            default  => self::rango($desde, $hasta),
        };
    }

    private static function rango(Carbon $a, Carbon $b): string
    {
        return $a->format('d/m/Y').' al '.$b->format('d/m/Y');
    }
}
