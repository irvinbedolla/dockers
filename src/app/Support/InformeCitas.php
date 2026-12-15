<?php

namespace App\Support;

use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Presentación de PowerPoint del informe de citas: desde que empezaron las
 * citas en línea (o el periodo elegido), con demanda, promedios, de dónde
 * vienen, quiénes son, quién atendió, puntualidad, casos de excepción,
 * satisfacción, proyección del año siguiente y propuestas.
 *
 * Datos: EstadisticasTurnos, EstadisticasTurnosDetalle, ReporteExcepcion y
 * ReporteAtencion (las mismas cifras de las pantallas). Dibujo: Pptx.
 */
class InformeCitas
{
    // Colores institucionales.
    private const OSCURO = '2E3C3D';
    private const VERDE = '496163';
    private const VERDE_OSC = '354647';
    private const VERDE_CLARO = '8FA7A5';
    private const ORO = 'CEA845';
    private const FONDO = 'F4F7F7';
    private const ROJO = 'B35A47';
    private const OK = '3F8F5E';
    private const GRIS = 'A9B6B6';
    private const TENUE = '6B7A7B';

    private Pptx $p;
    private int $pagina = 0;
    private array $d = [];

    /** Filtros: los de /estadisticas/turnos; sin fechas, desde la primera cita en línea hasta hoy. */
    public static function filtros(Request $request): array
    {
        $q = $request->query();
        $q['desde'] ??= EstadisticasTurnosDetalle::inicioLinea();
        $q['hasta'] ??= now()->toDateString();
        $q['agrupar'] = 'semana';

        return EstadisticasTurnos::filtros(Request::create('/', 'GET', $q));
    }

    /** Arma la presentación y regresa la ruta del archivo temporal. */
    public static function generar(array $f, ?string $por = null): array
    {
        $i = new self();

        return $i->armar($f, $por);
    }

    private function armar(array $f, ?string $por): array
    {
        $desde = Carbon::parse($f['desde']);
        $hasta = Carbon::parse($f['hasta']);
        $et = EstadisticasTurnos::armar($f + ['agrupar' => 'semana'], $por);
        $mensual = EstadisticasTurnos::armar(array_merge($f, ['agrupar' => 'mes']), $por);
        $det = EstadisticasTurnosDetalle::armar($f);
        $exc = rescue(fn () => ReporteExcepcion::armar(ReporteExcepcion::filtros(Request::create('/', 'GET', ['desde' => $f['desde'], 'hasta' => $f['hasta'], 'sede' => $f['sede'] ?: null]))), null, false);
        $aten = rescue(function () use ($f) {
            $r = ReporteAtencion::armar(ReporteAtencion::filtros(Request::create('/', 'GET', array_filter(['modo' => 'rango', 'desde' => $f['desde'], 'hasta' => $f['hasta'], 'sedes' => $f['sede'] ? [$f['sede']] : null]))));

            return ($r['total'] ?? 0) > 0 ? $r : null;
        }, null, false);

        $this->d = ['f' => $f, 'et' => $et, 'mes' => $mensual, 'det' => $det, 'exc' => $exc, 'aten' => $aten,
            'periodo' => EstadisticasTurnos::textoPeriodo($desde, $hasta), 'sede' => $f['sede'] ?: 'Todas las sedes', 'por' => $por];
        $this->p = new Pptx(resource_path('pptx/base.pptx'));

        $this->portada();
        $this->resumen();
        $this->hallazgos();
        $this->separador('01', 'Demanda', '¿Cuántas citas hay y cuándo llegan?');
        $this->evolucion();
        $this->promedios();
        $this->diasHoras();
        $this->anticipacion();
        $this->separador('02', 'Quiénes y de dónde', 'Sedes, municipios, género, edad y trámites');
        $this->sedes();
        $this->municipios();
        $this->generoEdad();
        $this->tramitesGrupos();
        $this->separador('03', 'La atención', 'En línea contra ventanilla, puntualidad, quién atendió y cuánto tardó');
        $this->origenes();
        $this->puntualidad();
        $this->quienAtendio();
        $this->tiempos();
        $this->separador('04', 'Casos de excepción', 'Art. 685 Ter de la Ley Federal del Trabajo');
        $this->excepcion();
        if ($aten) {
            $this->separador('05', 'Satisfacción', 'Lo que contestan las partes en el formulario de atención');
            $this->satisfaccion();
        }
        $this->separador($aten ? '06' : '05', 'Lo que viene', 'Proyección de citas y propuestas');
        $this->proyeccion();
        $this->propuestas();
        $this->metodologia();
        $this->cierre();

        $archivo = 'informe_citas_'.$f['desde'].'_al_'.$f['hasta'].($f['sede'] ? '_'.Str::slug($f['sede'], '_') : '').'.pptx';
        $tmp = tempnam(sys_get_temp_dir(), 'informe');
        $ruta = $tmp.'.pptx';
        @unlink($tmp);
        $this->p->guardar($ruta);

        return [$ruta, $archivo];
    }

    // ---------------------------------------------------------------- diapositivas

    private function portada(): void
    {
        $p = $this->p;
        $s = $p->diapositiva('FFFFFF');
        $p->rect($s, 0, 0, 0.28, Pptx::ALTO, self::VERDE_OSC);
        $p->rect($s, 0.28, 0, 0.08, Pptx::ALTO, self::ORO);
        $p->imagen($s, public_path('assets/images/Baner.png'), 0.9, 0.7, 3.9);
        $p->imagen($s, public_path('assets/images/logo-ccl.png'), 11.2, 0.55, 1.45);
        $p->texto($s, 0.9, 2.55, 10.5, 1.0, 'Informe de citas y atención', ['s' => 44, 'b' => true, 'c' => self::OSCURO]);
        $p->texto($s, 0.9, 3.55, 10.5, 0.6, $this->d['periodo'].' · '.$this->d['sede'], ['s' => 20, 'c' => self::VERDE]);
        $p->rect($s, 0.95, 4.35, 1.4, 0.07, self::ORO);
        $p->texto($s, 0.9, 4.6, 10.5, 1.0, 'Citas en línea y turnos de ventanilla: demanda, de dónde vienen, quién atendió, puntualidad, casos de excepción, satisfacción y proyección '.$this->d['det']['proyeccion']['anio'].'.', ['s' => 15, 'c' => self::TENUE]);
        $p->rect($s, 0.36, 6.55, Pptx::ANCHO - 0.36, 0.95, self::VERDE_OSC);
        $p->texto($s, 0.9, 6.62, 8.5, 0.8, [['t' => 'Centro de Conciliación Laboral del Estado de Michoacán', 'b' => true, 'c' => 'FFFFFF', 's' => 14], ['t' => 'SICONCILIO · Sistema Integral para la Conciliación', 'c' => 'C9D3D3', 's' => 11]], ['vertical' => 'ctr']);
        $p->texto($s, 8.9, 6.62, 4.0, 0.8, 'Generado el '.now()->format('d/m/Y H:i').($this->d['por'] ? "\n".'por '.$this->d['por'] : ''), ['s' => 10, 'c' => 'C9D3D3', 'alinear' => 'r', 'vertical' => 'ctr']);
    }

