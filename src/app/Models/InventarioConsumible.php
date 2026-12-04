<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Consumible del inventario (Administración → Inventario → Consumibles).
 * La cantidad sólo la cambian los movimientos; ver
 * App\Http\Controllers\InventarioConsumiblesController.
 */
class InventarioConsumible extends Model
{
    protected $table = 'inventario_consumibles';

    /** Campos que se capturan y se corrigen en la tabla, con su nombre para pantalla, historial y Excel. */
    public const CAMPOS = [
        'descripcion'        => 'Descripción',
        'marca'              => 'Marca',
        'modelo'             => 'Modelo',
        'unidad'             => 'Unidad',
        'minimo'             => 'Mínimo',
        'ubicacion'          => 'Ubicación física',
        'delegacion'         => 'Delegación',
        'departamento'       => 'Departamento',
        'responsable_id'    => 'Persona a cargo (usuario)',
        'responsable_nombre' => 'Persona a cargo',
        'responsable_puesto' => 'Puesto de la persona a cargo',
        'observaciones'      => 'Observaciones',
        'sermich'            => 'En documentación del SERMICH',
        'no_localizado'      => 'No localizado',
        'no_localizado_motivo' => 'Explicación de no localizado',
        'cantidad'           => 'Existencia',
    ];

    /** Sugerencias; se suman las que ya se hayan capturado. */
    public const DESCRIPCIONES = [
        'PILAS AA', 'PILAS AAA', 'PILAS 9V', 'TÓNER', 'CARTUCHO DE TINTA', 'HOJAS CARTA', 'HOJAS OFICIO',
        'FOLDERS', 'SOBRES', 'PLUMAS', 'LÁPICES', 'GRAPAS', 'CLIPS', 'CINTA ADHESIVA', 'MARCADORES',
        'USB', 'CABLE DE RED', 'LIMPIADOR DE PANTALLA',
    ];

    public const UNIDADES = ['PIEZAS', 'CAJAS', 'PAQUETES', 'RESMAS', 'ROLLOS', 'JUEGOS', 'LITROS', 'METROS'];

    protected $fillable = [
        'descripcion', 'marca', 'modelo', 'unidad', 'minimo', 'ubicacion', 'delegacion', 'departamento',
        'responsable_id', 'responsable_nombre', 'responsable_puesto', 'observaciones',
    ];

    protected $casts = [
        'cantidad'      => 'integer',
        'minimo'        => 'integer',
        'verificado'    => 'boolean',
        'sermich'       => 'boolean',
        'no_localizado' => 'boolean',
        'verificado_at' => 'datetime',
        'no_localizado_at' => 'datetime',
    ];

    public function verificador()
    {
        return $this->belongsTo(User::class, 'verificado_por');
    }

    public function reportoNoLocalizado()
    {
        return $this->belongsTo(User::class, 'no_localizado_por');
    }

    public function movimientos()
    {
        return $this->hasMany(InventarioConsumibleMovimiento::class, 'consumible_id')->latest('id');
    }

    /** ok, bajo (por debajo del mínimo) o agotado. */
    public function nivel(): string
    {
        if ($this->cantidad <= 0) {
            return 'agotado';
        }

        return $this->minimo !== null && $this->cantidad < $this->minimo ? 'bajo' : 'ok';
    }

    /** Lo que la tabla necesita para pintar o repintar un renglón. */
    public function paraTabla(): array
    {
        return [
            'id'                 => $this->id,
            'descripcion'        => $this->descripcion,
            'marca'              => $this->marca,
            'modelo'             => $this->modelo,
            'unidad'             => $this->unidad,
            'cantidad'           => $this->cantidad,
            'minimo'             => $this->minimo,
            'ubicacion'          => $this->ubicacion,
            'delegacion'         => $this->delegacion,
            'departamento'       => $this->departamento,
            'responsable_id'    => $this->responsable_id,
            'responsable_nombre' => $this->responsable_nombre,
            'responsable_puesto' => $this->responsable_puesto,
            'observaciones'      => $this->observaciones,
            'nivel'              => $this->nivel(),
            'sermich'            => $this->sermich,
            'no_localizado'      => $this->no_localizado,
            'no_localizado_motivo' => $this->no_localizado_motivo,
            'no_localizado_texto'  => $this->no_localizado
                ? 'Reportado por '.($this->reportoNoLocalizado->name ?? '—').' el '.$this->no_localizado_at?->format('d/m/Y H:i')
                : '',
            'verificado'         => $this->verificado,
            'verificado_texto'   => $this->verificado
                ? 'Verificado por '.($this->verificador->name ?? '—').' el '.$this->verificado_at?->format('d/m/Y H:i')
                : '',
        ];
    }
}
