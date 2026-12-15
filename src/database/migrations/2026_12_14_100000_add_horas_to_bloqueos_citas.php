<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Bloqueo por horas en el calendario de citas de una persona (Administración
 * → Módulos, "Días bloqueados"). Hasta ahora sólo se bloqueaba el día entero;
 * ahora también uno o varios horarios de un día (los de Horarios de citas de
 * los trámites del módulo).
 *
 *  - hora_inicio / hora_fin vacías: el día entero (como hasta ahora).
 *  - con horas: sólo ese rango; una cita queda bloqueada si se encima con él.
 *
 * El único pasa de (user_id, fecha) a (user_id, fecha, hora_inicio) para
 * guardar varios horarios el mismo día. Re-ejecutable.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bloqueos_citas')) {
            return;
        }

        if (! Schema::hasColumn('bloqueos_citas', 'hora_inicio')) {
            Schema::table('bloqueos_citas', function (Blueprint $table) {
                $table->time('hora_inicio')->nullable()->after('fecha');
                $table->time('hora_fin')->nullable()->after('hora_inicio');
            });
        }

        $indices = collect(Schema::getIndexes('bloqueos_citas'))->pluck('name');

        // Primero el único nuevo (empieza por user_id) y luego se quita el viejo.
        if (! $indices->contains('bloqueos_citas_user_fecha_hora_unique')) {
            Schema::table('bloqueos_citas', function (Blueprint $table) {
                $table->unique(['user_id', 'fecha', 'hora_inicio'], 'bloqueos_citas_user_fecha_hora_unique');
            });
        }
        if ($indices->contains('bloqueos_citas_user_id_fecha_unique')) {
            Schema::table('bloqueos_citas', function (Blueprint $table) {
                $table->dropUnique('bloqueos_citas_user_id_fecha_unique');
            });
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('bloqueos_citas') || ! Schema::hasColumn('bloqueos_citas', 'hora_inicio')) {
            return;
        }

        // Los bloqueos por horas no caben en el esquema viejo (un renglón por día).
        \Illuminate\Support\Facades\DB::table('bloqueos_citas')->whereNotNull('hora_inicio')->delete();

        Schema::table('bloqueos_citas', function (Blueprint $table) {
            $table->unique(['user_id', 'fecha']);
        });
        Schema::table('bloqueos_citas', function (Blueprint $table) {
            $table->dropUnique('bloqueos_citas_user_fecha_hora_unique');
            $table->dropColumn(['hora_inicio', 'hora_fin']);
        });
    }
};