    private function resumen(): void
    {
        $g = $this->d['et']['general'];
        $det = $this->d['det'];
        $pr = $det['promedios'];
        $s = $this->hoja('Resumen', 'Las cifras del periodo en una mirada');
        $tarjetas = [
            [number_format($g['citas']), 'Citas registradas', number_format($g['linea']).' en línea · '.number_format($g['ventanilla']).' en ventanilla', self::VERDE],
            [number_format($g['atendidas']), 'Personas atendidas', $this->pct($g['pctAtendidas']).' de las citas que ya pasaron', self::OK],
            [number_format($g['noAcudieron']), 'No acudieron', $this->pct($g['pctNoAcudieron']).' de las citas que ya pasaron', self::ROJO],
            [$this->pct($g['citas'] ? $g['linea'] * 100 / $g['citas'] : null), 'Se agendan en línea', 'el resto, en ventanilla', self::ORO],
            [$this->num($pr['porDia']), 'Citas por día hábil', 'promedio del periodo', self::VERDE],
            [$this->num($pr['porSemana']), 'Citas por semana', 'promedio del periodo', self::VERDE],
            [number_format((int) $pr['porMes']), 'Citas por mes', 'promedio del periodo', self::VERDE],
            [number_format($det['excepcion']['total']), 'Casos de excepción', $this->pct($det['excepcion']['pct']).' de las citas', self::ORO],
        ];
        foreach ($tarjetas as $i => $t) {
            $this->tarjeta($s, 0.6 + ($i % 4) * 3.1, 1.55 + intdiv($i, 4) * 2.15, 2.9, 1.95, ...$t);
        }
        $a = $pr['anio'];
        $this->p->texto($s, 0.6, 6.0, 12.2, 0.5, [[['t' => 'En lo que va de '.$a['anio'].': ', 'b' => true], ['t' => number_format($a['citas']).' citas · '.$this->num($a['porDia']).' por día hábil · '.$this->num($a['porSemana']).' por semana · '.number_format($a['porMes']).' por mes'.($a['desde'] !== $a['anio'].'-01-01' ? ' (desde el '.Carbon::parse($a['desde'])->format('d/m/Y').')' : '')]]], ['s' => 13, 'c' => self::OSCURO]);
    }

    private function hallazgos(): void
    {
        $s = $this->hoja('Lo más importante', 'Hallazgos del periodo');
        $lista = $this->listaHallazgos();
        foreach (array_slice($lista, 0, 6) as $i => [$titulo, $texto]) {
            $x = 0.6 + ($i % 2) * 6.2;
            $y = 1.5 + intdiv($i, 2) * 1.62;
            $this->p->rect($s, $x, $y, 5.95, 1.45, self::FONDO, ['redondo' => 6000]);
            $this->p->rect($s, $x, $y, 0.09, 1.45, $i < 2 ? self::ORO : self::VERDE);
            $this->p->texto($s, $x + 0.3, $y + 0.12, 5.5, 1.25, [['t' => $titulo, 'b' => true, 's' => 15, 'c' => self::OSCURO], ['t' => $texto, 's' => 12, 'c' => self::TENUE, 'espacio' => 3]], ['vertical' => 'ctr']);
        }
    }

    private function evolucion(): void
    {
        $serie = $this->d['et']['serie'];
        $s = $this->hoja('Citas por semana', 'Cómo se movió la demanda desde '.mb_strtolower($this->d['periodo']));
        $cats = array_map(fn ($p) => $p['corta'], $serie);
        $this->p->grafica($s, 'colApilada', 0.5, 1.4, 9.0, 5.1, $cats, [
            ['nombre' => 'Atendidas', 'valores' => array_column($serie, 'atendidas'), 'color' => self::OK],
            ['nombre' => 'No acudieron', 'valores' => array_column($serie, 'noAcudieron'), 'color' => self::ROJO],
            ['nombre' => 'Sin cerrar', 'valores' => array_column($serie, 'sinCerrar'), 'color' => self::ORO],
            ['nombre' => 'Por atender', 'valores' => array_column($serie, 'porVenir'), 'color' => self::GRIS],
        ], ['etiquetas' => count($serie) <= 10, 's' => 9, 'separacion' => 45]);
        $conCitas = array_filter($serie, fn ($p) => $p['citas'] > 0);
        $max = $conCitas ? array_reduce($conCitas, fn ($a, $b) => $a === null || $b['citas'] > $a['citas'] ? $b : $a) : null;
        $min = $conCitas ? array_reduce($conCitas, fn ($a, $b) => $a === null || $b['citas'] < $a['citas'] ? $b : $a) : null;
        $this->lateral($s, [
            ['Semana más alta', $max ? number_format($max['citas']).' citas' : '—', $max['etiqueta'] ?? ''],
            ['Semana más baja', $min ? number_format($min['citas']).' citas' : '—', $min['etiqueta'] ?? ''],
            ['Promedio semanal', $this->num($this->d['det']['promedios']['porSemana']).' citas', 'del periodo'],
        ]);
    }

    private function promedios(): void
    {
        $pr = $this->d['det']['promedios'];
        $a = $pr['anio'];
        $s = $this->hoja('Promedios', 'Cuántas citas hay, en promedio, por día, semana, mes y en el año');
        $cifras = [
            [$this->num($pr['porDia']), 'por día hábil', $pr['diasHabiles'].' días hábiles en el periodo'],
            [$this->num($pr['porSemana']), 'por semana', 'promedio del periodo'],
            [number_format((int) $pr['porMes']), 'por mes', 'promedio del periodo'],
            [number_format($a['citas']), 'en '.$a['anio'], 'en lo que va del año'],
        ];
        foreach ($cifras as $i => [$v, $t, $sub]) {
            $x = 0.6 + $i * 3.1;
            $this->p->rect($s, $x, 1.45, 2.9, 1.5, $i === 3 ? self::VERDE_OSC : self::FONDO, ['redondo' => 6000]);
            $this->p->texto($s, $x + 0.2, 1.5, 2.5, 1.4, [['t' => $v, 's' => 34, 'b' => true, 'c' => $i === 3 ? 'FFFFFF' : self::VERDE], ['t' => $t, 's' => 14, 'b' => true, 'c' => $i === 3 ? self::ORO : self::OSCURO], ['t' => $sub, 's' => 10, 'c' => $i === 3 ? 'C9D3D3' : self::TENUE]], ['vertical' => 'ctr']);
        }
        $meses = array_values(array_filter($this->d['mes']['serie'], fn ($p) => $p['citas'] > 0 || $p['desde'] <= now()->toDateString()));
        $this->p->texto($s, 0.6, 3.2, 12, 0.4, 'Citas por mes', ['s' => 14, 'b' => true, 'c' => self::OSCURO]);
        $this->p->grafica($s, 'col', 0.5, 3.55, 12.3, 3.0, array_map(fn ($p) => $p['corta'], $meses), [
            ['nombre' => 'En línea', 'valores' => array_column($meses, 'linea'), 'color' => self::ORO],
            ['nombre' => 'Ventanilla', 'valores' => array_column($meses, 'ventanilla'), 'color' => self::VERDE],
        ], ['s' => 10, 'separacion' => 70]);
    }

