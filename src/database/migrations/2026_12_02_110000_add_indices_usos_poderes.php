<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Índices para saber en qué trámites se usó cada poder sin recorrer las
 * tablas completas: la columna "Usos" del listado (PoderController::
 * usosPorPoder) y poderes:diagnostico. Ninguna de estas columnas tenía.
 *
 * MySQL 8 los agrega en línea: las tablas se siguen leyendo y escribiendo
 * mientras se crean.
 *
 * Re-ejecutable: no crea uno si ya hay un índice con ese nombre o con esas
 * mismas columnas.
 */
return new class extends Migration
{
    private const INDICES = [
        ['turnos',           'idx_turnos_abogado',            ['idAbogado']],
        ['seer_citados',     'idx_citados_abogado_solicitud', ['id_abogado', 'id_solicitud']],
        ['seer_solicitante', 'idx_solicitante_poder',         ['poder_id']],
        ['audiencias',       'idx_audiencias_poder',          ['poder_id']],
    ];

    public function up(): void
    {
        foreach (self::INDICES as [$tabla, $nombre, $columnas]) {
            if (Schema::hasIndex($tabla, $nombre) || Schema::hasIndex($tabla, $columnas)) {
                continue;
            }
            Schema::table($tabla, fn (Blueprint $t) => $t->index($columnas, $nombre));
        }
    }

    public function down(): void
    {
        foreach (self::INDICES as [$tabla, $nombre]) {
            if (Schema::hasIndex($tabla, $nombre)) {
                Schema::table($tabla, fn (Blueprint $t) => $t->dropIndex($nombre));
            }
        }
    }
};
