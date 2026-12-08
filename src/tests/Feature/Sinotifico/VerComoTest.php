<?php

namespace Tests\Feature\Sinotifico;

use App\Models\User;
use App\Support\Sinotifico\Acceso;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * "Ver como": un Super Usuario abre, sólo para consultar, el panel de un
 * notificador activo (cabecera X-Ver-Como).
 */
class VerComoTest extends TestCase
{
    use DatabaseTransactions;

    private User $notificador;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-10-14 09:00:00');
        Storage::fake('local');
        Storage::fake('s3');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::table('dias_inhabiles')->where('centro', 'Morelia')->delete();
        DB::table('estados')->insertOrIgnore(['id' => 16, 'nombre' => 'Michoacán', 'pais' => 1]);
        DB::table('municipios')->insertOrIgnore(['id' => 16053, 'nombre' => 'Morelia', 'estado' => 16, 'delegacion_id' => 1]);

        $this->notificador = $this->usuario('Notificador');
    }

    private function usuario(string $rol, string $sede = 'Morelia'): User
    {
        $u = new User;
        $u->forceFill([
            'name' => "{$rol} de prueba", 'email' => strtolower(str_replace(' ', '', $rol)).'.'.uniqid().'@test.local',
            'password' => Hash::make('x'), 'delegacion' => $sede, 'type' => 'Si concilio', 'estatus' => 'Activo',
        ])->save();
        $u->assignRole(Role::findOrCreate($rol, 'web'));

        return $u;
    }

    private function como(User $u): void
    {
        Sanctum::actingAs($u, [config('sinotifico.ability')]);
    }

    /** Solicitud con empresa + citado genérico en el mismo domicilio. */
    private function visita(): array
    {
        $sol = DB::table('seer_general')->insertGetId([
            'año' => 2026, 'id_rama' => 1, 'actividad' => 'Prueba', 'delegacion' => 'Morelia',
            'tipo' => 'Presencial', 'tipo_generacion' => 1, 'fecha' => '2026-10-01', 'NUE' => 'MOR/SOL/2026/'.random_int(90000, 99999),
        ]);
        $aud = DB::table('audiencias')->insertGetId([
            'id_solicitud' => $sol, 'numero_audiencia' => 1, 'folio_audiencia' => '1/2026', 'fecha' => '2026-10-28',
            'proxima_audiencia' => '2026-10-28', 'hora' => '10:00:00', 'id_conciliador' => 1, 'sala' => '1', 'delegacion' => 'Morelia',
        ]);
        $base = [
            'id_solicitud' => $sol, 'audiencia_id' => $aud, 'id_notificador' => $this->notificador->id,
            'estatus' => 'Pendiente', 'notificacion' => 'Centro', 'tipo_notificacion' => 'Citatorio', 'tipo_persona' => 'Moral',
            'tipo_vialidad' => 'CALLE', 'calle' => 'RIO LERMA', 'n_ext' => '21', 'colonia' => 'VISTA BELLA', 'cp' => '58090',
            'municipio_citado' => 16053, 'estado_citado' => 16, 'referencia' => 'Junto a la papelería',
        ];

        return [
            DB::table('seer_citados')->insertGetId($base + ['nombre' => 'EMPRESA DE PRUEBA S.A. DE C.V.']),
            DB::table('seer_citados')->insertGetId($base + ['nombre' => 'QUIEN O QUIENES RESULTEN RESPONSABLES DE LA FUENTE DE EMPLEO']),
        ];
    }

    private function como_(User $u, ?int $verComo = null): array
    {
        $this->como($u);

        return $verComo ? [Acceso::CABECERA_VER_COMO => (string) $verComo] : [];
    }

    public function test_solo_el_super_usuario_ve_la_lista_y_sin_los_dados_de_baja(): void
    {
        $baja = $this->usuario('Notificador');
        $baja->forceFill(['estatus' => 'Inactivo'])->save();

        $this->como($this->usuario('Super Usuario'));
        $ids = collect($this->getJson('/api/v1/sinotifico/ver-como/notificadores')->assertOk()->json('data'))->pluck('id');
        $this->assertTrue($ids->contains($this->notificador->id));
        $this->assertFalse($ids->contains($baja->id));

        $this->como($this->usuario('Directivo'));
        $this->getJson('/api/v1/sinotifico/ver-como/notificadores')->assertForbidden();
    }

    public function test_el_super_usuario_ve_las_diligencias_del_notificador_y_sigue_siendo_el(): void
    {
        [$empresa] = $this->visita();
        $su = $this->usuario('Super Usuario');
        $h = $this->como_($su, $this->notificador->id);

        $lista = $this->getJson('/api/v1/sinotifico/diligencias', $h)->assertOk();
        $this->assertNotNull(collect($lista->json('data'))->firstWhere('id', $empresa));
        $this->getJson("/api/v1/sinotifico/diligencias/{$empresa}", $h)->assertOk();

        // Su sesión no cambia: /auth/me sigue siendo él.
        $this->getJson('/api/v1/sinotifico/auth/me', $h)->assertOk()
            ->assertJsonPath('data.id', $su->id)
            ->assertJsonPath('data.acceso.ver_como', true);
    }

    public function test_es_solo_lectura_y_solo_para_super_usuario_y_notificadores_activos(): void
    {
        $this->visita();
        $su = $this->usuario('Super Usuario');

        $this->postJson('/api/v1/sinotifico/presencia', ['en_cola' => 0], $this->como_($su, $this->notificador->id))
            ->assertForbidden();

        $baja = $this->usuario('Notificador');
        $baja->forceFill(['estatus' => 'Inactivo'])->save();
        $this->getJson('/api/v1/sinotifico/diligencias', $this->como_($su, $baja->id))->assertNotFound();

        $this->getJson('/api/v1/sinotifico/diligencias', $this->como_($this->usuario('Directivo'), $this->notificador->id))
            ->assertForbidden();
    }
}
