<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Historial de citados borrados (App\Support\CitadosBorrados): qué citado se
 * borró de qué solicitud, por qué, quién lo hizo, desde qué IP y cuándo.
 * Se guarda una copia del citado tal como estaba, porque el registro de
 * seer_citados ya no existe después del borrado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('citados_borrados', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('id_solicitud')->index();
            $table->unsignedBigInteger('id_citado');
            $table->string('nombre_citado')->nullable();
            $table->text('motivo');
            $table->string('pantalla', 60)->nullable();
            $table->unsignedBigInteger('user_id')->nullable();
            $table->string('user_name')->nullable();
            $table->string('ip', 45)->nullable();
            $table->json('datos_citado')->nullable();
            $table->timestamp('borrado_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('citados_borrados');
    }
};