    private function diasHoras(): void
    {
        $det = $this->d['det'];
        $s = $this->hoja('¿Qué días y a qué hora?', 'Promedio de citas por día de la semana y citas por hora');
        $dias = $det['dias'];
        $horas = $det['horas'];
        $this->p->texto($s, 0.6, 1.35, 6, 0.4, 'Citas en promedio por día de la semana', ['s' => 13, 'b' => true]);
        $topDia = $dias ? array_reduce($dias, fn ($a, $b) => $a === null || $b['promedio'] > $a['promedio'] ? $b : $a) : null;
        $this->p->grafica($s, 'col', 0.5, 1.7, 6.1, 4.1, array_column($dias, 'etiqueta'), [
            ['nombre' => 'Promedio', 'valores' => array_column($dias, 'promedio'), 'color' => self::VERDE,
                'colores' => array_map(fn ($d) => $topDia && $d['etiqueta'] === $topDia['etiqueta'] ? self::ORO : self::VERDE, $dias)],
        ], ['formato' => '0.0', 's' => 10]);
        $this->p->texto($s, 6.95, 1.35, 6, 0.4, 'Citas por hora de la cita', ['s' => 13, 'b' => true]);
        $topHora = $horas ? array_reduce($horas, fn ($a, $b) => $a === null || $b['citas'] > $a['citas'] ? $b : $a) : null;
        $this->p->grafica($s, 'col', 6.85, 1.7, 6.0, 4.1, array_column($horas, 'etiqueta'), [
            ['nombre' => 'Citas', 'valores' => array_column($horas, 'citas'), 'color' => self::VERDE_CLARO,
                'colores' => array_map(fn ($h) => $topHora && $h['etiqueta'] === $topHora['etiqueta'] ? self::ORO : self::VERDE_CLARO, $horas)],
        ], ['s' => 10]);
        $tot = array_sum(array_column($horas, 'citas'));
        $this->nota($s, 6.0, [
            [['t' => 'Día más cargado: ', 'b' => true], ['t' => $topDia ? $topDia['etiqueta'].', con '.$this->num($topDia['promedio']).' citas en promedio.' : '—']],
            [['t' => 'Hora pico: ', 'b' => true], ['t' => $topHora ? $topHora['etiqueta'].', con '.$this->pct($tot ? $topHora['citas'] * 100 / $tot : null).' de las citas del día.' : '—']],
        ]);
    }

    private function anticipacion(): void
    {
        $det = $this->d['det'];
        $a = $det['anticipacion'];
        $s = $this->hoja('¿Con cuánta anticipación agendan?', 'Días entre que se registra la cita y el día de la cita');
        $this->p->grafica($s, 'colApilada', 0.5, 1.4, 8.4, 5.1, array_column($a, 'etiqueta'), [
            ['nombre' => 'En línea', 'valores' => array_column($a, 'linea'), 'color' => self::ORO],
            ['nombre' => 'Ventanilla', 'valores' => array_column($a, 'ventanilla'), 'color' => self::VERDE],
        ], ['s' => 10, 'separacion' => 50]);
        $mismoDia = $a[0]['pct'] ?? null;
        $linea = array_sum(array_column($a, 'linea'));
        $lineaRapida = ($a[0]['linea'] ?? 0) + ($a[1]['linea'] ?? 0);
        $this->lateral($s, [
            ['El mismo día', $this->pct($mismoDia), 'de todas las citas'],
            ['En línea, con 0 o 1 día', $this->pct($linea ? $lineaRapida * 100 / $linea : null), 'de anticipación'],
            ['Más de una semana', $this->pct(($a[4]['pct'] ?? 0) + ($a[5]['pct'] ?? 0)), 'de anticipación'],
        ]);
    }

    private function sedes(): void
    {
        $filas = array_values(array_filter($this->d['et']['porSede'], fn ($r) => empty($r['esTotal'])));
        usort($filas, fn ($a, $b) => $b['citas'] <=> $a['citas']);
        $tarde = collect($this->d['det']['tardeSede'])->keyBy('etiqueta');
        $s = $this->hoja('Por sede', 'Citas, atención e inasistencia de cada sede');
        $this->p->grafica($s, 'barra', 0.5, 1.4, 5.6, 5.1, array_column($filas, 'etiqueta'), [
            ['nombre' => 'Citas', 'valores' => array_column($filas, 'citas'), 'color' => self::VERDE],
        ], ['s' => 11, 'formato' => '#,##0']);
        $total = max(1, array_sum(array_column($filas, 'citas')));
        $t = [['Sede', 'Citas', '% del total', 'Atendidas', 'No acudieron', 'Llegaron tarde']];
        foreach ($filas as $r) {
            $t[] = [['t' => $r['etiqueta'], 'b' => true], number_format($r['citas']), $this->pct($r['citas'] * 100 / $total), number_format($r['atendidas']),
                ['t' => $this->pct($r['pctNoAcudieron']), 'c' => ($r['pctNoAcudieron'] ?? 0) >= 15 ? self::ROJO : self::OSCURO, 'b' => ($r['pctNoAcudieron'] ?? 0) >= 15],
                $this->pct($tarde[$r['etiqueta']]['pct'] ?? null)];
        }
        $this->p->tabla($s, 6.4, 1.5, 6.4, $t, ['anchos' => [2.2, 1, 1.1, 1.1, 1.2, 1.2], 's' => 11, 'alto' => 0.42, 'cebra' => self::FONDO]);
    }

    private function municipios(): void
    {
        $det = $this->d['det'];
        $m = array_slice($det['municipios'], 0, 10);
        $s = $this->hoja('¿De dónde vienen?', 'Municipio de la fuente de empleo (o de la persona a citar)');
        if (! $m) {
            $this->vacio($s, 'Todavía no hay citas con municipio en este periodo.');

            return;
        }
        $this->p->grafica($s, 'barra', 0.5, 1.4, 7.3, 5.2, array_column($m, 'etiqueta'), [
            ['nombre' => 'Citas', 'valores' => array_column($m, 'citas'), 'color' => self::VERDE,
                'colores' => array_map(fn ($i) => $i < 3 ? self::ORO : self::VERDE, array_keys($m))],
        ], ['s' => 11, 'formato' => '#,##0']);
        $top3 = array_sum(array_column(array_slice($det['municipios'], 0, 3), 'citas'));
        $conMun = $det['total'] - $det['sinMunicipio'];
        $this->lateral($s, [
            ['Municipio más atendido', $m[0]['etiqueta'], $this->pct($m[0]['pct']).' de las citas · sede '.$m[0]['sede']],
            ['Los 3 primeros', $this->pct($conMun ? $top3 * 100 / $conMun : null), 'de las citas con municipio'],
            ['Municipios distintos', number_format($det['municipiosTotal']), $det['sinMunicipio'] ? number_format($det['sinMunicipio']).' citas sin municipio' : 'todas con municipio'],
        ], 8.2);
    }

