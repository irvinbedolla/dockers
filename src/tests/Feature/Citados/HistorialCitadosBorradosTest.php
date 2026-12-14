<?php

namespace Tests\Feature\Citados;

use App\Models\SeerCitados;
use App\Models\User;
use App\Support\CitadosBorrados;
use App\Support\SincronizarCitados;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Historial de citados borrados de una solicitud (sólo Super Usuario).
 * Corre dentro de una transacción que se revierte.
 */
class HistorialCitadosBorradosTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->actingAs($this->usuario('Super Usuario'));
    }

    private function usuario(string $rol): User
    {
        $u = new User;
        $u->forceFill([
            'name' => "$rol de prueba", 'email' => 'u.'.uniqid().'@test.local',
            'password' => Hash::make('x'), 'delegacion' => 'Morelia', 'type' => 'Si concilio', 'estatus' => 'Activo',
        ])->save();
        $u->assignRole(Role::findOrCreate($rol, 'web'));

        return $u;
    }

    private function citado(int $sol, string $nombre): SeerCitados
    {
        $c = new SeerCitados();
        $c->forceFill([
            'id_solicitud' => $sol, 'nombre' => $nombre, 'primer_apellido' => 'PEREZ', 'segundo_apellido' => 'LOPEZ',
            'tipo_persona' => 'Fisica', 'rfc' => 'XAXX010101000', 'colonia' => 'Centro', 'cp' => '58000',
            'calle' => 'Hidalgo', 'n_ext' => '10', 'tipo_vialidad' => 'Calle', 'referencia' => 'Esquina',
            'estado_citado' => 16, 'municipio_citado' => 16053, 'notificacion' => 'Centro',
            'tipo_notificacion' => 'Citatorio', 'comparecencia' => 'Si',
        ])->save();

        return $c;
    }

    /** Solicitud con dos citados, uno borrado como lo hace la pantalla (marcado con motivo y guardado). */
    private function conBorrado(): int
    {
        $sol = DB::table('seer_general')->insertGetId([
            'tipo_generacion' => 32, 'año' => date('Y'), 'tipo' => 'Presencial', 'delegacion' => 'Morelia',
            'actividad' => 'Comercio', 'id_rama' => 1, 'estatus' => 'Confirmado',
        ]);
        $queda = $this->citado($sol, 'JUAN');
        $quitar = $this->citado($sol, 'PEDRO');

        $this->assertNull(CitadosBorrados::marcar($sol, (string) $quitar->id, 'Se capturó dos veces el mismo citado'));
        DB::transaction(fn () => SincronizarCitados::sincronizar($sol, [$queda->id], [['nombre' => 'JUAN']], 'Prueba'));
        CitadosBorrados::limpiarSesion();

        return $sol;
    }

    /** @test */
    public function el_super_usuario_ve_el_historial_de_la_solicitud(): void
    {
        $sol = $this->conBorrado();

        $this->get(route('citados_borrados.lista', $sol))
            ->assertOk()
            ->assertSee('PEDRO PEREZ LOPEZ')
            ->assertSee('Se capturó dos veces el mismo citado')
            ->assertSee('Prueba')
            ->assertDontSee('JUAN PEREZ LOPEZ');
    }

    /** @test */
    public function sin_borrados_lo_dice(): void
    {
        $sol = DB::table('seer_general')->insertGetId([
            'tipo_generacion' => 32, 'año' => date('Y'), 'tipo' => 'Presencial', 'delegacion' => 'Morelia',
            'actividad' => 'Comercio', 'id_rama' => 1, 'estatus' => 'Confirmado',
        ]);

        $this->get(route('citados_borrados.lista', $sol))
            ->assertOk()
            ->assertSee('no se le ha borrado ningún citado');
    }

    /** @test */
    public function otros_roles_no_ven_el_historial(): void
    {
        $sol = $this->conBorrado();
        $this->actingAs($this->usuario('Delegado'));

        $this->get(route('citados_borrados.lista', $sol))->assertForbidden();
        $this->assertSame('', trim(view('solicitudes.partials.citados_borrados_boton', ['idSolicitud' => $sol])->render()));
        $this->assertSame('', trim(view('solicitudes.partials.citados_borrados_modal')->render()));
    }

    /** @test */
    public function el_boton_muestra_cuantos_se_borraron(): void
    {
        $sol = $this->conBorrado();

        $html = view('solicitudes.partials.citados_borrados_boton', ['idSolicitud' => $sol])->render();
        $this->assertStringContainsString('Citados borrados', $html);
        $this->assertStringContainsString('>1</span>', $html);
    }
}
