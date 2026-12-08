<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Reunion extends Model
{
    protected $table = 'reuniones';

    protected $fillable = [
        'slug', 'titulo', 'url', 'estado', 'autorizada', 'creada_por',
        'programada_para', 'iniciada_en', 'finalizada_en', 'duracion_seg',
        'presentes', 'pico', 'total_entradas',
    ];

    protected $casts = [
        'autorizada'      => 'boolean',
        'programada_para' => 'datetime',
        'iniciada_en'     => 'datetime',
        'finalizada_en'   => 'datetime',
    ];

    public function creador(): BelongsTo
    {
        return $this->belongsTo(User::class, 'creada_por');
    }

    public function eventos(): HasMany
    {
        return $this->hasMany(ReunionEvento::class);
    }
}
