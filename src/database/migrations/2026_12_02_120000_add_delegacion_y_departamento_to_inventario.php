<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inventario (dispositivos y consumibles): delegación a la que pertenece el
 * bien (Morelia, Uruapan, Zamora, Sahuayo, Lázaro Cárdenas, Zitácuaro; como
 * users.delegacion) y departamento (Sistemas o Administrativo). Ver
 * InventarioDispositivo::DELEGACIONES y ::DEPARTAMENTOS.
 * Quedan nulas en lo ya capturado: se piden al volver a guardar cada renglón.
 */
return new class extends Migration
{
    private const TABLAS = ['inventario_dispositivos', 'inventario_consumibles'];

    public function up(): void
    {
        foreach (self::TABLAS as $tabla) {
            if (Schema::hasColumn($tabla, 'delegacion')) {
                continue;
            }
            Schema::table($tabla, function (Blueprint $table) {
                $table->string('delegacion', 40)->nullable()->after('ubicacion');
                $table->string('departamento', 20)->nullable()->after('delegacion');
                $table->index('delegacion');
                $table->index('departamento');
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLAS as $tabla) {
            if (! Schema::hasColumn($tabla, 'delegacion')) {
                continue;
            }
            Schema::table($tabla, function (Blueprint $table) {
                $table->dropIndex(['delegacion']);
                $table->dropIndex(['departamento']);
                $table->dropColumn(['delegacion', 'departamento']);
            });
        }
    }
};
