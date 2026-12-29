<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pruebas de Ratificaciones Múltiples (Trámites > Ratificaciones Múltiples,
 * sólo Super Usuario). Tablas aparte a propósito: aquí no se toca turnos,
 * recepción, pagos ni folios reales, y se pueden vaciar cuando se quiera.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Si un intento anterior falló a medias (la migración no quedó registrada),
        // pudieron quedar estas tablas vacías: se quitan para crearlas bien.
        Schema::dropIfExists('ratificaciones_multiples_pruebas_trabajadores');
        Schema::dropIfExists('ratificaciones_multiples_pruebas');

        Schema::create('ratificaciones_multiples_pruebas', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('delegacion', 40);
            $table->date('fecha_audiencia');
            $table->time('hora_inicio');
            $table->unsignedSmallInteger('minutos')->default(15);   // por trabajador
            $table->unsignedBigInteger('conciliador_id')->nullable();
            $table->string('conciliador_nombre')->nullable();
            $table->unsignedBigInteger('poder_folio')->nullable();
            $table->string('empresa')->nullable();
            $table->json('encabezado')->nullable();                 // lo que trae el Excel arriba
            $table->json('errores')->nullable();                    // errores generales del archivo
            $table->string('archivo');                              // storage/app/ratificaciones_multiples_pruebas/...
            $table->string('archivo_nombre');
            $table->unsignedSmallInteger('trabajadores')->default(0);
            $table->decimal('monto_total', 14, 2)->default(0);
            $table->timestamps();

        });

        Schema::create('ratificaciones_multiples_pruebas_trabajadores', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('prueba_id');
            $table->unsignedSmallInteger('numero');
            $table->string('nombre_completo');
            $table->json('datos');                                  // el renglón leído (conceptos, mínimos, errores, avisos)
            $table->timestamps();

            // Nombres cortos a mano: MySQL no acepta identificadores de más de 64 caracteres.
            $table->foreign('prueba_id', 'rm_pruebas_trab_prueba_fk')->references('id')->on('ratificaciones_multiples_pruebas')->cascadeOnDelete();
            $table->index(['prueba_id', 'numero'], 'rm_pruebas_trab_prueba_numero_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ratificaciones_multiples_pruebas_trabajadores');
        Schema::dropIfExists('ratificaciones_multiples_pruebas');
    }
};
