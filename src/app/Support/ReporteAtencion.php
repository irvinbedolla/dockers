<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Reporte descargable de /estadisticas/atencion (PDF, Excel e imagen): un día,
 * un mes, un año o un rango, una o varias sedes (todas si no se elige) y
 * nunca antes de que existiera el formulario (EstadisticasAtencion::inicio).
 * Los datos salen de EstadisticasAtencion::armar; aquí se agregan el periodo
 * en palabras, la tendencia y las gráficas.
 */
class ReporteAtencion
{
    public const FORMATOS = ['pdf', 'xlsx', 'png'];

    public const MODOS = ['dia' => 'Día', 'mes' => 'Mes', 'anio' => 'Año', 'rango' => 'Rango'];

    /** Los momentos del trámite como los vive la persona (para el reporte). */
    public const ETAPAS_TEXTO = [
        'Recepción'        => 'Recepción en la sede',
        'Captura de datos' => 'Registro de la solicitud',
        'Conciliador(a)'   => 'Audiencia con el conciliador',
    ];

    private const MESES = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];

    private const VERDE = '#3F8F5E';
    private const ORO = '#CEA845';
    private const ROJO = '#B35A47';
    private const GRIS = '#A9B6B6';

    public static function filtros(Request $request): array
    {
        $inicio = Carbon::parse(EstadisticasAtencion::inicio())->startOfDay();
        $hoy = Carbon::today();
        $modo = array_key_exists($m = (string) $request->query('modo'), self::MODOS) ? $m : 'mes';
        $fecha = fn (string $campo, string $formato) => rescue(fn () => Carbon::createFromFormat($formato, (string) $request->query($campo)), null, false);

        switch ($modo) {
            case 'dia':
                $d = ($fecha('fecha', 'Y-m-d') ?? $hoy)->copy()->startOfDay();
                [$desde, $hasta] = [$d, $d->copy()];
                $texto = 'Día '.$d->format('j').' de '.self::MESES[$d->month].' de '.$d->year;
                break;
            case 'anio':
                $a = (int) $request->query('anio', $hoy->year);
                $a = $a >= $inicio->year && $a <= $hoy->year ? $a : $hoy->year;
                [$desde, $hasta] = [Carbon::create($a, 1, 1), Carbon::create($a, 12, 31)];
                $texto = 'Año '.$a;
                break;
            case 'rango':
                $desde = ($fecha('desde', 'Y-m-d') ?? $inicio)->copy()->startOfDay();
                $hasta = ($fecha('hasta', 'Y-m-d') ?? $hoy)->copy()->startOfDay();
                if ($hasta->lt($desde)) {
                    [$desde, $hasta] = [$hasta, $desde];
                }
                $texto = null;
                break;
            default:
                $m = ($fecha('mes', 'Y-m') ?? $hoy)->copy()->startOfMonth();
                [$desde, $hasta] = [$m, $m->copy()->endOfMonth()->startOfDay()];
                $texto = ucfirst(self::MESES[$m->month]).' de '.$m->year;
        }

        // Nunca antes del formulario.
        if ($desde->lt($inicio)) {
            $desde = $inicio->copy();
            // Un día o mes anterior al formulario: el texto debe decir lo que de verdad sale.
            $texto = $modo === 'anio' ? $texto : null;
        }
        if ($hasta->lt($desde)) {
            $hasta = $desde->copy();
        }
        $parte = (string) $request->query('parte', '');

        return [
            'modo'  => $modo,
            'texto' => $texto ?? EstadisticasTurnos::textoPeriodo($desde, $hasta),
            'desde' => $desde->toDateString(),
            'hasta' => $hasta->toDateString(),
            'sede'  => '',
            'sedes' => array_values(array_intersect(Recepcion::TODAS_LAS_SEDES, (array) $request->query('sedes', []))),
            'parte' => array_key_exists($parte, AtencionTramite::PARTES) ? $parte : '',
        ];
    }

    public static function armar(array $f, ?string $por = null): array
    {
        $d = EstadisticasAtencion::armar($f, $por);
        $d['titulo'] = 'Satisfacción con la atención del trámite';
        $d['periodo'] = $f['texto'];
        $d['filtrosTexto'] = $d['sedesTexto'].' · '.($f['parte'] ? 'contestó la '.mb_strtolower(AtencionTramite::PARTES[$f['parte']]) : 'ambas partes')
            .' · del '.Carbon::parse($f['desde'])->format('d/m/Y').' al '.Carbon::parse($f['hasta'])->format('d/m/Y');
        $d['archivo'] = 'reporte_'.$d['archivo'].($f['parte'] ? '_'.$f['parte'] : '');
        $d['serie'] = self::serie($d['porDia'] ?? [], $f);
        $d['graficas'] = ($d['total'] ?? 0) > 0 ? self::graficas($d) : [];

        return $d;
    }

    /** Respuestas e índices por día (hasta 62 días) o por mes. */
    private static function serie(array $porDia, array $f): array
    {
        $desde = Carbon::parse($f['desde']);
        $hasta = Carbon::parse($f['hasta']);
        $porMes = $desde->diffInDays($hasta) > 62;
        $grupos = [];
        for ($c = $desde->copy(); $c->lte($hasta); $porMes ? $c->addMonthNoOverflow()->startOfMonth() : $c->addDay()) {
            $k = $porMes ? $c->format('Y-m') : $c->toDateString();
            $grupos[$k] = [
                'etiqueta' => $porMes ? ucfirst(self::MESES[$c->month]).' '.$c->year : $c->format('d/m/Y'),
                'corta'    => $porMes ? mb_substr(self::MESES[$c->month], 0, 3).' '.$c->format('y') : $c->format('d/m'),
                'n' => 0, 'suma' => 0, 'pts' => 0, 'buena' => 0, 'regular' => 0, 'mala' => 0,
            ];
        }
        foreach ($porDia as $dia => $v) {
            $k = $porMes ? substr($dia, 0, 7) : $dia;
            if (! isset($grupos[$k])) {
                continue;
            }
            $grupos[$k]['n'] += $v['n'];
            $grupos[$k]['suma'] += $v['suma'][0];
            $grupos[$k]['pts'] += $v['suma'][1];
            foreach (['buena', 'regular', 'mala'] as $e) {
                $grupos[$k][$e] += $v['p4'][$e];
            }
        }
        foreach ($grupos as &$g) {
            $g['indice'] = $g['pts'] ? (int) round($g['suma'] / $g['pts']) : null;
            $n4 = $g['buena'] + $g['regular'] + $g['mala'];
            $g['conciliador'] = $n4 ? (int) round(($g['buena'] * 100 + $g['regular'] * 50) / $n4) : null;
        }
        unset($g);

        return ['texto' => $porMes ? 'Por mes' : 'Por día', 'unidad' => $porMes ? 'Mes' : 'Día', 'filas' => array_values($grupos)];
    }

    private static function graficas(array $d): array
    {
        $g = [];
        $etapas = array_values($d['etapas']);
        $g['etapas'] = GraficaSvg::barras(array_map(fn ($n) => self::ETAPAS_TEXTO[$n] ?? $n, array_column($etapas, 'nombre')), [
            ['nombre' => 'Buena', 'color' => self::VERDE, 'valores' => array_column($etapas, 'buena')],
            ['nombre' => 'Regular', 'color' => self::ORO, 'valores' => array_column($etapas, 'regular')],
            ['nombre' => 'Mala', 'color' => self::ROJO, 'valores' => array_column($etapas, 'mala')],
        ], ['ancho' => 640, 'alto' => 300]);

        $filas = $d['serie']['filas'];
        $muchas = count($filas) > 16;
        $g['serie'] = GraficaSvg::barras(array_column($filas, 'corta'), [
            ['nombre' => 'Formularios contestados', 'color' => '#496163', 'valores' => array_column($filas, 'n')],
        ], ['ancho' => 1000, 'alto' => 250, 'rotar' => $muchas, 'leyenda' => false, 'valor' => count($filas) > 24 ? null : fn ($v) => $v ? number_format($v) : '', 'etiquetas_chicas' => true]);
        $conIndice = array_values(array_filter($filas, fn ($f) => $f['indice'] !== null));
        if (count($conIndice) > 1) {
            $g['tendencia'] = GraficaSvg::lineas(array_column($conIndice, 'corta'), [
                ['nombre' => 'Calificación general', 'color' => '#496163', 'valores' => array_column($conIndice, 'indice')],
                ['nombre' => 'Audiencia con el conciliador', 'color' => self::ORO, 'valores' => array_map(fn ($f) => $f['conciliador'] ?? 0, $conIndice)],
            ], ['ancho' => 1000, 'alto' => 250, 'max' => 100, 'rotar' => count($conIndice) > 16, 'punto' => count($conIndice) > 31 ? 3 : 5, 'grosor' => 2.5, 'valor' => count($conIndice) > 16 ? null : fn ($v) => (string) (int) $v, 'etiquetas_chicas' => true]);
        }

        if (count($d['porSede']) > 0) {
            $s = $d['porSede'];
            $g['sedes'] = GraficaSvg::barras(array_column($s, 'etiqueta'), [
                ['nombre' => 'Recepción en la sede', 'color' => '#8FA7A5', 'valores' => array_map(fn ($r) => $r['recepcion'] ?? 0, $s)],
                ['nombre' => 'Registro de la solicitud', 'color' => '#496163', 'valores' => array_map(fn ($r) => $r['captura'] ?? 0, $s)],
                ['nombre' => 'Audiencia con el conciliador', 'color' => self::ORO, 'valores' => array_map(fn ($r) => $r['conciliador'] ?? 0, $s)],
            ], ['ancho' => 1000, 'alto' => 260, 'max' => 100, 'valor' => fn ($v) => $v ? (string) (int) $v : '', 'etiquetas_chicas' => true, 'tam_valor' => 10]);
        }

        $rk = $d['ranking']['todos'];
        if ($rk) {
            $mej = array_column($d['ranking']['mejores'], 'nombre');
            $ate = array_column($d['ranking']['atencion'], 'nombre');
            $g['ranking'] = GraficaSvg::barras(array_map(fn ($c) => self::corto($c['nombre']), $rk), [
                ['nombre' => 'Puntaje', 'color' => self::GRIS, 'valores' => array_column($rk, 'puntaje')],
            ], ['ancho' => 1000, 'alto' => 210, 'max' => 100, 'leyenda' => false, 'rotar' => count($rk) > 8, 'etiquetas_chicas' => true,
                'valor' => fn ($v) => (string) (int) $v,
                'colores_barra' => array_map(fn ($c) => in_array($c['nombre'], $mej, true) ? self::VERDE : (in_array($c['nombre'], $ate, true) ? self::ROJO : self::GRIS), $rk)]);
        }

        $fav = $d['imparcialidad']['favorece'];
        if (array_sum($fav)) {
            $g['imparcialidad'] = GraficaSvg::pastel(array_values(array_filter([
                ['nombre' => 'Fue imparcial', 'valor' => $fav['equilibrado'], 'color' => self::VERDE],
                ['nombre' => 'Favoreció al trabajador', 'valor' => $fav['trabajador'], 'color' => self::ORO],
                ['nombre' => 'Favoreció al empleador', 'valor' => $fav['empleador'], 'color' => self::ROJO],
            ], fn ($p) => $p['valor'] > 0)), ['centro' => number_format(array_sum($fav)), 'centro_sub' => 'opiniones', 'alto' => 220]);
        }
        $der = $d['derechos'];
        if ($der['n']) {
            $colores = ['si' => self::VERDE, 'no' => self::ROJO];
            $g['derechos'] = GraficaSvg::pastel(array_values(array_filter(array_map(fn ($o) => [
                'nombre' => $o['texto'], 'valor' => $o['n'], 'color' => $colores[$o['valor']] ?? self::GRIS,
            ], $der['opciones']), fn ($p) => $p['valor'] > 0)), ['centro' => number_format($der['n']), 'centro_sub' => 'respuestas', 'alto' => 220]);
        }
        if ($d['convenios']) {
            $g['presion'] = GraficaSvg::pastel(array_values(array_filter([
                ['nombre' => 'Sin presión', 'valor' => $d['convenios'] - $d['presion'], 'color' => self::VERDE],
                ['nombre' => 'Sintió presión', 'valor' => $d['presion'], 'color' => self::ROJO],
            ], fn ($p) => $p['valor'] > 0)), ['centro' => number_format($d['convenios']), 'centro_sub' => 'convenios', 'alto' => 220]);
        }

        return $g;
    }

    /** "Ana María López Pérez" → "Ana M. López" (para las etiquetas de la gráfica). */
    public static function corto(string $nombre): string
    {
        $p = preg_split('/\s+/', trim($nombre));
        if (count($p) <= 2) {
            return $nombre;
        }

        return count($p) >= 4 ? $p[0].' '.mb_substr($p[1], 0, 1).'. '.$p[2] : $p[0].' '.$p[1];
    }

    /** Texto para el nombre del archivo y las etiquetas. */
    public static function slug(string $t): string
    {
        return Str::slug($t, '_');
    }
}