    private function generoEdad(): void
    {
        $det = $this->d['det'];
        $s = $this->hoja('Género y edad', 'Personas que agendaron (cuando la cita pide estos datos)');
        $sexos = array_values(array_filter($det['sexos'], fn ($x) => $x['clave'] !== 'ND'));
        $colores = ['H' => self::VERDE, 'M' => self::ORO, 'NB' => self::VERDE_CLARO];
        $this->p->texto($s, 0.6, 1.35, 5, 0.4, 'Por género', ['s' => 13, 'b' => true]);
        if ($sexos) {
            $this->p->grafica($s, 'dona', 0.4, 1.7, 5.2, 3.9, array_column($sexos, 'etiqueta'), [
                ['nombre' => 'Citas', 'valores' => array_column($sexos, 'citas'), 'colores' => array_map(fn ($x) => $colores[$x['clave']], $sexos)],
            ], ['s' => 12, 'leyenda' => 'b']);
        }
        $edades = array_values(array_filter($det['edades'], fn ($x) => $x['etiqueta'] !== 'Sin dato'));
        $this->p->texto($s, 6.1, 1.35, 6, 0.4, 'Por edad', ['s' => 13, 'b' => true]);
        if ($edades) {
            $top = array_reduce($edades, fn ($a, $b) => $a === null || $b['citas'] > $a['citas'] ? $b : $a);
            $this->p->grafica($s, 'col', 6.0, 1.7, 6.9, 3.9, array_column($edades, 'etiqueta'), [
                ['nombre' => 'Citas', 'valores' => array_column($edades, 'citas'), 'color' => self::VERDE_CLARO,
                    'colores' => array_map(fn ($x) => $x['etiqueta'] === $top['etiqueta'] ? self::ORO : self::VERDE_CLARO, $edades)],
            ], ['s' => 11, 'formato' => '#,##0']);
        }
        $lin = [];
        foreach ($sexos as $x) {
            $lin[] = $x['etiqueta'].': '.$this->pct($x['pct']).' (no acudió el '.$this->pct($x['pctNo']).')';
        }
        $this->nota($s, 5.85, [
            [['t' => 'Género: ', 'b' => true], ['t' => $lin ? implode(' · ', $lin) : 'sin datos']],
            [['t' => 'Edad más frecuente: ', 'b' => true], ['t' => isset($top) ? $top['etiqueta'].' años ('.$this->pct($top['pct']).')' : '—']],
        ]);
    }

    private function tramitesGrupos(): void
    {
        $det = $this->d['det'];
        $s = $this->hoja('Trámites y grupos prioritarios', '¿A qué vienen? ¿Pertenecen a algún grupo de atención prioritaria?');
        $t = $det['tramites'];
        $colores = ['Solicitud' => self::VERDE, 'Ratificación' => self::ORO, 'Asesoría' => self::VERDE_CLARO, 'Cumplimiento' => self::ROJO];
        $this->p->texto($s, 0.6, 1.35, 6, 0.4, 'Citas por trámite', ['s' => 13, 'b' => true]);
        $this->p->grafica($s, 'colApilada', 0.5, 1.7, 6.2, 4.3, array_column($t, 'etiqueta'), [
            ['nombre' => 'En línea', 'valores' => array_column($t, 'linea'), 'color' => self::ORO],
            ['nombre' => 'Ventanilla', 'valores' => array_column($t, 'ventanilla'), 'color' => self::VERDE],
        ], ['s' => 11, 'separacion' => 60]);
        $g = array_slice($det['grupos'], 0, 6);
        $this->p->texto($s, 7.0, 1.35, 6, 0.4, 'Grupos de atención prioritaria', ['s' => 13, 'b' => true]);
        if ($g) {
            $this->p->grafica($s, 'barra', 6.9, 1.7, 6.0, 3.2, array_column($g, 'etiqueta'), [
                ['nombre' => 'Citas', 'valores' => array_column($g, 'citas'), 'color' => self::VERDE_CLARO],
            ], ['s' => 11]);
        } else {
            $this->p->texto($s, 7.0, 2.0, 5.8, 0.6, 'Nadie indicó pertenecer a un grupo prioritario.', ['s' => 13, 'c' => self::TENUE]);
        }
        $conGrupo = array_sum(array_column($det['grupos'], 'citas'));
        $this->p->texto($s, 7.0, 5.0, 5.8, 1.0, [[['t' => $this->pct($det['total'] ? $conGrupo * 100 / $det['total'] : null), 'b' => true, 's' => 24, 'c' => self::ORO], ['t' => '  de las personas pertenece a un grupo prioritario', 's' => 13]]], ['vertical' => 'ctr']);
        $top = $t[0] ?? null;
        $this->nota($s, 6.2, [[['t' => 'Trámite más pedido: ', 'b' => true], ['t' => $top ? $top['etiqueta'].' ('.$this->pct($det['total'] ? $top['citas'] * 100 / $det['total'] : null).' de las citas).' : '—']]]);
    }

    private function origenes(): void
    {
        $det = $this->d['det'];
        $o = $det['origenes'];
        $s = $this->hoja('En línea contra ventanilla', '¿Quién cumple más con su cita?');
        if ($o) {
            $this->p->grafica($s, 'dona', 0.4, 1.4, 4.8, 4.4, array_column($o, 'etiqueta'), [
                ['nombre' => 'Citas', 'valores' => array_column($o, 'citas'), 'colores' => array_map(fn ($x) => $x['clave'] === 'linea' ? self::ORO : self::VERDE, $o)],
            ], ['s' => 12, 'leyenda' => 'b']);
        }
        $t = [['', 'Citas', 'Atendidas', 'No acudieron', 'Llegaron tarde']];
        foreach ($o as $x) {
            $t[] = [['t' => $x['etiqueta'], 'b' => true], number_format($x['citas']), number_format($x['atendidas']),
                ['t' => $this->pct($x['pctNo']), 'b' => true, 'c' => ($x['pctNo'] ?? 0) >= 15 ? self::ROJO : self::OSCURO],
                $this->pct($x['atendidas'] ? $x['tarde'] * 100 / $x['atendidas'] : null)];
        }
        $this->p->tabla($s, 5.6, 1.6, 7.2, $t, ['anchos' => [1.8, 1.2, 1.3, 1.4, 1.5], 's' => 13, 'alto' => 0.55, 'cebra' => self::FONDO]);
        $l = collect($o)->firstWhere('clave', 'linea');
        $v = collect($o)->firstWhere('clave', 'ventanilla');
        if ($l && $v && $l['pctNo'] !== null && $v['pctNo'] !== null) {
            $dif = $l['pctNo'] - $v['pctNo'];
            $txt = $dif > 1
                ? 'Quien agenda en línea falta más: '.$this->pct($l['pctNo']).' no acude, contra '.$this->pct($v['pctNo']).' en ventanilla. Es normal (en ventanilla la persona ya está ahí), pero un recordatorio antes de la cita puede bajar la inasistencia y liberar horarios.'
                : 'La inasistencia es parecida: '.$this->pct($l['pctNo']).' en línea y '.$this->pct($v['pctNo']).' en ventanilla.';
            $this->p->rect($s, 5.6, 3.6, 7.2, 1.7, self::FONDO, ['redondo' => 6000]);
            $this->p->texto($s, 5.85, 3.7, 6.8, 1.5, $txt, ['s' => 13, 'vertical' => 'ctr']);
        }
    }

