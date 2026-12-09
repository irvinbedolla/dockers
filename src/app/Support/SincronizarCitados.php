<?php

namespace App\Support;

use App\Models\SeerCitados;
use Illuminate\Support\Collection;

/**
 * Guarda los citados de una solicitud con lo que trae el formulario de
 * edición, sin cambiarles el id.
 *
 * Antes cada pantalla borraba todos los citados de la solicitud y los volvía
 * a insertar: cada citado recibía un id nuevo (persona_fisica, exhortos,
 * comparecencias_sin_facultades y las diligencias de Sinotifico se quedaban
 * apuntando al id viejo) y se perdía todo lo que no venía en el formulario
 * (notificador, abogado, resultado de la diligencia, comparecencia...).
 *
 * Ahora, por cada renglón del formulario:
 *  - con id de un citado de la solicitud: se actualizan sólo los campos del
 *    formulario; el resto de columnas y el id se conservan;
 *  - sin id (o con id "new_..." de un citado agregado en esta edición): se crea.
 * Sólo se borran los citados marcados con "Eliminar" (CitadosBorrados), y
 * antes quedan en el historial. Un citado de la base que no viene en el
 * formulario y no está marcado NO se borra.
 */
class SincronizarCitados
{
    public const MENSAJE_FORMULARIO_VIEJO = 'La página de la solicitud estaba desactualizada y no se guardaron los citados. Recargue la página e intente de nuevo.';

    /**
     * @param  array  $ids    id_citado[] del formulario, en el mismo orden que $filas
     * @param  array  $filas  un arreglo de columnas por renglón del formulario
     * @param  array  $soloNuevos  columnas que se ponen únicamente al crear
     * @return Collection<SeerCitados>  los citados de la solicitud, en el orden del formulario
     *
     * @throws \DomainException si el formulario no corresponde a la solicitud
     */
    public static function sincronizar(int $idSolicitud, array $ids, array $filas, string $pantalla, array $soloNuevos = []): Collection
    {
        $filas = array_values($filas);
        $ids = array_values($ids);

        // Sin un id por renglón no se sabe qué citado es cuál: actualizar a
        // ciegas duplicaría o pisaría citados. Pasa con una página abierta
        // antes de este cambio.
        if (count($ids) !== count($filas)) {
            throw new \DomainException(self::MENSAJE_FORMULARIO_VIEJO);
        }

        $existentes = SeerCitados::where('id_solicitud', $idSolicitud)->get()->keyBy('id');
        $marcados = array_map('intval', CitadosBorrados::marcadosDe($idSolicitud));

        $usados = [];
        $resultado = collect();

        foreach ($filas as $i => $fila) {
            $id = trim((string) ($ids[$i] ?? ''));
            unset($fila['id'], $fila['id_solicitud'], $fila['created_at'], $fila['updated_at']);

            if ($id === '' || str_starts_with($id, 'new_')) {
                $citado = new SeerCitados();
                $citado->fill($soloNuevos);
                $citado->fill($fila);
                $citado->id_solicitud = $idSolicitud;
                $citado->save();
                $resultado->push($citado);
                continue;
            }

            if (! ctype_digit($id) || ! $existentes->has((int) $id)) {
                throw new \DomainException('Uno de los citados del formulario no pertenece a esta solicitud. Recargue la página e intente de nuevo.');
            }
            if (isset($usados[(int) $id])) {
                throw new \DomainException('El formulario trae el mismo citado dos veces. Recargue la página e intente de nuevo.');
            }
            $usados[(int) $id] = true;

            // Marcado con "Eliminar": se borra abajo aunque venga en el formulario.
            if (in_array((int) $id, $marcados, true)) {
                continue;
            }

            $citado = $existentes[(int) $id];
            $citado->fill($fila);
            $citado->save();
            $resultado->push($citado);
        }

        if (! empty($marcados)) {
            CitadosBorrados::registrar($idSolicitud, $marcados, $pantalla);
            SeerCitados::where('id_solicitud', $idSolicitud)->whereIn('id', $marcados)->delete();
        }

        // Una solicitud nunca se queda sin citados (quien llama revierte la transacción).
        if (! SeerCitados::where('id_solicitud', $idSolicitud)->exists()) {
            throw new \DomainException(CitadosBorrados::MENSAJE_SIN_CITADOS);
        }

        return $resultado;
    }
}
