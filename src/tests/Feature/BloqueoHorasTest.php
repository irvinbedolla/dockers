<?php

namespace Tests\Feature;

use App\Models\BloqueoCita;
use App\Models\Modulo;
use App\Models\User;
use App\Support\AsignadorModulos;
use App\Support\BloqueoHorarios;
use App\Support\HorarioCitas;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * Bloqueo por horas en Administración → Módulos ("Días bloqueados"):
 *   - se bloquean horarios de un día (los de Horarios de citas de los
 *     trámites del módulo) y sólo en esos no recibe citas;
 *   - si la persona ya tiene citas ahí (o en el día completo), no se guarda
 *     hasta que cada una tenga a quién pasar; se mueven y se bloquea junto.
 */
class BloqueoHorasTest extends TestCase
{
    use DatabaseTransactions;

    private const SEDE  = 'Morelia';
    private const FECHA = '2027-03-10'; // miércoles

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2027-03-01 09:00:00');
        Modulo::where('delegacion', self::SEDE)->update(['activo' => false]);
        AsignadorModulos::olvidarExcepcion();
        BloqueoCita::olvidar();
        $this->actingAs($this->persona('Admin', 'Super Usuario'));
    }

    public function test_el_bloqueo_por_horas_solo_bloquea_esos_horarios(): void
    {
        $a = $this->modulo('A', ['Solicitud']);
        [$h1, $h2] = $this->horas($a);
        $this->bloquear($a, [$h1])->assertSessionHas('success');

        $this->assertFalse($a->bloqueadoEl(self::FECHA), 'unas horas no bloquean el día entero');
        $this->assertTrue($a->bloqueadoEl(self::FECHA, $h1['inicio'], 40));
        $this->assertFalse($a->bloqueadoEl(self::FECHA, $h2['inicio'], 1));

        $this->assertNull(AsignadorModulos::elegir(self::SEDE, 'Solicitud', self::FECHA, $h1['inicio'].':00'));
        $this->assertSame($a->id, AsignadorModulos::elegir(self::SEDE, 'Solicitud', self::FECHA, $h2['inicio'].':00')->id);
    }

    public function test_el_dia_completo_sigue_bloqueando_todo(): void
    {
        $a = $this->modulo('A', ['Solicitud']);
        $this->post(route('modulos.bloqueos.guardar', $a), ['bloqueo_desde' => self::FECHA])->assertSessionHas('success');

        $this->assertTrue($a->bloqueadoEl(self::FECHA));
        foreach ($this->horas($a) as $h) {
            $this->assertNull(AsignadorModulos::elegir(self::SEDE, 'Solicitud', self::FECHA, $h['inicio'].':00'));
        }
    }

    public function test_los_horarios_son_los_de_los_tramites_del_modulo(): void
    {
        $solo = $this->modulo('Solo', ['Solicitud', 'Asesoría']);
        $grupos = BloqueoHorarios::horarios($solo);
        $esperado = array_map(fn ($h) => substr($h, 0, 5), HorarioCitas::horarios(HorarioCitas::config(self::SEDE, 'Solicitud')));

        $this->assertCount(1, $grupos, 'Solicitud y Asesoría comparten horario');
        $this->assertSame($esperado, array_column($grupos[0]['horas'], 'inicio'));

        $ratif = $this->modulo('Ratif', ['Ratificación']);
        $this->assertSame(
            array_map(fn ($h) => substr($h, 0, 5), HorarioCitas::horarios(HorarioCitas::config(self::SEDE, 'Ratificación'))),
            array_column(BloqueoHorarios::horarios($ratif)[0]['horas'], 'inicio')
        );

        // Un horario que no es del módulo se rechaza.
        $this->assertNull(BloqueoHorarios::rangosElegidos($solo, ['07:00-07:40']));
        $this->bloquear($solo, [['inicio' => '07:00', 'fin' => '07:40']])->assertSessionHas('error');
        $this->assertSame(0, BloqueoCita::where('user_id', $solo->user_id)->count());
    }

    public function test_verificar_sin_citas_no_trae_conflictos(): void
    {
        $a = $this->modulo('A', ['Solicitud']);
        [$h1] = $this->horas($a);

        $this->postJson(route('modulos.bloqueos.verificar', $a), $this->datos([$h1]))
            ->assertOk()
            ->assertJsonCount(0, 'conflictos');
    }

    public function test_verificar_con_cita_trae_la_cita_y_a_quien_pasarla(): void
    {
        $a = $this->modulo('A', ['Solicitud']);
        $b = $this->modulo('B', ['Solicitud']);
        $otroDeA = $this->modulo('A2', ['Solicitud'], ['user_id' => $a->user_id]);
        [$h1] = $this->horas($a);
        $cita = $this->cita($a, $h1['inicio']);

        $j = $this->postJson(route('modulos.bloqueos.verificar', $a), $this->datos([$h1]))->assertOk()->json();

        $this->assertSame([$cita], array_column($j['conflictos'], 'id'));
        $opciones = collect($j['opciones'][$cita]);
        $this->assertSame('libre', $opciones->firstWhere('id', $b->id)['estado']);
        $this->assertNotSame('libre', $opciones->firstWhere('id', $otroDeA->id)['estado'], 'la misma persona no cuenta como libre');
    }

    public function test_verificar_el_dia_completo_tambien_trae_las_citas(): void
    {
        $a = $this->modulo('A', ['Solicitud']);
        $this->modulo('B', ['Solicitud']);
        [$h1, $h2] = $this->horas($a);
        $ids = [$this->cita($a, $h1['inicio']), $this->cita($a, $h2['inicio'])];

        $j = $this->postJson(route('modulos.bloqueos.verificar', $a), ['bloqueo_desde' => self::FECHA])->assertOk()->json();

        $this->assertEqualsCanonicalizing($ids, array_column($j['conflictos'], 'id'));
    }

    public function test_con_cita_sin_reasignar_no_se_guarda(): void
    {
        $a = $this->modulo('A', ['Solicitud']);
        $this->modulo('B', ['Solicitud']);
        [$h1] = $this->horas($a);
        $cita = $this->cita($a, $h1['inicio']);

        $this->bloquear($a, [$h1])->assertSessionHas('error');

        $this->assertSame(0, BloqueoCita::where('user_id', $a->user_id)->count());
        $this->assertSame($a->id, (int) DB::table('recepcion')->where('id', $cita)->value('modulo_id'));
    }

    public function test_al_reasignar_se_mueve_la_cita_y_se_guarda_el_bloqueo(): void
    {
        $a = $this->modulo('A', ['Solicitud']);
        $b = $this->modulo('B', ['Solicitud']);
        [$h1] = $this->horas($a);
        $cita = $this->cita($a, $h1['inicio']);

        $this->bloquear($a, [$h1], [$cita => $b->id])->assertSessionHas('success');

        $fila = DB::table('recepcion')->where('id', $cita)->first();
        $this->assertSame($b->id, (int) $fila->modulo_id);
        $this->assertSame($b->user_id, (int) $fila->auxiliar);
        $this->assertSame(1, BloqueoCita::where('user_id', $a->user_id)->whereNotNull('hora_inicio')->count());
    }

    public function test_no_se_puede_pasar_a_la_misma_persona(): void
    {
        $a = $this->modulo('A', ['Solicitud']);
        $otroDeA = $this->modulo('A2', ['Solicitud'], ['user_id' => $a->user_id]);
        [$h1] = $this->horas($a);
        $cita = $this->cita($a, $h1['inicio']);

        $this->bloquear($a, [$h1], [$cita => $otroDeA->id])->assertSessionHas('error');

        $this->assertSame(0, BloqueoCita::where('user_id', $a->user_id)->count());
        $this->assertSame($a->id, (int) DB::table('recepcion')->where('id', $cita)->value('modulo_id'));
    }

    public function test_si_una_cita_no_se_puede_mover_no_se_guarda_nada(): void
    {
        $a = $this->modulo('A', ['Solicitud']);
        $b = $this->modulo('B', ['Solicitud']);
        [$h1, $h2] = $this->horas($a);
        $c1 = $this->cita($a, $h1['inicio']);
        $c2 = $this->cita($a, $h2['inicio']);
        $this->cita($b, $h2['inicio']); // B ya está ocupado en el segundo horario

        $this->bloquear($a, [$h1, $h2], [$c1 => $b->id, $c2 => $b->id])->assertSessionHas('error');

        $this->assertSame(0, BloqueoCita::where('user_id', $a->user_id)->count());
        $this->assertSame($a->id, (int) DB::table('recepcion')->where('id', $c1)->value('modulo_id'), 'la primera tampoco se movió');
        $this->assertSame($a->id, (int) DB::table('recepcion')->where('id', $c2)->value('modulo_id'));
    }

    public function test_quitar_un_horario_deja_los_demas(): void
    {
        $a = $this->modulo('A', ['Solicitud']);
        [$h1, $h2] = $this->horas($a);
        $this->bloquear($a, [$h1, $h2])->assertSessionHas('success');
        $primero = BloqueoCita::where('user_id', $a->user_id)->orderBy('hora_inicio')->first();

        $this->delete(route('modulos.bloqueos.quitar', $a), ['id' => $primero->id])->assertSessionHas('success');

        $this->assertSame([$h2['inicio'].':00'], BloqueoCita::where('user_id', $a->user_id)->pluck('hora_inicio')->all());
    }

    public function test_el_dia_completo_reemplaza_los_horarios_de_ese_dia(): void
    {
        $a = $this->modulo('A', ['Solicitud']);
        [$h1] = $this->horas($a);
        $this->bloquear($a, [$h1])->assertSessionHas('success');

        $this->post(route('modulos.bloqueos.guardar', $a), ['bloqueo_desde' => self::FECHA])->assertSessionHas('success');

        $filas = BloqueoCita::where('user_id', $a->user_id)->get();
        $this->assertCount(1, $filas);
        $this->assertTrue($filas[0]->esDiaEntero());

        // Y con el día completo ya no se piden horas sueltas.
        $this->bloquear($a, [$h1])->assertSessionHas('error');
    }

    // ---------------------------------------------------------------------

    /** Los dos primeros horarios del módulo. */
    private function horas(Modulo $m): array
    {
        return array_slice(BloqueoHorarios::horarios($m)[0]['horas'], 0, 2);
    }

    private function datos(array $horas, array $reasignar = []): array
    {
        return [
            'bloqueo_modo'  => 'horas',
            'bloqueo_fecha' => self::FECHA,
            'bloqueo_horas' => array_map(fn ($h) => $h['inicio'].'-'.$h['fin'], $horas),
            'reasignar'     => $reasignar,
        ];
    }

    private function bloquear(Modulo $m, array $horas, array $reasignar = [])
    {
        BloqueoCita::olvidar();
        $r = $this->post(route('modulos.bloqueos.guardar', $m), $this->datos($horas, $reasignar));
        BloqueoCita::olvidar();

        return $r;
    }

    private function persona(string $nombre, ?string $rol = null): User
    {
        $u = new User;
        $u->forceFill([
            'name' => "Prueba {$nombre}", 'email' => 'bloq.'.uniqid().'@test.local', 'password' => Hash::make('x'),
            'delegacion' => self::SEDE, 'type' => 'Si concilio', 'estatus' => 'Activo', 'email_verified_at' => now(),
        ])->save();
        if ($rol) {
            $u->assignRole(Role::findOrCreate($rol, 'web'));
        }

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

    /** Una cita pendiente de ventanilla del módulo a esa hora ('H:i'). @return int id */
    private function cita(Modulo $m, string $hora): int
    {
        return DB::table('recepcion')->insertGetId([
            'consecutivo' => 0, 'fecha' => self::FECHA, 'hora' => $hora.':00', 'hora_fin' => null,
            'auxiliar' => $m->user_id, 'tipo' => 'Solicitud', 'lugar_auxiliar' => $m->nombre, 'modulo_id' => $m->id,
            'orientacion' => 'No', 'delegacion' => self::SEDE, 'estatus' => 'pendiente', 'exepcion' => 'No',
            'origen' => 'ventanilla', 'solicitante' => 'PRUEBA BLOQUEO',
        ]);
    }
}
