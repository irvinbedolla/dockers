<?php

namespace App\Support;

use App\Models\DiasInhabiles;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Desbloquear un solo día de un bloqueo (dias_inhabiles) que abarca un rango,
 * desde Administración → Sedes → Calendario.
 *
 * El bloqueo se parte para que ese día quede fuera:
 *   - si es de un solo día, se elimina;
 *   - si el día es la orilla, se recorre el inicio o el final;
 *   - si está en medio, queda en dos: hasta el día anterior y desde el siguiente.
 *
 * Con $solo (un módulo) y un bloqueo de "Todos", ese día se libera sólo para
 * ese módulo: los demás módulos siguen bloqueados ese día con el mismo
 * régimen y horario.
 */
class BloqueosSede
{
    /** Módulos que se pueden bloquear por separado (los de "Todos"). */
    public const MODULOS = ['Audiencias', 'Ratificaciones', 'Cumplimientos'];

    /** @return string mensaje para el usuario */
    public static function desbloquearDia(DiasInhabiles $b, string $fecha, ?string $solo = null): string
    {
        $dia = Carbon::parse($fecha)->startOfDay();
        $inicio = Carbon::parse($b->fecha_inicio)->startOfDay();
        $final = Carbon::parse($b->fecha_final)->startOfDay();
        if ($dia->lt($inicio) || $dia->gt($final)) {
            throw new \InvalidArgumentException('Ese día no está dentro del bloqueo.');
        }
        $solo = $b->tipo === 'Todos' && in_array($solo, self::MODULOS, true) ? $solo : null;

        DB::transaction(function () use ($b, $dia, $inicio, $final, $solo) {
            if ($inicio->eq($final)) {
                $copia = $b->replicate();
                $b->delete();
            } elseif ($dia->eq($inicio)) {
                $copia = $b->replicate();
                $b->update(['fecha_inicio' => $dia->copy()->addDay()->toDateString()]);
            } elseif ($dia->eq($final)) {
                $copia = $b->replicate();
                $b->update(['fecha_final' => $dia->copy()->subDay()->toDateString()]);
            } else {
                $copia = $b->replicate();
                $despues = $b->replicate();
                $despues->fecha_inicio = $dia->copy()->addDay()->toDateString();
                $despues->save();
                $b->update(['fecha_final' => $dia->copy()->subDay()->toDateString()]);
            }

            // Sólo se libera un módulo: los otros vuelven a quedar bloqueados ese día.
            if ($solo) {
                foreach (array_diff(self::MODULOS, [$solo]) as $modulo) {
                    $nuevo = $copia->replicate();
                    $nuevo->fecha_inicio = $dia->toDateString();
                    $nuevo->fecha_final = $dia->toDateString();
                    $nuevo->tipo = $modulo;
                    $nuevo->save();
                }
            }
        });

        $texto = $dia->locale('es')->isoFormat('dddd D [de] MMMM');

        return $solo
            ? 'Listo: el '.$texto.' quedó libre para '.$solo.'; los demás módulos siguen bloqueados ese día.'
            : 'Listo: el '.$texto.' ya no está bloqueado'.($b->tipo && $b->tipo !== 'Todos' ? ' para '.$b->tipo : '').'.';
    }
}
