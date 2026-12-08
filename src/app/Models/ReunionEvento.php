<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReunionEvento extends Model
{
    protected $table = 'reunion_eventos';

    protected $fillable = ['reunion_id', 'tipo', 'participante', 'ocurrio_en'];

    protected $casts = ['ocurrio_en' => 'datetime'];

    public function reunion(): BelongsTo
    {
        return $this->belongsTo(Reunion::class);
    }
}
