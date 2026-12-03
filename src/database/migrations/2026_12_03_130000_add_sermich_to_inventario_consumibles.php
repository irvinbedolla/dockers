<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Inventario de consumibles: sermich indica que el bien se encontró en la
 * documentación del SERMICH, igual que en dispositivos (ver
 * add_sermich_to_inventario_dispositivos). Se marca con su propio check en la
 * tabla (InventarioConsumiblesController::sermich), queda en sus movimientos
 * y en "Exportar datos" se puede pedir sólo lo marcado.
 * inventario_consumibles_movimientos.movimiento deja de ser ENUM para admitir
 * el movimiento nuevo (ver App\Models\InventarioConsumibleMovimiento::MOVIMIENTOS),
 * como se hizo con inventario_historial el 2026_12_01.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasColumn('inventario_consumibles', 'sermich')) {
            Schema::table('inventario_consumibles', function (Blueprint $table) {
                $table->boolean('sermich')->default(false)->after('observaciones');
                $table->index('sermich');
            });
        }

        DB::statement('ALTER TABLE inventario_consumibles_movimientos MODIFY movimiento VARCHAR(30) NOT NULL');
    }

    public function down(): void
    {
        DB::table('inventario_consumibles_movimientos')->where('movimiento', 'sermich')->delete();
        DB::statement("ALTER TABLE inventario_consumibles_movimientos MODIFY movimiento ENUM('alta','entrada','salida','ajuste','edicion','verificacion') NOT NULL");

        if (Schema::hasColumn('inventario_consumibles', 'sermich')) {
            Schema::table('inventario_consumibles', function (Blueprint $table) {
                $table->dropIndex(['sermich']);
                $table->dropColumn('sermich');
            });
        }
    }
};
