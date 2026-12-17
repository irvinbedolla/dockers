<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Horarios de audiencia marcados por día en la agenda por sede
 * (Administración → Conciliadores): {"lunes":["08:30","09:45"],"martes":["11:00"]}.
 * NULL = todos los horarios dentro de su "Desde / Hasta", como siempre.
 * Ver App\Support\SedesConciliador::HORARIOS y AgendaAudiencias::fueraDeHorario.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('permisos_conciliador', function (Blueprint $table) {
            if (! Schema::hasColumn('permisos_conciliador', 'horarios')) {
                $table->json('horarios')->nullable()->after('exclusiva');
            }
        });
    }

    public function down(): void
    {
        Schema::table('permisos_conciliador', function (Blueprint $table) {
            $table->dropColumn('horarios');
        });
    }
};
