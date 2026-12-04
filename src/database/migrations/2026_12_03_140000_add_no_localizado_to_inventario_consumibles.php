<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Inventario de consumibles: no localizado, con su explicación, quién lo
 * reportó y cuándo, igual que en dispositivos (ver
 * add_resguardo_y_situacion_to_inventario_dispositivos). Se marca con el botón
 * de la tabla (InventarioConsumiblesController::localizacion), le quita el check
 * y sale en "Exportar datos" como "Consumibles no localizados".
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('inventario_consumibles', 'no_localizado')) {
            return;
        }

        Schema::table('inventario_consumibles', function (Blueprint $table) {
            $table->boolean('no_localizado')->default(false)->after('sermich');
            $table->text('no_localizado_motivo')->nullable()->after('no_localizado');
            $table->timestamp('no_localizado_at')->nullable()->after('no_localizado_motivo');
            $table->foreignId('no_localizado_por')->nullable()->after('no_localizado_at')->constrained('users')->nullOnDelete();
            $table->index('no_localizado');
        });
    }

    public function down(): void
    {
        DB::table('inventario_consumibles_movimientos')->where('movimiento', 'localizacion')->delete();

        if (Schema::hasColumn('inventario_consumibles', 'no_localizado')) {
            Schema::table('inventario_consumibles', function (Blueprint $table) {
                $table->dropConstrainedForeignId('no_localizado_por');
                $table->dropIndex(['no_localizado']);
                $table->dropColumn(['no_localizado', 'no_localizado_motivo', 'no_localizado_at']);
            });
        }
    }
};
