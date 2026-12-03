<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Inventario de dispositivos: sermich indica que el bien se encontró en la
 * documentación del SERMICH. Se marca con su propio check en la tabla
 * (InventarioController::sermich), queda en el historial y en "Exportar datos"
 * se puede pedir sólo lo marcado.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('inventario_dispositivos', 'sermich')) {
            return;
        }

        Schema::table('inventario_dispositivos', function (Blueprint $table) {
            $table->boolean('sermich')->default(false)->after('disponible');
            $table->index('sermich');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('inventario_dispositivos', 'sermich')) {
            return;
        }

        Schema::table('inventario_dispositivos', function (Blueprint $table) {
            $table->dropIndex(['sermich']);
            $table->dropColumn('sermich');
        });
    }
};
