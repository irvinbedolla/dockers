<?php

namespace Tests\Feature;

use App\Models\Modulo;
use App\Models\Recepcion;
use App\Models\User;
use App\Support\AsignadorModulos;
use App\Support\ReasignacionCita;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * A quién se le da una cita (AsignadorModulos::elegir) y a quién se le puede
 * mover (ReasignacionCita):
 *   - entre los módulos libres a esa hora, al que lleva menos citas ese día;
 *   - un módulo de apoyo no recibe citas nuevas, sólo reasignadas, y sólo de
 *     los trámites que tiene marcados (si no, ni aparece en el diálogo).
 */
class AsignadorModulosTest extends TestCase
{
    use DatabaseTransactions;

    private const SEDE  = 'Morelia';
    private const FECHA = '2027-03-10';

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-01 09:00:00');
        // Sólo cuentan los módulos de la prueba.
        Modulo::where('delegacion', self::SEDE)->update(['activo' => false]);
        AsignadorModulos::olvidarExcepcion();
    }

    public function test_da_la_cita_al_modulo_con_menos_citas_del_dia(): void
    {
        $a = $this->modulo('A', ['Solicitud']);
        $b = $this->modulo('B', ['Solicitud']);
        $this->citas($a, 3);
        $this->citas($b, 1);

        for ($i = 0; $i < 10; $i++) {
            $this->assertSame($b->id, $this->elegir('Solicitud')->id);
        }

        $this->citas($b, 3, '12:00:00'); // ahora B lleva 4 y A 3
        $this->assertSame($a->id, $this->elegir('Solicitud')->id);
    }

    public function test_si_empatan_reparte_entre_los_empatados(): void
    {
        $a = $this->modulo('A', ['Solicitud']);
        $b = $this->modulo('B', ['Solicitud']);
        $this->citas($a, 2);
        $this->citas($b, 2);

        $elegidos = collect(range(1, 40))->map(fn () => $this->elegir('Solicitud')->id)->unique()->sort()->values()->all();

        $this->assertSame(collect([$a->id, $b->id])->sort()->values()->all(), $elegidos);
    }

    public function test_cuenta_las_citas_de_la_persona_en_otro_modulo(): void
    {
        $a = $this->modulo('A', ['Solicitud']);
        $b = $this->modulo('B', ['Solicitud']);
        // Otro módulo (inactivo) de la persona de B con 4 citas suyas ese día.
        $otro = $this->modulo('Otro', ['Asesoría'], ['user_id' => $b->user_id, 'activo' => false]);
        $this->citas($a, 2);
        $this->citas($otro, 4);

        $this->assertSame($a->id, $this->elegir('Solicitud')->id);
    }

    public function test_no_cuenta_expiradas_ni_canceladas(): void
    {
        $a = $this->modulo('A', ['Solicitud']);
        $b = $this->modulo('B', ['Solicitud']);
        $this->citas($a, 1);
        $this->citas($b, 2, '11:00:00', 'expirada');
        $this->citas($b, 2, '13:00:00', 'cancelada');

        $this->assertSame($b->id, $this->elegir('Solicitud')->id);
    }

    public function test_el_de_respaldo_solo_si_no_hay_libre_de_primera_mano(): void
    {
        $a = $this->modulo('A', ['Solicitud']);
        $r = $this->modulo('R', ['Asesoría'], ['respaldo' => ['Solicitud']]);
        $this->citas($a, 5);

        $this->assertSame($a->id, $this->elegir('Solicitud')->id);

        $this->citas($a, 1, '10:00:00'); // A ocupado a las 10:00
        $this->assertSame($r->id, $this->elegir('Solicitud')->id);
    }

    public function test_el_modulo_de_apoyo_no_recibe_citas_nuevas(): void
    {
        $normal = $this->modulo('Normal', ['Solicitud', 'Ratificación']);
        $apoyo  = $this->apoyo(['Solicitud', 'Ratificación']);
        $this->citas($normal, 6);

        foreach ([false, true] as $enLinea) {
            $this->assertSame($normal->id, $this->elegir('Solicitud', $enLinea)->id);
            $this->assertSame($normal->id, $this->elegir('Ratificación', $enLinea)->id);
        }

        $normal->update(['activo' => false]);
        $this->assertNull($this->elegir('Solicitud'));
        $this->assertNull($this->elegir('Solicitud', true));
        // Reasignada (reagenda) sí.
        $this->assertSame($apoyo->id, $this->elegir('Solicitud', false, true)->id);
    }

    public function test_al_apoyo_sin_ratificacion_no_se_le_reagenda_una_ratificacion(): void
    {
        $apoyo = $this->apoyo(['Solicitud']);

        $this->assertNull($this->elegir('Ratificación', false, true));
        $this->assertSame($apoyo->id, $this->elegir('Solicitud', false, true)->id);
    }

    public function test_dialogo_no_muestra_al_apoyo_sin_ratificacion_en_una_ratificacion(): void
    {
        $normal = $this->modulo('Normal', ['Solicitud', 'Ratificación']);
        $apoyo  = $this->apoyo(['Solicitud']);
        $ratif  = $this->citas($normal, 1, '09:00:00', 'pendiente', 'Ratificación')[0];
        $solic  = $this->citas($normal, 1, '11:00:00', 'pendiente', 'Solicitud')[0];

        $opciones = $this->opciones([$normal, $apoyo], [$ratif, $solic]);

        $this->assertNotContains($apoyo->id, $opciones[$ratif]->pluck('id')->all());
        $this->assertContains($normal->id, $opciones[$ratif]->pluck('id')->all());
        $this->assertContains($apoyo->id, $opciones[$solic]->pluck('id')->all());
        $this->assertSame('libre', $opciones[$solic]->firstWhere('id', $apoyo->id)['estado']);

        // Con Ratificación marcada otra vez, vuelve a aparecer.
        $apoyo->update(['tramites' => ['Solicitud', 'Ratificación']]);
        $opciones = $this->opciones([$normal, $apoyo->fresh('persona')], [$ratif]);
        $this->assertContains($apoyo->id, $opciones[$ratif]->pluck('id')->all());
    }

    public function test_mover_una_ratificacion_al_apoyo_sin_ratificacion_se_rechaza(): void
    {
        $normal = $this->modulo('Normal', ['Ratificación']);
        $apoyo  = $this->apoyo(['Solicitud']);
        $id     = $this->citas($normal, 1, '09:00:00', 'pendiente', 'Ratificación')[0];

        $r = ReasignacionCita::mover(Recepcion::findOrFail($id), $apoyo, null);

        $this->assertNull($r['success']);
        $this->assertStringContainsString('es de apoyo', $r['error']);
        $this->assertSame($normal->id, (int) DB::table('recepcion')->where('id', $id)->value('modulo_id'));
    }

    // ---------------------------------------------------------------------

    private function elegir(string $tramite, bool $enLinea = false, bool $reasignacion = false): ?Modulo
    {
        return AsignadorModulos::elegir(self::SEDE, $tramite, self::FECHA, '10:00:00', $enLinea, $reasignacion);
    }

    private function opciones(array $modulos, array $ids): array
    {
        $porId = collect($modulos)->keyBy('id');
        $conClave = function ($c) {
            $c->modulo_clave = $c->modulo_id;

            return $c;
        };
        $delDia = DB::table('recepcion')->where('delegacion', self::SEDE)->where('fecha', self::FECHA)->get()->map($conClave);

        return ReasignacionCita::opcionesDelDia($porId->values(), $delDia, $delDia->whereIn('id', $ids), now()->toDateString());
    }

    private function persona(string $nombre): User
    {
        $u = new User;
        $u->forceFill([
            'name' => "Prueba {$nombre}", 'email' => 'mod.'.uniqid().'@test.local', 'password' => Hash::make('x'),
            'delegacion' => self::SEDE, 'type' => 'Si concilio', 'estatus' => 'Activo', 'email_verified_at' => now(),
        ])->save();

        return $u;
    }

    private function modulo(string $nombre, array $tramites, array $extra = []): Modulo
    {
        $m = Modulo::create($extra + [
            'delegacion' => self::SEDE, 'nombre' => 'Prueba '.$nombre.' '.uniqid(),
            'user_id' => $this->persona($nombre)->id, 'tramites' => $tramites, 'respaldo' => [],
            'activo' => true, 'orden' => 0, 'apoyo' => false, 'asigna_citas' => true, 'acepta_retorno' => true,
        ]);

        return $m->load('persona');
    }

    private function apoyo(array $tramites): Modulo
    {
        return $this->modulo('Apoyo', $tramites, ['apoyo' => true, 'asigna_citas' => false, 'acepta_retorno' => true]);
    }

    /** $n citas del módulo ese día, desde $hora y cada hora (nunca a las 10:00 salvo que se pida). @return int[] ids */
    private function citas(Modulo $m, int $n, string $hora = '09:00:00', string $estatus = 'pendiente', string $tipo = 'Solicitud'): array
    {
        $horas = $hora === '10:00:00' ? ['10:00:00'] : ['09:00:00', '11:00:00', '12:00:00', '13:00:00', '14:00:00', '15:00:00', '16:00:00', '08:00:00'];
        $desde = array_search($hora, $horas, true) ?: 0;
        $ids = [];
        for ($i = 0; $i < $n; $i++) {
            $ids[] = DB::table('recepcion')->insertGetId([
                'consecutivo' => 0, 'fecha' => self::FECHA, 'hora' => $horas[($desde + $i) % count($horas)], 'hora_fin' => null,
                'auxiliar' => $m->user_id, 'tipo' => $tipo, 'lugar_auxiliar' => $m->nombre, 'modulo_id' => $m->id,
                'orientacion' => 'No', 'delegacion' => self::SEDE, 'estatus' => $estatus, 'exepcion' => 'No',
            ]);
        }

        return $ids;
    }
}
