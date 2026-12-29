<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Escrito de solicitud de ratificación múltiple (PDF que se descarga al
 * terminar /ratificacion-multiple): el domicilio para oír y recibir
 * notificaciones, y en las pruebas los datos del formulario.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('ratificaciones_lotes', 'domicilio_notificaciones')) {
            Schema::table('ratificaciones_lotes', function (Blueprint $table) {
                $table->string('domicilio_notificaciones', 255)->nullable();
            });
        }
        if (! Schema::hasColumn('ratificaciones_multiples_pruebas', 'solicitud')) {
            Schema::table('ratificaciones_multiples_pruebas', function (Blueprint $table) {
                $table->json('solicitud')->nullable();   // datos del formulario en línea (modo prueba)
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('ratificaciones_multiples_pruebas', 'solicitud')) {
            Schema::table('ratificaciones_multiples_pruebas', fn (Blueprint $table) => $table->dropColumn('solicitud'));
        }
        if (Schema::hasColumn('ratificaciones_lotes', 'domicilio_notificaciones')) {
            Schema::table('ratificaciones_lotes', fn (Blueprint $table) => $table->dropColumn('domicilio_notificaciones'));
        }
    }
};
