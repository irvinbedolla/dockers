@extends('layouts.app')
@section('title', 'Inventario · Consumibles')

{{--
    Administración → Inventario → Consumibles (sólo Super Usuario).
    Los datos se corrigen en la tabla mientras no tengan el check, igual que
    Dispositivos. La existencia NO se escribe: cambia con los botones
    + Entrada, − Salida y ± Ajuste, y cualquiera de ellos le quita el check.
    El botón de ubicación lo marca como no localizado (con su explicación):
    le quita el check y no se puede verificar hasta que se localice.
    Servidor: App\Http\Controllers\InventarioConsumiblesController.
--}}

@php
    $total = $consumibles->count();
    $niveles = $consumibles->map(fn ($c) => $c->nivel());
    $cuentas = [
        'todos'       => $total,
        'pendientes'  => $consumibles->where('verificado', false)->count(),
        'verificados' => $consumibles->where('verificado', true)->count(),
        'bajo'        => $niveles->filter(fn ($n) => $n === 'bajo')->count(),
        'agotado'     => $niveles->filter(fn ($n) => $n === 'agotado')->count(),
        'sermich'     => $consumibles->where('sermich', true)->count(),
        'sin_sermich' => $consumibles->where('sermich', false)->count(),
        'no_localizados' => $consumibles->where('no_localizado', true)->count(),
    ];
    $filtros = [
        'todos'       => 'Todos',
        'pendientes'  => 'Pendientes',
        'verificados' => 'Verificados',
        'bajo'        => 'Por agotarse',
        'agotado'     => 'Agotados',
        'sermich'     => 'En SERMICH',
        'sin_sermich' => 'Sin SERMICH',
        'no_localizados' => 'No localizados',
    ];
    $textoNivel = ['bajo' => 'Por agotarse', 'agotado' => 'Agotado'];
    $delegaciones = App\Models\InventarioDispositivo::DELEGACIONES;
    $departamentos = App\Models\InventarioDispositivo::DEPARTAMENTOS;
@endphp

@section('page_css')
    @include('administracion.inventario._estilos')
@endsection

