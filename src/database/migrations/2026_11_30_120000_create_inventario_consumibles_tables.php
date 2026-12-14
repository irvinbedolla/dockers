<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Consumibles del inventario (Administración → Inventario → Consumibles):
 * material que se gasta (pilas, tóner, hojas…).
 *
 * La existencia (cantidad) no se edita a mano: sólo la cambian los
 * movimientos de entrada, salida y ajuste, así siempre cuadra con su
 * historial. Cualquier movimiento le quita el check de verificado, porque la
 * existencia ya no es la que se contó. Ver App\Models\InventarioConsumible.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('inventario_consumibles')) {
            Schema::create('inventario_consumibles', function (Blueprint $table) {
                $table->id();
                $table->string('descripcion', 120);              // qué es: pilas AA, tóner, hojas carta…
                $table->string('marca', 80)->nullable();
                $table->string('modelo', 120)->nullable();
                $table->string('unidad', 40)->default('PIEZAS');
                $table->unsignedInteger('cantidad')->default(0); // existencia actual
                $table->unsignedInteger('minimo')->nullable();   // por debajo de esto: "por agotarse"
                $table->string('ubicacion', 150);
                $table->foreignId('responsable_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('responsable_nombre', 191)->nullable();
                $table->string('responsable_puesto', 150)->nullable();
                $table->text('observaciones')->nullable();

                $table->boolean('verificado')->default(false);
                $table->foreignId('verificado_por')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamp('verificado_at')->nullable();

                $table->foreignId('creado_por')->nullable()->constrained('users')->nullOnDelete();
                $table->foreignId('actualizado_por')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();

                $table->index('descripcion');
                $table->index('verificado');
            });
        }

        if (! Schema::hasTable('inventario_consumibles_movimientos')) {
            Schema::create('inventario_consumibles_movimientos', function (Blueprint $table) {
                $table->id();
                // Sin borrado en cascada: un consumible con historial no se puede borrar por accidente.
                // Nombres cortos: los automáticos pasan del límite de 64 caracteres de MySQL.
                $table->foreignId('consumible_id')->constrained('inventario_consumibles', 'id', 'inv_cons_mov_consumible_fk');
                $table->enum('movimiento', ['alta', 'entrada', 'salida', 'ajuste', 'edicion', 'verificacion']);
                $table->integer('cantidad')->nullable();                 // + entra, − sale; en ajuste, la diferencia
                $table->unsignedInteger('existencia_antes')->nullable();
                $table->unsignedInteger('existencia_despues')->nullable();
                $table->string('entregado_a', 191)->nullable();          // en salidas, texto libre
                $table->text('nota')->nullable();                        // obligatoria en ajustes
                $table->json('datos_antes')->nullable();                 // ediciones: sólo lo que cambió
                $table->json('datos_despues')->nullable();
                $table->foreignId('user_id')->nullable()->constrained('users', 'id', 'inv_cons_mov_user_fk')->nullOnDelete();
                $table->string('user_nombre')->nullable();
                $table->string('ip', 45)->nullable();
                $table->timestamps();

                $table->index(['consumible_id', 'created_at'], 'inv_cons_mov_consumible_fecha_idx');
                $table->index(['movimiento', 'created_at'], 'inv_cons_mov_movimiento_fecha_idx');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('inventario_consumibles_movimientos');
        Schema::dropIfExists('inventario_consumibles');
    }
};
