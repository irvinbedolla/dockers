<?php

namespace Tests\Feature\Citados;

use App\Http\Controllers\SeerController;
use App\Models\CitadoBorrado;
use App\Models\SeerCitados;
use App\Models\User;
use App\Support\CitadosBorrados;
use App\Support\SincronizarCitados;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Al guardar una solicitud los citados conservan su id: nada de lo que apunta
 * a un citado (persona_fisica, exhortos, comparecencias_sin_facultades,
 * diligencias y razones de Sinotifico) se queda huérfano, y no se pierden las
 * columnas que no vienen en el formulario. Sólo se borran los citados
 * marcados con "Eliminar", y quedan en citados_borrados.
 *
 * Corre dentro de una transacción que se revierte; los archivos van a discos falsos.
 */
class GuardarCitadosTest extends TestCase
{
    use DatabaseTransactions;

    /** Tablas que guardan el id de un citado => columna. */
    private const DEPENDIENTES = [
        'persona_fisica'                => 'id_citado',
        'exhortos'                      => 'id_citado',
        'comparecencias_sin_facultades' => 'citado_id',
        'sinotifico_diligencia_citado'  => 'citado_id',
        'sinotifico_razones'            => 'citado_id',
    ];

    /** Columnas que el formulario no trae y antes se perdían al guardar. */
    private const FUERA_DEL_FORMULARIO = [
        'tipo_notificacion' => 'Citatorio',
        'id_abogado'        => 777,
        'quien_atiende'     => 'Encargado',
        'firma'             => 'firma.png',
        'problema_diligencia' => 'Ninguno',
        'comparecencia'     => 'Si',
        'observaciones'     => 'Dato capturado por el notificador',
    ];