    private function puntualidad(): void
    {
        $det = $this->d['det'];
        $g = $this->d['et']['general'];
        $s = $this->hoja('Puntualidad e inasistencia', 'Cuántos no llegan y cuántos llegan tarde');
        $this->tarjeta($s, 0.6, 1.45, 2.9, 1.7, number_format($g['noAcudieron']), 'No acudieron', $this->pct($g['pctNoAcudieron']).' de las citas que pasaron', self::ROJO);
        $this->tarjeta($s, 0.6, 3.3, 2.9, 1.7, number_format($det['tarde']['total']), 'Llegaron tarde', $this->pct($det['tarde']['pct']).' de los atendidos', self::ORO);
        $this->tarjeta($s, 0.6, 5.15, 2.9, 1.4, number_format($g['sinCerrar']), 'Quedaron sin cerrar', 'nadie registró su atención', self::GRIS);
        $ts = $det['tardeSede'];
        $this->p->texto($s, 3.9, 1.35, 4.5, 0.4, 'Llegaron tarde, por sede (% de atendidos)', ['s' => 12, 'b' => true]);
        $this->p->grafica($s, 'barra', 3.8, 1.7, 4.6, 4.8, array_column($ts, 'etiqueta'), [
            ['nombre' => '% tarde', 'valores' => array_map(fn ($x) => $x['pct'] ?? 0, $ts), 'color' => self::ORO],
        ], ['s' => 10, 'formato' => '0.0"%"']);
        $sedes = array_values(array_filter($this->d['et']['porSede'], fn ($r) => empty($r['esTotal'])));
        $this->p->texto($s, 8.75, 1.35, 4.2, 0.4, 'No acudieron, por sede (%)', ['s' => 12, 'b' => true]);
        $this->p->grafica($s, 'barra', 8.65, 1.7, 4.3, 4.8, array_column($sedes, 'etiqueta'), [
            ['nombre' => '% no acudieron', 'valores' => array_map(fn ($x) => $x['pctNoAcudieron'] ?? 0, $sedes), 'color' => self::ROJO],
        ], ['s' => 10, 'formato' => '0.0"%"']);
    }

    private function quienAtendio(): void
    {
        $det = $this->d['det'];
        $a = array_slice($det['atendio'], 0, 10);
        $s = $this->hoja('¿Quién atendió más?', 'Personas que terminaron más atenciones en Mi módulo');
        if (! $a) {
            $this->vacio($s, 'Todavía no hay atenciones con nombre de quien atendió en este periodo.');

            return;
        }
        $this->p->grafica($s, 'barra', 0.5, 1.4, 6.0, 5.2, array_column($a, 'etiqueta'), [
            ['nombre' => 'Atendidas', 'valores' => array_column($a, 'atendidas'), 'color' => self::VERDE,
                'colores' => array_map(fn ($i) => $i === 0 ? self::ORO : self::VERDE, array_keys($a))],
        ], ['s' => 10, 'formato' => '#,##0']);
        $t = [['Persona', 'Atendidas', 'Min. prom.', 'Trámite', 'Sede']];
        foreach (array_slice($a, 0, 8) as $x) {
            $t[] = [['t' => $x['etiqueta'], 'b' => true], number_format($x['atendidas']), $x['promedio'] ?? '—', $x['tramite'], $x['sede']];
        }
        $this->p->tabla($s, 6.8, 1.5, 6.1, $t, ['anchos' => [2.3, 1, 1, 1.2, 1.2], 's' => 10, 'alto' => 0.38, 'cebra' => self::FONDO]);
        $ag = array_slice($det['agendo'], 0, 3);
        $this->nota($s, 5.2, array_filter([
            [['t' => $a[0]['etiqueta'], 'b' => true], ['t' => ' atendió a '.number_format($a[0]['atendidas']).' personas ('.$this->pct($a[0]['pct']).' de todas).']],
            $ag ? [['t' => 'Quien más agendó en ventanilla: ', 'b' => true], ['t' => implode(' · ', array_map(fn ($x) => $x['etiqueta'].' ('.number_format($x['citas']).')', $ag))]] : null,
            $det['atendioSinNombre'] ? [['t' => number_format($det['atendioSinNombre']).' atenciones sin nombre de quien atendió', 'b' => true], ['t' => ' (anteriores a Mi módulo o cerradas sin registrar).']] : null,
        ]), 6.8, 6.1);
    }

    private function tiempos(): void
    {
        $et = $this->d['et'];
        $tipos = array_values(array_filter($et['porTipo'], fn ($r) => empty($r['esTotal']) && $r['promedio'] !== null));
        $s = $this->hoja('¿Cuánto dura la atención?', 'Minutos de "Atender" a "Terminar" en Mi módulo');
        $g = $et['general'];
        $this->tarjeta($s, 0.6, 1.45, 2.9, 1.7, $g['promedio'] !== null ? $g['promedio'].' min' : '—', 'Duración promedio', number_format($g['conTiempo']).' atenciones medidas', self::VERDE);
        $this->tarjeta($s, 0.6, 3.3, 2.9, 1.7, number_format($g['largas']), 'Atenciones largas', $et['umbral'].' min o más', self::ORO);
        $this->tarjeta($s, 0.6, 5.15, 2.9, 1.4, $g['maxMinutos'] ? $g['maxMinutos'].' min' : '—', 'La más larga', 'del periodo', self::GRIS);
        if ($tipos) {
            $this->p->texto($s, 3.9, 1.35, 9, 0.4, 'Minutos en promedio por trámite', ['s' => 12, 'b' => true]);
            $this->p->grafica($s, 'col', 3.8, 1.7, 9.1, 4.85, array_column($tipos, 'etiqueta'), [
                ['nombre' => 'Minutos', 'valores' => array_column($tipos, 'promedio'), 'color' => self::VERDE_CLARO],
            ], ['s' => 12, 'separacion' => 90]);
        } else {
            $this->p->texto($s, 3.9, 2.0, 9, 0.6, 'Todavía no hay atenciones con hora de inicio y fin.', ['s' => 14, 'c' => self::TENUE]);
        }
    }

    private function excepcion(): void
    {
        $x = $this->d['det']['excepcion'];
        $r = $this->d['exc']['resumen'] ?? null;
        $s = $this->hoja('Casos de excepción', 'Citas marcadas como caso de excepción y qué pasó con ellas');
        $this->tarjeta($s, 0.6, 1.45, 2.9, 1.55, number_format($x['total']), 'Citas de excepción', $this->pct($x['pct']).' de todas las citas', self::ORO);
        if ($r) {
            $this->tarjeta($s, 0.6, 3.15, 2.9, 1.55, number_format($r['atendidos']), 'Atendidos con formato', number_format($r['continua']).' siguen con la conciliación', self::VERDE);
            $this->tarjeta($s, 0.6, 4.85, 2.9, 1.55, number_format($r['canaliza']), 'Canalizados', 'a otra institución', self::ROJO);
        }
        $m = array_slice($x['motivos'], 0, 8);
        $this->p->texto($s, 3.9, 1.35, 4.8, 0.4, 'Por motivo', ['s' => 12, 'b' => true]);
        if ($m) {
            $this->p->grafica($s, 'barra', 3.8, 1.7, 5.0, 4.8, array_column($m, 'etiqueta'), [
                ['nombre' => 'Citas', 'valores' => array_column($m, 'citas'), 'color' => self::ORO],
            ], ['s' => 10]);
        } else {
            $this->p->texto($s, 3.9, 2.0, 4.8, 0.6, 'Sin casos de excepción en el periodo.', ['s' => 13, 'c' => self::TENUE]);
        }
        $sd = $x['sedes'];
        $this->p->texto($s, 9.1, 1.35, 3.8, 0.4, 'Por sede', ['s' => 12, 'b' => true]);
        if ($sd) {
            $this->p->grafica($s, 'dona', 9.0, 1.7, 3.95, 4.8, array_column($sd, 'etiqueta'), [
                ['nombre' => 'Citas', 'valores' => array_column($sd, 'citas'), 'colores' => array_slice([self::VERDE, self::ORO, self::VERDE_CLARO, self::ROJO, self::GRIS, self::VERDE_OSC], 0, count($sd))],
            ], ['s' => 10, 'leyenda' => 'b']);
        }
    }

