<?php

namespace Tests\Feature\Audiencias;

use App\Models\Audiencias;
use App\Models\User;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\ViewErrorBag;
use Tests\TestCase;

/**
 * Índice de audiencias (audiencias/todas_audiencias): tabla en computadora y
 * tarjetas por fecha en móvil. Se dibuja la vista con audiencias en memoria;
 * la conexión pasa a SQLite en memoria (sólo para las tablas de permisos que
 * consulta el layout), así que no lee ni escribe la base configurada.
 */
class TodasAudienciasVistaTest extends TestCase
{
    /** Permisos del usuario de prueba; se pueden cambiar entre dibujos. */
    private array $permisos = [];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.connections.prueba_vista' => ['driver' => 'sqlite', 'database' => ':memory:', 'prefix' => ''],
            'database.default' => 'prueba_vista',
            'cache.default' => 'array',
        ]);
        DB::purge('prueba_vista');
        Gate::before(fn ($usuario, $permiso) => in_array($permiso, $this->permisos, true));
        foreach (['permissions', 'roles', 'role_has_permissions', 'model_has_roles', 'model_has_permissions'] as $tabla) {
            Schema::create($tabla, function ($t) {
                foreach (['id', 'name', 'guard_name', 'permission_id', 'role_id', 'model_id', 'model_type'] as $columna) {
                    $t->string($columna)->nullable();
                }
            });
        }
    }

    /** @param string[] $permisos */
    private function dibujar(array $filas, array $permisos, ?int $total = null, int $pagina = 1): string
    {
        $this->permisos = array_merge(['audiencias_consultar'], $permisos); // sin él no se muestra el listado

        $usuario = new User();
        $usuario->id = 1;
        $usuario->name = 'Prueba';
        $usuario->setRelation('roles', collect());
        $usuario->setRelation('permissions', collect());
        $this->actingAs($usuario);

        $audiencias = collect($filas)->map(function ($fila, $i) {
            [$nue, $fecha, $estatus, $nombre] = $fila + [3 => 'SOLICITANTE '.$i];
            $a = new Audiencias();
            $a->id = $i + 1;
            $a->id_solicitud = 100 + $i;
            $a->fecha = $fecha;
            $a->hora = '10:30';
            $a->estatus_modelo = $estatus;
            $a->NUE = $nue;
            $a->nombre = $nombre;
            $a->conciliador_nombre = 'CONCILIADOR '.$i;
            $a->constancia = 0;
            $a->tienePTU = false;

            return $a;
        });

        view()->share('errors', new ViewErrorBag());

        return view('audiencias.todas_audiencias', [
            'audiencias' => new LengthAwarePaginator($audiencias, $total ?? $audiencias->count(), 100, $pagina, ['path' => '/revisar/indexAudiencia']),
            'isAudiencia' => 'Si',
            'fecha' => null,
            'orden' => 'recientes',
        ])->render();
    }

    /** Las tarjetas móviles: el HTML que hay dentro de #auTarjetas. */
    private function tarjetas(string $html): string
    {
        $this->assertStringContainsString('id="auTarjetas"', $html);

        return substr($html, strpos($html, 'id="auTarjetas"'), strpos($html, 'id="auPaginas"') - strpos($html, 'id="auTarjetas"'));
    }

    public function test_agrupa_las_tarjetas_por_fecha_en_el_orden_recibido(): void
    {
        $html = $this->dibujar([
            ['NUE-A', '2026-12-17', 'Pendiente'],
            ['NUE-B', '2026-12-15', 'Pendiente'],
            ['NUE-C', '2026-12-17', 'Pendiente'],
        ], []);
        $movil = $this->tarjetas($html);

        // Un encabezado por día, en el orden en que llega cada fecha.
        $this->assertSame(2, substr_count($movil, 'class="au-dia"'));
        $this->assertTrue(strpos($movil, 'Jueves 17 de diciembre de 2026') < strpos($movil, 'Martes 15 de diciembre de 2026'));
        // NUE-C (17) va con NUE-A, antes que NUE-B (15).
        $this->assertTrue(strpos($movil, 'NUE-C') < strpos($movil, 'NUE-B'));
        $this->assertSame(3, substr_count($movil, 'class="au-card"'));

        // La tabla de computadora sigue ahí, con las tres filas.
        $this->assertStringContainsString('table-responsive mt-2 d-none d-md-block', $html);
        $this->assertStringContainsString('<span class="rt-nue">NUE-B</span>', $html);
    }

    public function test_la_tarjeta_lleva_nue_de_titulo_solicitante_y_estatus_con_color(): void
    {
        $movil = $this->tarjetas($this->dibujar([
            ['NUE-1', '2026-12-17', 'Archivada', 'MARIA LOPEZ'],
            ['NUE-2', '2026-12-17', 'No conciliacion'],
            ['NUE-3', '2026-12-17', 'Reagendada'],
            ['NUE-4', '2026-12-17', 'Algo nuevo'],
        ], []));

        $this->assertStringContainsString('<h6 class="au-nue">NUE-1</h6>', $movil);
        $this->assertStringContainsString('<p class="au-nombre">MARIA LOPEZ</p>', $movil);
        $this->assertStringContainsString('tn-estatus so-t-archivadas">Archivada<', $movil);
        $this->assertStringContainsString('tn-estatus so-t-no_conciliacion">No conciliacion<', $movil);
        $this->assertStringContainsString('tn-estatus au-t-reagendada">Reagendada<', $movil);
        $this->assertStringContainsString('tn-estatus so-t-otras">Algo nuevo<', $movil);
    }

    public function test_menu_de_tres_puntos_y_botones_respetan_los_permisos(): void
    {
        $filas = [['NUE-P', '2026-12-17', 'Pendiente'], ['NUE-C', '2026-12-17', 'Conciliacion']];

        $todos = $this->tarjetas($this->dibujar($filas, [
            'audiencias_consultar', 'audiencias_revisar', 'audiencias_subir_documentos',
            'audiencias_iniciar', 'audiencia_ver_documento_digital', 'audiencias_ver_citatorios',
        ]));
        $this->assertSame(2, substr_count($todos, 'Ver solicitud'));
        $this->assertSame(2, substr_count($todos, '<i class="bi bi-eye me-2"></i>Revisar'));
        $this->assertSame(2, substr_count($todos, 'Subir documento'));
        $this->assertSame(1, substr_count($todos, 'au-boton--iniciar'), 'Iniciar sólo para la pendiente');
        $this->assertSame(1, substr_count($todos, 'au-boton--cumplimiento'), 'Cumplimiento sólo para la conciliada');
        $this->assertSame(2, substr_count($todos, 'Documentos Digitales'));
        $this->assertSame(2, substr_count($todos, '>Citatorios<'));

        $minimo = $this->tarjetas($this->dibujar($filas, ['audiencias_consultar']));
        $this->assertSame(2, substr_count($minimo, 'Ver solicitud'), 'Ver solicitud no depende de permisos');
        $this->assertStringNotContainsString('Revisar', $minimo);
        $this->assertStringNotContainsString('Subir documento', $minimo);
        $this->assertStringNotContainsString('au-boton--iniciar', $minimo);
        $this->assertStringNotContainsString('Documentos Digitales', $minimo);
    }

    public function test_paginacion_movil_de_diez_en_diez(): void
    {
        $filas = array_map(fn ($i) => ['NUE-'.$i, '2026-12-17', 'Pendiente'], range(1, 25));
        $movil = $this->tarjetas($this->dibujar($filas, [], 1250, 3));

        $this->assertStringContainsString('data-por-pagina="10" data-por-servidor="100"', $movil);
        $this->assertStringContainsString('data-pagina="3" data-total="1250"', $movil);
        // Sin JavaScript ya se ven sólo las 10 primeras.
        $this->assertSame(25, preg_match_all('/<article class="au-card"\s*(hidden)?\s*>/', $movil, $m));
        $this->assertSame(15, count(array_filter($m[1])));
    }
}
