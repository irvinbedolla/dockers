<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class DiasInhabiles extends Model
{
    //use HasFactory;
    protected $table = 'dias_inhabiles';
    protected $primaryKey = 'id';
    protected $fillable = ['fecha_inicio','fecha_final','horario_inicio','horario_final','centro','user_id','tipo','descripcion'];

    /**
     * Sólo los bloqueos que aplican a ese trámite de Recepción. Para las
     * ratificaciones cuentan los de "Todos" y "Ratificaciones" (un bloqueo de
     * sólo Audiencias o Cumplimientos ya no cierra la agenda de ratificaciones);
     * los demás trámites siguen viendo todos los bloqueos de la sede, como antes.
     */
    public function scopeQueBloquean($query, ?string $tramite)
    {
        if ($tramite !== null && str_starts_with(mb_strtolower($tramite), 'ratificaci')) {
            $query->where(fn ($q) => $q->whereIn('tipo', ['Todos', 'Ratificaciones'])->orWhereNull('tipo')->orWhere('tipo', ''));
        }

        return $query;
    }

}
