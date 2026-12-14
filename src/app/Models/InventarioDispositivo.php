<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Equipo del inventario (Administración → Inventario). Ver las migraciones
 * create_inventario_dispositivos_table y add_resguardo_y_situacion_to_inventario_dispositivos,
 * y App\Http\Controllers\InventarioController.
 */
class InventarioDispositivo extends Model
{
    protected $table = 'inventario_dispositivos';

    public const ESTADOS = ['bueno' => 'Bueno', 'regular' => 'Regular', 'malo' => 'Malo'];

    /** Delegaciones, escritas como en users.delegacion. También las usan los consumibles. */
    public const DELEGACIONES = ['Morelia', 'Uruapan', 'Zamora', 'Sahuayo', 'Lázaro Cárdenas', 'Zitácuaro'];

    /** Departamento al que pertenece el bien. También lo usan los consumibles. */
    public const DEPARTAMENTOS = ['Sistemas', 'Administrativo'];

    /** Campos que se capturan y se corrigen en la tabla, con su nombre para pantalla, historial y Excel. */
    public const CAMPOS = [
        'descripcion'          => 'Descripción',
        'marca'                => 'Marca',
        'modelo'               => 'Modelo',
        'numero_serie'         => 'Número de serie',
        'estado_uso'           => 'Estado de uso',
        'razon_malo'           => 'Razón del mal estado',
        'ubicacion'            => 'Ubicación física',
        'delegacion'           => 'Delegación',
        'departamento'         => 'Departamento',
        'resguardante_id'     => 'Resguardante (usuario)',
        'resguardante_nombre'  => 'Resguardante',
        'resguardante_puesto'  => 'Puesto del resguardante',
        'titular_nombre'       => 'Titular',
        'titular_puesto'       => 'Cargo del titular',
        'vobo_nombre'          => 'Vo. Bo.',
        'vobo_puesto'          => 'Cargo del Vo. Bo.',
        'caracteristicas'      => 'Características específicas',
        'observaciones'        => 'Observaciones adicionales',
        'verificado'           => 'Verificado',
        'revisar'              => 'Marcado para revisión',
        'revisar_nota'         => 'Nota de revisión',
        'disponible'           => 'Disponible',
        'sermich'              => 'En documentación del SERMICH',
        'no_localizado'       => 'No localizado',
        'no_localizado_motivo' => 'Explicación de no localizado',
        'baja_motivo'          => 'Motivo de la baja',
    ];

    /** Sugerencias para la descripción; se suman las que ya se hayan capturado. */
    public const DESCRIPCIONES = [
        'COMPUTADORA DE ESCRITORIO', 'LAPTOP', 'MONITOR', 'TECLADO', 'MOUSE', 'IMPRESORA', 'ESCÁNER',
        'MULTIFUNCIONAL', 'ROUTER', 'SWITCH', 'ACCESS POINT', 'NO BREAK', 'PROYECTOR', 'TELÉFONO', 'TABLET', 'SERVIDOR',
    ];

    protected $fillable = [
        'descripcion', 'marca', 'modelo', 'numero_serie', 'estado_uso', 'razon_malo', 'ubicacion',
        'delegacion', 'departamento', 'resguardante_id', 'resguardante_nombre', 'resguardante_puesto',
        'titular_nombre', 'titular_puesto', 'vobo_nombre', 'vobo_puesto',
        'caracteristicas', 'observaciones',
    ];

    protected $casts = [
        'verificado'       => 'boolean',
        'revisar'          => 'boolean',
        'disponible'       => 'boolean',
        'sermich'          => 'boolean',
        'no_localizado'    => 'boolean',
        'verificado_at'    => 'datetime',
        'no_localizado_at' => 'datetime',
        'baja_at'          => 'datetime',
    ];

    public function resguardante()
    {
        return $this->belongsTo(User::class, 'resguardante_id');
    }

    public function verificador()
    {
        return $this->belongsTo(User::class, 'verificado_por');
    }

    public function reportoNoLocalizado()
    {
        return $this->belongsTo(User::class, 'no_localizado_por');
    }

    public function dioDeBaja()
    {
        return $this->belongsTo(User::class, 'baja_por');
    }

    public function historial()
    {
        return $this->hasMany(InventarioHistorial::class, 'dispositivo_id')->latest('id');
    }

    /** Los que siguen en el inventario (sin los dados de baja). */
    public function scopeActivos($query)
    {
        return $query->whereNull('baja_at');
    }

    public function dadoDeBaja(): bool
    {
        return $this->baja_at !== null;
    }

    /** "DESCRIPCIÓN MARCA MODELO · SERIE", para avisos e historial. */
    public function nombreCorto(): string
    {
        return trim($this->descripcion.' '.$this->marca.' '.$this->modelo.($this->numero_serie ? ' · '.$this->numero_serie : ''));
    }

    /** Lo que la tabla necesita para pintar o repintar un renglón. */
    public function paraTabla(): array
    {
        return [
            'id'                   => $this->id,
            'descripcion'          => $this->descripcion,
            'marca'                => $this->marca,
            'modelo'               => $this->modelo,
            'numero_serie'         => $this->numero_serie,
            'estado_uso'           => $this->estado_uso,
            'razon_malo'           => $this->razon_malo,
            'ubicacion'            => $this->ubicacion,
            'delegacion'           => $this->delegacion,
            'departamento'         => $this->departamento,
            'resguardante_id'     => $this->resguardante_id,
            'resguardante_nombre'  => $this->resguardante_nombre,
            'resguardante_puesto'  => $this->resguardante_puesto,
            'titular_nombre'       => $this->titular_nombre,
            'titular_puesto'       => $this->titular_puesto,
            'vobo_nombre'          => $this->vobo_nombre,
            'vobo_puesto'          => $this->vobo_puesto,
            'caracteristicas'      => $this->caracteristicas,
            'observaciones'        => $this->observaciones,
            'verificado'           => $this->verificado,
            'verificado_texto'     => $this->verificado
                ? 'Verificado por '.($this->verificador->name ?? '—').' el '.$this->verificado_at?->format('d/m/Y H:i')
                : '',
            'revisar'              => $this->revisar,
            'revisar_nota'         => $this->revisar_nota,
            'disponible'           => $this->disponible,
            'sermich'              => $this->sermich,
            'no_localizado'       => $this->no_localizado,
            'no_localizado_motivo' => $this->no_localizado_motivo,
            'no_localizado_texto'  => $this->no_localizado
                ? 'Reportado por '.($this->reportoNoLocalizado->name ?? '—').' el '.$this->no_localizado_at?->format('d/m/Y H:i')
                : '',
            'baja'                 => $this->dadoDeBaja(),
            'baja_motivo'          => $this->baja_motivo,
            'baja_texto'           => $this->dadoDeBaja()
                ? 'Baja por '.($this->dioDeBaja->name ?? '—').' el '.$this->baja_at->format('d/m/Y H:i')
                : '',
        ];
    }
}
