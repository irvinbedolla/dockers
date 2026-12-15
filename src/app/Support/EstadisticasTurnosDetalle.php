<?php

namespace App\Support;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * /estadisticas/turnos a fondo: de dónde vienen (municipio de la fuente de
 * empleo), quiénes son (sexo, edad, grupo prioritario), cuándo llegan (día de
 * la semana, hora, con cuánta anticipación agendan), quién los atendió,
 * quién agendó en ventanilla, cuántos llegan tarde, promedios por día, semana,
 * mes y año, casos de excepción por motivo y la proyección del año siguiente.
 *
 * Usa los mismos filtros y las mismas reglas que EstadisticasTurnos (sin
 * canceladas ni citas de prueba), para que las cifras cuadren.
 */
class EstadisticasTurnosDetalle
{
    /** Primer día con citas en línea si no se encuentra en la base. */
    public const INICIO_LINEA_DEF = '2026-10-12';

    public const DIAS = [1 => 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];

    public const SEXOS = ['H' => 'Hombres', 'M' => 'Mujeres', 'NB' => 'No binario'];

    public const EDADES = [
        [0, 17, 'Menor de 18'], [18, 24, '18 a 24'], [25, 34, '25 a 34'], [35, 44, '35 a 44'],
        [45, 54, '45 a 54'], [55, 64, '55 a 64'], [65, 120, '65 o más'],
    ];

    public const ANTICIPACION = [
        [0, 0, 'El mismo día'], [1, 1, 'Un día antes'], [2, 3, '2 a 3 días'], [4, 7, '4 a 7 días'],
        [8, 14, '8 a 14 días'], [15, 9999, 'Más de 14 días'],
    ];

    private const SIN_GRUPO = ['', 'no aplica', 'ninguno', 'ninguna', 'no'];

    /** Cuántos se listan en municipios y personas. */
    public const TOP = 15;

    /** Primera cita en línea (de verdad, no de prueba). */
    public static function inicioLinea(): string
    {
        return Cache::remember('estadisticas.inicio_linea', 3600, function () {
            $min = DB::table('recepcion')->where('origen', 'linea')
                ->when(FlujoCita::migrado(), fn ($q) => $q->where(fn ($w) => $w->where('es_prueba', 0)->orWhereNull('es_prueba')))
                ->min('fecha');

            return $min ? substr((string) $min, 0, 10) : self::INICIO_LINEA_DEF;
        });
    }

