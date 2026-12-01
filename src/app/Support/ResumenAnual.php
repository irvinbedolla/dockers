<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * "Tu año en el CCL": el resumen del año en historias, como el de fin de año
 * de las apps de música. El anillo va alrededor de la foto de perfil (barra
 * de arriba y saludo del Inicio) y la historia se arma con los datos de cada
 * quien:
 *
 *   conciliador  audiencias presididas, convenios, su mes y su día, quién
 *                llegó a sus audiencias (Llegadas hoy) y su sala;
 *   orientador   personas atendidas en su módulo, asesorías y solicitudes,
 *                municipios, su día más lleno y quién llegó tarde;
 *   auxiliar     solicitudes capturadas, ratificaciones y cumplimientos, la
 *                rama que más le tocó, su hora pico, su racha y su tiempo de
 *                atención;
 *   general      todos los demás: las cifras del Centro en el año.
 *
 * Cuándo: del 15 de diciembre al 15 de enero (el año que se resume es el de
 * diciembre). El Super Usuario la ve desde el 1 de diciembre para revisarla,
 * también con "Ver como".
 *
 * Vista: se guarda en resumen_anual_vistos sólo cuando la persona la ve. Con
 * "Ver como" no se marca (VerComo::activo), para que el anillo le siga
 * saliendo de color a quien todavía no la ha visto.
 *
 * Las cifras se calculan una vez y se guardan en caché unas horas (CACHE_HORAS):
 * cada quien la abre varias veces y no hace falta volver a contar el año.
 */
class ResumenAnual
{
    /** Cuándo aparece: [mes, día] de inicio y de fin. */
    private const DESDE = [12, 15];
    private const HASTA = [1, 15];

    /** El Super Usuario la puede revisar desde aquí. */
    private const PREVIA_DESDE = [12, 1];

    private const CACHE_HORAS = 6;