    private function satisfaccion(): void
    {
        $a = $this->d['aten'];
        $s = $this->hoja('Satisfacción con la atención', $a['periodo'].' · '.number_format($a['total']).' formularios contestados');
        $etapas = array_values($a['etapas']);
        $this->tarjeta($s, 0.6, 1.45, 2.9, 1.55, (string) ($a['indice'] ?? '—'), 'Índice general', 'de 100 · recepción, captura y conciliador', $this->tono($a['indice']));
        $this->tarjeta($s, 0.6, 3.15, 2.9, 1.55, $this->pct($a['pctRespuesta']), 'Tasa de respuesta', 'de '.number_format($a['envios']).' correos', self::VERDE);
        $this->tarjeta($s, 0.6, 4.85, 2.9, 1.55, number_format($a['presion']), 'Sintieron presión', 'al firmar · '.$this->pct($a['pctPresion']).' de convenios', $a['presion'] ? self::ROJO : self::OK);
        $this->p->texto($s, 3.9, 1.35, 4.6, 0.4, 'Calificación por etapa', ['s' => 12, 'b' => true]);
        $this->p->grafica($s, 'colApilada', 3.8, 1.7, 4.7, 4.8, array_column($etapas, 'nombre'), [
            ['nombre' => 'Buena', 'valores' => array_column($etapas, 'buena'), 'color' => self::OK],
            ['nombre' => 'Regular', 'valores' => array_column($etapas, 'regular'), 'color' => self::ORO],
            ['nombre' => 'Mala', 'valores' => array_column($etapas, 'mala'), 'color' => self::ROJO],
        ], ['s' => 10, 'separacion' => 60]);
        $rk = $a['ranking'];
        $this->p->texto($s, 8.85, 1.35, 4.1, 0.4, 'Conciliadores mejor evaluados', ['s' => 12, 'b' => true, 'c' => self::OK]);
        $y = 1.75;
        foreach ($rk['mejores'] as $c) {
            $this->fichaConciliador($s, 8.85, $y, $c, self::OK);
            $y += 0.78;
        }
        if (! $rk['mejores']) {
            $this->p->texto($s, 8.85, $y, 4.1, 0.7, 'Nadie tiene todavía '.$rk['minimo'].' respuestas o más.', ['s' => 11, 'c' => self::TENUE]);
            $y += 0.7;
        }
        if ($rk['atencion']) {
            $this->p->texto($s, 8.85, $y + 0.05, 4.1, 0.4, 'Necesitan acompañamiento', ['s' => 12, 'b' => true, 'c' => self::ROJO]);
            $y += 0.45;
            foreach (array_slice($rk['atencion'], 0, 2) as $c) {
                $this->fichaConciliador($s, 8.85, $y, $c, self::ROJO);
                $y += 0.78;
            }
        }
    }

    private function proyeccion(): void
    {
        $pr = $this->d['det']['proyeccion'];
        $s = $this->hoja('Expectativa de citas '.$pr['anio'], 'Proyección mes por mes, con escenario bajo, medio y alto');
        if (empty($pr['suficiente'])) {
            $this->vacio($s, 'Todavía no hay suficientes semanas con citas en línea para proyectar el año siguiente.');

            return;
        }
        $m = $pr['meses'];
        $this->p->grafica($s, 'col', 0.5, 1.4, 8.6, 4.6, array_column($m, 'corta'), [
            ['nombre' => 'Bajo', 'valores' => array_column($m, 'bajo'), 'color' => 'C9D3D3'],
            ['nombre' => 'Medio', 'valores' => array_column($m, 'medio'), 'color' => self::VERDE],
            ['nombre' => 'Alto', 'valores' => array_column($m, 'alto'), 'color' => self::ORO],
        ], ['s' => 9, 'etiquetas' => false, 'separacion' => 40, 'formato' => '#,##0']);
        $this->p->rect($s, 9.45, 1.45, 3.4, 2.15, self::VERDE_OSC, ['redondo' => 6000]);
        $this->p->texto($s, 9.6, 1.5, 3.1, 2.05, [
            ['t' => number_format($pr['total']['medio']), 's' => 36, 'b' => true, 'c' => 'FFFFFF'],
            ['t' => 'citas esperadas en '.$pr['anio'], 's' => 14, 'b' => true, 'c' => self::ORO],
            ['t' => 'entre '.number_format($pr['total']['bajo']).' y '.number_format($pr['total']['alto']), 's' => 12, 'c' => 'C9D3D3'],
        ], ['vertical' => 'ctr', 'alinear' => 'ctr']);
        $mx = array_reduce($m, fn ($a, $b) => $a === null || $b['medio'] > $a['medio'] ? $b : $a);
        $this->lateral($s, [
            ['Al mes, en promedio', number_format((int) round($pr['total']['medio'] / 12)).' citas', number_format((int) round($pr['total']['medio'] / max(1, $pr['diasHabiles']))).' por día hábil'],
            ['Mes más cargado', $mx['etiqueta'], number_format($mx['medio']).' citas'],
        ], 9.45, 3.75, 1.3);
        $this->nota($s, 6.1, [[['t' => 'Cómo se calculó: ', 'b' => true], ['t' => 'ritmo actual de '.$this->num($pr['porDiaHabil']).' citas por día hábil ('.mb_strtolower($pr['ventana']).', '.$pr['semanas'].' semanas)'
            .($pr['usaTemporada'] ? ', ajustado a cómo se movió cada mes en '.$pr['anioTemporada'] : '').', tendencia de '.($pr['crecimiento'] > 0 ? '+' : '').$pr['crecimiento'].' % al mes durante seis meses y '.$pr['diasHabiles'].' días hábiles. Es una estimación: se actualiza sola cada vez que se descarga.']]], 0.6, 8.6, 10);
    }

    private function propuestas(): void
    {
        $s = $this->hoja('Propuestas', 'Acciones sugeridas a partir de los datos');
        $lista = $this->listaPropuestas();
        foreach (array_slice($lista, 0, 6) as $i => [$titulo, $texto]) {
            $x = 0.6 + ($i % 3) * 4.12;
            $y = 1.45 + intdiv($i, 3) * 2.6;
            $this->p->rect($s, $x, $y, 3.9, 2.4, self::FONDO, ['redondo' => 5000]);
            $this->p->circulo($s, $x + 0.2, $y + 0.2, 0.5, 0.5, $i % 2 ? self::VERDE : self::ORO);
            $this->p->texto($s, $x + 0.2, $y + 0.2, 0.5, 0.5, (string) ($i + 1), ['s' => 16, 'b' => true, 'c' => 'FFFFFF', 'alinear' => 'ctr', 'vertical' => 'ctr', 'margen' => 0]);
            $this->p->texto($s, $x + 0.8, $y + 0.15, 2.95, 0.65, $titulo, ['s' => 14, 'b' => true, 'vertical' => 'ctr']);
            $this->p->texto($s, $x + 0.2, $y + 0.85, 3.55, 1.5, $texto, ['s' => 11, 'c' => self::TENUE]);
        }
    }