    public static function armar(array $f): array
    {
        $hoy = now()->toDateString();
        $desde = Carbon::parse($f['desde'])->startOfDay();
        $hasta = Carbon::parse($f['hasta'])->startOfDay();
        $finTranscurrido = $hasta->copy()->min(Carbon::today());

        $extra = array_values(array_filter(['sexo', 'edad', 'vulnerables', 'municipio', 'created_at', 'motivo_excepcion', 'creado_por_nombre'], fn ($c) => self::hay($c)));

        $c = [
            'total' => 0, 'transcurridas' => 0, 'atendidas' => 0,
            'dia' => [], 'hora' => [], 'antic' => [], 'sexo' => [], 'edad' => [], 'grupo' => [], 'sinGrupo' => 0,
            'mun' => [], 'sinMun' => 0, 'origen' => [], 'tardeSede' => [], 'tardeTipo' => [], 'tardeHora' => [],
            'atendio' => [], 'agendo' => [], 'exc' => 0, 'excMotivo' => [], 'excSede' => [], 'excTipo' => [], 'tipoOrigen' => [],
        ];

        foreach (EstadisticasTurnos::consulta($f, $extra)->lazyById(2000, 'r.id', 'id') as $r) {
            $k = EstadisticasTurnos::clasificar($r, $hoy, $f['minutos'] ?? EstadisticasTurnos::UMBRAL);
            $fecha = Carbon::parse($r->fecha);
            $sede = EstadisticasTurnos::sede((string) $r->delegacion);
            $tipo = $r->tipo ?: 'Sin trámite';
            $origen = $r->origen === 'linea' ? 'linea' : 'ventanilla';
            $hora = $r->hora ? (int) substr((string) $r->hora, 0, 2) : null;
            $c['total']++;
            $pasada = $fecha->toDateString() <= $hoy;
            $c['transcurridas'] += $pasada ? 1 : 0;
            $c['atendidas'] += $k['atendidas'] ? 1 : 0;

            self::sumar($c['dia'][$fecha->dayOfWeekIso], $k);
            if ($hora !== null) {
                self::sumar($c['hora'][$hora], $k);
            }
            self::sumar($c['origen'][$origen], $k);
            $c['tipoOrigen'][$tipo][$origen] = ($c['tipoOrigen'][$tipo][$origen] ?? 0) + 1;

            if (! empty($r->created_at)) {
                $dias = max(0, (int) Carbon::parse(substr((string) $r->created_at, 0, 10))->diffInDays($fecha, false));
                foreach (self::ANTICIPACION as $i => [$a, $b]) {
                    if ($dias >= $a && $dias <= $b) {
                        $c['antic'][$i][$origen] = ($c['antic'][$i][$origen] ?? 0) + 1;
                        break;
                    }
                }
            }

            $sexo = strtoupper(trim((string) ($r->sexo ?? '')));
            self::sumar($c['sexo'][isset(self::SEXOS[$sexo]) ? $sexo : 'ND'], $k);

            $edad = (int) ($r->edad ?? 0);
            $grupoEdad = 'ND';
            if ($edad > 0) {
                foreach (self::EDADES as $i => [$a, $b]) {
                    if ($edad >= $a && $edad <= $b) {
                        $grupoEdad = $i;
                        break;
                    }
                }
            }
            self::sumar($c['edad'][$grupoEdad], $k);

            $grupo = self::grupo((string) ($r->vulnerables ?? ''));
            if ($grupo === null) {
                $c['sinGrupo']++;
            } else {
                self::sumar($c['grupo'][$grupo], $k);
            }

            $mun = (int) ($r->municipio ?? 0);
            if ($mun > 0) {
                self::sumar($c['mun'][$mun], $k);
                $c['mun'][$mun][$origen] = ($c['mun'][$mun][$origen] ?? 0) + 1;
                $c['mun'][$mun]['sedes'][$sede] = ($c['mun'][$mun]['sedes'][$sede] ?? 0) + 1;
            } else {
                $c['sinMun']++;
            }

            if ($k['atendidas']) {
                $c['tardeSede'][$sede]['atendidas'] = ($c['tardeSede'][$sede]['atendidas'] ?? 0) + 1;
                $c['tardeSede'][$sede]['tarde'] = ($c['tardeSede'][$sede]['tarde'] ?? 0) + ($k['tarde'] ? 1 : 0);
                $c['tardeTipo'][$tipo]['atendidas'] = ($c['tardeTipo'][$tipo]['atendidas'] ?? 0) + 1;
                $c['tardeTipo'][$tipo]['tarde'] = ($c['tardeTipo'][$tipo]['tarde'] ?? 0) + ($k['tarde'] ? 1 : 0);
                if ($hora !== null && $k['tarde']) {
                    $c['tardeHora'][$hora] = ($c['tardeHora'][$hora] ?? 0) + 1;
                }
                $quien = trim((string) ($r->atendido_por_nombre ?? ''));
                if ($quien !== '') {
                    $q = Str::title(mb_strtolower($quien));
                    $a = &$c['atendio'][$q];
                    $a['atendidas'] = ($a['atendidas'] ?? 0) + 1;
                    $a['tarde'] = ($a['tarde'] ?? 0) + ($k['tarde'] ? 1 : 0);
                    if ($k['minutos'] !== null) {
                        $a['conTiempo'] = ($a['conTiempo'] ?? 0) + 1;
                        $a['minutos'] = ($a['minutos'] ?? 0) + $k['minutos'];
                    }
                    $a['tipos'][$tipo] = ($a['tipos'][$tipo] ?? 0) + 1;
                    $a['sedes'][$sede] = ($a['sedes'][$sede] ?? 0) + 1;
                    unset($a);
                }
            }

            if ($origen === 'ventanilla' && trim((string) ($r->creado_por_nombre ?? '')) !== '') {
                $q = Str::title(mb_strtolower(trim($r->creado_por_nombre)));
                $c['agendo'][$q]['n'] = ($c['agendo'][$q]['n'] ?? 0) + 1;
                $c['agendo'][$q]['sedes'][$sede] = ($c['agendo'][$q]['sedes'][$sede] ?? 0) + 1;
            }

            if ($r->exepcion === 'Si') {
                $c['exc']++;
                $motivo = (string) ($r->motivo_excepcion ?? '');
                $etq = $motivo !== '' ? (CasosExcepcion::MOTIVOS[$motivo][0] ?? Str::ucfirst(str_replace('_', ' ', $motivo))) : 'Sin motivo registrado';
                $c['excMotivo'][$etq] = ($c['excMotivo'][$etq] ?? 0) + 1;
                $c['excSede'][$sede] = ($c['excSede'][$sede] ?? 0) + 1;
                $c['excTipo'][$tipo] = ($c['excTipo'][$tipo] ?? 0) + 1;
            }
        }

        $total = $c['total'];
        $pct = fn ($v, $de) => $de > 0 ? round($v * 100 / $de, 1) : null;

        // Promedios del periodo (sólo lo transcurrido) y del año en curso.
        $habiles = self::diasHabiles($desde, $finTranscurrido);
        $semanas = max(1, $desde->diffInDays($finTranscurrido) + 1) / 7;
        $meses = max(1, $desde->diffInDays($finTranscurrido) + 1) / 30.44;
        $promedios = [
            'diasHabiles' => $habiles,
            'porDia'      => $habiles > 0 ? round($c['transcurridas'] / $habiles, 1) : null,
            'porSemana'   => $finTranscurrido->gte($desde) ? round($c['transcurridas'] / $semanas, 1) : null,
            'porMes'      => $finTranscurrido->gte($desde) ? round($c['transcurridas'] / $meses) : null,
            'anio'        => self::anio($f),
        ];

        // Día de la semana: total y promedio por cada lunes, martes... del periodo.
        $cuenta = array_fill(1, 7, 0);
        for ($d = $desde->copy(); $d->lte($finTranscurrido); $d->addDay()) {
            $cuenta[$d->dayOfWeekIso]++;
        }
        $dias = [];
        foreach (self::DIAS as $n => $nombre) {
            $v = $c['dia'][$n] ?? null;
            if ($n >= 6 && ! $v) {
                continue;
            }
            $dias[] = ['etiqueta' => $nombre, 'corta' => mb_substr($nombre, 0, 3)] + self::fila($v) + ['promedio' => $cuenta[$n] ? round(($v['citas'] ?? 0) / $cuenta[$n], 1) : null];
        }

        $horas = [];
        ksort($c['hora']);
        foreach ($c['hora'] as $h => $v) {
            $horas[] = ['etiqueta' => sprintf('%02d:00', $h), 'tarde' => $c['tardeHora'][$h] ?? 0] + self::fila($v);
        }

        $antic = [];
        foreach (self::ANTICIPACION as $i => [, , $nombre]) {
            $l = $c['antic'][$i]['linea'] ?? 0;
            $v = $c['antic'][$i]['ventanilla'] ?? 0;
            $antic[] = ['etiqueta' => $nombre, 'linea' => $l, 'ventanilla' => $v, 'citas' => $l + $v];
        }
        $conAntic = array_sum(array_column($antic, 'citas'));
        foreach ($antic as &$a) {
            $a['pct'] = $pct($a['citas'], $conAntic);
        }
        unset($a);

        $sexos = [];
        foreach (self::SEXOS + ['ND' => 'Sin dato'] as $k => $nombre) {
            if (! empty($c['sexo'][$k])) {
                $sexos[] = ['etiqueta' => $nombre, 'clave' => $k, 'pct' => $pct($c['sexo'][$k]['citas'], $total)] + self::fila($c['sexo'][$k]);
            }
        }
        $edades = [];
        foreach (self::EDADES + ['ND' => [0, 0, 'Sin dato']] as $k => [, , $nombre]) {
            if (! empty($c['edad'][$k])) {
                $edades[] = ['etiqueta' => $nombre, 'pct' => $pct($c['edad'][$k]['citas'], $total)] + self::fila($c['edad'][$k]);
            }
        }
        $grupos = [];
        arsort($c['grupo']);
        foreach ($c['grupo'] as $g => $v) {
            $grupos[] = ['etiqueta' => $g, 'pct' => $pct($v['citas'], $total)] + self::fila($v);
        }
        usort($grupos, fn ($a, $b) => $b['citas'] <=> $a['citas']);

        // Municipios (de la fuente de empleo o de la persona citada).
        $nombres = $c['mun'] ? DB::table('municipios')->whereIn('id', array_keys($c['mun']))->pluck('nombre', 'id')->all() : [];
        $municipios = [];
        foreach ($c['mun'] as $id => $v) {
            arsort($v['sedes']);
            $municipios[] = ['etiqueta' => $nombres[$id] ?? 'Municipio '.$id, 'linea' => $v['linea'] ?? 0, 'ventanilla' => $v['ventanilla'] ?? 0,
                'sede' => array_key_first($v['sedes']), 'pct' => $pct($v['citas'], $total - $c['sinMun'])] + self::fila($v);
        }
        usort($municipios, fn ($a, $b) => $b['citas'] <=> $a['citas']);

        $origenes = [];
        foreach (EstadisticasTurnos::ORIGENES as $k => $nombre) {
            if (! empty($c['origen'][$k])) {
                $origenes[] = ['etiqueta' => $nombre, 'clave' => $k, 'pct' => $pct($c['origen'][$k]['citas'], $total)] + self::fila($c['origen'][$k]);
            }
        }

        $tarde = ['total' => 0, 'atendidas' => 0];
        $tardeSede = [];
        foreach ($c['tardeSede'] as $s => $v) {
            $tarde['total'] += $v['tarde'];
            $tarde['atendidas'] += $v['atendidas'];
            $tardeSede[] = ['etiqueta' => $s, 'tarde' => $v['tarde'], 'atendidas' => $v['atendidas'], 'pct' => $pct($v['tarde'], $v['atendidas'])];
        }
        usort($tardeSede, fn ($a, $b) => $b['tarde'] <=> $a['tarde']);
        $tardeTipo = [];
        foreach ($c['tardeTipo'] as $t => $v) {
            $tardeTipo[] = ['etiqueta' => $t, 'tarde' => $v['tarde'], 'atendidas' => $v['atendidas'], 'pct' => $pct($v['tarde'], $v['atendidas'])];
        }
        usort($tardeTipo, fn ($a, $b) => $b['tarde'] <=> $a['tarde']);
        $tarde['pct'] = $pct($tarde['total'], $tarde['atendidas']);

        $atendio = [];
        foreach ($c['atendio'] as $nombre => $v) {
            arsort($v['tipos']);
            arsort($v['sedes']);
            $atendio[] = [
                'etiqueta'  => $nombre,
                'atendidas' => $v['atendidas'],
                'pct'       => $pct($v['atendidas'], $c['atendidas']),
                'promedio'  => ! empty($v['conTiempo']) ? (int) round($v['minutos'] / $v['conTiempo']) : null,
                'tarde'     => $v['tarde'],
                'tramite'   => array_key_first($v['tipos']),
                'sede'      => array_key_first($v['sedes']),
            ];
        }
        usort($atendio, fn ($a, $b) => $b['atendidas'] <=> $a['atendidas']);
        $conQuien = array_sum(array_column($atendio, 'atendidas'));

        $agendo = [];
        foreach ($c['agendo'] as $nombre => $v) {
            arsort($v['sedes']);
            $agendo[] = ['etiqueta' => $nombre, 'citas' => $v['n'], 'sede' => array_key_first($v['sedes'])];
        }
        usort($agendo, fn ($a, $b) => $b['citas'] <=> $a['citas']);

        $lista = fn (array $m) => array_map(fn ($k, $v) => ['etiqueta' => $k, 'citas' => $v, 'pct' => $pct($v, $c['exc'])], array_keys($m), $m);
        arsort($c['excMotivo']);
        arsort($c['excSede']);
        arsort($c['excTipo']);

        $tramites = [];
        foreach ($c['tipoOrigen'] as $t => $v) {
            $tramites[] = ['etiqueta' => $t, 'linea' => $v['linea'] ?? 0, 'ventanilla' => $v['ventanilla'] ?? 0, 'citas' => ($v['linea'] ?? 0) + ($v['ventanilla'] ?? 0)];
        }
        usort($tramites, fn ($a, $b) => $b['citas'] <=> $a['citas']);

        return [
            'total'         => $total,
            'inicioLinea'   => self::inicioLinea(),
            'promedios'     => $promedios,
            'dias'          => $dias,
            'horas'         => $horas,
            'anticipacion'  => $antic,
            'conAnticipacion' => $conAntic,
            'sexos'         => $sexos,
            'edades'        => $edades,
            'grupos'        => $grupos,
            'sinGrupo'      => $c['sinGrupo'],
            'municipios'    => array_slice($municipios, 0, self::TOP),
            'municipiosTotal' => count($municipios),
            'sinMunicipio'  => $c['sinMun'],
            'origenes'      => $origenes,
            'tramites'      => $tramites,
            'tarde'         => $tarde,
            'tardeSede'     => $tardeSede,
            'tardeTipo'     => $tardeTipo,
            'atendio'       => array_slice($atendio, 0, self::TOP),
            'atendioPersonas' => count($atendio),
            'atendioSinNombre' => $c['atendidas'] - $conQuien,
            'agendo'        => array_slice($agendo, 0, self::TOP),
            'agendoTotal'   => array_sum(array_column($agendo, 'citas')),
            'excepcion'     => [
                'total'   => $c['exc'],
                'pct'     => $pct($c['exc'], $total),
                'motivos' => $lista($c['excMotivo']),
                'sedes'   => $lista($c['excSede']),
                'tipos'   => $lista($c['excTipo']),
            ],
            'proyeccion'    => self::proyeccion($f),
        ];
    }

