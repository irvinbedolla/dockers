<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reuniones', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->string('slug')->unique();            // junta-de-consejo-ccl-2026-12-04-7f3a
            $table->string('titulo');
            $table->string('url');                       // https://meet.cclmichoacan.gob.mx/<slug>
            $table->enum('estado', ['programada', 'en_curso', 'finalizada', 'cancelada'])
                  ->default('programada');
            $table->boolean('autorizada')->default(true); // el "portero" solo deja abrir salas autorizadas
            $table->unsignedBigInteger('creada_por')->nullable();
            $table->dateTime('programada_para')->nullable();
            $table->dateTime('iniciada_en')->nullable();
            $table->dateTime('finalizada_en')->nullable();
            $table->unsignedInteger('duracion_seg')->nullable();
            $table->unsignedInteger('presentes')->default(0);      // concurrentes ahora mismo
            $table->unsignedInteger('pico')->default(0);           // máximo de concurrentes
            $table->unsignedInteger('total_entradas')->default(0); // cuántos entraron en total
            $table->timestamps();

            $table->foreign('creada_por')->references('id')->on('users')->nullOnDelete();
            $table->index(['estado', 'autorizada']);
        });

        Schema::create('reunion_eventos', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedBigInteger('reunion_id');
            $table->enum('tipo', ['inicio', 'entro', 'salio', 'fin']);
            $table->string('participante')->nullable();
            $table->dateTime('ocurrio_en');
            $table->timestamps();

            $table->foreign('reunion_id')->references('id')->on('reuniones')->cascadeOnDelete();
            $table->index(['reunion_id', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reunion_eventos');
        Schema::dropIfExists('reuniones');
    }
};