@section('content')
    <section class="section tn">
        <div class="section-header d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div>
                <a href="{{ route('configuracion') }}" class="text-decoration-none small" style="color: var(--tn-verde-claro);">
                    <i class="bi bi-arrow-left"></i> Administración
                </a>
                <h3 class="page__heading mb-0">Inventario</h3>
            </div>
            <div class="d-flex flex-wrap gap-2">
                <button type="button" class="btn btn-light js-historial" data-titulo="Historial de consumibles">
                    <i class="bi bi-clock-history"></i> Historial
                </button>
                <button type="button" class="btn btn-light" data-bs-toggle="modal" data-bs-target="#inv-modal-exportar"
                        title="PDF para firma o Excel, con las tablas que elijas">
                    <i class="bi bi-download"></i> Exportar datos
                </button>
                <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#inv-modal-nuevo">
                    <i class="bi bi-plus-lg"></i> Nuevo consumible
                </button>
            </div>
        </div>

        @include('administracion.inventario._pestanas')

        <div class="section-body mt-3">
            <div class="tn-tarjeta inv-barra">
                <div class="inv-progreso">
                    <div class="inv-progreso-texto">
                        <strong id="inv-verificados">{{ $cuentas['verificados'] }}</strong> de <strong id="inv-total">{{ $total }}</strong> verificados
                    </div>
                    <div class="progress" role="progressbar" aria-label="Avance de la verificación"
                         aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $total ? round($cuentas['verificados'] * 100 / $total) : 0 }}">
                        <div class="progress-bar" id="inv-barra" style="width: {{ $total ? $cuentas['verificados'] * 100 / $total : 0 }}%"></div>
                    </div>
                </div>
                <div class="inv-filtros" role="group" aria-label="Filtrar">
                    @foreach ($filtros as $clave => $texto)
                        <button type="button" class="inv-filtro {{ $clave === 'todos' ? 'is-activo' : '' }}" data-filtro="{{ $clave }}" aria-pressed="{{ $clave === 'todos' ? 'true' : 'false' }}">
                            {{ $texto }}<span class="inv-cuenta" data-cuenta="{{ $clave }}">{{ $cuentas[$clave] }}</span>
                        </button>
                    @endforeach
                </div>
                <input type="search" class="form-control inv-buscar" id="inv-buscar" placeholder="Buscar consumible, marca, persona…" aria-label="Buscar consumibles">
            </div>

            <div class="tn-tarjeta inv-tabla-caja">
                <div class="inv-scroll">
                    <table class="table inv-tabla" id="inv-tabla" style="min-width: 1970px;">
                        <thead>
                            <tr>
                                <th class="inv-col-check" title="Verificado"><i class="bi bi-check2-square"></i></th>
                                <th>#</th>
                                <th class="inv-col-sermich" title="Se encontró en la documentación del SERMICH">SERMICH</th>
                                <th>Descripción</th>
                                <th>Marca</th>
                                <th>Modelo</th>
                                <th>Existencia</th>
                                <th>Unidad</th>
                                <th title="Por debajo de este número se marca «Por agotarse»">Mínimo</th>
                                <th>Ubicación física</th>
                                <th>Delegación</th>
                                <th>Departamento</th>
                                <th>Persona a cargo</th>
                                <th>Puesto</th>
                                <th>Observaciones</th>
                                <th class="text-end">Acciones</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($consumibles as $c)
                                @php $bloqueado = $c->verificado; $fila = $c->paraTabla(); $nivel = $fila['nivel']; @endphp
                                <tr class="inv-fila {{ $bloqueado ? 'is-verificado' : '' }} {{ $nivel !== 'ok' ? 'is-'.$nivel : '' }}"
                                    id="inv-{{ $c->id }}"
                                    data-orig="{{ json_encode($fila) }}"
                                    data-url-actualizar="{{ route('inventario.consumibles.actualizar', $c->id) }}"
                                    data-url-verificar="{{ route('inventario.consumibles.verificar', $c->id) }}"
                                    data-url-sermich="{{ route('inventario.consumibles.sermich', $c->id) }}"
                                    data-url-localizacion="{{ route('inventario.consumibles.localizacion', $c->id) }}"
                                    data-url-movimiento="{{ route('inventario.consumibles.movimiento', $c->id) }}">
                                    <td class="inv-col-check">
                                        <input type="checkbox" class="form-check-input js-verificar" @checked($bloqueado)
                                               aria-label="Verificado: {{ $c->descripcion }} {{ $c->marca }}"
                                               title="{{ $bloqueado ? $fila['verificado_texto'] : 'Marcar como verificado (conté y la existencia es correcta)' }}">
                                    </td>
                                    <td class="inv-col-num">{{ $c->id }}</td>
                                    <td class="inv-col-sermich">
                                        <input type="checkbox" class="form-check-input js-sermich" @checked($c->sermich)
                                               aria-label="En documentación del SERMICH: {{ $c->descripcion }} {{ $c->marca }}"
                                               title="{{ $c->sermich ? 'Se encontró en la documentación del SERMICH · clic para quitar la marca' : 'Marcar: se encontró en la documentación del SERMICH' }}">
                                    </td>
                                    <td>
                                        <input type="text" class="form-control inv-in inv-w-m" data-campo="descripcion" value="{{ $c->descripcion }}" list="inv-descripciones" maxlength="120" @disabled($bloqueado) aria-label="Descripción" placeholder="¿Qué es?">
                                        <span class="inv-etiqueta inv-etiqueta--no-localizado js-etiqueta" hidden>No localizado</span>
                                    </td>
                                    <td><input type="text" class="form-control inv-in inv-w-s" data-campo="marca" value="{{ $c->marca }}" maxlength="80" @disabled($bloqueado) aria-label="Marca"></td>
                                    <td><input type="text" class="form-control inv-in inv-w-s" data-campo="modelo" value="{{ $c->modelo }}" maxlength="120" @disabled($bloqueado) aria-label="Modelo"></td>
                                    <td>
                                        <span class="inv-existencia js-existencia"><strong>{{ $c->cantidad }}</strong> <small>{{ $c->unidad }}</small></span>
                                        <br><span class="inv-nivel inv-nivel--{{ $nivel }} js-nivel" @if ($nivel === 'ok') hidden @endif>{{ $textoNivel[$nivel] ?? '' }}</span>
                                    </td>
                                    <td><input type="text" class="form-control inv-in inv-w-s" data-campo="unidad" value="{{ $c->unidad }}" list="inv-unidades" maxlength="40" @disabled($bloqueado) aria-label="Unidad"></td>
                                    <td><input type="number" class="form-control inv-in inv-w-xs" data-campo="minimo" value="{{ $c->minimo }}" min="0" step="1" @disabled($bloqueado) aria-label="Mínimo" placeholder="—"></td>
                                    <td><input type="text" class="form-control inv-in inv-w-m" data-campo="ubicacion" value="{{ $c->ubicacion }}" list="inv-ubicaciones" maxlength="150" @disabled($bloqueado) aria-label="Ubicación física"></td>
                                    <td>
                                        <select class="form-select inv-in inv-w-sel" data-campo="delegacion" @disabled($bloqueado) aria-label="Delegación">
                                            <option value="">Elegir…</option>
                                            @foreach ($delegaciones as $delegacion)
                                                <option value="{{ $delegacion }}" @selected($c->delegacion === $delegacion)>{{ $delegacion }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <select class="form-select inv-in inv-w-sel" data-campo="departamento" @disabled($bloqueado) aria-label="Departamento">
                                            <option value="">Elegir…</option>
                                            @foreach ($departamentos as $departamento)
                                                <option value="{{ $departamento }}" @selected($c->departamento === $departamento)>{{ $departamento }}</option>
                                            @endforeach
                                        </select>
                                    </td>
                                    <td>
                                        <input type="text" class="form-control inv-in inv-w-l js-resguardante" data-campo="responsable_nombre" value="{{ $c->responsable_nombre }}" data-lista="inv-usuarios"
                                               maxlength="191" @disabled($bloqueado) aria-label="Persona a cargo" placeholder="Escribe el nombre">
                                        <input type="hidden" class="inv-in" data-campo="responsable_id" value="{{ $c->responsable_id }}">
                                    </td>
                                    <td><input type="text" class="form-control inv-in inv-w-m" data-campo="responsable_puesto" value="{{ $c->responsable_puesto }}" maxlength="150" @disabled($bloqueado) aria-label="Puesto de la persona a cargo"></td>
                                    <td><textarea class="form-control inv-in inv-w-l" data-campo="observaciones" rows="1" maxlength="2000" @disabled($bloqueado) aria-label="Observaciones">{{ $c->observaciones }}</textarea></td>
                                    <td class="inv-acciones">
                                        <span class="inv-guardar-grupo">
                                            <button type="button" class="btn btn-sm btn-success js-guardar" title="Guardar cambios (Enter)"><i class="bi bi-check-lg"></i></button>
                                            <button type="button" class="btn btn-sm btn-light js-descartar" title="Descartar cambios (Esc)"><i class="bi bi-arrow-counterclockwise"></i></button>
                                        </span>
                                        <button type="button" class="btn btn-sm btn-outline-success inv-btn-mov js-mov" data-mov="entrada" title="Entrada: llegó material">+</button>
                                        <button type="button" class="btn btn-sm btn-outline-danger inv-btn-mov js-mov" data-mov="salida" title="Salida: se entregó o se usó">−</button>
                                        <button type="button" class="btn btn-sm btn-outline-secondary inv-btn-mov js-mov" data-mov="ajuste" title="Ajuste: se contó y hay otra cantidad">±</button>
                                        <button type="button" class="btn btn-sm btn-light inv-btn-localizacion js-localizacion"><i class="bi bi-geo-alt"></i></button>
                                        <button type="button" class="btn btn-sm btn-light js-historial" title="Historial de este consumible"
                                                data-consumible="{{ $c->id }}" data-titulo="Historial · {{ $c->descripcion }} {{ $c->marca }}">
                                            <i class="bi bi-clock-history"></i>
                                        </button>
                                        <span class="inv-meta inv-meta--situacion js-nota-situacion" hidden></span>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="16" class="inv-vacio">Aún no hay consumibles. Agrega el primero con «Nuevo consumible».</td></tr>
                            @endforelse
                            <tr id="inv-sin-resultados" hidden><td colspan="16" class="inv-vacio">Ningún consumible coincide con el filtro.</td></tr>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        <datalist id="inv-usuarios">
            @foreach ($usuarios as $u)
                <option value="{{ mb_strtoupper($u->name) }}" data-id="{{ $u->id }}">{{ $u->delegacion }}</option>
            @endforeach
        </datalist>
        <datalist id="inv-descripciones">
            @foreach ($descripciones as $descripcion)
                <option value="{{ $descripcion }}"></option>
            @endforeach
        </datalist>
        <datalist id="inv-unidades">
            @foreach ($unidades as $unidad)
                <option value="{{ $unidad }}"></option>
            @endforeach
        </datalist>
        <datalist id="inv-ubicaciones">
            @foreach ($ubicaciones as $ubicacion)
                <option value="{{ $ubicacion }}"></option>
            @endforeach
        </datalist>
    </section>

    {{-- Nuevo consumible --}}
    <div class="modal fade" data-bs-backdrop="static" data-bs-keyboard="false" id="inv-modal-nuevo" tabindex="-1" aria-labelledby="inv-nuevo-titulo" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <form class="modal-content" id="inv-form-nuevo" action="{{ route('inventario.consumibles.guardar') }}" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="inv-nuevo-titulo">Nuevo consumible</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label" for="n-descripcion">Descripción * <span class="text-muted fw-normal">(qué es: pilas, tóner, hojas…)</span></label>
                            <input type="text" class="form-control" id="n-descripcion" name="descripcion" list="inv-descripciones" maxlength="120" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="n-marca">Marca</label>
                            <input type="text" class="form-control" id="n-marca" name="marca" maxlength="80">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="n-modelo">Modelo</label>
                            <input type="text" class="form-control" id="n-modelo" name="modelo" maxlength="120" placeholder="Opcional · p. ej. AA, 85A">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="n-cantidad">Cantidad actual *</label>
                            <input type="number" class="form-control" id="n-cantidad" name="cantidad" min="0" step="1" value="0" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="n-unidad">Unidad *</label>
                            <input type="text" class="form-control" id="n-unidad" name="unidad" list="inv-unidades" maxlength="40" value="PIEZAS" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label" for="n-minimo">Mínimo</label>
                            <input type="number" class="form-control" id="n-minimo" name="minimo" min="0" step="1" placeholder="Sin alerta">
                            <div class="form-text">Si quedan menos, se marca «Por agotarse».</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="n-ubicacion">Ubicación física *</label>
                            <input type="text" class="form-control" id="n-ubicacion" name="ubicacion" list="inv-ubicaciones" maxlength="150" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="n-delegacion">Delegación *</label>
                            <select class="form-select" id="n-delegacion" name="delegacion" required>
                                <option value="">Elegir…</option>
                                @foreach ($delegaciones as $delegacion)
                                    <option value="{{ $delegacion }}">{{ $delegacion }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label" for="n-departamento">Departamento *</label>
                            <select class="form-select" id="n-departamento" name="departamento" required>
                                <option value="">Elegir…</option>
                                @foreach ($departamentos as $departamento)
                                    <option value="{{ $departamento }}">{{ $departamento }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-7">
                            <label class="form-label" for="n-responsable">Persona a cargo</label>
                            <input type="text" class="form-control js-resguardante" id="n-responsable" name="responsable_nombre" data-lista="inv-usuarios" maxlength="191" placeholder="Escribe el nombre">
                            <input type="hidden" name="responsable_id">
                        </div>
                        <div class="col-md-5">
                            <label class="form-label" for="n-puesto">Puesto de la persona a cargo</label>
                            <input type="text" class="form-control" id="n-puesto" name="responsable_puesto" maxlength="150">
                        </div>
                        <div class="col-12">
                            <label class="form-label" for="n-observaciones">Observaciones</label>
                            <textarea class="form-control" id="n-observaciones" name="observaciones" rows="2" maxlength="2000"></textarea>
                        </div>
                    </div>
                    <div class="alert alert-danger mt-3 mb-0" id="inv-nuevo-error" hidden></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary">Agregar</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Entrada / salida / ajuste --}}
    <div class="modal fade" data-bs-backdrop="static" data-bs-keyboard="false" id="inv-modal-mov" tabindex="-1" aria-labelledby="inv-mov-titulo" aria-hidden="true">
        <div class="modal-dialog">
            <form class="modal-content" id="inv-form-mov" novalidate>
                <div class="modal-header">
                    <h5 class="modal-title" id="inv-mov-titulo">Movimiento</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-1 fw-semibold" id="inv-mov-consumible"></p>
                    <p class="small text-muted mb-3">Existencia actual: <strong id="inv-mov-actual"></strong></p>
                    <div class="mb-3">
                        <label class="form-label" for="inv-mov-cantidad" id="inv-mov-etiqueta">Cantidad</label>
                        <input type="number" class="form-control" id="inv-mov-cantidad" min="0" step="1" required>
                    </div>
                    <div class="mb-3" id="inv-mov-entregado-caja">
                        <label class="form-label" for="inv-mov-entregado">Entregado a <span class="text-muted fw-normal">(opcional)</span></label>
                        <input type="text" class="form-control" id="inv-mov-entregado" maxlength="191" placeholder="Persona o área">
                    </div>
                    <div class="mb-2">
                        <label class="form-label" for="inv-mov-nota" id="inv-mov-nota-etiqueta">Nota</label>
                        <textarea class="form-control" id="inv-mov-nota" rows="2" maxlength="1000"></textarea>
                    </div>
                    <p class="inv-quedan mb-0" id="inv-mov-quedan-caja" hidden>Quedarán: <strong id="inv-mov-quedan"></strong></p>
                    <p class="small mb-0 mt-2 text-warning-emphasis" id="inv-mov-aviso-check" hidden>
                        <i class="bi bi-info-circle"></i> Está verificado: al registrar el movimiento se le quita el check.
                    </p>
                    <div class="alert alert-danger mt-3 mb-0" id="inv-mov-error" hidden></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn btn-primary" id="inv-mov-enviar">Registrar</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Quitar el check --}}
    <div class="modal fade" data-bs-backdrop="static" data-bs-keyboard="false" id="inv-modal-desverificar" tabindex="-1" aria-labelledby="inv-desverificar-titulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="inv-desverificar-titulo">¿Quitar la verificación?</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="mb-1" id="inv-desverificar-equipo"></p>
                    <p class="small text-muted mb-0" id="inv-desverificar-quien"></p>
                    <p class="small mb-0 mt-2">El renglón volverá a ser editable y el cambio quedará en el historial.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-danger" id="inv-desverificar-si">Quitar check</button>
                </div>
            </div>
        </div>
    </div>

    {{-- No localizado / localizado --}}
    <div class="modal fade" data-bs-backdrop="static" data-bs-keyboard="false" id="inv-modal-localizacion" tabindex="-1" aria-labelledby="inv-localizacion-titulo" aria-hidden="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="inv-localizacion-titulo"><i class="bi bi-geo-alt-fill" style="color:#A3162E"></i> <span>No localizado</span></h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-muted mb-2" id="inv-localizacion-consumible"></p>
                    <p class="small mb-2" id="inv-localizacion-aviso">Se le quitará el check y saldrá en «Consumibles no localizados» al exportar, hasta que se marque como localizado.</p>
                    <p class="small text-muted mb-2" id="inv-localizacion-quien" hidden></p>
                    <label class="form-label" for="inv-localizacion-motivo">¿Por qué no se localizó? *</label>
                    <textarea class="form-control" id="inv-localizacion-motivo" rows="4" maxlength="2000"
                              placeholder="Dónde se buscó, desde cuándo falta, a quién se le preguntó…"></textarea>
                    <div class="invalid-feedback">Explica por qué no se localizó.</div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-success me-auto" id="inv-localizacion-quitar" hidden><i class="bi bi-geo-alt"></i> Ya se localizó</button>
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                    <button type="button" class="btn btn-danger" id="inv-localizacion-guardar">Marcar no localizado</button>
                </div>
            </div>
        </div>
    </div>

    {{-- Historial --}}
    <div class="modal fade" data-bs-backdrop="static" data-bs-keyboard="false" id="inv-modal-historial" tabindex="-1" aria-labelledby="inv-historial-titulo" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="inv-historial-titulo">Historial</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body" id="inv-historial-cuerpo"></div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cerrar</button>
                </div>
            </div>
        </div>
    </div>

    @include('administracion.inventario._exportar', ['actual' => 'consumibles'])

    <div class="inv-avisos" id="inv-avisos" aria-live="polite"></div>
@endsection

@section('scripts')
    <script>
    (function () {
        'use strict';

        var CAMPOS = ['descripcion', 'marca', 'modelo', 'unidad', 'minimo', 'ubicacion', 'delegacion', 'departamento',
            'responsable_id', 'responsable_nombre', 'responsable_puesto', 'observaciones'];
        var NIVELES = { bajo: 'Por agotarse', agotado: 'Agotado' };
        var URL_HISTORIAL = @json(route('inventario.consumibles.historial'));
        var PUESTOS = @json($puestos);
        var TOKEN = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
        var tabla = document.getElementById('inv-tabla');
        var formNuevo = document.getElementById('inv-form-nuevo');
        var formMov = document.getElementById('inv-form-mov');
        var filtroActual = 'todos';

        // Nombre → id y delegación de los usuarios del datalist.
        var USUARIOS = {}, DELEGACION_USUARIO = {};
        document.querySelectorAll('#inv-usuarios option').forEach(function (o) {
            if (!(o.value in USUARIOS)) { USUARIOS[o.value] = o.dataset.id; DELEGACION_USUARIO[o.value] = o.textContent.trim(); }
        });

        /* ---------- utilidades ---------- */

        /* Todo lo que se escribe pasa a mayúsculas al momento, sin mover el cursor. El servidor lo repite al guardar. */
        function aMayusculas(e) {
            var t = e.target;
            if (!t.matches('input[type="text"], textarea')) return;
            var mayus = t.value.toUpperCase();
            if (t.value === mayus) return;
            var ini = t.selectionStart, fin = t.selectionEnd;
            t.value = mayus;
            try { t.setSelectionRange(ini, fin); } catch (_) {}
        }
        [tabla, formNuevo, formMov, document.getElementById('inv-modal-localizacion')].forEach(function (x) { x.addEventListener('input', aMayusculas, true); });

        function pedir(url, metodo, cuerpo) {
            return fetch(url, {
                method: metodo,
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': TOKEN
                },
                body: cuerpo ? JSON.stringify(cuerpo) : undefined
            }).then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (j) {
                    if (!r.ok) {
                        var errores = j.errors || {};
                        var primero = Object.keys(errores).length ? errores[Object.keys(errores)[0]][0] : null;
                        var e = new Error(primero || j.message || 'No se pudo guardar; intenta de nuevo.');
                        e.errores = errores;
                        throw e;
                    }
                    return j;
                });
            });
        }

        function avisar(texto, error) {
            var div = document.createElement('div');
            div.className = 'inv-aviso' + (error ? ' inv-aviso--error' : '');
            div.setAttribute('role', error ? 'alert' : 'status');
            div.textContent = texto;
            document.getElementById('inv-avisos').appendChild(div);
            setTimeout(function () { div.remove(); }, error ? 6000 : 3500);
        }

        function texto(v) { return v === null || v === undefined ? '' : String(v); }
        function campo(tr, nombre) { return tr.querySelector('[data-campo="' + nombre + '"]'); }
        function orig(tr) { return JSON.parse(tr.dataset.orig); }
        function nombre(o) { return [o.descripcion, o.marca, o.modelo].map(texto).join(' ').replace(/\s+/g, ' ').trim(); }

        function el(etiqueta, clase, contenido) {
            var n = document.createElement(etiqueta);
            if (clase) n.className = clase;
            if (contenido !== undefined) n.textContent = contenido;
            return n;
        }

        function valores(tr) {
            var datos = {};
            CAMPOS.forEach(function (c) { datos[c] = campo(tr, c).value.trim(); });
            return datos;
        }

        /* Persona a cargo: si el nombre coincide con un usuario se guarda su id y se proponen su último puesto y su delegación. */
        function enlazarResponsable(nombreInput, idInput, puestoInput, delegacionSelect) {
            var nombreUsuario = nombreInput.value.trim().toUpperCase();
            var id = USUARIOS[nombreUsuario] || '';
            idInput.value = id;
            if (id && puestoInput && !puestoInput.value.trim() && PUESTOS[id]) {
                puestoInput.value = PUESTOS[id];
                puestoInput.dispatchEvent(new Event('input', { bubbles: true }));
            }
            var delegacion = DELEGACION_USUARIO[nombreUsuario];
            if (delegacion && delegacionSelect && !delegacionSelect.disabled && !delegacionSelect.value
                && delegacionSelect.querySelector('option[value="' + delegacion + '"]')) {
                delegacionSelect.value = delegacion;
            }
        }

        /* Las listas de nombres se sugieren hasta llevar 3 letras: sin eso despliegan todos los usuarios al entrar al campo. */
        document.addEventListener('input', function (e) {
            var t = e.target;
            if (!t.dataset || !t.dataset.lista) return;
            if (t.value.trim().length >= 3) { t.setAttribute('list', t.dataset.lista); } else { t.removeAttribute('list'); }
        }, true);

        /* ---------- renglones ---------- */

        function revisarSucio(tr) {
            var o = orig(tr);
            var sucio = false;
            CAMPOS.forEach(function (c) {
                var e = campo(tr, c);
                var cambiado = e.value.trim() !== texto(o[c]).trim();
                if (e.type !== 'hidden') e.classList.toggle('is-cambiado', cambiado);
                if (cambiado) sucio = true;
            });
            tr.classList.toggle('is-sucio', sucio);
            return sucio;
        }

        function limpiarErrores(tr) {
            tr.querySelectorAll('.is-invalid').forEach(function (e) { e.classList.remove('is-invalid'); e.removeAttribute('title'); });
        }

        function marcarErrores(tr, errores) {
            Object.keys(errores || {}).forEach(function (c) {
                var e = campo(tr, c);
                if (!e) return;
                e.classList.add('is-invalid');
                e.title = errores[c][0];
            });
            var primero = tr.querySelector('.is-invalid');
            if (primero) primero.focus();
        }

        /* Deja el renglón como lo dice el servidor. */
        function pintarFila(tr, d) {
            tr.dataset.orig = JSON.stringify(d);
            CAMPOS.forEach(function (c) {
                var e = campo(tr, c);
                e.value = texto(d[c]);
                e.disabled = d.verificado && e.type !== 'hidden';
                e.classList.remove('is-cambiado');
            });

            var ex = tr.querySelector('.js-existencia');
            ex.querySelector('strong').textContent = d.cantidad;
            ex.querySelector('small').textContent = d.unidad;
            var nivel = tr.querySelector('.js-nivel');
            nivel.className = 'inv-nivel inv-nivel--' + d.nivel + ' js-nivel';
            nivel.textContent = NIVELES[d.nivel] || '';
            nivel.hidden = d.nivel === 'ok';
            tr.classList.toggle('is-bajo', d.nivel === 'bajo');
            tr.classList.toggle('is-agotado', d.nivel === 'agotado');

            tr.classList.toggle('is-verificado', !!d.verificado);
            tr.classList.remove('is-sucio');
            pintarSermich(tr, d);
            pintarLocalizacion(tr, d);

            tr.querySelector('.js-historial').dataset.titulo = 'Historial · ' + nombre(d);

            limpiarErrores(tr);
            contar();
            filtrar();
        }

        /* Marca del SERMICH: se puede cambiar aunque esté verificado (no toca los datos ni la existencia). */
        function pintarSermich(tr, d) {
            var marca = tr.querySelector('.js-sermich');
            marca.checked = !!d.sermich;
            marca.title = d.sermich ? 'Se encontró en la documentación del SERMICH · clic para quitar la marca'
                : 'Marcar: se encontró en la documentación del SERMICH';
        }

        /* Check, botón, etiqueta y explicación según esté o no localizado: no localizado no se puede verificar. */
        function pintarLocalizacion(tr, d) {
            var check = tr.querySelector('.js-verificar');
            check.checked = !!d.verificado;
            check.disabled = !!d.no_localizado && !d.verificado;
            check.title = d.verificado ? d.verificado_texto
                : d.no_localizado ? 'No localizado: márcalo como localizado para poder verificarlo'
                : 'Marcar como verificado (conté y la existencia es correcta)';

            tr.classList.toggle('is-no-localizado', !!d.no_localizado);
            var loc = tr.querySelector('.js-localizacion');
            loc.classList.toggle('is-activa', !!d.no_localizado);
            loc.title = d.no_localizado ? 'No localizado · ¿ya apareció?' : 'Marcar como no localizado';
            loc.querySelector('i').className = 'bi ' + (d.no_localizado ? 'bi-geo-alt-fill' : 'bi-geo-alt');

            var situacion = tr.querySelector('.js-nota-situacion');
            situacion.textContent = d.no_localizado ? d.no_localizado_motivo : '';
            situacion.title = d.no_localizado_texto || '';
            tr.querySelector('.js-etiqueta').hidden = situacion.hidden = !d.no_localizado;
        }

        /* Toma lo que dice el servidor sin tocar lo escrito en el renglón (puede haber cambios sin guardar). */
        function actualizarOrig(tr, d) {
            tr.dataset.orig = JSON.stringify(d);
            revisarSucio(tr);
            contar();
            filtrar();
        }

        function guardarFila(tr) {
            if (!revisarSucio(tr)) return Promise.resolve();
            limpiarErrores(tr);
            tr.classList.add('is-guardando');
            return pedir(tr.dataset.urlActualizar, 'PUT', valores(tr))
                .then(function (j) { pintarFila(tr, j.consumible); avisar(j.message); })
                .catch(function (e) { marcarErrores(tr, e.errores); avisar(e.message, true); e.avisado = true; throw e; })
                .finally(function () { tr.classList.remove('is-guardando'); });
        }

        function descartarFila(tr) { pintarFila(tr, orig(tr)); }

        /* ---------- conteos y filtros ---------- */

        function filas() { return Array.prototype.slice.call(tabla.querySelectorAll('tr.inv-fila')); }

        function contar() {
            var datos = filas().map(orig);
            var c = {
                todos: datos.length,
                pendientes: datos.filter(function (o) { return !o.verificado; }).length,
                verificados: datos.filter(function (o) { return o.verificado; }).length,
                bajo: datos.filter(function (o) { return o.nivel === 'bajo'; }).length,
                agotado: datos.filter(function (o) { return o.nivel === 'agotado'; }).length,
                sermich: datos.filter(function (o) { return o.sermich; }).length,
                sin_sermich: datos.filter(function (o) { return !o.sermich; }).length,
                no_localizados: datos.filter(function (o) { return o.no_localizado; }).length
            };
            Object.keys(c).forEach(function (k) {
                var e = document.querySelector('[data-cuenta="' + k + '"]');
                if (e) e.textContent = c[k];
            });
            document.getElementById('inv-verificados').textContent = c.verificados;
            document.getElementById('inv-total').textContent = c.todos;
            var pct = c.todos ? Math.round(c.verificados * 100 / c.todos) : 0;
            document.getElementById('inv-barra').style.width = pct + '%';
            document.getElementById('inv-barra').parentNode.setAttribute('aria-valuenow', pct);
        }

        function filtrar() {
            var q = document.getElementById('inv-buscar').value.trim().toLowerCase();
            var visibles = 0;
            filas().forEach(function (tr) {
                var ok = tr.classList.contains('is-sucio'); // con cambios sin guardar nunca se esconde
                if (!ok) {
                    var o = orig(tr);
                    ok = filtroActual === 'todos'
                        || (filtroActual === 'pendientes' && !o.verificado)
                        || (filtroActual === 'verificados' && o.verificado)
                        || (filtroActual === 'bajo' && o.nivel === 'bajo')
                        || (filtroActual === 'agotado' && o.nivel === 'agotado')
                        || (filtroActual === 'sermich' && o.sermich)
                        || (filtroActual === 'sin_sermich' && !o.sermich)
                        || (filtroActual === 'no_localizados' && o.no_localizado);
                    if (ok && q) {
                        var hay = [o.id, o.descripcion, o.marca, o.modelo, o.unidad, o.ubicacion, o.delegacion, o.departamento, o.responsable_nombre,
                            o.responsable_puesto, o.observaciones, o.no_localizado_motivo].map(texto).join(' ').toLowerCase();
                        ok = hay.indexOf(q) !== -1;
                    }
                }
                tr.hidden = !ok;
                if (ok) visibles++;
            });
            document.getElementById('inv-sin-resultados').hidden = visibles > 0 || filas().length === 0;
        }

        document.querySelectorAll('.inv-filtro').forEach(function (b) {
            b.addEventListener('click', function () {
                filtroActual = b.dataset.filtro;
                document.querySelectorAll('.inv-filtro').forEach(function (x) {
                    x.classList.toggle('is-activo', x === b);
                    x.setAttribute('aria-pressed', x === b ? 'true' : 'false');
                });
                filtrar();
            });
        });
        document.getElementById('inv-buscar').addEventListener('input', filtrar);

        /* ---------- edición en la tabla ---------- */

        tabla.addEventListener('input', function (e) {
            var tr = e.target.closest('tr.inv-fila');
            if (!tr || !e.target.classList.contains('inv-in')) return;
            if (e.target.classList.contains('js-resguardante')) {
                enlazarResponsable(e.target, campo(tr, 'responsable_id'), campo(tr, 'responsable_puesto'), campo(tr, 'delegacion'));
            }
            e.target.classList.remove('is-invalid');
            revisarSucio(tr);
        });

        tabla.addEventListener('change', function (e) {
            var tr = e.target.closest('tr.inv-fila');
            if (tr && e.target.classList.contains('js-sermich')) {
                var marca = e.target;
                var quiere = marca.checked;
                marca.disabled = true;
                pedir(tr.dataset.urlSermich, 'PATCH', { sermich: quiere })
                    .then(function (j) { actualizarOrig(tr, j.consumible); pintarSermich(tr, j.consumible); avisar(j.message); })
                    .catch(function (err) { marca.checked = !quiere; avisar(err.message, true); })
                    .finally(function () { marca.disabled = false; });
                return;
            }
            if (!tr || !e.target.classList.contains('js-verificar')) return;
            var check = e.target;
            if (check.checked) {
                // El check dice "conté y así está": primero se guarda lo pendiente.
                check.checked = false;
                guardarFila(tr)
                    .then(function () {
                        tr.classList.add('is-guardando');
                        return pedir(tr.dataset.urlVerificar, 'PATCH', { verificado: true });
                    })
                    .then(function (j) { pintarFila(tr, j.consumible); avisar(j.message); })
                    .catch(function (err) { if (!err.avisado) avisar(err.message, true); })
                    .finally(function () { tr.classList.remove('is-guardando'); });
            } else {
                check.checked = true;
                abrirDesverificar(tr);
            }
        });

        tabla.addEventListener('keydown', function (e) {
            var tr = e.target.closest('tr.inv-fila');
            if (!tr || !e.target.classList.contains('inv-in')) return;
            if (e.key === 'Enter' && e.target.tagName === 'INPUT') { e.preventDefault(); guardarFila(tr).catch(function () {}); }
            if (e.key === 'Escape') { e.preventDefault(); descartarFila(tr); }
        });

        tabla.addEventListener('click', function (e) {
            var tr = e.target.closest('tr.inv-fila');
            if (!tr) return;
            if (e.target.closest('.js-guardar')) guardarFila(tr).catch(function () {});
            if (e.target.closest('.js-descartar')) descartarFila(tr);
            var mov = e.target.closest('.js-mov');
            if (mov) abrirMovimiento(tr, mov.dataset.mov);
            if (e.target.closest('.js-localizacion')) abrirLocalizacion(tr);
        });

        window.addEventListener('beforeunload', function (e) {
            if (tabla.querySelector('tr.is-sucio')) { e.preventDefault(); e.returnValue = ''; }
        });

        /* ---------- entrada / salida / ajuste ---------- */

        var modalMov = new bootstrap.Modal(document.getElementById('inv-modal-mov'));
        var filaMov = null, tipoMov = null;
        var TIPOS = {
            entrada: { titulo: '+ Entrada', etiqueta: 'Cantidad que entra *', nota: 'Nota (opcional) · p. ej. compra, factura', boton: 'btn-success' },
            salida:  { titulo: '− Salida', etiqueta: 'Cantidad que sale *', nota: 'Nota (opcional)', boton: 'btn-danger' },
            ajuste:  { titulo: '± Ajuste por conteo', etiqueta: 'Existencia contada *', nota: 'Motivo del ajuste *', boton: 'btn-secondary' }
        };
        var movCantidad = document.getElementById('inv-mov-cantidad');
        var movError = document.getElementById('inv-mov-error');

        function abrirMovimiento(tr, tipo) {
            filaMov = tr; tipoMov = tipo;
            var o = orig(tr), t = TIPOS[tipo];
            document.getElementById('inv-mov-titulo').textContent = t.titulo;
            document.getElementById('inv-mov-consumible').textContent = nombre(o);
            document.getElementById('inv-mov-actual').textContent = o.cantidad + ' ' + o.unidad;
            document.getElementById('inv-mov-etiqueta').textContent = t.etiqueta;
            document.getElementById('inv-mov-nota-etiqueta').textContent = t.nota;
            document.getElementById('inv-mov-entregado-caja').hidden = tipo !== 'salida';
            document.getElementById('inv-mov-aviso-check').hidden = !o.verificado;
            var enviar = document.getElementById('inv-mov-enviar');
            enviar.className = 'btn ' + t.boton;
            movCantidad.min = tipo === 'ajuste' ? 0 : 1;
            movCantidad.max = tipo === 'salida' ? o.cantidad : '';
            movCantidad.value = tipo === 'ajuste' ? o.cantidad : '';
            document.getElementById('inv-mov-entregado').value = '';
            document.getElementById('inv-mov-nota').value = '';
            formMov.querySelectorAll('.is-invalid').forEach(function (x) { x.classList.remove('is-invalid'); });
            movError.hidden = true;
            calcularQuedan();
            modalMov.show();
        }

        function calcularQuedan() {
            var o = orig(filaMov), n = parseInt(movCantidad.value, 10);
            var caja = document.getElementById('inv-mov-quedan-caja');
            if (isNaN(n) || tipoMov === 'ajuste') { caja.hidden = true; return; }
            var quedan = tipoMov === 'entrada' ? o.cantidad + n : o.cantidad - n;
            document.getElementById('inv-mov-quedan').textContent = quedan + ' ' + o.unidad;
            document.getElementById('inv-mov-quedan').style.color = quedan < 0 ? '#A3162E' : '';
            caja.hidden = false;
        }
        movCantidad.addEventListener('input', calcularQuedan);

        document.getElementById('inv-modal-mov').addEventListener('shown.bs.modal', function () { movCantidad.focus(); movCantidad.select(); });

        formMov.addEventListener('submit', function (e) {
            e.preventDefault();
            var tr = filaMov;
            var boton = document.getElementById('inv-mov-enviar');
            movError.hidden = true;
            boton.disabled = true;
            pedir(tr.dataset.urlMovimiento, 'POST', {
                movimiento: tipoMov,
                cantidad: movCantidad.value,
                entregado_a: document.getElementById('inv-mov-entregado').value.trim() || null,
                nota: document.getElementById('inv-mov-nota').value.trim() || null
            })
                .then(function (j) { pintarFila(tr, j.consumible); avisar(j.message); modalMov.hide(); })
                .catch(function (err) {
                    if ((err.errores || {}).cantidad) movCantidad.classList.add('is-invalid');
                    if ((err.errores || {}).nota) document.getElementById('inv-mov-nota').classList.add('is-invalid');
                    movError.textContent = err.message;
                    movError.hidden = false;
                })
                .finally(function () { boton.disabled = false; });
        });
        formMov.addEventListener('input', function (e) { e.target.classList.remove('is-invalid'); });

        /* ---------- quitar el check ---------- */

        var modalDesverificar = new bootstrap.Modal(document.getElementById('inv-modal-desverificar'));
        var filaDesverificar = null;

        function abrirDesverificar(tr) {
            filaDesverificar = tr;
            document.getElementById('inv-desverificar-equipo').textContent = nombre(orig(tr));
            document.getElementById('inv-desverificar-quien').textContent = orig(tr).verificado_texto;
            modalDesverificar.show();
        }

        document.getElementById('inv-desverificar-si').addEventListener('click', function () {
            var tr = filaDesverificar, boton = this;
            boton.disabled = true;
            pedir(tr.dataset.urlVerificar, 'PATCH', { verificado: false })
                .then(function (j) { pintarFila(tr, j.consumible); avisar(j.message); modalDesverificar.hide(); })
                .catch(function (err) { avisar(err.message, true); })
                .finally(function () { boton.disabled = false; });
        });

        /* ---------- no localizado / localizado ---------- */

        var modalLocalizacion = new bootstrap.Modal(document.getElementById('inv-modal-localizacion'));
        var motivoLocalizacion = document.getElementById('inv-localizacion-motivo');
        var filaLocalizacion = null;

        function abrirLocalizacion(tr) {
            filaLocalizacion = tr;
            var o = orig(tr);
            document.querySelector('#inv-localizacion-titulo span').textContent = o.no_localizado ? 'No localizado' : 'Marcar como no localizado';
            document.getElementById('inv-localizacion-consumible').textContent = nombre(o);
            document.getElementById('inv-localizacion-aviso').hidden = !!o.no_localizado;
            var quien = document.getElementById('inv-localizacion-quien');
            quien.textContent = o.no_localizado_texto || '';
            quien.hidden = !o.no_localizado;
            motivoLocalizacion.value = o.no_localizado_motivo || '';
            motivoLocalizacion.classList.remove('is-invalid');
            document.getElementById('inv-localizacion-quitar').hidden = !o.no_localizado;
            document.getElementById('inv-localizacion-guardar').textContent = o.no_localizado ? 'Actualizar explicación' : 'Marcar no localizado';
            modalLocalizacion.show();
        }

        /* Sólo cambia la situación: lo escrito sin guardar en el renglón se queda (salvo que se le quite el check). */
        function enviarLocalizacion(noLocalizado, boton) {
            var tr = filaLocalizacion;
            var motivo = motivoLocalizacion.value.trim();
            if (noLocalizado && !motivo) { motivoLocalizacion.classList.add('is-invalid'); motivoLocalizacion.focus(); return; }
            boton.disabled = true;
            pedir(tr.dataset.urlLocalizacion, 'PATCH', { no_localizado: noLocalizado, motivo: noLocalizado ? motivo : null })
                .then(function (j) {
                    var d = j.consumible;
                    if (d.verificado !== orig(tr).verificado) { pintarFila(tr, d); } else { actualizarOrig(tr, d); pintarLocalizacion(tr, d); }
                    avisar(j.message);
                    modalLocalizacion.hide();
                })
                .catch(function (err) { avisar(err.message, true); })
                .finally(function () { boton.disabled = false; });
        }

        motivoLocalizacion.addEventListener('input', function () { this.classList.remove('is-invalid'); });
        document.getElementById('inv-localizacion-guardar').addEventListener('click', function () { enviarLocalizacion(true, this); });
        document.getElementById('inv-localizacion-quitar').addEventListener('click', function () { enviarLocalizacion(false, this); });
        document.getElementById('inv-modal-localizacion').addEventListener('shown.bs.modal', function () { motivoLocalizacion.focus(); });

        filas().forEach(function (tr) { pintarLocalizacion(tr, orig(tr)); });

        /* ---------- historial ---------- */

        var modalHistorial = new bootstrap.Modal(document.getElementById('inv-modal-historial'));
        var cuerpoHistorial = document.getElementById('inv-historial-cuerpo');

        function pintarHistorial(movs, general) {
            cuerpoHistorial.innerHTML = '';
            if (!movs.length) {
                cuerpoHistorial.appendChild(el('p', 'text-muted text-center my-4', 'Sin movimientos todavía.'));
                return;
            }
            movs.forEach(function (m) {
                var caja = el('div', 'inv-mov inv-mov--' + m.tipo);
                var cabeza = el('div', 'inv-mov-cabeza');
                cabeza.appendChild(el('strong', '', m.movimiento));
                if (m.cantidad !== null) {
                    var signo = m.cantidad > 0 ? '+' : (m.cantidad < 0 ? '−' : '');
                    cabeza.appendChild(document.createTextNode(' '));
                    cabeza.appendChild(el('span', 'inv-mov-cantidad ' + (m.cantidad >= 0 ? 'inv-mov-cantidad--mas' : 'inv-mov-cantidad--menos'),
                        signo + Math.abs(m.cantidad) + ' ' + m.unidad));
                }
                if (general) cabeza.appendChild(document.createTextNode(' · ' + m.consumible));
                cabeza.appendChild(document.createTextNode(' '));
                cabeza.appendChild(el('small', '', m.cuando + ' · ' + m.quien));
                caja.appendChild(cabeza);

                var detalle = [];
                if (m.cantidad !== null) detalle.push('Existencia: ' + m.antes + ' → ' + m.despues);
                if (m.alta) detalle.push('Existencia inicial: ' + m.despues + ' ' + m.unidad);
                if (m.entregado_a) detalle.push('Entregado a: ' + m.entregado_a);
                if (m.nota) detalle.push(m.nota);
                if (detalle.length) caja.appendChild(el('div', 'small text-muted', detalle.join(' · ')));

                if (m.cambios.length) {
                    var ul = el('ul');
                    m.cambios.forEach(function (c) {
                        var li = el('li');
                        li.appendChild(el('span', '', c.campo + ': '));
                        if (!m.alta) {
                            li.appendChild(el('span', 'inv-antes', c.antes));
                            li.appendChild(document.createTextNode(' → '));
                        }
                        li.appendChild(el('span', m.alta ? '' : 'inv-despues', c.despues));
                        ul.appendChild(li);
                    });
                    caja.appendChild(ul);
                }
                cuerpoHistorial.appendChild(caja);
            });
        }

        document.addEventListener('click', function (e) {
            var b = e.target.closest('.js-historial');
            if (!b) return;
            var id = b.dataset.consumible;
            document.getElementById('inv-historial-titulo').textContent = b.dataset.titulo || 'Historial';
            cuerpoHistorial.innerHTML = '<div class="text-center my-4"><div class="spinner-border text-secondary" role="status"><span class="visually-hidden">Cargando…</span></div></div>';
            modalHistorial.show();
            pedir(URL_HISTORIAL + (id ? '?consumible=' + encodeURIComponent(id) : ''), 'GET')
                .then(function (movs) { pintarHistorial(movs, !id); })
                .catch(function (err) { cuerpoHistorial.innerHTML = ''; cuerpoHistorial.appendChild(el('div', 'alert alert-danger', err.message)); });
        });

        /* ---------- nuevo consumible ---------- */

        var errorNuevo = document.getElementById('inv-nuevo-error');

        formNuevo.querySelector('.js-resguardante').addEventListener('input', function () {
            enlazarResponsable(this, formNuevo.elements.responsable_id, formNuevo.elements.responsable_puesto, formNuevo.elements.delegacion);
        });
        formNuevo.addEventListener('input', function (e) { e.target.classList.remove('is-invalid'); });

        formNuevo.addEventListener('submit', function (e) {
            e.preventDefault();
            errorNuevo.hidden = true;
            formNuevo.querySelectorAll('.is-invalid').forEach(function (x) { x.classList.remove('is-invalid'); });
            var datos = { cantidad: formNuevo.elements.cantidad.value };
            CAMPOS.forEach(function (c) { datos[c] = (formNuevo.elements[c].value || '').trim(); });
            var boton = formNuevo.querySelector('[type="submit"]');
            boton.disabled = true;
            pedir(formNuevo.getAttribute('action'), 'POST', datos)
                .then(function (j) {
                    window.location.hash = 'inv-' + j.id;
                    window.location.reload();
                })
                .catch(function (err) {
                    Object.keys(err.errores || {}).forEach(function (c) {
                        if (formNuevo.elements[c]) formNuevo.elements[c].classList.add('is-invalid');
                    });
                    errorNuevo.textContent = err.message;
                    errorNuevo.hidden = false;
                })
                .finally(function () { boton.disabled = false; });
        });

        document.getElementById('inv-modal-nuevo').addEventListener('shown.bs.modal', function () {
            document.getElementById('n-descripcion').focus();
        });

        /* Al volver de dar de alta, se resalta el nuevo. */
        if (location.hash.indexOf('#inv-') === 0) {
            var nuevo = document.getElementById(location.hash.slice(1));
            if (nuevo) {
                nuevo.classList.add('is-nuevo');
                nuevo.scrollIntoView({ block: 'center' });
                history.replaceState(null, '', location.pathname + location.search);
            }
        }
    })();
    </script>
@endsection
