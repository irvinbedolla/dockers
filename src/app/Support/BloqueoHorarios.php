<?php

namespace App\Support;

use App\Models\Modulo;
use App\Models\Recepcion;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Bloqueo por horas en el calendario de una persona (Administración →
 * Módulos, "Días bloqueados"; App\Models\BloqueoCita).
 *
 *  - horarios(): los horarios que se ofrecen para bloquear, los de Horarios
 *    de citas (horarios_citas) de los trámites que atiende el módulo:
 *    Solicitud y asesoría por un lado y Ratificación por otro (no empiezan
 *    a las mismas horas si se configuran distinto).
 *  - conflictos(): las citas que la persona ya tiene en lo que se quiere
 *    bloquear. Hay que reasignarlas antes de guardar el bloqueo.
 */
class BloqueoHorarios
{
    /**
     * Grupos de horarios del módulo. Si dos grupos tienen los mismos
     * horarios se muestran una sola vez, con las dos etiquetas.
     *
     * @return array<int, array{etiqueta: string, horas: array<int, array{inicio: string, fin: string}>}>
     */
    public static function horarios(Modulo $modulo): array
    {
        $grupos = collect(array_merge($modulo->tramites ?? [], $modulo->respaldo ?? []))
            ->map(fn ($t) => HorarioCitas::grupo($t, $t === AsignadorModulos::TRAMITE_EXCEPCION))
            ->unique()
            ->sortBy(fn ($g) => array_search($g, array_keys(HorarioCitas::GRUPOS), true))
            ->values();

        $salida = [];
        foreach ($grupos as $grupo) {
            $config = HorarioCitas::config($modulo->delegacion, $grupo === 'Excepción' ? null : $grupo, $grupo === 'Excepción');
            $horas = array_map(fn ($h) => [
                'inicio' => substr($h, 0, 5),
                'fin'    => Carbon::parse($h)->addMinutes((int) $config->duracion)->format('H:i'),
            ], HorarioCitas::horarios($config));
            if (! $horas) {
                continue;
            }

            $etiqueta = HorarioCitas::GRUPOS[$grupo] ?? $grupo;
            foreach ($salida as &$previo) {
                if ($previo['horas'] === $horas) {
                    $previo['etiqueta'] .= ' · '.$etiqueta;
                    continue 2;
                }
            }
            unset($previo);
            $salida[] = ['etiqueta' => $etiqueta, 'horas' => $horas];
        }

        return $salida;
    }

    /**
     * Los horarios elegidos ('HH:MM-HH:MM') que sí son del módulo, sin
     * repetir y en orden. Null si alguno no es suyo.
     *
     * @return array<int, array{inicio: string, fin: string}>|null
     */
    public static function rangosElegidos(Modulo $modulo, array $elegidos): ?array
    {
        $validos = [];
        foreach (self::horarios($modulo) as $grupo) {
            foreach ($grupo['horas'] as $h) {
                $validos[$h['inicio'].'-'.$h['fin']] = $h;
            }
        }

        $rangos = [];
        foreach ($elegidos as $e) {
            if (! is_string($e) || ! isset($validos[$e])) {
                return null;
            }
            $rangos[$e] = $validos[$e];
        }
        ksort($rangos);

        return array_values($rangos);
    }

    /**
     * Citas que todavía se pueden mover (pendientes o confirmadas, de hoy en
     * adelante) de la persona del módulo, o del módulo, en esos días; con
     * $rangos, sólo las que se enciman con alguno de esos horarios.
     *
     * @param  string[]  $dias  'Y-m-d'
     * @param  array<int, array{inicio: string, fin: string}>|null  $rangos  null: el día entero
     * @return Collection<int, Recepcion>
     */
    public static function conflictos(Modulo $modulo, array $dias, ?array $rangos, bool $bloquear = false): Collection
    {
        if (! $dias) {
            return collect();
        }

        $citas = Recepcion::query()
            ->whereIn('fecha', $dias)
            ->where('fecha', '>=', Carbon::today()->toDateString())
            ->whereIn('estatus', ReasignacionCita::MOVIBLES)
            ->where(fn ($q) => $q->where('modulo_id', $modulo->id)
                ->when($modulo->user_id, fn ($w) => $w->orWhere('auxiliar', $modulo->user_id)))
            ->when($bloquear, fn ($q) => $q->lockForUpdate())
            ->orderBy('fecha')
            ->orderBy('hora')
            ->get();

        if ($rangos === null) {
            return $citas;
        }

        $bloques = array_map(fn ($r) => [self::minutos($r['inicio']), self::minutos($r['fin'])], $rangos);

        return $citas->filter(function (Recepcion $c) use ($bloques) {
            $hora   = (string) $c->getRawOriginal('hora');
            $inicio = self::minutos($hora);
            $fin    = $inicio + max(1, AsignadorModulos::duracionCita((string) $c->delegacion, (object) [
                'hora' => $hora, 'hora_fin' => $c->getRawOriginal('hora_fin'), 'tipo' => $c->tipo, 'exepcion' => $c->exepcion,
            ]));
            foreach ($bloques as [$bIni, $bFin]) {
                if ($inicio < $bFin && $fin > $bIni) {
                    return true;
                }
            }

            return false;
        })->values();
    }

    private static function minutos(string $hora): int
    {
        return (int) substr($hora, 0, 2) * 60 + (int) substr($hora, 3, 2);
    }
}
