<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Historial de citados borrados. Lo escribe App\Support\CitadosBorrados.
 */
class CitadoBorrado extends Model
{
    protected $table = 'citados_borrados';
    public $timestamps = false;

    protected $fillable = [
        'id_solicitud', 'id_citado', 'nombre_citado', 'motivo', 'pantalla',
        'user_id', 'user_name', 'ip', 'datos_citado', 'borrado_at',
    ];

    protected $casts = [
        'datos_citado' => 'array',
        'borrado_at'   => 'datetime',
    ];
}
