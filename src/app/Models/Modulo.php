<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Un módulo de atención de una sede y la persona que lo atiende.
 * Ver la migración create_modulos_table para el porqué.
 */
class Modulo extends Model
{
    protected $table = 'modulos';

    protected $fillable = [
        'delegacion', 'nombre', 'user_id', 'tramites', 'respaldo', 'hora_comida', 'activo', 'orden',
        'en_linea', 'pausa_ventanilla', 'en_linea_cambio_at', 'en_linea_cambio_por',
        'no_reasignar_desde', 'no_reasignar_por', 'no_reasignar_at',
        'apoyo', 'asigna_citas', 'acepta_retorno',
    ];

    protected $casts = [
        'tramites' => 'array',
        'respaldo' => 'array',
        'activo'   => 'boolean',
        'puede_turnar' => 'boolean',
        'en_linea' => 'boolean',
        'pausa_ventanilla' => 'boolean',
        'no_reasignar_desde' => 'date',
        'no_reasignar_at' => 'datetime',
        'en_linea_cambio_at' => 'datetime',
        'apoyo' => 'boolean',
        'asigna_citas' => 'boolean',
        'acepta_retorno' => 'boolean',
    ];

    public function persona(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Quién prendió o apagó por última vez las citas en línea. */
    public function cambioEnLineaPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'en_linea_cambio_por');
    }

    /**
     * ¿El formulario público le puede asignar citas? Se pausa con el switch
     * "Citas en línea" de Administración → Módulos. Sin la columna (migración
     * pendiente) todos reciben, como antes.
     */
    public function recibeEnLinea(): bool
    {
        return $this->en_linea ?? true;
    }

    /**
     * ¿La ventanilla (y la reagenda automática) le puede asignar citas? Se
     * apaga con la pausa "Todas, también ventanilla".
     */
    public function recibeVentanilla(): bool
    {
        return ! ($this->pausa_ventanilla ?? false);
    }

    /**
     * ¿Recibe citas nuevas por este canal? 'linea', 'ventanilla' o null (cualquiera).
     * $reasignacion: la cita ya existe y se mueve (reagenda): no cuenta el switch
     * "Asignar en línea", sino "Retornar" (aceptaReasignacion).
     */
    public function recibePor(?string $canal, bool $reasignacion = false): bool
    {
        if ($canal !== null && ! $reasignacion && ! $this->asignaCitas()) {
            return false;
        }

        return match ($canal) {
            'linea'      => $this->recibeEnLinea() && $this->recibeVentanilla(),
            'ventanilla' => $this->recibeVentanilla(),
            default      => true,
        };
    }

    /** Quién bloqueó o desbloqueó por última vez las reasignaciones. */
    public function cambioReasignacionPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'no_reasignar_por');
    }

    /**
     * ¿Se le puede mover (reasignar o reagendar) una cita de esa fecha (Y-m-d;
     * null = hoy)? No, si tiene la pausa total de citas o si desde esa fecha
     * tiene bloqueadas las reasignaciones ("Acepta reasignaciones").
     */
    public function aceptaReasignacion(?string $fecha = null): bool
    {
        // Switch "Retornar" del formulario del módulo.
        if (! $this->aceptaRetorno()) {
            return false;
        }
        if (! $this->recibeVentanilla()) {
            return false;
        }
        // Día bloqueado en el calendario de su persona: tampoco se le mueven citas.
        if ($this->bloqueadoEl($fecha ?? now()->toDateString())) {
            return false;
        }
        $desde = $this->no_reasignar_desde;
        $dia   = $fecha ? substr($fecha, 0, 10) : now()->toDateString();

        return ! ($desde && $dia >= $desde->toDateString());
    }

    /**
     * ¿Su persona tiene bloqueado ese día (Y-m-d) en su calendario?
     * (Administración → Módulos, "Días bloqueados"; App\Models\BloqueoCita.)
     * Sin $hora: sólo cuenta el día entero. Con $hora (y la duración de la
     * cita en minutos): también un bloqueo de unas horas que se encime.
     * En lo bloqueado no recibe citas en línea ni de ventanilla, ni reasignaciones.
     */
    public function bloqueadoEl(string $fecha, ?string $hora = null, ?int $duracion = null): bool
    {
        return BloqueoCita::bloqueado($this->user_id ? (int) $this->user_id : null, $fecha, $hora, $duracion);
    }

    /** null (acepta), 'vigente' (ya no acepta) o 'programado' (desde una fecha que no llega). */
    public function bloqueoReasignacion(): ?string
    {
        $desde = $this->no_reasignar_desde;
        if (! $desde) {
            return null;
        }

        return $desde->toDateString() > now()->toDateString() ? 'programado' : 'vigente';
    }

    /** ¿Ya corrió la migración del bloqueo de reasignaciones? */
    public static function reasignacionMigrada(): bool
    {
        static $hay = null;

        return $hay ??= Schema::hasColumn('modulos', 'no_reasignar_desde');
    }

    /** "Acepta reasignaciones", "Sin reasignaciones a partir del lunes 20 de noviembre de 2026 · Ana Pérez"… */
    public function notaReasignacion(): string
    {
        if (! $this->aceptaRetorno()) {
            return 'No se le reasignan citas: tiene apagado «Retornar» (edita el módulo)';
        }
        if ($this->pausa() === 'todas') {
            return 'Tampoco se le reasigna: tiene la pausa total de citas';
        }
        $desde = $this->no_reasignar_desde;
        if (! $desde) {
            return 'Se le pueden mover citas de otros módulos';
        }
        $quien = $this->no_reasignar_por ? optional($this->cambioReasignacionPor)->name : null;
        $quien = $quien ? ' · '.Str::title(mb_strtolower(preg_replace('/\s+/', ' ', trim($quien)))) : '';
        $fecha = $desde->isToday() ? 'hoy' : 'el '.$desde->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY');

        return $this->bloqueoReasignacion() === 'programado'
            ? 'Programado: sin reasignaciones a partir del '.$desde->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY').$quien
            : 'Sin reasignaciones de citas desde '.$fecha.$quien;
    }

    /** null (recibe todo), 'linea' (sólo pausa en línea) o 'todas' (también ventanilla). */
    public function pausa(): ?string
    {
        return ! $this->recibeVentanilla() ? 'todas' : (! $this->recibeEnLinea() ? 'linea' : null);
    }

    /** ¿Ya corrió la migración de en_linea? */
    public static function enLineaMigrado(): bool
    {
        static $hay = null;

        return $hay ??= Schema::hasColumn('modulos', 'en_linea');
    }

    /** ¿Ya corrió la migración de pausa_ventanilla? */
    public static function pausaVentanillaMigrada(): bool
    {
        static $hay = null;

        return $hay ??= Schema::hasColumn('modulos', 'pausa_ventanilla');
    }

    /** "Recibe en línea y ventanilla", "En línea en pausa desde hoy 10:32 · Ana Pérez"… */
    public function notaPausa(): string
    {
        $cuando = $this->en_linea_cambio_at;
        $quien  = $this->en_linea_cambio_por ? optional($this->cambioEnLineaPor)->name : null;
        $quien  = $quien ? ' · '.Str::title(mb_strtolower(preg_replace('/\s+/', ' ', trim($quien)))) : '';
        $fecha  = $cuando
            ? ($cuando->isToday() ? 'hoy '.$cuando->format('H:i') : $cuando->locale('es')->isoFormat('D MMM YYYY, HH:mm'))
            : null;

        $desde = ($fecha ? ' desde '.$fecha : '').$quien;

        return match ($this->pausa()) {
            'todas' => 'Sin citas nuevas (ni en línea ni ventanilla)'.$desde,
            'linea' => 'En línea en pausa'.$desde.' · ventanilla sí',
            default => 'Recibe en línea y ventanilla'.($fecha ? ' · reactivado '.$fecha.$quien : ''),
        };
    }

    /**
     * ¿Es un módulo de casos de excepción? En cada sede, aparte de los
     * normales, puede haber uno o más; sólo reciben el trámite "Excepción" y
     * sólo los atiende quien tiene el rol de Conciliación, Género e Igualdad
     * o el distintivo de Enlace de Género e Igualdad.
     */
    public function esDeExcepcion(): bool
    {
        return in_array(\App\Support\AsignadorModulos::TRAMITE_EXCEPCION, $this->tramites ?? [], true);
    }

    /** Los módulos normales (sin los de casos de excepción, que no van en Mi módulo). */
    public function scopeNormales($query)
    {
        // tramites es JSON ("Excepci\u00f3n"): basta con "Excepci".
        return $query->where(fn ($q) => $q->whereNull('tramites')->orWhere('tramites', 'not like', '%Excepci%'));
    }

    public function recibe(string $tramite): bool
    {
        return in_array($tramite, $this->tramites ?? [], true);
    }

    public function recibeDeRespaldo(string $tramite): bool
    {
        return in_array($tramite, $this->respaldo ?? [], true);
    }

    /**
     * ¿Esta hora cae en su media hora de comida? Con $duracion (minutos de la
     * cita, de Horarios) también cuenta si la cita se encima con la comida;
     * lo usan los módulos de casos de excepción, cuyos horarios (p. ej. cada
     * 40 min) no coinciden con la hora exacta de la comida.
     */
    public function enComida(string $hora, ?int $duracion = null): bool
    {
        if ($this->hora_comida === null) {
            return false;
        }
        if (substr($this->hora_comida, 0, 5) === substr($hora, 0, 5)) {
            return true;
        }
        if (! $duracion) {
            return false;
        }
        $minutos = fn (string $h) => (int) substr($h, 0, 2) * 60 + (int) substr($h, 3, 2);
        $inicio  = $minutos($hora);
        $comida  = $minutos($this->hora_comida);

        return $inicio < $comida + 30 && $inicio + $duracion > $comida;
    }

    /**
     * Módulos de casos de excepción: ¿quien atiende puede pasar a la persona
     * a un orientador o auxiliar (fila de hoy u otra fecha) si resulta que no
     * es caso de excepción? Apagado, levanta ella misma la solicitud.
     */
    public function puedeTurnar(): bool
    {
        return (bool) ($this->puede_turnar ?? true);
    }

    public static function turnarMigrado(): bool
    {
        static $hay = null;

        return $hay ??= Schema::hasColumn('modulos', 'puede_turnar');
    }

    /**
     * ¿Es un módulo de apoyo? No se le asignan citas nuevas, pero se le pueden
     * reasignar las ya registradas. Sólo solicitudes (orientadores) y
     * ratificaciones (auxiliares); como no empiezan a las mismas horas, al
     * moverle una cita se revisa que no se encime con otra suya
     * (AsignadorModulos::choqueApoyo).
     */
    public function esDeApoyo(): bool
    {
        return (bool) ($this->apoyo ?? false);
    }

    /** 'normal', 'excepcion' o 'apoyo' (el "Tipo de módulo" del formulario). */
    public function clase(): string
    {
        return $this->esDeExcepcion() ? 'excepcion' : ($this->esDeApoyo() ? 'apoyo' : 'normal');
    }

    /**
     * Switch "Asignar en línea": ¿se le asignan citas nuevas, del formulario
     * público o generadas de manera interna (ventanilla)? Sin la columna
     * (migración pendiente), sí, como antes.
     */
    public function asignaCitas(): bool
    {
        return (bool) ($this->asigna_citas ?? true);
    }

    /** Switch "Retornar": ¿se le pueden reasignar citas que ya existen? */
    public function aceptaRetorno(): bool
    {
        return (bool) ($this->acepta_retorno ?? true);
    }

    /** ¿Ya corrió la migración de módulos de apoyo (y sus switches)? */
    public static function apoyoMigrado(): bool
    {
        static $hay = null;

        return $hay ??= Schema::hasColumn('modulos', 'acepta_retorno');
    }

    /** Los switches que trae cada tipo de módulo al elegirlo en el formulario. */
    public const SWITCHES_POR_CLASE = [
        'normal'    => ['asigna_citas' => true,  'acepta_retorno' => true],
        'excepcion' => ['asigna_citas' => true,  'acepta_retorno' => false],
        'apoyo'     => ['asigna_citas' => false, 'acepta_retorno' => true],
    ];
}
