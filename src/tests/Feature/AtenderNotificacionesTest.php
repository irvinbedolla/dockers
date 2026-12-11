<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * "Por notificar" por expediente y la diligencia del notificador
 * (AtenderNotificacionesController): sólo se tocan los citados marcados,
 * la vista previa no guarda nada y el exhorto pasa al notificador de la sede.
 */
class AtenderNotificacionesTest extends TestCase
{
    use DatabaseTransactions;

    private User $notificador;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-10-14 09:00:00');
        Storage::fake('s3');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::table('estados')->insertOrIgnore(['id' => 16, 'nombre' => 'Michoacán', 'pais' => 1]);
        DB::table('municipios')->insertOrIgnore(['id' => 16053, 'nombre' => 'Morelia', 'estado' => 16, 'delegacion_id' => 1]);

        $this->notificador = $this->usuario('Notificador');
    }

    private function usuario(string $rol): User
    {
        $u = new User;
        $u->forceFill([
            'name' => "{$rol} de prueba", 'email' => strtolower($rol).'.'.uniqid().'@test.local',
            'password' => Hash::make('x'), 'delegacion' => 'Morelia', 'type' => 'Si concilio', 'estatus' => 'Activo',
            'email_verified_at' => now(),
        ])->save();
        $u->assignRole(Role::findOrCreate($rol, 'web'));

        return $u;
    }

    /** Expediente con una audiencia y $n citados del Centro asignados al notificador; regresa [id_solicitud, ids, NUE]. */
    private function expediente(int $n = 2, array $cambios = []): array
    {
        $nue = 'MOR/SOL/2026/'.random_int(90000, 99999);
        $sol = DB::table('seer_general')->insertGetId([
            'año' => 2026, 'id_rama' => 1, 'actividad' => 'Prueba', 'delegacion' => 'Morelia',
            'tipo' => 'Presencial', 'tipo_generacion' => 1, 'fecha' => '2026-10-01', 'NUE' => $nue,
        ]);
        $aud = DB::table('audiencias')->insertGetId([
            'id_solicitud' => $sol, 'numero_audiencia' => 1, 'folio_audiencia' => '1/2026', 'fecha' => '2026-10-28',
            'proxima_audiencia' => '2026-10-28', 'hora' => '10:00:00', 'id_conciliador' => 1, 'sala' => '1', 'delegacion' => 'Morelia',
        ]);
        DB::table('seer_solicitante')->insert([
            'id_solicitud' => $sol, 'curp' => 'XAXX010101HMNXXX01', 'nombre' => 'PERSONA SOLICITANTE', 'sexo' => 'H', 'nacionalidad' => 'Mexicana',
            'estado' => 16, 'fecha_nacimiento' => '1990-01-01', 'edad' => 36, 'telefono1' => '4430000000', 'email' => 'demo@test.local',
            'estado_domicilio' => 16, 'tipo_vialidad' => 'CALLE', 'calle' => 'UNO', 'num_ext' => '1', 'colonia' => 'CENTRO',
            'municipio_domicilio' => 16053, 'codigo_postal' => '58000', 'puesto' => 'Auxiliar', 'pago' => 0, 'horas_semana' => 40,
            'fecha_ingreso' => '2020-01-01', 'descripcionSolicitud' => 'Prueba',
        ]);
        $base = $cambios + [
            'id_solicitud' => $sol, 'audiencia_id' => $aud, 'id_notificador' => $this->notificador->id,
            'estatus' => 'Pendiente', 'notificacion' => 'Centro', 'tipo_notificacion' => 'Citatorio', 'tipo_persona' => 'Moral',
            'tipo_vialidad' => 'CALLE', 'calle' => 'RIO LERMA', 'n_ext' => '21', 'colonia' => 'VISTA BELLA', 'cp' => '58090',
            'municipio_citado' => 16053, 'estado_citado' => 16, 'referencia' => 'Junto a la papelería',
        ];
        $ids = [];
        for ($i = 1; $i <= $n; $i++) {
            $ids[] = DB::table('seer_citados')->insertGetId($base + ['nombre' => "CITADO {$i} DE PRUEBA"]);
        }

        return [$sol, $ids, $nue];
    }

    /** Diligencia completa, exitosa con persona. */
    private function diligencia(array $citados, array $cambios = []): array
    {
        return array_replace([
            'citados' => $citados,
            'quien_atiende' => 'CITADO O REPRESENTANTE',
            'medio' => ['NÚMERO VISIBLE', 'RÓTULOS VISIBLES'],
            'vialidad_notificacion' => 'CALLE',
            'abundar_area' => 'ZONA COMERCIAL',
            'abundar_inmueble' => 'LOCAL DE DOS PISOS',
            'nombre_notificacion' => 'JUAN PÉREZ',
            'relacion_notificacion' => 'TRABAJA',
            'puesto' => 'GERENTE',
            'identificacion_notificacion' => 'CREDENCIAL PARA VOTAR',
            'num_identificacion' => '123456',
            'giro_comercial' => 'COMERCIO',
            'estatus' => 'Finalizado exitosamente',
            'firma' => 'FIRMA Y SELLA',
            'fecha_notificacion' => '2026-10-14',
            'hora_notificacion' => '08:30',
            'foto' => UploadedFile::fake()->image('foto.jpg', 800, 600),
        ], $cambios);
    }

    public function test_lista_expedientes_con_sus_citados_pendientes_y_sin_los_de_otros(): void
    {
        [$sol, $ids, $nue] = $this->expediente(2);
        // Del mismo expediente pero ya notificado, de otro notificador y del solicitante: no salen.
        $copia = collect((array) DB::table('seer_citados')->find($ids[0]))->except(['id', 'created_at', 'updated_at'])->all();
        foreach ([
            ['estatus' => 'Finalizado exitosamente', 'nombre' => 'YA NOTIFICADO'],
            ['id_notificador' => $this->notificador->id + 1000, 'nombre' => 'DE OTRO NOTIFICADOR'],
            ['notificacion' => 'Trabajador', 'nombre' => 'LO NOTIFICA EL SOLICITANTE'],
        ] as $cambios) {
            DB::table('seer_citados')->insert($cambios + $copia);
        }
        [, , $ajeno] = $this->expediente(1, ['id_notificador' => $this->notificador->id + 1000]);

        $r = $this->actingAs($this->notificador)->get(route('notificaciones.por_atender'))->assertOk();

        $expedientes = $r->viewData('expedientes');
        $this->assertSame([$sol], collect($expedientes->items())->pluck('id_solicitud')->map(fn ($v) => (int) $v)->all());
        $this->assertSame(2, (int) $r->viewData('totalCitados'));
        $this->assertEqualsCanonicalizing($ids, collect($expedientes->items()[0]->citados)->pluck('id')->map(fn ($v) => (int) $v)->all());
        $r->assertSee($nue)->assertSee('CITADO 1 DE PRUEBA')
            ->assertDontSee('YA NOTIFICADO')->assertDontSee('DE OTRO NOTIFICADOR')->assertDontSee('LO NOTIFICA EL SOLICITANTE')->assertDontSee($ajeno);
    }

    public function test_de_entrada_sale_primero_lo_ultimo_asignado(): void
    {
        [$viejo] = $this->expediente(1, ['asignado_at' => '2026-10-01 10:00:00']);
        [$nuevo] = $this->expediente(1, ['asignado_at' => '2026-10-13 10:00:00']);
        [$medio] = $this->expediente(1, ['asignado_at' => '2026-10-07 10:00:00']);

        $orden = fn ($r) => collect($r->viewData('expedientes')->items())->pluck('id_solicitud')->map(fn ($v) => (int) $v)->all();

        $r = $this->actingAs($this->notificador)->get(route('notificaciones.por_atender'))->assertOk();
        $this->assertSame('recientes', $r->viewData('orden'));
        $this->assertSame([$nuevo, $medio, $viejo], $orden($r));

        $r = $this->actingAs($this->notificador)->get(route('notificaciones.por_atender', ['orden' => 'antiguos']))->assertOk();
        $this->assertSame([$viejo, $medio, $nuevo], $orden($r));
    }

    public function test_el_formulario_muestra_solo_los_citados_elegidos(): void
    {
        [, $ids] = $this->expediente(3);

        $r = $this->actingAs($this->notificador)->get(route('notificaciones.atender', ['citados' => [$ids[0], $ids[2]]]))->assertOk();

        $this->assertSame([$ids[0], $ids[2]], $r->viewData('citados')->pluck('id')->map(fn ($v) => (int) $v)->all());
        $r->assertSee('CITADO 1 DE PRUEBA')->assertSee('CITADO 3 DE PRUEBA')->assertDontSee('CITADO 2 DE PRUEBA')
            ->assertDontSee('tipo_llenado');
    }

    public function test_el_formulario_rechaza_citados_de_dos_expedientes(): void
    {
        [, $a] = $this->expediente(1);
        [, $b] = $this->expediente(1);

        $this->actingAs($this->notificador)->get(route('notificaciones.atender', ['citados' => [$a[0], $b[0]]]))
            ->assertRedirect(route('notificaciones.por_atender'))->assertSessionHas('error');
    }

    public function test_guarda_solo_los_citados_marcados_y_sube_la_foto(): void
    {
        [$sol, $ids] = $this->expediente(3);

        $this->actingAs($this->notificador)->post(route('seer.cambioEstatus'), $this->diligencia([$ids[0], $ids[1]]))
            ->assertRedirect(route('notificaciones.por_atender'))->assertSessionHas('success')->assertSessionHas('documentos_notificacion');

        foreach ([$ids[0], $ids[1]] as $id) {
            $c = DB::table('seer_citados')->find($id);
            $this->assertSame('Finalizado exitosamente', $c->estatus);
            $this->assertSame('CITADO O REPRESENTANTE', $c->quien_atiende);
            $this->assertSame('JUAN PÉREZ', $c->nombre_notificacion);
            $this->assertSame('2026-10-14 08:30:00', (string) $c->fecha);
            $this->assertSame('Sin documento', $c->documento1);
            Storage::disk('s3')->assertExists('documentos_notificacion/'.$sol.'/'.$c->documento);
        }
        // Una sola foto para todos, con el nombre de siempre (cabe en varchar(20)).
        $this->assertSame("{$ids[0]}-foto1.jpg", DB::table('seer_citados')->find($ids[0])->documento);
        $this->assertSame("{$ids[0]}-foto1.jpg", DB::table('seer_citados')->find($ids[1])->documento);
        $this->assertSame('Pendiente', DB::table('seer_citados')->find($ids[2])->estatus);
    }

    public function test_no_guarda_si_un_citado_ya_se_atendio_o_es_de_otro(): void
    {
        [, $ids] = $this->expediente(2);
        DB::table('seer_citados')->where('id', $ids[1])->update(['estatus' => 'Notificada']);

        $this->actingAs($this->notificador)->post(route('seer.cambioEstatus'), $this->diligencia($ids))
            ->assertRedirect(route('notificaciones.por_atender'))->assertSessionHas('error');

        $this->assertSame('Pendiente', DB::table('seer_citados')->find($ids[0])->estatus);
        $this->assertSame([], Storage::disk('s3')->allFiles());

        [, $ajenos] = $this->expediente(1, ['id_notificador' => $this->notificador->id + 1000]);
        $this->actingAs($this->notificador)->post(route('seer.cambioEstatus'), $this->diligencia($ajenos))->assertSessionHas('error');
        $this->assertSame('Pendiente', DB::table('seer_citados')->find($ajenos[0])->estatus);
    }

    public function test_valida_los_campos_obligatorios(): void
    {
        [, $ids] = $this->expediente(1);

        $this->actingAs($this->notificador)->from(route('notificaciones.atender', ['citados' => $ids]))
            ->post(route('seer.cambioEstatus'), $this->diligencia($ids, ['estatus' => '', 'foto' => null, 'fecha_notificacion' => '2026-10-15']))
            ->assertSessionHasErrors(['estatus', 'foto', 'fecha_notificacion']);

        $this->actingAs($this->notificador)
            ->post(route('seer.cambioEstatus'), $this->diligencia($ids, ['estatus' => 'Exitosa por Instructivo']))
            ->assertSessionHasErrors(['observaciones']);

        $this->assertSame('Pendiente', DB::table('seer_citados')->find($ids[0])->estatus);
    }

    public function test_el_exhorto_pasa_al_notificador_de_exhortos_de_la_sede(): void
    {
        [, $ids] = $this->expediente(2);

        $this->actingAs($this->notificador)->post(route('seer.cambioEstatus'), [
            'citados' => [$ids[0]],
            'quien_atiende' => 'EXHORTO',
        ])->assertRedirect(route('notificaciones.por_atender'))->assertSessionHas('success');

        $c = DB::table('seer_citados')->find($ids[0]);
        $this->assertSame('Exhorto', $c->estatus);
        $this->assertSame('Exhorto', $c->notificacion);
        $this->assertSame(57, (int) $c->id_notificador);
        $this->assertNull($c->medio);
        $this->assertSame('Pendiente', DB::table('seer_citados')->find($ids[1])->estatus);
    }

    public function test_la_vista_previa_genera_el_pdf_sin_guardar_nada(): void
    {
        [, $ids] = $this->expediente(2);
        $antes = DB::table('seer_citados')->whereIn('id', $ids)->get()->toJson();

        $r = $this->actingAs($this->notificador)->post(
            route('notificaciones.atender.vista_previa'),
            $this->diligencia($ids, ['citado_documento' => $ids[1]]),
            ['Accept' => 'application/json']
        );

        $r->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $r->getContent());
        $this->assertSame($antes, DB::table('seer_citados')->whereIn('id', $ids)->get()->toJson());
        $this->assertSame([], Storage::disk('s3')->allFiles());
    }

    public function test_la_vista_previa_avisa_si_el_resultado_no_genera_documento(): void
    {
        [, $ids] = $this->expediente(1, ['tipo_notificacion' => 'Multa']);

        $this->actingAs($this->notificador)->post(
            route('notificaciones.atender.vista_previa'),
            $this->diligencia($ids, ['citado_documento' => $ids[0], 'estatus' => 'No exitosa no se constituye']),
            ['Accept' => 'application/json']
        )->assertStatus(422);
    }

    public function test_el_listado_general_manda_al_notificador_a_por_notificar(): void
    {
        $this->actingAs($this->notificador)->get(route('seer'))->assertRedirect(route('notificaciones.por_atender'));
        $this->actingAs($this->notificador)->get(route('seer.notificador', 123))
            ->assertRedirect(route('notificaciones.atender', ['citados' => [123]]));
    }
}
