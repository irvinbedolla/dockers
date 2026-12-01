<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Inventario de dispositivos:
 * - Titular y Vo. Bo. (nombre y cargo) para la tarjeta de resguardo interno
 *   que se imprime por dispositivo (InventarioController::resguardo).
 * - disponible: el equipo se puede entregar a un nuevo resguardante.
 * - No localizado: no se encontró al verificar; lleva su explicación y sale
 *   en el PDF de no localizados. Marcarlo le quita el check.
 * - Baja: el registro no pertenece al inventario (p. ej. un bien personal
 *   capturado por error). No se borra: sale de la tabla, de los Excel y de los
 *   PDF, conserva su historial y se puede reactivar.
 * inventario_historial.movimiento deja de ser ENUM para admitir los movimientos nuevos
 * (disponible, localizacion, baja; ver App\Models\InventarioHistorial::MOVIMIENTOS).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('inventario_dispositivos', 'titular_nombre')) {
            return;
        }

        Schema::table('inventario_dispositivos', function (Blueprint $table) {
            $table->string('titular_nombre', 191)->nullable()->after('resguardante_puesto');
            $table->string('titular_puesto', 150)->nullable()->after('titular_nombre');
            $table->string('vobo_nombre', 191)->nullable()->after('titular_puesto');
            $table->string('vobo_puesto', 150)->nullable()->after('vobo_nombre');

            $table->boolean('disponible')->default(false)->after('revisar_nota');

            $table->boolean('no_localizado')->default(false)->after('disponible');
            $table->text('no_localizado_motivo')->nullable()->after('no_localizado');
            $table->timestamp('no_localizado_at')->nullable()->after('no_localizado_motivo');
            $table->foreignId('no_localizado_por')->nullable()->after('no_localizado_at')->constrained('users')->nullOnDelete();

            $table->timestamp('baja_at')->nullable()->after('no_localizado_por');
            $table->text('baja_motivo')->nullable()->after('baja_at');
            $table->foreignId('baja_por')->nullable()->after('baja_motivo')->constrained('users')->nullOnDelete();

            $table->index('disponible');
            $table->index('no_localizado');
            $table->index('baja_at');
        });

        DB::statement('ALTER TABLE inventario_historial MODIFY movimiento VARCHAR(30) NOT NULL');
    }

    public function down(): void
    {
        DB::table('inventario_historial')->whereIn('movimiento', ['disponible', 'localizacion', 'baja'])->delete();
        DB::statement("ALTER TABLE inventario_historial MODIFY movimiento ENUM('alta','edicion','verificacion','revision') NOT NULL");

        Schema::table('inventario_dispositivos', function (Blueprint $table) {
            $table->dropConstrainedForeignId('no_localizado_por');
            $table->dropConstrainedForeignId('baja_por');
            $table->dropIndex(['disponible']);
            $table->dropIndex(['no_localizado']);
            $table->dropIndex(['baja_at']);
            $table->dropColumn(['titular_nombre', 'titular_puesto', 'vobo_nombre', 'vobo_puesto', 'disponible',
                'no_localizado', 'no_localizado_motivo', 'no_localizado_at', 'baja_at', 'baja_motivo']);
        });
    }
};