    private function metodologia(): void
    {
        $s = $this->hoja('Cómo leer este informe', 'Qué cuenta cada cifra');
        $filas = [
            ['Citas', 'Citas en línea y turnos de ventanilla del periodo, por la fecha de la cita. No cuentan las canceladas ni las de prueba.'],
            ['Atendidas', 'El módulo terminó la atención. Los porcentajes son sobre las citas que ya pasaron.'],
            ['No acudieron', 'No validaron su QR a tiempo o el módulo las marcó «No se presentó».'],
            ['Llegaron tarde', 'Se atendieron aunque su tolerancia ya había pasado.'],
            ['Promedios', 'Por día hábil (lunes a viernes sin días de descanso oficiales), por semana y por mes del tiempo ya transcurrido.'],
            ['Municipio', 'El de la fuente de empleo o de la persona a citar, como se captura al agendar.'],
            ['Quién atendió', 'Quien terminó la atención en Mi módulo.'],
            ['Satisfacción', 'Formulario de atención del trámite: Buena = 100, Regular = 50, Mala = 0. Ranking sólo con 10 respuestas o más.'],
            ['Proyección', 'Estimación con el ritmo de las últimas semanas, la temporada del último año completo y los días hábiles del año siguiente; bajo −15 % y alto +15 %.'],
        ];
        $t = [['Cifra', 'Qué significa']];
        foreach ($filas as [$a, $b]) {
            $t[] = [['t' => $a, 'b' => true], ['t' => $b, 'a' => 'l']];
        }
        $this->p->tabla($s, 0.6, 1.45, 12.1, $t, ['anchos' => [2.2, 9.9], 's' => 11, 'alto' => 0.5, 'cebra' => self::FONDO]);
    }

    private function cierre(): void
    {
        $p = $this->p;
        $s = $p->diapositiva(self::VERDE_OSC);
        $p->rect($s, 0, 0, Pptx::ANCHO, 0.12, self::ORO);
        $p->rect($s, 3.4, 1.0, 6.5, 2.4, 'FFFFFF', ['redondo' => 8000]);
        $p->imagen($s, public_path('assets/images/Baner.png'), 3.85, 1.35, 5.6);
        $p->texto($s, 1, 3.85, 11.33, 0.9, 'Gracias', ['s' => 40, 'b' => true, 'c' => 'FFFFFF', 'alinear' => 'ctr']);
        $p->texto($s, 1, 4.75, 11.33, 0.6, 'Centro de Conciliación Laboral del Estado de Michoacán', ['s' => 18, 'c' => self::ORO, 'alinear' => 'ctr']);
        $p->imagen($s, public_path('assets/images/logo-ccl.png'), 6.07, 5.55, 1.2);
    }

    // ---------------------------------------------------------------- piezas

    /** Diapositiva con título, subtítulo, logo y pie. */
    private function hoja(string $titulo, string $sub = ''): int
    {
        $p = $this->p;
        $s = $p->diapositiva('FFFFFF');
        $this->pagina++;
        $p->rect($s, 0, 0, 0.18, 1.15, self::ORO);
        $p->texto($s, 0.55, 0.28, 10.8, 0.6, $titulo, ['s' => 26, 'b' => true, 'c' => self::OSCURO]);
        if ($sub !== '') {
            $p->texto($s, 0.55, 0.82, 10.8, 0.4, $sub, ['s' => 13, 'c' => self::TENUE]);
        }
        $p->imagen($s, public_path('assets/images/logo-ccl.png'), 12.25, 0.25, 0.75);
        $p->rect($s, 0.55, 6.98, 12.23, 0.012, 'DDE4E4');
        $p->texto($s, 0.55, 7.02, 9, 0.35, 'SICONCILIO · Centro de Conciliación Laboral del Estado de Michoacán · '.$this->d['periodo'].' · '.$this->d['sede'], ['s' => 8, 'c' => self::TENUE]);
        $p->texto($s, 11.8, 7.02, 1.0, 0.35, (string) ($this->pagina + 1), ['s' => 9, 'b' => true, 'c' => self::VERDE, 'alinear' => 'r']);

        return $s;
    }

    private function separador(string $num, string $titulo, string $sub): void
    {
        $p = $this->p;
        $s = $p->diapositiva(self::VERDE_OSC);
        $this->pagina++;
        $p->texto($s, 0.9, 1.9, 4, 1.6, $num, ['s' => 96, 'b' => true, 'c' => self::ORO]);
        $p->rect($s, 0.95, 3.55, 1.2, 0.08, self::ORO);
        $p->texto($s, 0.9, 3.8, 11, 1.0, $titulo, ['s' => 40, 'b' => true, 'c' => 'FFFFFF']);
        $p->texto($s, 0.9, 4.75, 11, 0.6, $sub, ['s' => 18, 'c' => 'C9D3D3']);
        $p->imagen($s, public_path('assets/images/logo-ccl.png'), 11.6, 5.85, 1.1);
    }

    private function tarjeta(int $s, float $x, float $y, float $w, float $h, string $valor, string $titulo, string $sub, string $color): void
    {
        $this->p->rect($s, $x, $y, $w, $h, self::FONDO, ['redondo' => 6000]);
        $this->p->rect($s, $x, $y + 0.2, 0.08, $h - 0.4, $color);
        $this->p->texto($s, $x + 0.25, $y + 0.08, $w - 0.35, $h - 0.16, [
            ['t' => $valor, 's' => $h < 1.5 ? 24 : 30, 'b' => true, 'c' => $color === self::GRIS ? self::OSCURO : $color],
            ['t' => $titulo, 's' => 13, 'b' => true, 'c' => self::OSCURO],
            ['t' => $sub, 's' => 10, 'c' => self::TENUE],
        ], ['vertical' => 'ctr']);
    }

    /** Columna de cifras a la derecha de una gráfica. */
    private function lateral(int $s, array $cifras, float $x = 9.85, float $y = 1.45, float $alto = 1.55): void
    {
        foreach ($cifras as $i => [$titulo, $valor, $sub]) {
            $yy = $y + $i * ($alto + 0.17);
            $this->p->rect($s, $x, $yy, 12.85 - $x, $alto, self::FONDO, ['redondo' => 6000]);
            $this->p->texto($s, $x + 0.2, $yy + 0.05, 12.85 - $x - 0.3, $alto - 0.1, [
                ['t' => $titulo, 's' => 11, 'b' => true, 'c' => self::TENUE],
                ['t' => $valor, 's' => 22, 'b' => true, 'c' => self::VERDE],
                ['t' => $sub, 's' => 10, 'c' => self::TENUE],
            ], ['vertical' => 'ctr']);
        }
    }

    private function nota(int $s, float $y, array $parrafos, float $x = 0.6, float $w = 12.2, float $tam = 12): void
    {
        $this->p->texto($s, $x, $y, $w, 6.9 - $y, array_values($parrafos), ['s' => $tam, 'c' => self::OSCURO, 'vinetas' => true, 'espacio' => 3]);
    }

    private function vacio(int $s, string $texto): void
    {
        $this->p->rect($s, 0.6, 2.2, 12.1, 2.0, self::FONDO, ['redondo' => 6000]);
        $this->p->texto($s, 0.8, 2.3, 11.7, 1.8, $texto, ['s' => 18, 'c' => self::TENUE, 'alinear' => 'ctr', 'vertical' => 'ctr']);
    }

    private function fichaConciliador(int $s, float $x, float $y, array $c, string $color): void
    {
        $this->p->rect($s, $x, $y, 4.05, 0.7, self::FONDO, ['redondo' => 8000]);
        $this->p->texto($s, $x + 0.12, $y, 3.0, 0.7, [['t' => $c['nombre'], 'b' => true, 's' => 11], ['t' => $c['sede'].' · '.$c['n'].' respuestas', 's' => 9, 'c' => self::TENUE]], ['vertical' => 'ctr']);
        $this->p->texto($s, $x + 3.05, $y, 0.9, 0.7, (string) $c['puntaje'], ['s' => 22, 'b' => true, 'c' => $color, 'alinear' => 'r', 'vertical' => 'ctr']);
    }

