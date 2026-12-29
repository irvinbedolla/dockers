<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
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
        'poder_folio', 'empresa', 'encabezado', 'errores', 'archivo', 'archivo_nombre', 'trabajadores', 'monto_total', 'solicitud',
    ];

    protected $casts = [
        'fecha_audiencia' => 'date',
        'encabezado' => 'array',
        'errores' => 'array',
        'solicitud' => 'array',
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

    /**
     * Guarda una prueba con lo que leyó App\Support\RatificacionMultiple.
     * La usan Trámites (subida directa) y /ratificacion-multiple en modo prueba.
     *
     * @param array $o user_id, delegacion, fecha (Y-m-d), hora (H:i), minutos, conciliador_id,
     *                 conciliador_nombre, poder_folio, archivo, archivo_nombre, solicitud (datos del formulario)
     */
    public static function desdeLeido(array $leido, array $o): self
    {
        return DB::transaction(function () use ($leido, $o) {
            $prueba = self::create([
                'user_id'            => $o['user_id'] ?? null,
                'delegacion'         => $o['delegacion'],
                'fecha_audiencia'    => $o['fecha'],
                'hora_inicio'        => substr($o['hora'], 0, 5).':00',
                'minutos'            => $o['minutos'] ?? 15,
                'conciliador_id'     => $o['conciliador_id'] ?? null,
                'conciliador_nombre' => $o['conciliador_nombre'] ?? null,
                'poder_folio'        => $o['poder_folio'] ?? null,
                'empresa'            => mb_substr($o['empresa'] ?? ($leido['encabezado']['empresa'] ?? ''), 0, 255) ?: null,
                'encabezado'         => $leido['encabezado'],
                'errores'            => $leido['errores'],
                'archivo'            => $o['archivo'],
                'archivo_nombre'     => mb_substr($o['archivo_nombre'], 0, 255),
                'trabajadores'       => count($leido['trabajadores']),
                'monto_total'        => array_sum(array_column($leido['trabajadores'], 'neto')),
                'solicitud'          => $o['solicitud'] ?? null,
            ]);
            foreach ($leido['trabajadores'] as $t) {
                $prueba->renglones()->create([
                    'numero'          => $t['numero'],
                    'nombre_completo' => mb_substr($t['nombre_completo'] ?: 'SIN NOMBRE', 0, 255),
                    'datos'           => $t,
                ]);
            }

            return $prueba;
        });
    }

    /** Folio de muestra, para que nadie lo confunda con uno real. */
    public function getFolioAttribute(): string
    {
        return 'PRUEBA-RM-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }
}
