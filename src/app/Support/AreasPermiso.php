<?php

namespace App\Support;

use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Agrupa los permisos de Spatie por área del sistema a partir de su nombre:
 * "solicitudes_ver_documentos" es del área Solicitudes y su acción es
 * "Ver documentos". Lo usan la tabla de roles y el formulario de crear y
 * editar, para que los dos agrupen igual.
 */
final class AreasPermiso
{
    /**
     * Prefijos que no se leen bien capitalizados tal cual. Los de dos tramos
     * se revisan antes que los de uno: "por_notificar_editar" es del área
     * Por notificar, no de una área "Por".
     */
    private const NOMBRES = [
        'bloqueo_sede'    => 'Bloqueo de sede',
        'cambiar_fecha'   => 'Cambio de fechas',
        'casos_excepcion' => 'Casos de excepción',
        'por_notificar'   => 'Por notificar',
        'asesoria'        => 'Asesoría',
        'audiencia'       => 'Audiencias',
        'excepcion'       => 'Casos de excepción',
        'incidencia'      => 'Incidencias',
        'oficialia'       => 'Oficialía',
        'retroceso'       => 'Retrocesos',
        'sinotifico'      => 'SiNotifico',
    ];

    /** @return array{0: string, 1: string} [área, acción legible] */
    public static function separar(string $permiso): array
    {
        $tramos = explode('_', $permiso);
        $dos = implode('_', array_slice($tramos, 0, 2));

        if (count($tramos) > 2 && isset(self::NOMBRES[$dos])) {
            $area = self::NOMBRES[$dos];
            $resto = array_slice($tramos, 2);
        } else {
            $area = self::NOMBRES[$tramos[0]] ?? Str::ucfirst($tramos[0]);
            $resto = array_slice($tramos, 1);
        }

        $accion = $resto ? Str::ucfirst(implode(' ', $resto)) : Str::ucfirst($permiso);

        return [$area, $accion];
    }

    public static function area(string $permiso): string
    {
        return self::separar($permiso)[0];
    }

    /**
     * Los permisos agrupados por área, con las áreas en orden alfabético y
     * cada permiso con su acción legible en ->accion.
     *
     * @param  iterable<\Spatie\Permission\Models\Permission>  $permisos
     * @return Collection<string, Collection>
     */
    public static function agrupar(iterable $permisos): Collection
    {
        return collect($permisos)
            ->map(function ($permiso) {
                [$area, $accion] = self::separar($permiso->name);
                $permiso->area = $area;
                $permiso->accion = $accion;

                return $permiso;
            })
            ->groupBy('area')
            ->sortKeys(SORT_NATURAL | SORT_FLAG_CASE);
    }
}
