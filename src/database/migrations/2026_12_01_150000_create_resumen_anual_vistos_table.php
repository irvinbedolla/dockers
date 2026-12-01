<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * "Tu año en el CCL" (App\Support\ResumenAnual): quién ya vio su historia del
 * año. Sólo se guarda cuando la ve la propia persona (con "Ver como" no).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('resumen_anual_vistos', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('user_id');
            $table->unsignedSmallInteger('anio');
            $table->timestamp('visto_at')->nullable();
            $table->unsignedInteger('veces')->default(1);
            $table->timestamps();

            $table->unique(['user_id', 'anio']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('resumen_anual_vistos');
    }
};
