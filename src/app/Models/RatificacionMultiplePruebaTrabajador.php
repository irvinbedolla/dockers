<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Un trabajador de una prueba de Ratificación Múltiple (el renglón del Excel, tal como se leyó). */
class RatificacionMultiplePruebaTrabajador extends Model
{
    protected $table = 'ratificaciones_multiples_pruebas_trabajadores';

    protected $fillable = ['prueba_id', 'numero', 'nombre_completo', 'datos'];

    protected $casts = ['datos' => 'array'];

    public function prueba(): BelongsTo
    {
        return $this->belongsTo(RatificacionMultiplePrueba::class, 'prueba_id');
    }
}