    /** Hallazgos: [título, texto]. */
    private function listaHallazgos(): array
    {
        $g = $this->d['et']['general'];
        $det = $this->d['det'];
        $out = [];
        $sedes = array_values(array_filter($this->d['et']['porSede'], fn ($r) => empty($r['esTotal'])));
        usort($sedes, fn ($a, $b) => $b['citas'] <=> $a['citas']);
        if ($sedes && $g['citas'] && count($sedes) > 1) {
            $out[] = [$sedes[0]['etiqueta'].' concentra '.$this->pct($sedes[0]['citas'] * 100 / $g['citas']).' de las citas', 'Le siguen '.implode(', ', array_map(fn ($s) => $s['etiqueta'].' ('.$this->pct($s['citas'] * 100 / $g['citas']).')', array_slice($sedes, 1, 2))).'.'];
        }
        if ($g['citas']) {
            $out[] = [$this->pct($g['linea'] * 100 / $g['citas']).' de las citas ya se agendan en línea', number_format($g['linea']).' en línea y '.number_format($g['ventanilla']).' en ventanilla desde '.mb_strtolower($this->d['periodo']).'.'];
        }
        if ($det['dias']) {
            $top = array_reduce($det['dias'], fn ($a, $b) => $a === null || $b['promedio'] > $a['promedio'] ? $b : $a);
            $hora = $det['horas'] ? array_reduce($det['horas'], fn ($a, $b) => $a === null || $b['citas'] > $a['citas'] ? $b : $a) : null;
            $out[] = ['El '.mb_strtolower($top['etiqueta']).' es el día más cargado', $this->num($top['promedio']).' citas en promedio'.($hora ? '; la hora pico es a las '.$hora['etiqueta'] : '').'.'];
        }
        $o = collect($det['origenes'])->keyBy('clave');
        if (isset($o['linea'], $o['ventanilla']) && $o['linea']['pctNo'] !== null) {
            $out[] = ['En línea falta el '.$this->pct($o['linea']['pctNo']), 'Contra '.$this->pct($o['ventanilla']['pctNo']).' en ventanilla. En total no acudieron '.number_format($g['noAcudieron']).' personas.'];
        }
        if ($det['municipios']) {
            $m = $det['municipios'][0];
            $out[] = [$m['etiqueta'].' es el municipio más atendido', $this->pct($m['pct']).' de las citas con municipio; en total vinieron de '.number_format($det['municipiosTotal']).' municipios.'];
        }
        if ($det['tarde']['atendidas']) {
            $out[] = [$this->pct($det['tarde']['pct']).' de los atendidos llegó tarde', number_format($det['tarde']['total']).' personas se atendieron aunque su tolerancia ya había pasado.'];
        }
        if ($det['atendio']) {
            $a = $det['atendio'][0];
            $out[] = [$a['etiqueta'].' es quien más atendió', number_format($a['atendidas']).' atenciones ('.$this->pct($a['pct']).'), sobre todo de '.mb_strtolower($a['tramite']).' en '.$a['sede'].'.'];
        }
        if (! empty($det['proyeccion']['suficiente'])) {
            $pr = $det['proyeccion'];
            $out[] = ['Para '.$pr['anio'].' se esperan unas '.number_format($pr['total']['medio']).' citas', 'Entre '.number_format($pr['total']['bajo']).' y '.number_format($pr['total']['alto']).', con el ritmo actual y la temporada de cada mes.'];
        }

        return $out;
    }

    /** Propuestas según los datos: [título, texto]. */
    private function listaPropuestas(): array
    {
        $det = $this->d['det'];
        $g = $this->d['et']['general'];
        $o = collect($det['origenes'])->keyBy('clave');
        $out = [];
        if (isset($o['linea']) && ($o['linea']['pctNo'] ?? 0) >= 8) {
            $out[] = ['Recordatorio antes de la cita', 'En línea no acude el '.$this->pct($o['linea']['pctNo']).'. Un correo o WhatsApp 24 h antes, con botón para cancelar, libera horarios para quien sí los necesita.'];
        }
        if ($det['horas']) {
            $tot = max(1, array_sum(array_column($det['horas'], 'citas')));
            $pico = collect($det['horas'])->sortByDesc('citas')->take(2);
            $out[] = ['Reforzar las horas pico', 'De '.$pico->pluck('etiqueta')->sort()->implode(' a ').' se concentra '.$this->pct($pico->sum('citas') * 100 / $tot).' de las citas. Conviene abrir más módulos en ese horario y ofrecer más espacios por la tarde.'];
        }
        if (($det['tarde']['pct'] ?? 0) >= 3) {
            $out[] = ['Llegar a tiempo', $this->pct($det['tarde']['pct']).' llega tarde. Poner en el comprobante la hora límite de tolerancia, el mapa de la sede y qué documentos llevar.'];
        }
        $mismo = $det['anticipacion'][0]['ventanilla'] ?? 0;
        if ($mismo > 0) {
            $out[] = ['Más citas en línea', number_format($mismo).' turnos se dieron en ventanilla el mismo día. Carteles con QR en las sedes y en redes ayudan a que agenden desde casa y esperen menos.'];
        }
        if (! empty($det['proyeccion']['suficiente'])) {
            $pr = $det['proyeccion'];
            $min = $this->d['et']['general']['promedio'] ?: 30;
            $porModulo = max(1, (int) floor(6 * 60 / $min));
            $modulos = (int) ceil(($pr['total']['alto'] / max(1, $pr['diasHabiles'])) / $porModulo);
            $out[] = ['Planear la capacidad de '.$pr['anio'], 'Con hasta '.number_format((int) round($pr['total']['alto'] / max(1, $pr['diasHabiles']))).' citas por día hábil y '.$min.' min por atención, hacen falta unos '.$modulos.' módulos atendiendo 6 horas al día entre todas las sedes.'];
        }
        if ($det['sinMunicipio'] > 0 || $det['atendioSinNombre'] > 0) {
            $out[] = ['Datos completos', 'Registrar siempre el municipio y cerrar cada atención en Mi módulo: '.number_format($det['sinMunicipio']).' citas sin municipio y '.number_format($det['atendioSinNombre']).' atenciones sin quién atendió.'];
        }
        if ($g['sinCerrar'] > 0) {
            $out[] = ['Cerrar las citas del día', number_format($g['sinCerrar']).' citas quedaron sin cerrar. Un aviso al final del día en Mi módulo evita que se pierda la cifra real de atendidas.'];
        }
        if ($this->d['aten'] && ($this->d['aten']['pendientes'] ?? 0) > 0) {
            $out[] = ['Atender las alertas', $this->d['aten']['pendientes'].' alertas de satisfacción (presión al firmar o calificación mala) siguen sin atender.'];
        }
        $out[] = ['Seguimiento mensual', 'Descargar este informe cada mes para comparar contra la proyección y ajustar módulos y horarios a tiempo.'];

        return $out;
    }

    private function pct(?float $v): string
    {
        return $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.').' %';
    }

    private function num(?float $v): string
    {
        return $v === null ? '—' : rtrim(rtrim(number_format($v, 1), '0'), '.');
    }

    private function tono(?int $v): string
    {
        return $v === null ? self::GRIS : ($v >= 85 ? self::OK : ($v >= 70 ? self::ORO : self::ROJO));
    }
}