    private const MESES = [1 => 'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre'];
    private const DIAS = [1 => 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo'];

    /** Colores de cada pantalla, en orden (los define la vista). */
    private const TEMAS = ['verde', 'osc', 'oro', 'coral', 'menta', 'tinta'];

    public const PERFILES = [
        'conciliador' => 'Conciliador',
        'orientador'  => 'Orientador',
        'auxiliar'    => 'Auxiliar',
        'general'     => 'General',
    ];

    private const AUXILIARES = ['Auxiliar', 'Auxiliar Solicitudes', 'Auxiliar Ratificaciones', 'Auxiliar Cumplimientos'];

    // ---------------------------------------------------------------------
    // Cuándo y para quién
    // ---------------------------------------------------------------------

    public static function migrado(): bool
    {
        static $hay = null;

        return $hay ??= Schema::hasTable('resumen_anual_vistos');
    }

    /** El año que se resume hoy: el de diciembre (en enero, el anterior). */
    public static function anio(?Carbon $hoy = null): int
    {
        $hoy ??= now();

        return $hoy->month === 1 ? $hoy->year - 1 : $hoy->year;
    }

    private static function enVentana(Carbon $hoy, array $desde): bool
    {
        [$m, $d] = [$hoy->month, $hoy->day];

        return ($m === $desde[0] && $d >= $desde[1]) || ($m === self::HASTA[0] && $d <= self::HASTA[1]);
    }

    /**
     * ¿Se le muestra a esta persona? A todos en la ventana; al Super Usuario
     * (el real, también mientras usa "Ver como") desde el 1 de diciembre.
     */
    public static function disponible(?User $usuario, ?Carbon $hoy = null): bool
    {
        if ($usuario === null || ! self::migrado() || (int) $usuario->id <= 0) {
            return false;
        }
        $hoy ??= now();
        if (self::enVentana($hoy, self::DESDE)) {
            return true;
        }
        $real = VerComo::real() ?? $usuario;

        return $real->hasRole('Super Usuario') && self::enVentana($hoy, self::PREVIA_DESDE);
    }

    public static function perfil(User $usuario): string
    {
        if ($usuario->hasRole('Conciliador')) {
            return 'conciliador';
        }
        if ($usuario->hasRole('Orientador')) {
            return 'orientador';
        }
        if ($usuario->hasAnyRole(self::AUXILIARES)) {
            return 'auxiliar';
        }

        return 'general';
    }

    public static function visto(User $usuario, ?int $anio = null): bool
    {
        return DB::table('resumen_anual_vistos')
            ->where('user_id', $usuario->id)
            ->where('anio', $anio ?? self::anio())
            ->exists();
    }

    /** Marca la historia como vista. Con "Ver como" no se guarda nada. */
    public static function marcarVisto(User $usuario, ?int $anio = null): bool
    {
        if (VerComo::activo() || (int) $usuario->id <= 0) {
            return false;
        }
        $anio ??= self::anio();
        $ahora = now();
        $hay = DB::table('resumen_anual_vistos')->where('user_id', $usuario->id)->where('anio', $anio)->first();
        if ($hay) {
            DB::table('resumen_anual_vistos')->where('id', $hay->id)->update(['veces' => (int) $hay->veces + 1, 'updated_at' => $ahora]);
        } else {
            DB::table('resumen_anual_vistos')->insert([
                'user_id' => $usuario->id, 'anio' => $anio, 'visto_at' => $ahora, 'veces' => 1,
                'created_at' => $ahora, 'updated_at' => $ahora,
            ]);
        }

        return true;
    }

    /** Lo que necesita la vista para el anillo (null si no aplica). Una vez por petición. */
    public static function paraVista(?User $usuario): ?array
    {
        static $cache = [];
        if ($usuario === null) {
            return null;
        }
        $clave = $usuario->id.'|'.(VerComo::activo() ? 'vc' : '');
        if (array_key_exists($clave, $cache)) {
            return $cache[$clave];
        }
        if (! self::disponible($usuario)) {
            return $cache[$clave] = null;
        }

        $anio = self::anio();

        return $cache[$clave] = [
            'anio'    => $anio,
            'visto'   => self::visto($usuario, $anio),
            'marca'   => ! VerComo::activo(),
            'previa'  => ! self::enVentana(now(), self::DESDE),
            'nombre'  => self::nombre($usuario),
            'rol'     => self::rolVisible($usuario),
            'avatar'  => $usuario->avatar_url,
            'iniciales' => self::iniciales($usuario),
            'urlDatos' => route('resumen_anual.datos'),
            'urlVisto' => route('resumen_anual.visto'),
        ];
    }

    // ---------------------------------------------------------------------
    // Las pantallas
    // ---------------------------------------------------------------------

    /** Las pantallas de esta persona (con caché). */
    public static function historia(User $usuario): array
    {
        $anio   = self::anio();
        $perfil = self::perfil($usuario);
        $hoy    = now()->toDateString();

        $armar = function () use ($usuario, $perfil, $anio) {
            $dias = match ($perfil) {
                'conciliador' => self::conciliador($usuario, $anio),
                'orientador'  => self::orientador($usuario, $anio),
                'auxiliar'    => self::auxiliar($usuario, $anio),
                default       => null,
            };
            // Sin datos propios (p. ej. alguien que llegó hace poco): la del Centro.
            if ($dias === null) {
                $perfil = 'general';
                $dias = self::general($usuario, $anio);
            }

            return ['perfil' => $perfil, 'dias' => self::conTemas($dias)];
        };

        $datos = Cache::remember('resumen_anual.'.$anio.'.'.$usuario->id.'.'.$hoy, now()->addHours(self::CACHE_HORAS), $armar);

        return $datos + [
            'anio'   => $anio,
            'corte'  => self::fechaLarga(Carbon::parse(min($hoy, $anio.'-12-31'))),
            'nombre' => self::nombre($usuario),
            'nombreCompleto' => Str::title(mb_strtolower(preg_replace('/\s+/', ' ', trim((string) $usuario->name)))),
            'rol'    => self::rolVisible($usuario),
        ];
    }

    private static function conTemas(array $dias): array
    {
        $dias = array_values(array_filter($dias));
        foreach ($dias as $i => &$d) {
            $d['t'] ??= self::TEMAS[$i % count(self::TEMAS)];
        }

        return $dias;
    }

    private static function conciliador(User $u, int $anio): ?array
    {
        [$desde, $hasta] = self::rango($anio);

        // Resultados de audiencia (seer_conciliadores), como TasaConciliacion.
        $res = DB::table('seer_conciliadores as sc')
            ->leftJoin('audiencias as a', 'a.id', '=', 'sc.audiencia_id')
            ->leftJoin('seer_general as g', 'g.id', '=', 'sc.id_solicitud')
            ->whereBetween('sc.fecha', [$desde, $hasta])
            ->whereRaw('COALESCE(a.id_conciliador, g.conciliador_id) = ?', [$u->id])
            ->get(['sc.fecha', 'sc.estatus_conciliacion']);

        $total = $res->count();
        if ($total === 0) {
            return null;
        }
        $convenios = $res->where('estatus_conciliacion', 'Conciliacion')->count();
        $resueltas = $res->whereIn('estatus_conciliacion', ['Conciliacion', 'No conciliacion'])->count();
        $pct = $resueltas ? (int) round($convenios / $resueltas * 100) : 0;
        $porMes = self::porMes($res->pluck('fecha'));
        $mesTop = array_search(max($porMes), $porMes, true);
        $porDia = self::porDiaSemana($res->pluck('fecha'));
        $diaTop = array_search(max($porDia), $porDia, true);
        $nombre = self::nombre($u);

        $sala = DB::table('audiencias')
            ->where('id_conciliador', $u->id)->whereBetween('fecha', [$desde, $hasta])
            ->where('estatus', '!=', 'Pendiente')->whereNotNull('sala')->where('sala', '!=', '')
            ->select('sala', DB::raw('COUNT(*) AS n'))->groupBy('sala')->orderByDesc('n')->first();

        $llegadas = Schema::hasTable('llegadas') ? DB::table('llegadas as l')
            ->join('audiencias as a', 'a.id', '=', 'l.registro_id')
            ->where('l.tipo', 'audiencia')->where('a.id_conciliador', $u->id)
            ->whereBetween('a.fecha', [$desde, $hasta])
            ->selectRaw('COUNT(*) AS n, MIN(l.llegada_at) AS desde')->first() : null;

        $porDiaHabil = $total / max(1, self::diasHabiles($anio));
        $sello = $pct >= 50 ? ['El arte<br>del <em>acuerdo</em>', 'El arte del acuerdo', 'Convenios en el '.$pct.' % de tus audiencias con resultado.']
            : ($total >= 200 ? ['Fuiste<br><em>imparable</em>', 'Fuiste imparable', self::n($total).' audiencias en un año.']
            : ['Cada acuerdo<br><em>cuenta</em>', 'Cada acuerdo cuenta', self::n($convenios).' convenios que evitaron un juicio.']);

        return [
            ['tipo' => 'intro', 'kicker' => $nombre.', esto fue', 'sub' => 'Tu año en el Centro de Conciliación Laboral, en números.'],
            ['tipo' => 'numero', 'kicker' => 'Este año presidiste', 'valor' => $total, 'label' => $total === 1 ? 'audiencia' : 'audiencias',
                'sub' => 'En promedio, '.self::decimal($porDiaHabil).' por día hábil del año.'],
            $resueltas ? ['tipo' => 'medidor', 'kicker' => 'Y lo mejor:', 'valor' => $convenios, 'total' => $resueltas,
                'titulo' => self::n($convenios).' terminaron en convenio', 'sub' => 'De tus audiencias con resultado, hubiera convenio o no.'] : null,
            ['tipo' => 'meses', 'kicker' => 'Tu mes más intenso', 'titulo' => ucfirst(self::MESES[$mesTop]).', con '.self::n($porMes[$mesTop]).' audiencias', 'datos' => array_values($porMes)],
            ['tipo' => 'barras', 'kicker' => 'Tu día favorito para conciliar', 'titulo' => 'Los '.mb_strtolower(self::DIAS[$diaTop]),
                'datos' => self::filasDias($porDia)],
            ($llegadas && $llegadas->n > 0) ? ['tipo' => 'numero', 'kicker' => 'A tus audiencias llegaron', 'valor' => (int) $llegadas->n,
                'label' => 'personas', 'sub' => 'Según Llegadas hoy.', 'nota' => 'Llegadas hoy se registra desde '.self::mesDe($llegadas->desde).'.'] : null,
            $sala ? ['tipo' => 'texto', 'kicker' => 'Tu lugar en el Centro', 'titulo' => self::sala($sala->sala),
                'sub' => 'Ahí presidiste '.self::n($sala->n).' audiencias.'] : null,
            ['tipo' => 'sello', 'kicker' => 'Tu '.$anio.' en una frase', 'sello' => $sello[0], 'sub' => $sello[2]],
            ['tipo' => 'final', 'sello' => $sello[1], 'datos' => array_values(array_filter([
                [self::n($total), 'audiencias'],
                [self::n($convenios), 'convenios'],
                $resueltas ? [$pct.' %', 'con acuerdo'] : null,
                [ucfirst(self::MESES[$mesTop]), 'tu mes más intenso'],
            ]))],
        ];
    }

    private static function auxiliar(User $u, int $anio): ?array
    {
        [$desde, $hasta] = self::rango($anio);

        $solicitudes = DB::table('seer_general')
            ->where('tipo_generacion', $u->id)->whereBetween('fecha', [$desde, $hasta])
            ->where(fn ($w) => $w->whereNull('incidencia')->orWhere('incidencia', 0))
            ->get(['fecha', 'id_rama', 'created_at']);
        $ratificaciones = DB::table('turnos')
            ->where('user_id', $u->id)->where('tipo', 'Ratificación')->where('estatus', 'like', 'Concluida%')
            ->whereBetween('fecha', [$desde, $hasta])->pluck('fecha');
        $cumplimientos = DB::table('pago_solicitud')
            ->where('user_id', $u->id)->where('estatus', '!=', 'Pendiente')
            ->whereBetween('fecha', [$desde, $hasta])->pluck('fecha');

        $nSol = $solicitudes->count();
        $total = $nSol + $ratificaciones->count() + $cumplimientos->count();
        if ($total === 0) {
            return null;
        }
        $nombre = self::nombre($u);
        $ramas = $nSol ? self::topRamas($solicitudes->pluck('id_rama')) : [];
        $horas = $nSol ? self::porHora($solicitudes->pluck('created_at')) : [];
        $horaTop = $horas ? array_search(max($horas), $horas, true) : null;
        $racha = self::racha($solicitudes->pluck('fecha')->merge($ratificaciones)->merge($cumplimientos));
        $atencion = self::tiempoAtencion($u, $desde, $hasta);

        $sello = $total >= 500 ? ['Fuiste<br><em>imparable</em>', 'Fuiste imparable'] : ['Paso<br><em>firme</em>', 'Paso firme'];
        $par = array_values(array_filter([
            $ratificaciones->count() ? [$ratificaciones->count(), 'ratificaciones'] : null,
            $cumplimientos->count() ? [$cumplimientos->count(), 'cumplimientos'] : null,
        ]));

        return [
            ['tipo' => 'intro', 'kicker' => $nombre.', esto fue', 'sub' => 'Tu año en el módulo, en números.'],
            $nSol ? ['tipo' => 'numero', 'kicker' => 'Este año capturaste', 'valor' => $nSol, 'label' => $nSol === 1 ? 'solicitud' : 'solicitudes',
                'sub' => 'Cada una es una persona que empezó su conciliación contigo.'] : null,
            count($par) === 2 ? ['tipo' => 'par', 'kicker' => $nSol ? 'Y además atendiste' : 'Este año atendiste', 'a' => $par[0], 'b' => $par[1]]
                : (count($par) === 1 ? ['tipo' => 'numero', 'kicker' => $nSol ? 'Y además atendiste' : 'Este año atendiste', 'valor' => $par[0][0], 'label' => $par[0][1]] : null),
            $ramas ? ['tipo' => 'top', 'kicker' => 'La rama que más te tocó', 'titulo' => $ramas[0][0], 'datos' => $ramas] : null,
            $horaTop !== null ? ['tipo' => 'barras', 'kicker' => 'Tu hora pico', 'titulo' => 'A las '.$horaTop.':00 eras imparable',
                'datos' => array_map(fn ($h, $v) => [$h.':00', $v], array_keys($horas), $horas)] : null,
            $racha['dias'] >= 2 ? ['tipo' => 'numero', 'kicker' => 'Tu mejor racha', 'valor' => $racha['dias'], 'label' => 'días hábiles seguidos',
                'sub' => 'Del '.self::fechaCorta($racha['desde']).' al '.self::fechaCorta($racha['hasta']).', sin parar.'] : null,
            $atencion ? ['tipo' => 'numero', 'kicker' => 'Tiempo promedio de atención', 'valor' => $atencion['minutos'], 'label' => 'minutos',
                'sub' => 'En '.self::n($atencion['n']).' atenciones registradas en Mi módulo.', 'nota' => 'Se mide desde '.self::mesDe($atencion['desde']).', con Mi módulo.'] : null,
            ['tipo' => 'sello', 'kicker' => 'Tu '.$anio.' en una frase', 'sello' => $sello[0], 'sub' => self::n($total).' trámites pasaron por tus manos.'],
            ['tipo' => 'final', 'sello' => $sello[1], 'datos' => array_slice(array_values(array_filter([
                $nSol ? [self::n($nSol), 'solicitudes'] : null,
                $ratificaciones->count() ? [self::n($ratificaciones->count()), 'ratificaciones'] : null,
                $cumplimientos->count() ? [self::n($cumplimientos->count()), 'cumplimientos'] : null,
                $racha['dias'] >= 2 ? [(string) $racha['dias'], 'días de racha'] : null,
                $horaTop !== null ? [$horaTop.':00', 'tu hora pico'] : null,
            ])), 0, 4)],
        ];
    }

    private static function orientador(User $u, int $anio): ?array
    {
        [$desde, $hasta] = self::rango($anio);

        // Quien atendió (Mi módulo) o, en las de antes de ese registro, a quien se le asignó.
        $citas = DB::table('recepcion')
            ->where('estatus', 'atendido')->whereBetween('fecha', [$desde, $hasta])
            ->where(fn ($q) => $q->where('atendido_por', $u->id)->orWhere(fn ($v) => $v->whereNull('atendido_por')->where('auxiliar', $u->id)))
            ->when(Schema::hasColumn('recepcion', 'es_prueba'), fn ($q) => $q->where(fn ($p) => $p->whereNull('es_prueba')->orWhere('es_prueba', 0)))
            ->get(['fecha', 'tipo', 'municipio', 'llego_tarde']);

        $total = $citas->count();
        if ($total === 0) {
            return null;
        }
        $nombre = self::nombre($u);
        $asesorias = $citas->whereIn('tipo', ['Asesoría', 'Asesoria'])->count();
        $solicitudes = $citas->where('tipo', 'Solicitud')->count();
        $municipios = self::topMunicipios($citas->pluck('municipio'));
        $porFecha = $citas->countBy(fn ($c) => substr((string) $c->fecha, 0, 10))->sortDesc();
        $tarde = $citas->filter(fn ($c) => (bool) $c->llego_tarde)->count();

        return [
            ['tipo' => 'intro', 'kicker' => $nombre.', esto fue', 'sub' => 'Tu año orientando a la gente del Centro.'],
            ['tipo' => 'numero', 'kicker' => 'Este año atendiste a', 'valor' => $total, 'label' => $total === 1 ? 'persona' : 'personas',
                'sub' => 'Cada una salió sabiendo qué seguía.'],
            ($asesorias && $solicitudes) ? ['tipo' => 'par', 'kicker' => 'Así se repartieron', 'a' => [$asesorias, 'asesorías'], 'b' => [$solicitudes, 'solicitudes iniciadas']] : null,
            $municipios ? ['tipo' => 'top', 'kicker' => 'De dónde vinieron', 'titulo' => $municipios[0][0], 'datos' => $municipios] : null,
            ['tipo' => 'numero', 'kicker' => 'Tu día más lleno', 'valor' => (int) $porFecha->first(), 'label' => 'personas',
                'sub' => 'El '.self::fechaCorta($porFecha->keys()->first()).'. Ese día nadie se fue sin respuesta.'],
            $tarde ? ['tipo' => 'numero', 'kicker' => 'Llegaron tarde y aun así los atendiste:', 'valor' => $tarde, 'label' => $tarde === 1 ? 'persona' : 'personas'] : null,
            ['tipo' => 'sello', 'kicker' => 'Tu '.$anio.' en una frase', 'sello' => 'La brújula<br>del <em>Centro</em>', 'sub' => 'Mostraste el camino a '.self::n($total).' personas.'],
            ['tipo' => 'final', 'sello' => 'La brújula del Centro', 'datos' => array_slice(array_values(array_filter([
                [self::n($total), 'personas'],
                $asesorias ? [self::n($asesorias), 'asesorías'] : null,
                $solicitudes ? [self::n($solicitudes), 'solicitudes'] : null,
                $municipios ? [$municipios[0][0], 'municipio más atendido'] : null,
            ])), 0, 4)],
        ];
    }

    /** Las cifras del Centro (una sola vez para todos). */
    private static function general(User $u, int $anio): array
    {
        $cifras = Cache::remember('resumen_anual.'.$anio.'.centro.'.now()->toDateString(), now()->addHours(self::CACHE_HORAS), function () use ($anio) {
            [$desde, $hasta] = self::rango($anio);

            $atendidas = DB::table('recepcion')->where('estatus', 'atendido')->whereBetween('fecha', [$desde, $hasta])
                ->when(Schema::hasColumn('recepcion', 'es_prueba'), fn ($q) => $q->where(fn ($p) => $p->whereNull('es_prueba')->orWhere('es_prueba', 0)));
            $porMes = array_fill(1, 12, 0);
            foreach ((clone $atendidas)->selectRaw(self::sqlMes('fecha').' AS m, COUNT(*) AS n')->groupBy('m')->get() as $f) {
                $porMes[(int) $f->m] = (int) $f->n;
            }
            $municipios = (clone $atendidas)->whereNotNull('municipio')
                ->select('municipio', DB::raw('COUNT(*) AS n'))->groupBy('municipio')->orderByDesc('n')->limit(5)->get();
            $nombres = DB::table('municipios')->whereIn('id', $municipios->pluck('municipio'))->pluck('nombre', 'id');

            $solicitudes = DB::table('seer_general')->whereBetween('fecha', [$desde, $hasta])
                ->where(fn ($w) => $w->whereNull('incidencia')->orWhere('incidencia', 0));
            $ramas = (clone $solicitudes)->select('id_rama', DB::raw('COUNT(*) AS n'))->groupBy('id_rama')->orderByDesc('n')->limit(5)->get();
            $nSol = (clone $solicitudes)->count();

            $res = DB::table('seer_conciliadores')->whereBetween('fecha', [$desde, $hasta])
                ->selectRaw("SUM(CASE WHEN estatus_conciliacion = 'Conciliacion' THEN 1 ELSE 0 END) AS conciliados, SUM(CASE WHEN estatus_conciliacion IN ('Conciliacion', 'No conciliacion') THEN 1 ELSE 0 END) AS resueltas")
                ->first();

            return [
                'atendidas'     => array_sum($porMes),
                'porMes'        => $porMes,
                'municipios'    => $municipios->map(fn ($m) => [Str::title(mb_strtolower((string) ($nombres[$m->municipio] ?? 'Sin municipio'))), (int) $m->n])->all(),
                'solicitudes'   => $nSol,
                'ramas'         => $ramas->map(fn ($r) => [self::nombreRama($r->id_rama), $nSol ? (int) round($r->n / $nSol * 100) : 0])->all(),
                'conciliados'   => (int) ($res->conciliados ?? 0),
                'resueltas'     => (int) ($res->resueltas ?? 0),
                'ratificados'   => DB::table('turnos')->where('tipo', 'Ratificación')->where('estatus', 'like', 'Concluida%')->whereBetween('fecha', [$desde, $hasta])->count(),
                'notificaciones' => DB::table('seer_citados')->whereIn('estatus', DesempenoNotificadores::EXITOSAS)->whereBetween('fecha', [$desde, $hasta])->count(),
            ];
        });

        $c = $cifras;
        $mesTop = $c['atendidas'] ? array_search(max($c['porMes']), $c['porMes'], true) : null;
        $municipioTop = $c['municipios'][0][0] ?? null;

        return [
            ['tipo' => 'intro', 'kicker' => 'Este fue el CCL Michoacán en', 'sub' => 'Lo que logramos juntos, en las seis sedes.'],
            $c['atendidas'] ? ['tipo' => 'numero', 'kicker' => 'Este año atendimos a', 'valor' => $c['atendidas'], 'label' => 'personas',
                'sub' => 'En Morelia, Uruapan, Zamora, Zitácuaro, Lázaro Cárdenas y Sahuayo.'] : null,
            $c['solicitudes'] ? ['tipo' => 'numero', 'kicker' => 'Recibimos', 'valor' => $c['solicitudes'], 'label' => 'solicitudes',
                'sub' => 'Cada una, un conflicto laboral que buscó un acuerdo antes de llegar a juicio.'] : null,
            $c['resueltas'] ? ['tipo' => 'medidor', 'kicker' => 'Y este año se conciliaron', 'valor' => $c['conciliados'], 'total' => $c['resueltas'],
                'titulo' => self::n($c['conciliados']).' casos', 'sub' => 'De las audiencias con resultado, las que terminaron en convenio.'] : null,
            ($c['ratificados'] || $c['notificaciones']) ? ['tipo' => 'par', 'kicker' => 'Además', 'a' => [$c['ratificados'], 'convenios ratificados'], 'b' => [$c['notificaciones'], 'notificaciones entregadas']] : null,
            $c['municipios'] ? ['tipo' => 'top', 'kicker' => 'El municipio más atendido', 'titulo' => $municipioTop,
                'datos' => array_map(fn ($m) => [$m[0], self::n($m[1])], $c['municipios'])] : null,
            $mesTop ? ['tipo' => 'meses', 'kicker' => 'El mes con más gente', 'titulo' => ucfirst(self::MESES[$mesTop]).', con '.self::n($c['porMes'][$mesTop]).' personas',
                'datos' => array_values($c['porMes'])] : null,
            $c['ramas'] ? ['tipo' => 'top', 'kicker' => 'La rama con más solicitudes', 'titulo' => $c['ramas'][0][0],
                'datos' => array_map(fn ($r) => [$r[0], $r[1].' %'], $c['ramas'])] : null,
            ['tipo' => 'sello', 'kicker' => $anio.' en una frase', 'sello' => 'Más acuerdos,<br><em>menos juicios</em>', 'sub' => 'Gracias por ser parte de esto, '.self::nombre($u).'.'],
            ['tipo' => 'final', 'sello' => 'Más acuerdos, menos juicios', 'datos' => array_slice(array_values(array_filter([
                $c['atendidas'] ? [self::n($c['atendidas']), 'personas atendidas'] : null,
                $c['resueltas'] ? [self::n($c['conciliados']), 'casos conciliados'] : null,
                $c['notificaciones'] ? [self::n($c['notificaciones']), 'notificaciones'] : null,
                $municipioTop ? [$municipioTop, 'municipio más atendido'] : null,
                $c['solicitudes'] ? [self::n($c['solicitudes']), 'solicitudes'] : null,
            ])), 0, 4)],
        ];
    }

    // ---------------------------------------------------------------------
    // Cálculos
    // ---------------------------------------------------------------------

    private static function rango(int $anio): array
    {
        return [$anio.'-01-01', $anio.'-12-31 23:59:59'];
    }

    private static function sqlMes(string $col): string
    {
        return DB::getDriverName() === 'sqlite' ? "CAST(strftime('%m', $col) AS INTEGER)" : "MONTH($col)";
    }

    /** [1..12 => n] */
    private static function porMes(Collection $fechas): array
    {
        $m = array_fill(1, 12, 0);
        foreach ($fechas as $f) {
            if ($f) {
                $m[(int) substr((string) $f, 5, 2)]++;
            }
        }

        return $m;
    }

    /** [1 (lunes)..7 => n], sin el domingo ni el sábado si no hubo. */
    private static function porDiaSemana(Collection $fechas): array
    {
        $d = array_fill(1, 6, 0);
        foreach ($fechas as $f) {
            if ($f) {
                $n = Carbon::parse($f)->dayOfWeekIso;
                if ($n <= 6) {
                    $d[$n]++;
                }
            }
        }
        if ($d[6] === 0) {
            unset($d[6]);
        }

        return $d;
    }

    private static function filasDias(array $porDia): array
    {
        $filas = [];
        foreach ($porDia as $n => $v) {
            $filas[] = [self::DIAS[$n], $v];
        }

        return $filas;
    }

    /** Horas de 7 a 18 con su cuenta (sólo las que tuvieron algo, en orden). */
    private static function porHora(Collection $momentos): array
    {
        $h = [];
        foreach ($momentos as $m) {
            if ($m) {
                $hora = (int) Carbon::parse($m)->format('G');
                if ($hora >= 7 && $hora <= 18) {
                    $h[$hora] = ($h[$hora] ?? 0) + 1;
                }
            }
        }
        ksort($h);

        return $h;
    }

    /** La racha más larga de días hábiles seguidos con actividad. */
    private static function racha(Collection $fechas): array
    {
        $dias = $fechas->filter()->map(fn ($f) => substr((string) $f, 0, 10))->unique()->sort()->values();
        $mejor = ['dias' => 0, 'desde' => null, 'hasta' => null];
        $actual = 0;
        $inicio = null;
        $previo = null;
        foreach ($dias as $d) {
            $fecha = Carbon::parse($d);
            if ($fecha->isWeekend()) {
                continue;
            }
            $seguido = $previo && $previo->copy()->addWeekday()->isSameDay($fecha);
            $actual = $seguido ? $actual + 1 : 1;
            $inicio = $seguido ? $inicio : $d;
            if ($actual > $mejor['dias']) {
                $mejor = ['dias' => $actual, 'desde' => $inicio, 'hasta' => $d];
            }
            $previo = $fecha;
        }

        return $mejor;
    }

    /** Minutos promedio de atención en Mi módulo (de iniciar a terminar). */
    private static function tiempoAtencion(User $u, string $desde, string $hasta): ?array
    {
        if (! Schema::hasColumn('recepcion', 'atencion_fin_at')) {
            return null;
        }
        $filas = DB::table('recepcion')
            ->where('atendido_por', $u->id)->whereBetween('fecha', [$desde, $hasta])
            ->whereNotNull('atencion_inicio_at')->whereNotNull('atencion_fin_at')
            ->get(['atencion_inicio_at', 'atencion_fin_at']);
        // Sin las que se quedaron abiertas horas: no son tiempo de atención real.
        $minutos = $filas->map(fn ($f) => Carbon::parse($f->atencion_inicio_at)->diffInMinutes(Carbon::parse($f->atencion_fin_at)))
            ->filter(fn ($m) => $m >= 1 && $m <= 180);
        if ($minutos->count() < 5) {
            return null;
        }

        return ['minutos' => (int) round($minutos->avg()), 'n' => $minutos->count(), 'desde' => $filas->min('atencion_inicio_at')];
    }

    private static function topRamas(Collection $ids): array
    {
        $total = $ids->count();

        return $ids->filter()->countBy()->sortDesc()->take(5)
            ->map(fn ($n, $id) => [self::nombreRama($id), (int) round($n / $total * 100).' %'])
            ->values()->all();
    }

    private static function topMunicipios(Collection $ids): array
    {
        $conteo = $ids->filter()->countBy()->sortDesc()->take(5);
        $nombres = DB::table('municipios')->whereIn('id', $conteo->keys())->pluck('nombre', 'id');

        return $conteo->map(fn ($n, $id) => [Str::title(mb_strtolower((string) ($nombres[$id] ?? 'Sin municipio'))), self::n($n)])->values()->all();
    }

    private static function nombreRama($id): string
    {
        static $ramas = null;
        $ramas ??= DB::table('catalogo_rama')->pluck('rama_industrial', 'id');
        $n = trim((string) ($ramas[$id] ?? ''));

        return $n !== '' ? Str::ucfirst(mb_strtolower($n)) : 'Sin rama';
    }

    private static function diasHabiles(int $anio): int
    {
        $fin = Carbon::parse(min(now()->toDateString(), $anio.'-12-31'));
        $ini = Carbon::parse($anio.'-01-01');

        return $fin->lt($ini) ? 1 : max(1, $ini->diffInWeekdays($fin) + 1);
    }

    private static function sala($sala): string
    {
        $s = trim((string) $sala);

        return ctype_digit($s) ? 'Sala '.$s : Str::ucfirst(mb_strtolower($s));
    }

    // ---------------------------------------------------------------------
    // Texto
    // ---------------------------------------------------------------------

    public static function nombre(User $u): string
    {
        $limpio = Str::title(mb_strtolower(preg_replace('/\s+/', ' ', trim((string) $u->name))));

        return explode(' ', $limpio)[0] ?: $limpio;
    }

    private static function iniciales(User $u): string
    {
        $partes = array_values(array_filter(explode(' ', preg_replace('/\s+/', ' ', trim((string) $u->name)))));

        return mb_strtoupper(mb_substr($partes[0] ?? '', 0, 1).mb_substr($partes[1] ?? '', 0, 1));
    }

    public static function rolVisible(User $u): string
    {
        $rol = match (self::perfil($u)) {
            'conciliador' => 'Conciliación',
            'orientador'  => 'Orientación',
            'auxiliar'    => 'Auxiliar',
            default       => (string) ($u->getRoleNames()->first() ?? ''),
        };
        $sede = trim((string) ($u->delegacion ?? ''));

        return trim($rol.($sede !== '' ? ' · '.$sede : ''), ' ·');
    }

    private static function n($v): string
    {
        return number_format((int) $v);
    }

    private static function decimal(float $v): string
    {
        return rtrim(rtrim(number_format($v, 1), '0'), '.');
    }

    private static function fechaCorta($fecha): string
    {
        $f = Carbon::parse($fecha);

        return $f->day.' de '.self::MESES[$f->month];
    }

    private static function fechaLarga(Carbon $f): string
    {
        return $f->day.' de '.self::MESES[$f->month].' de '.$f->year;
    }

    private static function mesDe($fecha): string
    {
        $f = Carbon::parse($fecha);

        return self::MESES[$f->month].' de '.$f->year;
    }
}
