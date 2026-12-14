<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

/**
 * Un bloqueo en el calendario de citas de una persona (Administración →
 * Módulos, "Días bloqueados" en la tarjeta de su módulo): el día entero
 * (hora_inicio y hora_fin vacías) o sólo un horario de ese día. En lo
 * bloqueado no se le asignan citas nuevas (en línea ni ventanilla) ni se le
 * mueven citas (reasignar, reagendar): Modulo::bloqueadoEl() lo revisa en
 * AsignadorModulos::elegir, disponibilidadEnRango, ReasignacionCita y
 * AgendaRatificacionMultiple.
 *
 * Va por persona (user_id): si cambia de módulo, sus bloqueos la siguen.
 */
class BloqueoCita extends Model
{
    protected $table = 'bloqueos_citas';

    protected $fillable = ['user_id', 'fecha', 'hora_inicio', 'hora_fin', 'motivo', 'modulo_id', 'creado_por'];

    protected $casts = ['fecha' => 'date'];

    /** Días que se pueden bloquear de una vez (un trimestre). */
    public const MAX_DIAS = 93;

    /**
     * user_id => ['Y-m-d' => true (día entero) | [[inicio, fin], …] (minutos del día)]
     *
     * @var array<int, array<string, true|array<int, array{0:int,1:int}>>>|null
     */
    private static ?array $mapa = null;

    private static ?bool $migrado = null;

    private static ?bool $porHoras = null;

    public static function migrado(): bool
    {
        return self::$migrado ??= Schema::hasTable('bloqueos_citas');
    }

    /** ¿Ya corrió la migración del bloqueo por horas (hora_inicio / hora_fin)? */
    public static function porHorasMigrado(): bool
    {
        return self::$porHoras ??= self::migrado() && Schema::hasColumn('bloqueos_citas', 'hora_inicio');
    }

    /**
     * ¿Esa persona tiene bloqueado ese día (o esa hora)? Una sola consulta por petición.
     *
     * Sin $hora: sólo el día entero (un bloqueo de unas horas no bloquea el día).
     * Con $hora ('H:i' o 'H:i:s'): el día entero o un horario que se encima con
     * la cita [hora, hora + $duracion minutos); sin $duracion, la hora exacta.
     */
    public static function bloqueado(?int $userId, string $fecha, ?string $hora = null, ?int $duracion = null): bool
    {
        if (! $userId || ! self::migrado()) {
            return false;
        }

        $delDia = self::mapa()[$userId][substr($fecha, 0, 10)] ?? null;
        if ($delDia === null) {
            return false;
        }
        if ($delDia === true) {
            return true;
        }
        if ($hora === null || $hora === '') {
            return false;
        }

        $inicio = self::minutos($hora);
        $fin    = $inicio + max(1, (int) $duracion);

        foreach ($delDia as [$bIni, $bFin]) {
            if ($inicio < $bFin && $fin > $bIni) {
                return true;
            }
        }

        return false;
    }

    /** ¿Es un bloqueo del día entero? */
    public function esDiaEntero(): bool
    {
        return $this->hora_inicio === null || $this->hora_inicio === '';
    }

    /** "08:00–08:40" (o null si es el día entero). */
    public function rangoTexto(): ?string
    {
        return $this->esDiaEntero() ? null : substr($this->hora_inicio, 0, 5).'–'.substr((string) $this->hora_fin, 0, 5);
    }

    /** Después de guardar o quitar. */
    public static function olvidar(): void
    {
        self::$mapa = null;
        self::$migrado = null;
        self::$porHoras = null;
    }

    /** Bloqueos de hoy en adelante, por persona: [user_id => Collection<BloqueoCita>]. */
    public static function proximos(array $userIds): Collection
    {
        if (! $userIds || ! self::migrado()) {
            return collect();
        }

        return self::whereIn('user_id', $userIds)
            ->where('fecha', '>=', now()->toDateString())
            ->orderBy('fecha')
            ->when(self::porHorasMigrado(), fn ($q) => $q->orderBy('hora_inicio'))
            ->get()
            ->groupBy('user_id');
    }

    public static function minutos(string $hora): int
    {
        return (int) substr($hora, 0, 2) * 60 + (int) substr($hora, 3, 2);
    }

    private static function mapa(): array
    {
        if (self::$mapa !== null) {
            return self::$mapa;
        }

        self::$mapa = [];
        $columnas = self::porHorasMigrado() ? ['user_id', 'fecha', 'hora_inicio', 'hora_fin'] : ['user_id', 'fecha'];
        self::where('fecha', '>=', now()->subDays(31)->toDateString())
            ->get($columnas)
            ->each(function ($b) {
                $u = (int) $b->user_id;
                $f = $b->fecha->toDateString();
                if (($b->hora_inicio ?? null) === null) {
                    self::$mapa[$u][$f] = true;

                    return;
                }
                if ((self::$mapa[$u][$f] ?? null) === true) {
                    return;
                }
                self::$mapa[$u][$f][] = [self::minutos($b->hora_inicio), self::minutos((string) $b->hora_fin)];
            });

        return self::$mapa;
    }
}
