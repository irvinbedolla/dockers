<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Movimiento (entrada, salida, ajuste…) de un consumible. Ver la migración create_inventario_consumibles_tables. */
class InventarioConsumibleMovimiento extends Model
{
    protected $table = 'inventario_consumibles_movimientos';

    public const MOVIMIENTOS = [
        'alta'         => 'Alta',
        'entrada'      => 'Entrada',
        'salida'       => 'Salida',
        'ajuste'       => 'Ajuste',
        'edicion'      => 'Corrección',
        'verificacion' => 'Verificación',
        'sermich'      => 'Documentación SERMICH',
        'localizacion' => 'Localización',
    ];

    protected $fillable = [
        'consumible_id', 'movimiento', 'cantidad', 'existencia_antes', 'existencia_despues', 'entregado_a', 'nota',
        'datos_antes', 'datos_despues', 'user_id', 'user_nombre', 'ip',
    ];

    protected $casts = [
        'cantidad'           => 'integer',
        'existencia_antes'   => 'integer',
        'existencia_despues' => 'integer',
        'datos_antes'        => 'array',
        'datos_despues'      => 'array',
    ];

    public function consumible()
    {
        return $this->belongsTo(InventarioConsumible::class, 'consumible_id');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