    /**
     * Proyección de citas del año siguiente, mes por mes.
     *
     * 1. Ritmo actual: citas por día hábil de las últimas 8 semanas completas
     *    (o desde que empezaron las citas en línea, si es menos).
     * 2. Tendencia: cuánto crecen o bajan esas semanas (regresión lineal sin
     *    el efecto de la temporada), a la mitad y máximo ±2 % al mes; se
     *    aplica durante seis meses y después el ritmo se mantiene.
     * 3. Temporada: cómo se movieron los meses del último año completo con
     *    datos (si hay al menos 9 meses con citas); si no, todos los meses pesan igual.
     * 4. Días hábiles de cada mes del año siguiente (sin fines de semana ni
     *    días de descanso oficiales).
     * Escenarios: bajo −15 % y alto +15 % sobre el medio.
     */
    public static function proyeccion(array $f): array
    {
        $hoy = Carbon::today();
        $anio = $hoy->year + 1;
        $finVentana = $hoy->copy()->startOfWeek(Carbon::MONDAY)->subDay();
        $inicioVentana = $finVentana->copy()->subWeeks(8)->addDay()->max(Carbon::parse(self::inicioLinea()));
        $base = ['anio' => $anio, 'meses' => [], 'total' => null];
        if ($inicioVentana->gte($finVentana)) {
            $inicioVentana = Carbon::parse(self::inicioLinea());
            $finVentana = $hoy->copy()->subDay();
        }
        if ($inicioVentana->gte($finVentana)) {
            return $base + ['suficiente' => false];
        }

        $semanas = [];
        $total = 0;
        $q = array_merge($f, ['desde' => $inicioVentana->toDateString(), 'hasta' => $finVentana->toDateString()]);
        foreach (EstadisticasTurnos::consulta($q)->lazyById(2000, 'r.id', 'id') as $r) {
            $clave = Carbon::parse($r->fecha)->startOfWeek(Carbon::MONDAY)->toDateString();
            $semanas[$clave] = ($semanas[$clave] ?? 0) + 1;
            $total++;
        }
        $habiles = self::diasHabiles($inicioVentana, $finVentana);
        if ($total === 0 || $habiles === 0) {
            return $base + ['suficiente' => false];
        }
        $ritmo = $total / $habiles;

        // Temporada: último año completo con datos (citas por día hábil de cada mes).
        $temporada = array_fill(1, 12, 1.0);
        $anioRef = $hoy->year - 1;
        $porMes = [];
        $qRef = array_merge($f, ['desde' => $anioRef.'-01-01', 'hasta' => $anioRef.'-12-31', 'origen' => '']);
        foreach (EstadisticasTurnos::consulta($qRef)->lazyById(2000, 'r.id', 'id') as $r) {
            $m = (int) substr((string) $r->fecha, 5, 2);
            $porMes[$m] = ($porMes[$m] ?? 0) + 1;
        }
        $usaTemporada = count($porMes) >= 9;
        if ($usaTemporada) {
            $tasas = [];
            foreach ($porMes as $m => $v) {
                $dh = self::diasHabiles(Carbon::create($anioRef, $m, 1), Carbon::create($anioRef, $m, 1)->endOfMonth()->startOfDay());
                $tasas[$m] = $dh ? $v / $dh : 0;
            }
            $media = array_sum($tasas) / count($tasas);
            foreach ($tasas as $m => $t) {
                $temporada[$m] = $media > 0 ? max(0.6, min(1.4, $t / $media)) : 1;
            }
        }

        // Tendencia: citas por día hábil de cada semana, sin el efecto de la
        // temporada, y a la mitad (con dos meses de datos no conviene creerle de más).
        ksort($semanas);
        $y = [];
        foreach ($semanas as $lunes => $v) {
            $ini = Carbon::parse($lunes);
            $dh = self::diasHabiles($ini->copy()->max($inicioVentana), $ini->copy()->addDays(6)->min($finVentana));
            if ($dh > 0) {
                $y[] = $v / $dh / $temporada[$ini->month];
            }
        }
        $n = count($y);
        $crecimiento = 0.0;
        if ($n >= 4) {
            $mx = ($n - 1) / 2;
            $my = array_sum($y) / $n;
            $num = $den = 0;
            foreach ($y as $i => $v) {
                $num += ($i - $mx) * ($v - $my);
                $den += ($i - $mx) ** 2;
            }
            $pendiente = $den ? $num / $den : 0;
            $crecimiento = $my > 0 ? max(-0.02, min(0.02, $pendiente * 4.345 / $my / 2)) : 0;
        }
        // El ritmo actual, también sin temporada (para no proyectar un diciembre todo el año).
        $ritmo = $n ? array_sum($y) / $n : $ritmo;

        $meses = [];
        $nombres = [1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio', 'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre'];
        $desdeAhora = fn (int $m) => ($anio - $hoy->year) * 12 + $m - $hoy->month;
        foreach ($nombres as $m => $nombre) {
            $ini = Carbon::create($anio, $m, 1);
            $dh = self::diasHabiles($ini, $ini->copy()->endOfMonth()->startOfDay());
            $factor = (1 + $crecimiento) ** min(6, max(0, $desdeAhora($m)));
            $medio = (int) round($ritmo * $dh * $temporada[$m] * $factor);
            $meses[] = ['etiqueta' => $nombre, 'corta' => mb_substr($nombre, 0, 3), 'diasHabiles' => $dh, 'temporada' => round($temporada[$m], 2),
                'bajo' => (int) round($medio * 0.85), 'medio' => $medio, 'alto' => (int) round($medio * 1.15)];
        }
        $suma = fn ($k) => array_sum(array_column($meses, $k));

        return [
            'anio'          => $anio,
            'suficiente'    => true,
            'meses'         => $meses,
            'total'         => ['bajo' => $suma('bajo'), 'medio' => $suma('medio'), 'alto' => $suma('alto')],
            'porDiaHabil'   => round($ritmo, 1),
            'diasHabiles'   => $suma('diasHabiles'),
            'crecimiento'   => round($crecimiento * 100, 1),
            'usaTemporada'  => $usaTemporada,
            'anioTemporada' => $anioRef,
            'ventana'       => EstadisticasTurnos::textoPeriodo($inicioVentana, $finVentana),
            'semanas'       => $n,
            'citasVentana'  => $total,
        ];
    }

    /** Días hábiles (lunes a viernes sin días de descanso oficiales) entre dos fechas, incluidas. */
    public static function diasHabiles(Carbon $desde, Carbon $hasta): int
    {
        $n = 0;
        $festivos = [];
        for ($d = $desde->copy()->startOfDay(); $d->lte($hasta); $d->addDay()) {
            $festivos[$d->year] ??= self::festivos($d->year);
            if (! $d->isWeekend() && ! isset($festivos[$d->year][$d->toDateString()])) {
                $n++;
            }
        }

        return $n;
    }

    /**
     * Días de descanso oficiales (art. 74 LFT) más Jueves y Viernes Santo y
     * 2 de noviembre, que en el CCL no se atienden.
     */
    public static function festivos(int $anio): array
    {
        $lunes = fn (int $mes, int $cual) => Carbon::create($anio, $mes, 1)->nthOfMonth($cual, Carbon::MONDAY)->toDateString();
        // Domingo de Pascua (algoritmo de Meeus/Jones/Butcher).
        $a = $anio % 19; $b = intdiv($anio, 100); $c = $anio % 100; $d = intdiv($b, 4); $e = $b % 4;
        $g = intdiv(8 * $b + 13, 25); $h = (19 * $a + $b - $d - $g + 15) % 30; $i = intdiv($c, 4); $k = $c % 4;
        $l = (32 + 2 * $e + 2 * $i - $h - $k) % 7; $m = intdiv($a + 11 * $h + 19 * $l, 433);
        $mes = intdiv($h + $l - 7 * $m + 90, 25); $dia = ($h + $l - 7 * $m + 33 * $mes + 19) % 32;
        $pascua = Carbon::create($anio, $mes, $dia);

        $lista = [
            $anio.'-01-01', $lunes(2, 1), $lunes(3, 3), $anio.'-05-01', $anio.'-09-16', $anio.'-11-02', $lunes(11, 3), $anio.'-12-25',
            $pascua->copy()->subDays(3)->toDateString(), $pascua->copy()->subDays(2)->toDateString(),
        ];
        // Transmisión del Poder Ejecutivo Federal (cada seis años).
        if (($anio - 2024) % 6 === 0) {
            $lista[] = $anio.'-10-01';
        }

        return array_fill_keys($lista, true);
    }

    // ------------------------------------------------------------------

    /** Citas del año en curso (1 de enero a hoy) con los mismos filtros. */
    private static function anio(array $f): array
    {
        $hoy = Carbon::today();
        $ini = $hoy->copy()->startOfYear()->max(Carbon::parse(self::inicioLinea())->startOfYear());
        $q = array_merge($f, ['desde' => $ini->toDateString(), 'hasta' => $hoy->toDateString()]);
        $citas = EstadisticasTurnos::consulta($q)->count();
        $habiles = self::diasHabiles($ini, $hoy);
        $dias = $ini->diffInDays($hoy) + 1;

        return [
            'anio'      => $hoy->year,
            'citas'     => $citas,
            'desde'     => $ini->toDateString(),
            'porDia'    => $habiles ? round($citas / $habiles, 1) : null,
            'porSemana' => round($citas / max(1, $dias / 7), 1),
            'porMes'    => (int) round($citas / max(1, $dias / 30.44)),
        ];
    }

    private static function sumar(?array &$a, array $k): void
    {
        $a ??= ['citas' => 0, 'atendidas' => 0, 'noAcudieron' => 0, 'tarde' => 0, 'pasadas' => 0];
        $a['citas']++;
        $a['atendidas'] += $k['atendidas'] ? 1 : 0;
        $a['noAcudieron'] += $k['noAcudieron'] ? 1 : 0;
        $a['tarde'] += $k['tarde'] ? 1 : 0;
        $a['pasadas'] += $k['porVenir'] ? 0 : 1;
    }

    private static function fila(?array $v): array
    {
        $v ??= ['citas' => 0, 'atendidas' => 0, 'noAcudieron' => 0, 'tarde' => 0, 'pasadas' => 0];

        return [
            'citas'       => $v['citas'],
            'atendidas'   => $v['atendidas'],
            'noAcudieron' => $v['noAcudieron'],
            'tarde'       => $v['tarde'],
            'pctNo'       => $v['pasadas'] > 0 ? round($v['noAcudieron'] * 100 / $v['pasadas'], 1) : null,
        ];
    }

    /** Nombre del grupo prioritario o null si no pertenece a ninguno. */
    private static function grupo(string $v): ?string
    {
        $v = trim($v);
        if (in_array(mb_strtolower($v), self::SIN_GRUPO, true)) {
            return null;
        }

        return match (mb_strtolower(Str::ascii($v))) {
            'discapacidad', 'personas con discapacidad' => 'Personas con discapacidad',
            'mayores', 'adultos mayores'                 => 'Adultos mayores',
            'lgbtttiq', 'lgbtttiq+'                      => 'LGBTTTIQ+',
            default                                      => $v,
        };
    }

    private static function hay(string $col): bool
    {
        static $cols = null;
        $cols ??= Schema::getColumnListing('recepcion');

        return in_array($col, $cols, true);
    }
}