    private User $usuario;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('s3');
        Storage::fake('local');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->usuario = new User;
        $this->usuario->forceFill([
            'name' => 'Super de prueba', 'email' => 'super.'.uniqid().'@test.local',
            'password' => Hash::make('x'), 'delegacion' => 'Morelia', 'type' => 'Si concilio', 'estatus' => 'Activo',
        ])->save();
        $this->usuario->assignRole(Role::findOrCreate('Super Usuario', 'web'));
        $this->actingAs($this->usuario);
    }

    // ------------------------------------------------------------------
    // Datos de prueba
    // ------------------------------------------------------------------

    private function solicitud(): int
    {
        $id = DB::table('seer_general')->insertGetId([
            'tipo_generacion' => 32, 'año' => date('Y'), 'tipo' => 'Presencial', 'delegacion' => 'Morelia',
            'actividad' => 'Comercio', 'id_rama' => 1, 'estatus' => 'Pendiente', 'tipo_solicitud' => 1,
        ]);

        DB::table('seer_solicitante')->insert(array_merge($this->solicitanteBase(), ['id_solicitud' => $id]));

        return $id;
    }

    private function solicitanteBase(): array
    {
        return [
            'nombre' => 'ANA', 'tipo_vialidad' => 'Calle', 'telefono1' => '4430000000', 'sexo' => 'M',
            'puesto' => 'Cajera', 'pago' => 100, 'num_ext' => '1', 'nacionalidad' => 'Mexicana',
            'municipio_domicilio' => 16053, 'horas_semana' => 40, 'fecha_ingreso' => '2025-01-01',
            'estado_domicilio' => 16, 'estado' => 16, 'email' => 'ana@test.local', 'edad' => 30,
            'descripcionSolicitud' => 'Prueba', 'curp' => 'AAAA000000MMNXXX00', 'colonia' => 'Centro',
            'codigo_postal' => '58000', 'calle' => 'Madero', 'fecha_nacimiento' => '1995-01-01',
        ];
    }

    private function citado(int $idSolicitud, string $nombre, array $extra = []): SeerCitados
    {
        $c = new SeerCitados();
        $c->forceFill(array_merge([
            'id_solicitud' => $idSolicitud, 'nombre' => $nombre, 'primer_apellido' => 'PEREZ', 'segundo_apellido' => 'LOPEZ',
            'tipo_persona' => 'Fisica', 'curp' => null, 'rfc' => 'XAXX010101000', 'colonia' => 'Centro', 'cp' => '58000',
            'calle' => 'Hidalgo', 'n_ext' => '10', 'n_int' => '', 'tipo_vialidad' => 'Calle', 'referencia' => 'Esquina',
            'estado_citado' => 16, 'municipio_citado' => 16053, 'notificacion' => 'Centro',
            'imagen_domicilio1' => 'Sin documento', 'imagen_domicilio2' => 'Sin documento',
            'id_notificador' => $this->usuario->id,
        ], self::FUERA_DEL_FORMULARIO, $extra))->save();

        return $c;
    }

    /** Crea un registro en cada tabla que apunta al citado. */
    private function dependencias(SeerCitados $c): void
    {
        DB::table('persona_fisica')->insert([
            'id_citado' => $c->id, 'id_solicitud' => $c->id_solicitud, 'identificacion' => 'ine',
            'nombre' => $c->nombre, 'primer_apellido' => 'PEREZ', 'segundo_apellido' => 'LOPEZ',
        ]);
        DB::table('exhortos')->insert([
            'id_citado' => $c->id, 'id_solicitud' => $c->id_solicitud, 'citado' => $c->nombre,
            'solicitante' => 'ANA', 'NUE' => 'PRUEBA-'.$c->id,
        ]);
        DB::table('comparecencias_sin_facultades')->insert([
            'solicitud_id' => $c->id_solicitud, 'citado_id' => $c->id, 'fecha_acta' => '2026-12-01', 'hora_acta' => '10:00:00',
            'compareciente' => 'X', 'tipo_identificacion' => 'INE', 'num_identificacion' => '1',
            'representa' => $c->nombre, 'documento' => 'ninguno',
        ]);
        $diligencia = DB::table('sinotifico_diligencias')->insertGetId([
            'uuid' => (string) Str::uuid(), 'notificador_id' => $this->usuario->id, 'solicitud_id' => $c->id_solicitud,
            'quien_atiende' => 'Encargado', 'datos' => '{}', 'llegada_at' => now(), 'capturada_at' => now(),
        ]);
        DB::table('sinotifico_diligencia_citado')->insert(['diligencia_id' => $diligencia, 'citado_id' => $c->id]);
        DB::table('sinotifico_razones')->insert([
            'citado_id' => $c->id, 'diligencia_id' => $diligencia, 'notificador_id' => $this->usuario->id,
        ]);
    }

    /** Un renglón del formulario, como lo arman los controladores. */
    private function fila(string $nombre, array $extra = []): array
    {
        return array_merge([
            'colonia' => 'Centro', 'cp' => '58000', 'n_ext' => '10', 'n_int' => '', 'calle' => 'Hidalgo',
            'tipo_vialidad' => 'Calle', 'referencia' => 'Esquina', 'municipio_citado' => 16053,
            'tipo_persona' => 'Fisica', 'nombre' => $nombre, 'primer_apellido' => 'PEREZ', 'segundo_apellido' => 'LOPEZ',
            'rfc' => 'XAXX010101000', 'estado_citado' => 16, 'notificacion' => 'Centro',
            'imagen_domicilio1' => 'Sin documento', 'imagen_domicilio2' => 'Sin documento',
        ], $extra);
    }

    /** Marca un citado con "Eliminar", como el botón de la pantalla. */
    private function marcarParaBorrar(int $idSolicitud, int $idCitado, string $motivo = 'Se capturó dos veces el mismo citado'): void
    {
        $this->assertNull(CitadosBorrados::marcar($idSolicitud, (string) $idCitado, $motivo));
    }

    /** Ningún registro de las tablas dependientes de estas solicitudes apunta a un citado inexistente. */
    private function assertSinHuerfanos(array $idsSolicitud, array $excepto = []): void
    {
        foreach (self::DEPENDIENTES as $tabla => $columna) {
            $huerfanos = DB::table("$tabla as x")
                ->leftJoin('seer_citados as c', 'c.id', '=', "x.$columna")
                ->whereNull('c.id')
                ->whereNotIn("x.$columna", $excepto ?: [0])
                ->whereIn("x.$columna", $this->idsDependientes($tabla, $columna, $idsSolicitud))
                ->count();

            $this->assertSame(0, $huerfanos, "Hay $huerfanos registro(s) huérfano(s) en $tabla.$columna");
        }
    }

    /** Ids de citado que las tablas dependientes guardan para estas solicitudes. */
    private function idsDependientes(string $tabla, string $columna, array $idsSolicitud): array
    {
        $porSolicitud = [
            'persona_fisica' => 'id_solicitud', 'exhortos' => 'id_solicitud',
            'comparecencias_sin_facultades' => 'solicitud_id',
        ];

        if (isset($porSolicitud[$tabla])) {
            return DB::table($tabla)->whereIn($porSolicitud[$tabla], $idsSolicitud)->pluck($columna)->all();
        }

        $diligencias = DB::table('sinotifico_diligencias')->whereIn('solicitud_id', $idsSolicitud)->pluck('id');

        return DB::table($tabla)->whereIn('diligencia_id', $diligencias)->pluck($columna)->all();
    }

    private function idsCitados(int $idSolicitud): array
    {
        return SeerCitados::where('id_solicitud', $idSolicitud)->orderBy('id')->pluck('id')->all();
    }

    // ------------------------------------------------------------------
    // SincronizarCitados
    // ------------------------------------------------------------------

    /** @test */
    public function al_editar_los_citados_conservan_su_id(): void
    {
        $sol = $this->solicitud();
        $a = $this->citado($sol, 'JUAN');
        $b = $this->citado($sol, 'PEDRO');
        $antes = $this->idsCitados($sol);

        SincronizarCitados::sincronizar($sol, [$a->id, $b->id], [
            $this->fila('JUAN CORREGIDO', ['colonia' => 'Nueva']),
            $this->fila('PEDRO'),
        ], 'Prueba');

        $this->assertSame($antes, $this->idsCitados($sol));
        $this->assertSame('JUAN CORREGIDO', $a->fresh()->nombre);
        $this->assertSame('Nueva', $a->fresh()->colonia);
    }

    /** @test */
    public function no_se_pierden_las_columnas_que_no_vienen_en_el_formulario(): void
    {
        $sol = $this->solicitud();
        $a = $this->citado($sol, 'JUAN', ['asignado_at' => '2026-12-01 10:00:00', 'audiencia_id' => 55]);

        SincronizarCitados::sincronizar($sol, [$a->id], [$this->fila('JUAN')], 'Prueba');

        $fresco = $a->fresh();
        foreach (self::FUERA_DEL_FORMULARIO as $columna => $valor) {
            $this->assertEquals($valor, $fresco->$columna, "Se perdió $columna");
        }
        $this->assertEquals($this->usuario->id, $fresco->id_notificador);
        $this->assertEquals('2026-12-01 10:00:00', (string) $fresco->getAttributes()['asignado_at']);
        $this->assertEquals(55, $fresco->audiencia_id);
    }

    /** @test */
    public function ningun_registro_dependiente_queda_huerfano_al_guardar(): void
    {
        $sol = $this->solicitud();
        $citados = [$this->citado($sol, 'JUAN'), $this->citado($sol, 'PEDRO'), $this->citado($sol, 'LUIS')];
        foreach ($citados as $c) {
            $this->dependencias($c);
        }

        // Varias guardadas seguidas, como cuando se corrige varias veces.
        for ($vuelta = 1; $vuelta <= 3; $vuelta++) {
            SincronizarCitados::sincronizar(
                $sol,
                array_map(fn ($c) => $c->id, $citados),
                array_map(fn ($c) => $this->fila($c->nombre, ['referencia' => "Vuelta $vuelta"]), $citados),
                'Prueba'
            );
            $this->assertSinHuerfanos([$sol]);
        }

        $this->assertSame(3, SeerCitados::where('id_solicitud', $sol)->where('referencia', 'Vuelta 3')->count());
    }

    /** @test */
    public function los_citados_nuevos_se_crean_sin_tocar_a_los_existentes(): void
    {
        $sol = $this->solicitud();
        $a = $this->citado($sol, 'JUAN');
        $this->dependencias($a);

        $resultado = SincronizarCitados::sincronizar($sol, [$a->id, '', 'new_abc123'], [
            $this->fila('JUAN'), $this->fila('NUEVO SIN ID'), $this->fila('NUEVO DE SESION'),
        ], 'Prueba', ['audiencia_id' => 99]);

        $this->assertCount(3, SeerCitados::where('id_solicitud', $sol)->get());
        $this->assertSame(['JUAN', 'NUEVO SIN ID', 'NUEVO DE SESION'], $resultado->pluck('nombre')->all());
        $this->assertSame($a->id, $resultado[0]->id);
        // Las columnas "sólo al crear" no pisan a los existentes.
        $this->assertNull($a->fresh()->audiencia_id);
        $this->assertEquals(99, $resultado[1]->audiencia_id);
        $this->assertSinHuerfanos([$sol]);
    }

    /** @test */
    public function solo_se_borra_el_marcado_y_queda_en_el_historial(): void
    {
        $sol = $this->solicitud();
        $a = $this->citado($sol, 'JUAN');
        $b = $this->citado($sol, 'DUPLICADO');
        $this->dependencias($a);
        $this->dependencias($b);

        $this->marcarParaBorrar($sol, $b->id);
        // La pantalla ya no muestra al marcado: el formulario sólo trae a JUAN.
        SincronizarCitados::sincronizar($sol, [$a->id], [$this->fila('JUAN')], 'Prueba');

        $this->assertSame([$a->id], $this->idsCitados($sol));
        $historial = CitadoBorrado::where('id_solicitud', $sol)->get();
        $this->assertCount(1, $historial);
        $this->assertSame($b->id, (int) $historial[0]->id_citado);
        $this->assertSame('Se capturó dos veces el mismo citado', $historial[0]->motivo);
        $this->assertSame('Prueba', $historial[0]->pantalla);
        $this->assertSame('Citatorio', $historial[0]->datos_citado['tipo_notificacion']);

        // Sólo quedan sin citado los registros del borrado a propósito (se pueden reconectar al restaurarlo con su id).
        $this->assertSinHuerfanos([$sol], [$b->id]);
    }

    /** @test */
    public function el_marcado_se_borra_aunque_venga_en_el_formulario(): void
    {
        $sol = $this->solicitud();
        $a = $this->citado($sol, 'JUAN');
        $b = $this->citado($sol, 'DUPLICADO');

        $this->marcarParaBorrar($sol, $b->id);
        SincronizarCitados::sincronizar($sol, [$a->id, $b->id], [$this->fila('JUAN'), $this->fila('DUPLICADO')], 'Prueba');

        $this->assertSame([$a->id], $this->idsCitados($sol));
        $this->assertSame(1, CitadoBorrado::where('id_solicitud', $sol)->count());
    }

    /** @test */
    public function un_citado_que_falta_en_el_formulario_sin_marcar_no_se_borra(): void
    {
        $sol = $this->solicitud();
        $a = $this->citado($sol, 'JUAN');
        $b = $this->citado($sol, 'PEDRO');
        $this->dependencias($b);

        SincronizarCitados::sincronizar($sol, [$a->id], [$this->fila('JUAN')], 'Prueba');

        $this->assertSame([$a->id, $b->id], $this->idsCitados($sol));
        $this->assertSame(0, CitadoBorrado::where('id_solicitud', $sol)->count());
        $this->assertSinHuerfanos([$sol]);
    }

    /** @test */
    public function las_copias_de_reagenda_se_conservan_como_historial(): void
    {
        // Al reagendar se copia cada citado con el audiencia_id nuevo y la copia
        // anterior queda como historial de cómo estaba en la audiencia previa.
        $sol = $this->solicitud();
        $viejo = $this->citado($sol, 'JUAN', ['audiencia_id' => 1001, 'referencia' => 'Como estaba antes']);
        $this->dependencias($viejo);
        $actual = $viejo->replicate();
        $actual->audiencia_id = 1002;
        $actual->save();
        $this->dependencias($actual);
        $antesViejo = $viejo->fresh()->getAttributes();

        // El formulario sólo trae los citados de la audiencia actual.
        SincronizarCitados::sincronizar($sol, [$actual->id], [$this->fila('JUAN', ['referencia' => 'Corregida'])], 'Prueba');

        $this->assertSame($antesViejo, $viejo->fresh()->getAttributes(), 'Se modificó la copia histórica');
        $this->assertSame('Corregida', $actual->fresh()->referencia);
        $this->assertEquals(1002, $actual->fresh()->audiencia_id);
        $this->assertSame([$viejo->id, $actual->id], $this->idsCitados($sol));
        $this->assertSinHuerfanos([$sol]);
    }

    /** @test */
    public function un_formulario_sin_ids_se_rechaza_y_no_duplica(): void
    {
        $sol = $this->solicitud();
        $a = $this->citado($sol, 'JUAN');

        $this->assertRechazado(fn () => SincronizarCitados::sincronizar($sol, [], [$this->fila('JUAN')], 'Prueba'), 'desactualizada');
        $this->assertSame([$a->id], $this->idsCitados($sol));
    }

    /** @test */
    public function un_id_de_otra_solicitud_se_rechaza(): void
    {
        $sol = $this->solicitud();
        $otra = $this->solicitud();
        $this->citado($sol, 'JUAN');
        $ajeno = $this->citado($otra, 'AJENO');

        $this->assertRechazado(fn () => SincronizarCitados::sincronizar($sol, [$ajeno->id], [$this->fila('HACKEADO')], 'Prueba'), 'no pertenece');
        $this->assertSame('AJENO', $ajeno->fresh()->nombre);
    }

    /** @test */
    public function un_id_repetido_o_invalido_se_rechaza(): void
    {
        $sol = $this->solicitud();
        $a = $this->citado($sol, 'JUAN');

        $this->assertRechazado(fn () => SincronizarCitados::sincronizar($sol, [$a->id, $a->id], [$this->fila('A'), $this->fila('B')], 'Prueba'), 'dos veces');
        $this->assertRechazado(fn () => SincronizarCitados::sincronizar($sol, ['12abc'], [$this->fila('A')], 'Prueba'), 'no pertenece');
    }

    /** @test */
    public function marcar_dos_veces_el_mismo_citado_no_dice_que_es_el_unico(): void
    {
        $sol = $this->solicitud();
        $this->citado($sol, 'JUAN');
        $b = $this->citado($sol, 'DUPLICADO');

        $this->assertNull(CitadosBorrados::marcar($sol, (string) $b->id, 'Se capturó dos veces el mismo citado'));
        // Doble clic o reenvío del formulario: sigue marcado, sin error.
        $this->assertNull(CitadosBorrados::marcar($sol, (string) $b->id, 'Se capturó dos veces el mismo citado'));
        $this->assertSame([(string) $b->id], array_map('strval', session(CitadosBorrados::SESION_IDS)));
        $this->assertSame(1, CitadosBorrados::restantes($sol));
    }

    /** @test */
    public function la_solicitud_nunca_se_queda_sin_citados(): void
    {
        $sol = $this->solicitud();
        $a = $this->citado($sol, 'JUAN');

        // Marcar el último no se permite.
        $this->assertSame(CitadosBorrados::MENSAJE_ULTIMO, CitadosBorrados::marcar($sol, (string) $a->id, 'Motivo suficientemente largo'));

        // Y aunque se forzara la sesión, al guardar se rechaza.
        session([CitadosBorrados::SESION_IDS => [$a->id]]);
        $this->assertRechazado(fn () => SincronizarCitados::sincronizar($sol, [$a->id], [$this->fila('JUAN')], 'Prueba'), 'al menos un citado');
    }

    private function assertRechazado(callable $hacer, string $mensaje): void
    {
        try {
            DB::transaction($hacer);
            $this->fail('Se esperaba que se rechazara el formulario.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString($mensaje, $e->getMessage());
        }
    }

    // ------------------------------------------------------------------
    // Pantallas reales
    // ------------------------------------------------------------------

    /** Lo que manda el formulario de la solicitud (solicitante + citados). */
    private function formulario(int $sol, array $citados): array
    {
        $f = [
            'id' => $sol, 'actividad_economica' => 'Comercio', 'ramaIndustrial' => 1,
            'curp_solicitante' => 'AAAA000000MMNXXX00', 'nombre_solicitante' => 'ANA', 'sexo_solicitante' => 'M',
            'nacionalidad_solicitante' => 'Mexicana', 'email_solicitante' => 'ana@test.local',
            'fecha_nacimiento_solicitante' => '1995-01-01', 'edad_solicitante' => 30, 'telefono1_solicitante' => '4430000000',
            'traductor_solicitante' => 'No', 'lenguaje_solicitante' => null, 'discapacidad_solicitante' => 'No',
            'disc_solicitante' => null, 'tipo_vialidad' => 'Calle', 'calle_solicitante' => 'Madero', 'num_ext_solicitante' => '1',
            'num_int_solicitante' => null, 'codigo_postal_solicitante' => '58000', 'referencia_solicitante' => 'Ref',
            'colonia_solicitante' => 'Centro', 'calle2_solicitante' => null, 'calle3_solicitante' => null,
            'municipio_solicitante' => 16053, 'puesto' => 'Cajera', 'pago' => 100, 'periodo_pago' => 'Semanal',
            'fecha_ingreso' => '2025-01-01', 'fecha_salida' => '2026-11-01', 'jornada' => 'Diurna',
            'estado_solicitante' => 16, 'horas_semana' => 40, 'descripcionSolicitud' => 'Prueba',
        ];

        foreach ($citados as [$id, $nombre]) {
            $f['id_citado'][] = $id;
            $f['nombre_citado'][] = $nombre;
            $f['primer_apellido'][] = 'PEREZ';
            $f['segundo_apellido'][] = 'LOPEZ';
            $f['tipo_persona_citado'][] = 'Fisica';
            $f['curp_citado'][] = null;
            $f['rfc_citado'][] = 'XAXX010101000';
            $f['colonia_citado'][] = 'Centro';
            $f['cp_citado'][] = '58000';
            $f['n_ext_citado'][] = '10';
            $f['n_int_citado'][] = '';
            $f['calle_citado'][] = 'Hidalgo';
            $f['calle1_citado'][] = '';
            $f['calle2_citado'][] = '';
            $f['vialidad_citado'][] = 'Calle';
            $f['referencia_citado'][] = 'Editada por la pantalla';
            $f['municipio_citado'][] = 16053;
            $f['estado_citado'][] = 16;
            $f['notificacion'][] = 'Centro';
            $f['imagen_domicilio1'][] = 'Sin documento';
            $f['imagen_domicilio2'][] = 'Sin documento';
            $f['resulte_responsable'][] = 'No';
        }

        return $f;
    }

    /** @test */
    public function correccion_de_solicitud_no_deja_huerfanos(): void
    {
        $sol = $this->solicitud();
        $a = $this->citado($sol, 'JUAN');
        $b = $this->citado($sol, 'PEDRO');
        $c = $this->citado($sol, 'DUPLICADO');
        foreach ([$a, $b, $c] as $x) {
            $this->dependencias($x);
        }

        $this->marcarParaBorrar($sol, $c->id);
        $this->post(route('solicitante_edicion'), $this->formulario($sol, [
            [$a->id, 'JUAN'], [$b->id, 'PEDRO'], ['new_x1', 'NUEVO'],
        ]))->assertSessionHasNoErrors()->assertRedirect(route('mis_solicitudes'));

        $ids = $this->idsCitados($sol);
        $this->assertSame([$a->id, $b->id], array_slice($ids, 0, 2));
        $this->assertCount(3, $ids);
        $this->assertSame('Editada por la pantalla', $a->fresh()->referencia);
        $this->assertSame('Citatorio', $a->fresh()->tipo_notificacion);
        $this->assertSame(777, (int) $b->fresh()->id_abogado);
        $this->assertSame('Corrección de solicitud', CitadoBorrado::where('id_solicitud', $sol)->value('pantalla'));
        $this->assertSinHuerfanos([$sol], [$c->id]);
        $this->assertNull(session(CitadosBorrados::SESION_IDS));
    }

    /** @test */
    public function correccion_con_pagina_vieja_no_cambia_nada(): void
    {
        $sol = $this->solicitud();
        $a = $this->citado($sol, 'JUAN');
        $this->dependencias($a);

        $form = $this->formulario($sol, [[$a->id, 'JUAN CAMBIADO']]);
        unset($form['id_citado']);

        $this->post(route('solicitante_edicion'), $form)->assertSessionHasErrors('error');

        $this->assertSame([$a->id], $this->idsCitados($sol));
        $this->assertSame('JUAN', $a->fresh()->nombre);
        $this->assertSame('Pendiente', DB::table('seer_general')->where('id', $sol)->value('estatus'));
        $this->assertSinHuerfanos([$sol]);
    }

    /** @test */
    public function confirmar_solicitud_no_deja_huerfanos(): void
    {
        // La asignación de conciliador depende de la agenda real: aquí se fija.
        $conciliador = $this->usuario->id;
        $this->app->instance(SeerController::class, new class($conciliador) extends SeerController {
            public function __construct(private int $conciliadorPrueba) {}

            public function ObtenerAudiencia($delegacion, $notificion)
            {
                return ['2026-12-21', '09:00:00', null, $this->conciliadorPrueba];
            }
        });

        $sol = $this->solicitud();
        $a = $this->citado($sol, 'JUAN');
        $b = $this->citado($sol, 'DUPLICADO');
        $this->dependencias($a);
        $this->dependencias($b);
        // Capturado días antes de confirmar.
        SeerCitados::whereKey($a->id)->update(['created_at' => '2026-11-01 09:00:00']);

        $this->marcarParaBorrar($sol, $b->id);
        $this->post(route('confirmar_solicitud'), $this->formulario($sol, [
            [$a->id, 'JUAN'], ['new_x2', 'NUEVO'],
        ]))->assertSessionHasNoErrors()->assertRedirect(route('solicitudes_pendientes'));

        $audiencia = DB::table('audiencias')->where('id_solicitud', $sol)->value('id');
        $this->assertNotNull($audiencia, 'No se creó la audiencia');

        $citados = SeerCitados::where('id_solicitud', $sol)->orderBy('id')->get();
        $this->assertCount(2, $citados);
        $this->assertSame($a->id, $citados[0]->id, 'El citado existente cambió de id');
        $this->assertEquals($audiencia, $citados[0]->audiencia_id);
        $this->assertEquals($audiencia, $citados[1]->audiencia_id);
        $this->assertSame('Citatorio', $citados[0]->tipo_notificacion);
        // Como antes: created_at queda con la hora de confirmación (Notificaciones ordena por ella).
        $this->assertTrue($citados[0]->created_at->isToday(), 'created_at debe quedar con la hora de confirmación');
        $this->assertSame('Confirmar solicitud', CitadoBorrado::where('id_solicitud', $sol)->value('pantalla'));
        $this->assertSinHuerfanos([$sol], [$b->id]);
    }

    /** @test */
    public function confirmar_con_pagina_vieja_no_confirma_ni_duplica(): void
    {
        $this->app->instance(SeerController::class, new class($this->usuario->id) extends SeerController {
            public function __construct(private int $conciliadorPrueba) {}

            public function ObtenerAudiencia($delegacion, $notificion)
            {
                return ['2026-12-21', '09:00:00', null, $this->conciliadorPrueba];
            }
        });

        $sol = $this->solicitud();
        $a = $this->citado($sol, 'JUAN');
        $this->dependencias($a);

        $form = $this->formulario($sol, [[$a->id, 'JUAN']]);
        unset($form['id_citado']);
        $this->post(route('confirmar_solicitud'), $form)->assertSessionHasErrors();

        $this->assertSame([$a->id], $this->idsCitados($sol));
        $this->assertFalse(DB::table('audiencias')->where('id_solicitud', $sol)->exists());
        $this->assertSame('Pendiente', DB::table('seer_general')->where('id', $sol)->value('estatus'));
        $this->assertSinHuerfanos([$sol]);
    }

    // ------------------------------------------------------------------
    // Citados agregados durante la edición, con el id que pinta la pantalla
    // ------------------------------------------------------------------

    /** Agrega un citado (y el de "quien resulte responsable") como lo hace la ventana de la pantalla. */
    private function agregarEnEdicion(int $sol, string $nombre): void
    {
        $this->post(route('agregar_citado_edicion'), [
            'id' => $sol, 'tipo' => 'Fisica', 'nombre' => $nombre, 'primer_apellido' => 'PEREZ', 'segundo_apellido' => 'LOPEZ',
            'colonia' => 'Centro', 'cp' => '58000', 'exterior' => '10', 'calle' => 'Hidalgo', 'vialidad' => 'Calle',
            'referencia' => 'Esquina', 'municipio_citado' => 16053, 'estado_citado' => 16, 'notificacion' => 'Centro',
            'responsable' => 'Si',
        ])->assertSessionHasNoErrors();
    }

    /** Los valores de un campo oculto, tal como quedan en el HTML de la pantalla. */
    private function valoresEnPantalla(string $ruta, int $sol, string $campo): array
    {
        $html = $this->get(route($ruta, ['id' => $sol]))->assertOk()->getContent();
        preg_match_all('/name="'.preg_quote($campo, '/').'" value="([^"]*)"/', $html, $m);

        return $m[1];
    }

    /** @test */
    public function confirmar_con_citados_agregados_desde_la_pantalla(): void
    {
        $this->app->instance(SeerController::class, new class($this->usuario->id) extends SeerController {
            public function __construct(private int $conciliadorPrueba) {}

            public function ObtenerAudiencia($delegacion, $notificion)
            {
                return ['2026-12-21', '09:00:00', null, $this->conciliadorPrueba];
            }
        });

        $sol = $this->solicitud();
        $a = $this->citado($sol, 'JUAN');
        $this->agregarEnEdicion($sol, 'NUEVO');

        $ids = $this->valoresEnPantalla('solicitud_editar', $sol, 'id_citado[]');
        $this->assertCount(3, $ids);
        $this->assertSame((string) $a->id, $ids[0]);
        $this->assertStringStartsWith('new_', $ids[1]);
        $this->assertStringStartsWith('new_', $ids[2]);

        $this->post(route('confirmar_solicitud'), $this->formulario($sol, [
            [$ids[0], 'JUAN'], [$ids[1], 'NUEVO'], [$ids[2], 'QUIEN RESULTE RESPONSABLE'],
        ]))->assertSessionHasNoErrors()->assertRedirect(route('solicitudes_pendientes'));

        $this->assertCount(3, $this->idsCitados($sol));
        $this->assertContains($a->id, $this->idsCitados($sol));
    }

    /** @test */
    public function correccion_con_citados_agregados_desde_la_pantalla(): void
    {
        $sol = $this->solicitud();
        $a = $this->citado($sol, 'JUAN');
        $this->agregarEnEdicion($sol, 'NUEVO');

        $ids = $this->valoresEnPantalla('consulta_solicitante', $sol, 'id_citado[]');
        $this->assertCount(3, $ids);

        $this->post(route('solicitante_edicion'), $this->formulario($sol, [
            [$ids[0], 'JUAN'], [$ids[1], 'NUEVO'], [$ids[2], 'QUIEN RESULTE RESPONSABLE'],
        ]))->assertSessionHasNoErrors()->assertRedirect(route('mis_solicitudes'));

        $this->assertCount(3, $this->idsCitados($sol));
        $this->assertContains($a->id, $this->idsCitados($sol));
    }

    /** @test */
    public function se_puede_eliminar_un_citado_recien_agregado(): void
    {
        $sol = $this->solicitud();
        $a = $this->citado($sol, 'JUAN');
        $this->agregarEnEdicion($sol, 'NUEVO');

        $borrar = $this->valoresEnPantalla('solicitud_editar', $sol, 'borrar');
        $this->assertCount(3, $borrar);

        $this->delete(route('borrar_citado_edicion'), ['id' => $sol, 'borrar' => $borrar[1]])->assertSessionHasNoErrors();

        $this->assertCount(1, session(CitadosBorrados::SESION_NUEVOS));
        $this->assertSame([$a->id], $this->idsCitados($sol));
    }
}
