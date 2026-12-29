<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Una prueba de Ratificación Múltiple: un Excel cargado desde Trámites para
 * ver cómo saldrían los documentos. No crea nada real (ver la migración).
 */
class RatificacionMultiplePrueba extends Model
{
    protected $table = 'ratificaciones_multiples_pruebas';

    protected $fillable = [
        'user_id', 'delegacion', 'fecha_audiencia', 'hora_inicio', 'minutos', 'conciliador_id', 'conciliador_nombre',
        'poder_folio', 'empresa', 'encabezado', 'errores', 'archivo', 'archivo_nombre', 'trabajadores', 'monto_total',
    ];

    protected $casts = [
        'fecha_audiencia' => 'date',
        'encabezado' => 'array',
        'errores' => 'array',
        'monto_total' => 'decimal:2',
    ];

    public function renglones(): HasMany
    {
        return $this->hasMany(RatificacionMultiplePruebaTrabajador::class, 'prueba_id')->orderBy('numero');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Folio de muestra, para que nadie lo confunda con uno real. */
    public function getFolioAttribute(): string
    {
        return 'PRUEBA-RM-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }
}
