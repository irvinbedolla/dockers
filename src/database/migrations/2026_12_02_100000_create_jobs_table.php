<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Cola de trabajos en segundo plano (QUEUE_CONNECTION=database). La atiende
 * el contenedor siconcilio-queue (docker-compose.yml): ahí van, por ejemplo,
 * la compresión y la huella de los PDF de Poderes, que hoy se hacen mientras
 * la persona espera. failed_jobs ya existía.
 *
 * Correr ANTES de levantar el contenedor de la cola: sin esta tabla el
 * worker truena al arrancar y Docker lo reinicia una y otra vez.
 *
 * Re-ejecutable.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('jobs')) {
            return;
        }

        Schema::create('jobs', function (Blueprint $table) {
            $table->id();
            $table->string('queue')->index();
            $table->longText('payload');
            $table->unsignedTinyInteger('attempts');
            $table->unsignedInteger('reserved_at')->nullable();
            $table->unsignedInteger('available_at');
            $table->unsignedInteger('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('jobs');
    }
};
