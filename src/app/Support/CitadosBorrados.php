<?php

namespace App\Support;

use App\Models\CitadoBorrado;
use App\Models\SeerCitados;
use Illuminate\Support\Facades\Log;

/**
 * Borrado de citados al editar una solicitud o audiencia.
 *
 * El botón "Eliminar" no borra en ese momento: marca el citado en la sesión
 * (citados_edicion_delete) y el borrado real ocurre al guardar la pantalla.
 * Aquí se concentran las dos reglas de ese borrado:
 *
 *  - Una solicitud nunca se queda sin citados: no se deja marcar el último
 *    y, al guardar, se vuelve a revisar antes de confirmar el cambio.
 *  - Cada citado que se borra de la base queda en el historial
 *    (citados_borrados) con su motivo, quién lo borró, su IP y la hora.
 */
class CitadosBorrados
{
    public const SESION_IDS = 'citados_edicion_delete';
    public const SESION_MOTIVOS = 'citados_edicion_delete_motivos';
    public const SESION_NUEVOS = 'citados_edicion_new';

    public const MOTIVO_MINIMO = 10;

    public const MENSAJE_ULTIMO = 'No se puede eliminar el único citado de la solicitud. Agregue otro citado antes de eliminar este.';
    public const MENSAJE_SIN_CITADOS = 'La solicitud debe tener al menos un citado.';

    /**
     * Marca un citado para borrarse al guardar. Devuelve el mensaje de error
     * si no se puede, o null si quedó marcado.
     */
    public static function marcar(int $idSolicitud, string $idCitado, ?string $motivo): ?string
    {
        // Marcar otra vez el mismo citado (doble clic, reenviar el formulario) no es
        // quitar otro: ya no cuenta en restantes() y daría un "es el único" falso.
        $esNuevo = str_starts_with($idCitado, 'new_');
        $nuevos = session(self::SESION_NUEVOS, []);
        $yaMarcado = $esNuevo
            ? ! collect($nuevos)->contains(fn ($c) => ($c['id'] ?? null) === $idCitado)
            : in_array($idCitado, array_map('strval', session(self::SESION_IDS, [])), true);

        if (! $yaMarcado && self::restantes($idSolicitud) <= 1) {
            return self::MENSAJE_ULTIMO;
        }

        // Citado agregado en esta edición: todavía no está en la base, sólo se quita de la sesión.
        if ($esNuevo) {
            $nuevos = array_values(array_filter(
                $nuevos,
                fn ($c) => ($c['id'] ?? null) !== $idCitado
            ));
            session([self::SESION_NUEVOS => $nuevos]);

            return null;
        }

        $existe = SeerCitados::where('id_solicitud', $idSolicitud)->whereKey((int) $idCitado)->exists();
        if (! $existe) {
            return 'El citado no pertenece a esta solicitud.';
        }

        $motivo = trim((string) $motivo);
        if (mb_strlen($motivo) < self::MOTIVO_MINIMO) {
            return 'Escriba el motivo por el que se elimina el citado (al menos ' . self::MOTIVO_MINIMO . ' caracteres).';
        }

        $ids = session(self::SESION_IDS, []);
        if (! in_array((string) $idCitado, array_map('strval', $ids), true)) {
            $ids[] = $idCitado;
        }
        $motivos = session(self::SESION_MOTIVOS, []);
        $motivos[(string) $idCitado] = mb_substr($motivo, 0, 1000);

        session([self::SESION_IDS => $ids, self::SESION_MOTIVOS => $motivos]);

        return null;
    }

    /**
     * Modelo (sin guardar) de un citado agregado en esta edición, para pintarlo
     * en la pantalla con su id temporal "new_...". El id se declara como texto:
     * Eloquent lo convierte a entero y "new_..." quedaría en 0, con lo que al
     * guardar o eliminar el citado parecería de otra solicitud.
     */
    public static function nuevoDeSesion(array $datos): SeerCitados
    {
        $citado = new SeerCitados($datos);
        $citado->setKeyType('string');
        $citado->id = $datos['id'];

        return $citado;
    }

    /**
     * Citados que le quedarían a la solicitud si se guardara ahora: los de la
     * base, menos los marcados para borrar, más los agregados en esta edición.
     */
    public static function restantes(int $idSolicitud): int
    {
        $enBase = SeerCitados::where('id_solicitud', $idSolicitud)->pluck('id')->map(fn ($id) => (string) $id);
        $marcados = array_map('strval', session(self::SESION_IDS, []));
        $nuevos = collect(session(self::SESION_NUEVOS, []))
            ->filter(fn ($c) => (int) ($c['id_solicitud'] ?? $idSolicitud) === $idSolicitud)
            ->count();

        return $enBase->reject(fn ($id) => in_array($id, $marcados, true))->count() + $nuevos;
    }

    /**
     * Ids marcados para borrar que sí son de esta solicitud.
     */
    public static function marcadosDe(int $idSolicitud): array
    {
        $ids = array_filter(session(self::SESION_IDS, []), fn ($id) => ! str_starts_with((string) $id, 'new_'));
        if (empty($ids)) {
            return [];
        }

        return SeerCitados::where('id_solicitud', $idSolicitud)
            ->whereIn('id', array_map('intval', $ids))
            ->pluck('id')
            ->all();
    }

    /**
     * Guarda en el historial los citados indicados, tal como están antes de
     * borrarlos. Llamarlo dentro de la misma transacción que el borrado.
     */
    public static function registrar(int $idSolicitud, array $ids, string $pantalla): void
    {
        if (empty($ids)) {
            return;
        }

        $motivos = session(self::SESION_MOTIVOS, []);
        $usuario = auth()->user();
        $ahora = now();

        $citados = SeerCitados::where('id_solicitud', $idSolicitud)->whereIn('id', $ids)->get();
        foreach ($citados as $citado) {
            CitadoBorrado::create([
                'id_solicitud'  => $idSolicitud,
                'id_citado'     => $citado->id,
                'nombre_citado' => mb_substr(trim(preg_replace('/\s+/', ' ', "{$citado->nombre} {$citado->primer_apellido} {$citado->segundo_apellido}")), 0, 255),
                'motivo'        => $motivos[(string) $citado->id] ?? 'Sin motivo registrado',
                'pantalla'      => $pantalla,
                'user_id'       => $usuario?->id,
                'user_name'     => $usuario?->name,
                'ip'            => request()->ip(),
                'datos_citado'  => $citado->getAttributes(),
                'borrado_at'    => $ahora,
            ]);
        }

        Log::info('Citados borrados', [
            'id_solicitud' => $idSolicitud,
            'ids'          => $citados->pluck('id')->all(),
            'pantalla'     => $pantalla,
            'user_id'      => $usuario?->id,
        ]);
    }

    /** Limpia lo marcado en la sesión después de guardar. */
    public static function limpiarSesion(): void
    {
        session()->forget([self::SESION_IDS, self::SESION_MOTIVOS, self::SESION_NUEVOS]);
    }
}
