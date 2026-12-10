@extends('layouts.app')
@section('title', 'Mi módulo')

{{--
    "Mi módulo" (MiModuloController), flujo cita → solicitud.
    Turno actual, el que sigue con cuántos minutos faltan y la lista del día
    (se actualiza solo cada 20 s sin recargar). En las citas del flujo nuevo,
    los botones Llamar / Iniciar atención / Terminar / No se presentó mueven
    la pantalla de espera de la sede (fase 4).
--}}

@section('page_css')
    @include('turnos._estilos')
    <style>
        .mm-cabeza { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 10px; margin-bottom: 14px; }
        .mm-modulos { display: flex; flex-wrap: wrap; gap: 6px; }
        .mm-modulos a {
            padding: 5px 12px; border-radius: 999px; border: 1px solid var(--tn-borde); background: #fff;
            color: var(--tn-suave); font-size: 12.5px; font-weight: 600; text-decoration: none;
        }
        .mm-modulos a.is-activo { background: var(--tn-verde); border-color: var(--tn-verde); color: #fff; }
        .mm-chip { display: inline-flex; align-items: center; gap: 5px; padding: 3px 10px; border-radius: 999px; font-size: 12px; font-weight: 700; }
        .mm-chip--pruebas { background: #FBF4E1; color: #7A5D10; }
        .mm-chip--activo { background: #E5F3EA; color: #1E7B3C; }
        .mm-chip--prueba { background: #FBF4E1; color: #7A5D10; }
        .mm-chip--linea { background: #EEF2F2; color: var(--tn-verde); }
        .mm-chip--excepcion { background: #F4E6EC; color: #7A1F3D; }
        .mm-chip--termino {
            background: #F3F1EC; color: #5A5446; font-weight: 600; max-width: 230px;
            overflow: hidden; text-overflow: ellipsis; white-space: nowrap; display: inline-block; vertical-align: middle;
        }
        .mm-razones .form-check { margin: 0 0 7px; }
        .mm-razones .form-check-label { cursor: pointer; }

        .mm-par { display: grid; grid-template-columns: minmax(0, 1.25fr) minmax(0, 1fr); gap: 14px; margin-bottom: 14px; }
        .mm-turno { position: relative; }
        .mm-turno__etiqueta { font-size: 11.5px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: var(--tn-tenue); margin: 0 0 8px; }
        .mm-folio { line-height: 1; }
        .mm-folio span { display: block; font-size: 16px; font-weight: 700; color: var(--tn-verde-claro); }
        .mm-folio strong { font-size: 52px; font-weight: 800; color: var(--tn-tinta); letter-spacing: -.02em; }
        .mm-meta { display: flex; flex-wrap: wrap; gap: 6px; align-items: center; margin-top: 8px; font-size: 13px; color: var(--tn-suave); }
        .mm-meta b { color: var(--tn-tinta); font-size: 15px; }
        .mm-nombre { font-size: 17px; font-weight: 700; color: var(--tn-tinta); margin-top: 12px; }
        .mm-datos { display: grid; grid-template-columns: 110px 1fr; gap: 3px 10px; margin: 10px 0 0; font-size: 13px; }
        .mm-datos dt { color: var(--tn-tenue); font-weight: 600; }
        .mm-datos dd { margin: 0; color: var(--tn-tinta); overflow-wrap: anywhere; }
        .mm-vacio { color: var(--tn-tenue); font-size: 15px; padding: 18px 0; }
        .mm-cuenta {
            display: inline-flex; flex-wrap: wrap; align-items: baseline; gap: 4px 6px; margin-top: 10px;
            padding: 6px 12px; border-radius: 10px; background: #EEF2F2; color: var(--tn-verde); font-weight: 700;
        }
        .mm-cuenta strong { font-size: 24px; }
        .mm-cuenta.is-pronto { background: #FBF4E1; color: #7A5D10; }
        .mm-cuenta.is-excedido { background: #FDECEA; color: #9A2B1C; }

        .mm-cifras { display: flex; flex-wrap: wrap; gap: 18px; font-size: 13px; color: var(--tn-suave); }
        .mm-cifras b { color: var(--tn-tinta); font-size: 16px; }

        .mm-tabla { width: 100%; font-size: 13.5px; }
        .mm-tabla th { font-size: 11.5px; text-transform: uppercase; letter-spacing: .05em; color: var(--tn-tenue); font-weight: 700; padding: 8px 10px; border-bottom: 1px solid var(--tn-borde); }
        .mm-tabla td { padding: 9px 10px; border-bottom: 1px solid #EDF1F1; vertical-align: middle; }
        .mm-tabla tr.is-actual td { background: #F2F7F7; }
        .mm-tabla tr.is-hecha td { color: var(--tn-tenue); }
        .mm-faltan { font-weight: 700; white-space: nowrap; }
        .mm-faltan.is-pronto { color: #7A5D10; }
        .mm-nota { font-size: 12px; color: var(--tn-tenue); margin-top: 10px; }
        .mm-iniciar { margin-top: 14px; }
        .mm-iniciar .btn { font-weight: 700; }
        .mm-acciones { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 14px; }
        .mm-acciones .btn { font-weight: 700; }
        .mm-acciones form { margin: 0; }
        .mm-acciones--fila { margin: 0; gap: 5px; justify-content: flex-end; flex-wrap: nowrap; }
        .mm-acciones--fila .btn { padding: 2px 9px; font-size: 12px; white-space: nowrap; }
        .mm-chip--llamado { background: #E7EEF9; color: #2A4F8A; }
        .mm-chip--atencion { background: #E5F3EA; color: #1E7B3C; }
        .mm-chip--tarde { background: #FBF4E1; color: #7A5D10; }
        .mm-chip--sala { background: #EEF2F2; color: var(--tn-suave); }
        .mm-chip--espera { background: #FDECEA; color: #B42318; }
        .mm-alerta { display: flex; gap: 10px; align-items: flex-start; padding: 10px 14px; border-radius: 10px; margin-bottom: 12px; background: #FDECEA; color: #8A1C12; font-size: 13.5px; }
        .mm-alerta .bi { font-size: 18px; color: #B42318; }
        .mm-tabla tr.is-espera td { background: #FFF6F5; }
        .mm-mensaje { font-size: 13px; font-weight: 600; padding: 8px 12px; border-radius: 10px; margin-bottom: 12px; background: #E5F3EA; color: #1E7B3C; }
        .mm-mensaje.is-error { background: #FBE9E7; color: #9A2B1C; }
        /* Aviso "cita sin datos de ratificación" (SweetAlert). */
        .sweet-alert .mm-aviso { text-align: left; font-size: 15px; line-height: 1.5; color: #3F4A4B; }
        .sweet-alert .mm-aviso p { margin: 0 0 10px; }
        .sweet-alert .mm-aviso ol { margin: 0 0 4px; padding-left: 22px; }
        .sweet-alert .mm-aviso li { margin-bottom: 6px; }
        .sweet-alert .mm-aviso a { font-weight: 700; }
        @media (max-width: 900px) { .mm-par { grid-template-columns: 1fr; } }
    </style>
@endsection

@section('content')
    <section class="section tn">
        <div class="section-header mm-cabeza">
            <div>
                <h3 class="page__heading mb-0">Mi módulo</h3>
                <span class="small" style="color: var(--tn-tenue);" id="mmSub">
                    @if ($modulo) {{ preg_replace('/^m[oó]dulo\b/i', 'Módulo', $modulo->nombre) }} · {{ $modulo->delegacion }} @endif
                </span>
            </div>
            <div class="d-flex align-items-center gap-2 flex-wrap">
                <button type="button" class="btn btn-sm btn-outline-secondary" id="mmPermiso" hidden>
                    <i class="bi bi-bell"></i> Activar avisos del navegador
                </button>
                <span class="small" style="color: var(--tn-tenue);" id="mmActualizado"></span>
            </div>
        </div>

        <div class="section-body">
            @if ($opciones->count() > 1)
                <div class="mm-modulos mb-3">
                    @foreach ($opciones as $op)
                        <a href="{{ route('mi_modulo', ['modulo' => $op->id]) }}" class="{{ $modulo && $op->id === $modulo->id ? 'is-activo' : '' }}">
                            {{ $op->delegacion }} · {{ preg_replace('/^m[oó]dulo\b/i', 'Módulo', $op->nombre) }}
                        </a>
                    @endforeach
                </div>
            @endif

            @if (! $modulo)
                <div class="tn-tarjeta mm-vacio">No tienes un módulo activo asignado. Pídelo en Administración → Módulos.</div>
            @else
                <div class="mm-mensaje" id="mmMensaje" role="status" @if (! session('success')) hidden @endif>{{ session('success') }}</div>
                <div class="mm-alerta" id="mmAlerta" role="alert" hidden></div>
                <div class="mm-par">
                    <div class="tn-tarjeta mm-turno" id="mmActual"></div>
                    <div class="tn-tarjeta mm-turno" id="mmSiguiente"></div>
                </div>

                <div class="tn-tarjeta">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                        <p class="tn-titulo-seccion mb-0">Hoy</p>
                        <div class="mm-cifras" id="mmCifras"></div>
                    </div>
                    <div class="table-responsive">
                        <table class="mm-tabla">
                            <thead><tr><th>Hora</th><th>Folio</th><th>Persona</th><th>Trámite</th><th>Estatus</th><th class="text-end">Llega en</th><th class="text-end">Acciones</th></tr></thead>
                            <tbody id="mmLista"></tbody>
                        </table>
                    </div>
                    <p class="mm-nota mb-0" id="mmNota">
                        Cada cita dura <b>{{ $datos['duracion'] }} min</b> (Administración → Horarios de citas · Solicitud y asesoría).
                        Sigue quien ya llegó y confirmó su cita; te avisamos {{ $datos['minutosAviso'] }} min antes de que le toque, aunque estés capturando una solicitud.
                    </p>
                </div>
            @endif
        </div>
    </section>
@endsection

{{-- Razón al terminar una solicitud o asesoría. Va en el stack del layout (fuera de #app) para que no quede debajo del fondo oscuro. --}}
@if ($modulo && \App\Support\MotivoTermino::migrado())
    @push('modals')
        <div class="modal fade" id="mmModalTermino" tabindex="-1" aria-labelledby="mmModalTerminoTitulo" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <form class="modal-content" id="mmFormTermino" novalidate>
                    <div class="modal-header">
                        <h5 class="modal-title" id="mmModalTerminoTitulo"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i> Terminar la atención</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-3">El folio <b id="mmTerminoFolio"></b> quedará como atendido. ¿Por qué terminó la atención?</p>
                        <fieldset class="mm-razones">
                            <legend class="visually-hidden">Razón</legend>
                            @foreach (\App\Support\MotivoTermino::OPCIONES as $clave => $texto)
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="motivo_termino" id="mmTermino_{{ $clave }}" value="{{ $clave }}">
                                    <label class="form-check-label" for="mmTermino_{{ $clave }}">{{ $texto }}</label>
                                </div>
                            @endforeach
                        </fieldset>
                        <label for="mmTerminoTexto" class="form-label mt-2 mb-1" id="mmTerminoTextoEtiqueta">Comentario (opcional)</label>
                        <textarea id="mmTerminoTexto" name="motivo_termino_texto" class="form-control" rows="2" maxlength="255"></textarea>
                        <div class="text-danger small mt-2" id="mmTerminoError" role="alert" hidden></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-success"><i class="bi bi-check2-circle me-1" aria-hidden="true"></i> Terminar</button>
                    </div>
                </form>
            </div>
        </div>
    @endpush
@endif

{{-- "Enviar a casos de excepción" (MiModuloController::enviarExcepcion): lo mínimo para que el departamento siga con el formato 685 Ter. --}}
@if ($modulo && \App\Support\CasosExcepcion::conEnvio())
    @push('modals')
        {{-- Antes del formulario: retornar al departamento (MiModuloController::excepcionAlDepartamento) o atender de todos modos. --}}
        <div class="modal fade" id="mmModalExcOpcion" tabindex="-1" aria-labelledby="mmModalExcOpcionTitulo" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="mmModalExcOpcionTitulo"><i class="bi bi-shield-exclamation me-1" aria-hidden="true"></i> Caso de excepción</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <div id="mmExcOpciones">
                            <p class="mb-3">¿Qué hacemos con el folio <b id="mmExcOpcionFolio"></b>?</p>
                            <div class="d-grid gap-2">
                                <button type="button" class="btn btn-outline-primary text-start p-3" id="mmExcRetornar">
                                    <span class="fw-bold d-block"><i class="bi bi-arrow-return-right me-1" aria-hidden="true"></i> Retornar al Departamento de Género e Igualdad</span>
                                    <span class="small d-block">Se busca un horario de caso de excepción de hoy y la cita pasa a quien atiende el módulo de excepción.</span>
                                </button>
                                <button type="button" class="btn btn-outline-danger text-start p-3" id="mmExcAtender">
                                    <span class="fw-bold d-block"><i class="bi bi-person-check me-1" aria-hidden="true"></i> Atender de todos modos</span>
                                    <span class="small d-block">Tú sigues con la atención y llenas el formato para el departamento.</span>
                                </button>
                            </div>
                            <p class="small text-muted mt-2 mb-0" id="mmExcRetornarNota" hidden>La atención ya terminó: ya no se puede retornar al departamento.</p>
                        </div>
                        <div class="alert alert-warning mb-0" id="mmExcSinHorario" role="alert" hidden>
                            <p class="fw-bold mb-1"><i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i> No hay horario de caso de excepción disponible</p>
                            <p class="mb-0" id="mmExcSinHorarioTexto"></p>
                        </div>
                        <div class="alert alert-success mb-0" id="mmExcNuevoHorario" role="status" hidden>
                            <p class="fw-bold mb-1"><i class="bi bi-calendar-check me-1" aria-hidden="true"></i> Nuevo horario de hoy</p>
                            <p class="fs-4 fw-bold mb-1" id="mmExcHorarioHora"></p>
                            <p class="mb-2" id="mmExcHorarioDonde"></p>
                            <p class="small mb-0">Indícale a la persona que espere en sala: la atenderá el Departamento de Conciliación, Género e Igualdad y la llamarán en la pantalla. La cita ya salió de tu módulo.</p>
                        </div>
                        <div class="text-danger small mt-2" id="mmExcOpcionError" role="alert" hidden></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal" id="mmExcCancelar">Cancelar</button>
                        <button type="button" class="btn btn-danger" id="mmExcIrFormato" hidden><i class="bi bi-person-check me-1" aria-hidden="true"></i> Atenderlo y llenar el formato</button>
                        <button type="button" class="btn btn-success" data-bs-dismiss="modal" id="mmExcListo" hidden>Entendido</button>
                    </div>
                </div>
            </div>
        </div>

        <div class="modal fade" id="mmModalExcepcion" tabindex="-1" aria-labelledby="mmModalExcepcionTitulo" aria-hidden="true">
            <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg">
                <form class="modal-content" id="mmFormExcepcion" novalidate>
                    <div class="modal-header">
                        <h5 class="modal-title" id="mmModalExcepcionTitulo"><i class="bi bi-shield-exclamation me-1" aria-hidden="true"></i> Enviar a casos de excepción</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-3">El folio <b id="mmExcepcionFolio"></b> le llegará al Departamento de Conciliación, Género e Igualdad con el formato prellenado. Los datos de la persona se toman de la cita; tú sigue con la atención como siempre.</p>
                        <fieldset class="mb-3">
                            <legend class="form-label fs-6 fw-bold mb-1">¿Qué situación es? <span class="text-muted fw-normal">(puedes marcar varias)</span></legend>
                            @foreach (\App\Support\CasosExcepcion::TIPOS as $clave => $texto)
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" name="tipos[]" id="mmExcepcion_{{ $clave }}" value="{{ $clave }}">
                                    <label class="form-check-label" for="mmExcepcion_{{ $clave }}">{{ $texto }}</label>
                                </div>
                            @endforeach
                        </fieldset>
                        <label for="mmExcepcionDescripcion" class="form-label fw-bold mb-1">¿Qué pasó? (breve)</label>
                        <textarea id="mmExcepcionDescripcion" name="descripcion" class="form-control mb-3" rows="3" maxlength="2000" required
                                  placeholder="Lo que contó la persona, con sus palabras"></textarea>

                        {{-- Datos laborales (formato 685 Ter): opcionales; el departamento completa lo que falte. --}}
                        <fieldset class="mb-3">
                            <legend class="form-label fs-6 fw-bold mb-1">Datos laborales <span class="text-muted fw-normal">(opcional, lo que sepas)</span></legend>
                            <div class="row g-2">
                                <div class="col-12">
                                    <label for="mmExcepcionEmpresa" class="form-label small mb-1">Empresa o persona empleadora</label>
                                    <input type="text" id="mmExcepcionEmpresa" name="empresa" class="form-control" maxlength="255">
                                </div>
                                <div class="col-md-6">
                                    <label for="mmExcepcionArea" class="form-label small mb-1">Área de adscripción</label>
                                    <input type="text" id="mmExcepcionArea" name="area_adscripcion" class="form-control" maxlength="255">
                                </div>
                                <div class="col-md-6">
                                    <label for="mmExcepcionPuesto" class="form-label small mb-1">Puesto</label>
                                    <input type="text" id="mmExcepcionPuesto" name="puesto" class="form-control" maxlength="255">
                                </div>
                                <div class="col-12">
                                    <span class="form-label small d-block mb-1">¿Conoce el nombre de su jefe inmediato?</span>
                                    <div class="d-flex flex-wrap align-items-center gap-3">
                                        <div class="form-check form-check-inline m-0">
                                            <input class="form-check-input" type="radio" name="conoce_jefe" id="mmExcepcionJefeSi" value="1">
                                            <label class="form-check-label" for="mmExcepcionJefeSi">Sí</label>
                                        </div>
                                        <div class="form-check form-check-inline m-0">
                                            <input class="form-check-input" type="radio" name="conoce_jefe" id="mmExcepcionJefeNo" value="0">
                                            <label class="form-check-label" for="mmExcepcionJefeNo">No</label>
                                        </div>
                                        <input type="text" id="mmExcepcionJefe" name="jefe_inmediato" class="form-control flex-grow-1" style="max-width: 380px"
                                               maxlength="255" placeholder="Nombre del jefe inmediato" aria-label="Nombre del jefe inmediato" hidden>
                                    </div>
                                </div>
                            </div>
                        </fieldset>

                        <fieldset class="mb-3">
                            <legend class="form-label fs-6 fw-bold mb-1">Frecuencia de los hechos <span class="text-muted fw-normal">(opcional)</span></legend>
                            @foreach (\App\Support\CasosExcepcion::FRECUENCIAS as $valor => $texto)
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="frecuencia" id="mmExcepcionFrec_{{ $loop->index }}" value="{{ $valor }}">
                                    <label class="form-check-label" for="mmExcepcionFrec_{{ $loop->index }}">{{ $texto }}</label>
                                </div>
                            @endforeach
                        </fieldset>

                        <fieldset class="mb-3">
                            <legend class="form-label fs-6 fw-bold mb-1">Cambios en su situación laboral <span class="text-muted fw-normal">(opcional)</span></legend>
                            @foreach (\App\Support\CasosExcepcion::SITUACIONES as $valor => $texto)
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="situacion_laboral" id="mmExcepcionSit_{{ $loop->index }}" value="{{ $valor }}">
                                    <label class="form-check-label" for="mmExcepcionSit_{{ $loop->index }}">{{ $texto }}</label>
                                </div>
                            @endforeach
                            <input type="text" id="mmExcepcionSituacionOtro" name="situacion_otro" class="form-control mt-1" style="max-width: 380px"
                                   maxlength="255" placeholder="¿Cuál?" aria-label="Otro cambio en su situación laboral" hidden>
                        </fieldset>

                        {{-- Se guarda en el borrador; el departamento lo confirma al terminar el formato. --}}
                        <fieldset class="mb-3">
                            <legend class="form-label fs-6 fw-bold mb-1">¿La persona desea continuar con el procedimiento de conciliación? <span class="text-muted fw-normal">(opcional)</span></legend>
                            <p class="small text-muted mb-1">Por estar en un supuesto del art. 685 Ter LFT, no está obligada a agotar la instancia conciliatoria.</p>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="resultado" id="mmExcepcionContinua" value="continua">
                                <label class="form-check-label" for="mmExcepcionContinua"><b>Sí, continúa</b> con la conciliación en el Centro</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="resultado" id="mmExcepcionCanaliza" value="canaliza">
                                <label class="form-check-label" for="mmExcepcionCanaliza"><b>No, se canaliza</b> a la institución que corresponda</label>
                            </div>
                        </fieldset>

                        <label for="mmExcepcionNota" class="form-label mb-1">Nota para el departamento (opcional)</label>
                        <textarea id="mmExcepcionNota" name="nota" class="form-control" rows="2" maxlength="1000"
                                  placeholder="Ej.: está en sala esperando, viene acompañada, urgente…"></textarea>
                        <div class="text-danger small mt-2" id="mmExcepcionError" role="alert" hidden></div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="submit" class="btn btn-primary"><i class="bi bi-send me-1" aria-hidden="true"></i> Enviar</button>
                    </div>
                </form>
            </div>
        </div>
    @endpush
@endif

@section('scripts')
@if ($modulo)
<script>
(function () {
    var URL = @json($urlDatos);
    var URL_PRELLENAR = @json(route('mi_modulo.prellenar', ['id' => '__ID__']));
    var URL_ACCION = @json(route('mi_modulo.accion', ['id' => '__ID__', 'accion' => '__ACCION__']));
    var URL_RATIFICACION = @json(route('mi_modulo.ratificacion', ['id' => '__ID__']));
    var URL_EXCEPCION = @json(route('mi_modulo.excepcion', ['id' => '__ID__']));
    var URL_EXCEPCION_PDF = @json(route('mi_modulo.excepcion.pdf', ['id' => '__ID__']));
    var URL_EXCEPCION_DEPTO = @json(route('mi_modulo.excepcion.departamento', ['id' => '__ID__']));
    var TOKEN = @json(csrf_token());
    var datos = @json($datos);

    function esc(t) {
        return String(t == null ? '' : t).replace(/[&<>"']/g, function (c) {
            return { '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' }[c];
        });
    }
    function chips(c) {
        return '<span class="tn-estatus tn-estatus--' + esc(c.estatus) + '">' + esc(c.estatus) + '</span>' +
            (c.enLinea ? ' <span class="mm-chip mm-chip--linea">En línea</span>' : '') +
            (c.prueba ? ' <span class="mm-chip mm-chip--prueba">Prueba</span>' : '') +
            (c.desdeModulo ? ' <span class="mm-chip mm-chip--excepcion" title="Se envió desde Mi módulo: ya está en la bandeja de casos de excepción">Enviado a excepción</span>'
                : (c.excepcion ? ' <span class="mm-chip mm-chip--excepcion" title="Recepción lo canalizó a casos de excepción">Caso de excepción</span>' : '')) +
            (vigente(c) && c.enAtencion ? ' <span class="mm-chip mm-chip--atencion">En atención</span>'
                : (vigente(c) && c.llamado ? ' <span class="mm-chip mm-chip--llamado">Llamado ' + esc(c.llamado) + '</span>' : '')) +
            (c.llegoTarde ? ' <span class="mm-chip mm-chip--tarde" title="Recepción la reactivó: va después de quienes llegaron a tiempo">Llegó tarde</span>' : '') +
            (c.termino ? ' <span class="mm-chip mm-chip--termino" title="Por qué terminó: ' + esc(c.termino) + '">' + esc(c.termino) + '</span>' : '') +
            (c.esperando !== null && c.esperando !== undefined
                ? ' <span class="mm-chip ' + (c.esperando >= datos.esperaAlerta ? 'mm-chip--espera' : 'mm-chip--sala') + '">En sala' + (c.esperando > 0 ? ' ' + esc(c.esperando) + ' min' : '') + '</span>' : '');
    }
    // Quien lleva mucho en sala sin que la llamen.
    function alerta() {
        var caja = document.getElementById('mmAlerta');
        var largos = (datos.citas || []).filter(function (c) { return c.esperando !== null && c.esperando >= datos.esperaAlerta; });
        if (!largos.length) { caja.hidden = true; return; }
        caja.innerHTML = '<i class="bi bi-hourglass-split"></i><div><b>' + (largos.length === 1 ? '1 persona lleva' : largos.length + ' personas llevan') +
            ' ' + datos.esperaAlerta + ' min o más esperando en sala sin que la llamen:</b> ' +
            largos.map(function (c) { return esc(c.folio) + ' · ' + esc(c.solicitante || 'Sin nombre') + ' (' + c.esperando + ' min)'; }).join(', ') + '</div>';
        caja.hidden = false;
    }
    function vigente(c) { return c.estatus === 'pendiente' || c.estatus === 'confirmada'; }
    function esRatificacion(c) { return c.tipo === 'Ratificación' || c.tipo === 'Ratificacion'; }
    function esAsesoria(c) { return c.tipo === 'Asesoría' || c.tipo === 'Asesoria'; }
    function faltan(c) {
        if (c.estatus === 'atendido' || c.estatus === 'expirada') { return '—'; }
        if (c.minutos > 0) { return c.minutos + ' min'; }
        if (c.minutos === 0) { return 'ahora'; }
        return 'hace ' + (-c.minutos) + ' min';
    }
    // Fase 2: abre la captura de siempre con los datos de la cita.
    function iniciar(c) {
        // Ratificación en atención: volver al formulario con los datos de su turno.
        if (c.flujoNuevo && esRatificacion(c) && vigente(c) && c.enAtencion) {
            return '<a href="' + esc(URL_RATIFICACION.replace('__ID__', c.id)) + '" class="btn tn-boton-dorado"><i class="bi bi-pencil-square me-1"></i> Revisar datos de la ratificación</a>';
        }
        // Asesoría en atención: si al final la persona quiere levantar solicitud, se captura con sus datos.
        if (c.flujoNuevo && esAsesoria(c) && vigente(c) && c.enAtencion) {
            return '<form method="POST" action="' + esc(URL_PRELLENAR.replace('__ID__', c.id)) + '" data-continuar="' + esc(c.folio) + '">' +
                '<input type="hidden" name="_token" value="' + esc(TOKEN) + '">' +
                '<button type="submit" class="btn tn-boton-dorado"><i class="bi bi-file-earmark-plus me-1"></i> Continuar como Solicitud</button></form>';
        }
        if (!c.flujoNuevo || c.tipo !== 'Solicitud' || !vigente(c)) { return ''; }
        return '<form method="POST" action="' + esc(URL_PRELLENAR.replace('__ID__', c.id)) + '">' +
            '<input type="hidden" name="_token" value="' + esc(TOKEN) + '">' +
            '<button type="submit" class="btn tn-boton-dorado"><i class="bi bi-magic me-1"></i> Preparar solicitud' + (c.empleador ? ' patronal' : '') + ' con estos datos</button></form>';
    }

    // Fase 4: botones según dónde va la cita. Sólo citas del flujo nuevo.
    function boton(c, accion, texto, icono, clase, bloqueo) {
        return '<button type="button" class="btn ' + clase + '" data-accion="' + accion + '" data-id="' + c.id + '" data-folio="' + esc(c.folio) + '"' +
            (bloqueo ? ' disabled title="' + esc(bloqueo) + '"' : '') + '>' +
            '<i class="bi bi-' + icono + ' me-1"></i>' + texto + '</button>';
    }
    // "Enviar a casos de excepción": en atención o ya atendida, si aún no está en la bandeja.
    function botonExcepcion(c) {
        return c.enviadoExcepcion === false && (c.enAtencion || c.estatus === 'atendido')
            ? boton(c, 'excepcion', 'Caso de excepción', 'shield-exclamation', 'btn-outline-danger') : '';
    }
    // Ya está en casos de excepción: el formato 685 Ter en PDF (MiModuloController::excepcionPdf).
    function botonFormato(c) {
        return c.enviadoExcepcion === true
            ? '<a class="btn btn-outline-danger" target="_blank" rel="noopener" href="' + esc(URL_EXCEPCION_PDF.replace('__ID__', c.id)) + '"' +
                ' title="Formato 685 Ter con lo que se ha llenado; se abre en otra pestaña">' +
                '<i class="bi bi-file-earmark-pdf me-1"></i>Formato 685 Ter</a>'
            : '';
    }
    function acciones(c, enFila) {
        if (!c.flujoNuevo) { return ''; }
        if (!vigente(c)) {
            var exc = botonExcepcion(c) + botonFormato(c);
            return exc ? '<div class="mm-acciones' + (enFila ? ' mm-acciones--fila' : '') + '">' + exc + '</div>' : '';
        }
        var b = [];
        if (c.enAtencion) {
            if (!enFila) { b.push(iniciar(c)); }
            b.push(boton(c, 'terminar', 'Terminar', 'check2-circle', 'btn-success'));
            b.push(botonFormato(c));
            if (!enFila) { b.push(botonExcepcion(c)); }
        } else if (c.llamado) {
            if (!enFila) { b.push(iniciar(c)); }
            b.push(boton(c, 'atender', 'Iniciar atención', 'person-check', enFila ? 'btn-outline-success' : 'btn-success'));
            b.push(boton(c, 'llamar', 'Volver a llamar', 'megaphone', 'btn-outline-secondary'));
            b.push(boton(c, 'ausente', 'No se presentó', 'person-x', 'btn-outline-danger'));
        } else {
            // El módulo atiende de una en una (el servidor también lo cuida).
            var abierta = (datos.citas || []).filter(function (x) { return x.id !== c.id && x.flujoNuevo && vigente(x) && x.llamado; })[0];
            b.push(boton(c, 'llamar', 'Llamar', 'megaphone', enFila ? 'btn-outline-primary' : 'btn-primary',
                abierta ? 'Primero termina o marca como no presentado el folio ' + abierta.folio : null));
            if (!enFila && !abierta) { b.push(iniciar(c)); }
            b.push(boton(c, 'ausente', 'No se presentó', 'person-x', 'btn-outline-danger'));
        }
        return '<div class="mm-acciones' + (enFila ? ' mm-acciones--fila' : '') + '">' + b.join('') + '</div>';
    }
    // Cuándo termina el turno de ahora y cuándo empieza el que sigue (Horarios de citas).
    function tiempo(c, etiqueta) {
        var t = datos.tiempos || {};
        if (etiqueta === 'Ahora' && t.actual) {
            return t.actual.excedido > 0
                ? '<div class="mm-cuenta is-excedido">Lleva <strong>' + t.actual.lleva + '</strong> min · <b>' + t.actual.excedido + ' min</b> más de lo planeado (' + t.actual.duracion + ' min)</div>'
                : '<div class="mm-cuenta">Desde ' + esc(t.actual.desde) + ' · termina aprox. <strong>' + esc(t.actual.termina) + '</strong> (' + t.actual.duracion + ' min)</div>';
        }
        if (etiqueta === 'Sigue' && t.siguiente) {
            var pronto = t.siguiente.minutos <= datos.minutosAviso;
            return '<div class="mm-cuenta' + (pronto ? ' is-pronto' : '') + '">' +
                (t.siguiente.minutos > 0 ? 'Empieza aprox. <strong>' + esc(t.siguiente.empieza) + '</strong> · en <strong>' + t.siguiente.minutos + '</strong> min' : '<strong>Ya</strong> le toca') +
                ' · ' + (c.estatus === 'confirmada' ? '<b>ya llegó y confirmó</b>' : 'aún no confirma su llegada') + '</div>';
        }
        return '';
    }
    function ficha(c, etiqueta, conCuenta) {
        if (!c) {
            return '<p class="mm-turno__etiqueta">' + etiqueta + '</p><div class="mm-vacio">' +
                (etiqueta === 'Ahora' ? 'Sin turno en este momento.' : 'No hay más citas por ahora.') + '</div>';
        }
        var dato = function (k, v) { return v ? '<dt>' + k + '</dt><dd>' + esc(v) + '</dd>' : ''; };
        return '<p class="mm-turno__etiqueta">' + etiqueta + '</p>' +
            '<div class="mm-folio"><span>' + esc(c.prefijo) + '</span><strong>' + esc(c.numero) + '</strong></div>' +
            '<div class="mm-meta"><b>' + esc(c.hora) + '</b> · ' + esc(c.tipo) + (c.empleador ? ' (empleador)' : '') + ' ' + chips(c) + '</div>' +
            tiempo(c, etiqueta) +
            '<div class="mm-nombre">' + esc(c.solicitante || 'Sin nombre') + '</div>' +
            '<dl class="mm-datos">' +
                dato('Acude como', c.calidad) + dato('Folio patronal', c.folioPatronal) + dato('Persona trabajadora', c.citado) +
                dato('Edad', c.edad) + dato('Municipio', c.municipio) + dato('Teléfono', c.telefono) + dato('Correo', c.correo) +
                dato('Caso', c.caso) + dato('Motivo', c.motivo) + dato('Grupo vulnerable', c.vulnerables) +
            '</dl>' + (c.flujoNuevo ? acciones(c, false) : iniciar(c));
    }
    function pintar() {
        alerta();
        document.getElementById('mmActual').innerHTML = ficha(datos.actual, 'Ahora', false);
        document.getElementById('mmSiguiente').innerHTML = ficha(datos.siguiente, 'Sigue', true);
        var k = datos.cifras;
        document.getElementById('mmCifras').innerHTML =
            '<span>Total <b>' + k.total + '</b></span><span>Atendidas <b>' + k.atendidas + '</b></span>' +
            '<span>En sala <b>' + k.enSala + '</b></span><span>Por llegar <b>' + k.porLlegar + '</b></span>' +
            (k.esperaProm != null ? '<span title="De su hora a que se le llamó">Espera prom. <b>' + k.esperaProm + '</b> min</span>' : '') +
            (k.atencionProm != null ? '<span title="De iniciar atención a terminar">Atención prom. <b>' + k.atencionProm + '</b> min</span>' : '');
        document.getElementById('mmLista').innerHTML = datos.citas.length
            ? datos.citas.map(function (c) {
                var hecha = c.estatus === 'atendido' || c.estatus === 'expirada';
                var largo = c.esperando !== null && c.esperando >= datos.esperaAlerta;
                return '<tr class="' + (c.esActual ? 'is-actual' : '') + (hecha ? ' is-hecha' : '') + (largo ? ' is-espera' : '') + '">' +
                    '<td><b>' + esc(c.hora) + '</b></td><td>' + esc(c.folio) + '</td><td>' + esc(c.solicitante) + '</td>' +
                    '<td>' + esc(c.tipo) + '</td><td>' + chips(c) + '</td>' +
                    '<td class="text-end mm-faltan' + (c.porLlegar ? ' is-pronto' : '') + '">' + faltan(c) + '</td>' +
                    '<td class="text-end">' + (c.esActual ? '' : acciones(c, true)) + '</td></tr>';
            }).join('')
            : '<tr><td colspan="7" class="mm-vacio text-center">Sin citas hoy.</td></tr>';
        var g = new Date(datos.generado);
        document.getElementById('mmActualizado').textContent = 'Actualizado ' + g.toLocaleTimeString('es-MX', { hour: '2-digit', minute: '2-digit' });
    }
    function actualizar() {
        fetch(URL, { headers: { 'Accept': 'application/json' }, cache: 'no-store' })
            .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.json(); })
            .then(function (j) { datos = j; pintar(); })
            .catch(function () { document.getElementById('mmActualizado').textContent = 'Sin conexión, reintentando…'; });
    }
    function mensaje(texto, error, largo) {
        var m = document.getElementById('mmMensaje');
        m.textContent = texto;
        m.classList.toggle('is-error', !!error);
        m.hidden = false;
        clearTimeout(mensaje.t);
        mensaje.t = setTimeout(function () { m.hidden = true; }, error || largo ? 12000 : 5000);
    }
    if (!document.getElementById('mmMensaje').hidden) {
        mensaje.t = setTimeout(function () { document.getElementById('mmMensaje').hidden = true; }, 12000);
    }
    // La cita de ratificación se agendó sin el formulario (p. ej. desde recepción): no hay datos que revisar.
    function avisoSinRatificacion(a) {
        var titulo = 'Sin datos de ratificación';
        var paso1 = a.urlNueva
            ? 'Captúrala en <a href="' + esc(a.urlNueva) + '" target="_blank" rel="noopener">Ratificaciones → Nueva Ratificación</a>.'
            : 'Captúrala en <b>Ratificaciones → Nueva Ratificación</b>.';
        var html = '<div class="mm-aviso">' +
            '<p>La cita <b>' + esc(a.folio) + '</b> se agendó sin llenar el formulario de ratificación (por ejemplo, desde recepción), por eso no hay información que mostrar.</p>' +
            '<p><b>Qué hacer:</b></p><ol><li>' + paso1 + '</li><li>Busca la ratificación en el apartado de <b>Confirmadas</b> y concluye.</li><li>Regresa a Mi módulo y da clic en <b>Terminar</b>.</li></ol></div>';
        if (typeof swal === 'function') {
            swal({ title: titulo, text: html, html: true, type: 'warning', confirmButtonText: 'Entendido' });
        } else {
            window.alert(titulo + '\n\nLa cita ' + a.folio + ' se agendó sin llenar el formulario de ratificación (por ejemplo, desde recepción).\n' +
                '1. Captúrala en Ratificaciones → Nueva Ratificación.\n2. Busca la ratificación en el apartado de Confirmadas y concluye.\n3. Regresa a Mi módulo y da clic en Terminar.');
        }
    }
    function confirmar(titulo, texto, si) {
        if (typeof swal === 'function') {
            swal({ title: titulo, text: texto, type: 'warning', showCancelButton: true,
                   confirmButtonText: 'Sí', cancelButtonText: 'Cancelar' }, function (ok) { if (ok) { si(); } });
        } else if (window.confirm(titulo + '\n' + texto)) {
            si();
        }
    }
    // cuerpo: datos que acompañan la acción (la razón al terminar). Regresa la respuesta.
    function ejecutar(boton, cuerpo) {
        var accion = boton.getAttribute('data-accion');
        var cabeceras = { 'Accept': 'application/json', 'X-CSRF-TOKEN': TOKEN, 'X-Requested-With': 'XMLHttpRequest' };
        if (cuerpo) { cabeceras['Content-Type'] = 'application/json'; }
        boton.disabled = true;
        return fetch(URL_ACCION.replace('__ID__', boton.getAttribute('data-id')).replace('__ACCION__', accion), {
            method: 'POST',
            headers: cabeceras,
            body: cuerpo ? JSON.stringify(cuerpo) : undefined
        })
            .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j, status: r.status }; }); })
            .then(function (res) {
                // Ratificación con turno ligado: se abre su formulario para revisarlo.
                if (res.ok && res.j.ir) { window.location.href = res.j.ir; return; }
                if (res.ok && res.j.aviso) { avisoSinRatificacion(res.j.aviso); }
                if (res.ok) { mensaje(res.j.mensaje || 'Listo.', false, accion === 'terminar' && /Confirmadas/.test(res.j.mensaje || '')); }
                else if (res.status === 419) { mensaje('La sesión expiró; recarga la página.', true); }
                else { mensaje(res.j.message || 'No se pudo completar la acción.', true); }
                actualizar();
                return res;
            })
            .catch(function () { mensaje('Sin conexión; intenta de nuevo.', true); boton.disabled = false; return null; });
    }

    // Terminar una solicitud o asesoría: se pide por qué terminó (App\Support\MotivoTermino).
    var formTermino = document.getElementById('mmFormTermino');
    var modalTermino = formTermino && window.bootstrap ? bootstrap.Modal.getOrCreateInstance(document.getElementById('mmModalTermino')) : null;
    var botonTermino = null;
    function terminoOtra() {
        var sel = formTermino.querySelector('input[name="motivo_termino"]:checked');
        var otra = !!sel && sel.value === 'otra';
        document.getElementById('mmTerminoTexto').required = otra;
        document.getElementById('mmTerminoTextoEtiqueta').textContent = otra ? '¿Cuál fue la razón? (obligatorio)' : 'Comentario (opcional)';
    }
    function terminoError(texto) {
        var e = document.getElementById('mmTerminoError');
        e.textContent = texto || '';
        e.hidden = !texto;
    }
    function pedirMotivo(boton, folio) {
        botonTermino = boton;
        formTermino.reset();
        terminoOtra();
        terminoError('');
        formTermino.querySelector('button[type="submit"]').disabled = false;
        document.getElementById('mmTerminoFolio').textContent = folio;
        modalTermino.show();
    }
    if (modalTermino) {
        formTermino.addEventListener('change', function () { terminoOtra(); terminoError(''); });
        formTermino.addEventListener('submit', function (e) {
            e.preventDefault();
            var sel = formTermino.querySelector('input[name="motivo_termino"]:checked');
            var texto = document.getElementById('mmTerminoTexto');
            if (!sel) { terminoError('Elige por qué terminó la atención.'); return; }
            if (sel.value === 'otra' && !texto.value.trim()) { terminoError('Escribe cuál fue la razón.'); texto.focus(); return; }
            var enviar = formTermino.querySelector('button[type="submit"]');
            enviar.disabled = true;
            ejecutar(botonTermino, { motivo_termino: sel.value, motivo_termino_texto: texto.value.trim() }).then(function (res) {
                enviar.disabled = false;
                if (res && res.ok) { modalTermino.hide(); }
                else if (res) { terminoError((res.j && res.j.message) || 'No se pudo terminar la atención.'); }
            });
        });
    }
    // "Enviar a casos de excepción" (MiModuloController::enviarExcepcion).
    var formExcepcion = document.getElementById('mmFormExcepcion');
    var modalExcepcion = formExcepcion && window.bootstrap ? bootstrap.Modal.getOrCreateInstance(document.getElementById('mmModalExcepcion')) : null;
    var citaExcepcion = null;
    function excepcionError(texto) {
        var e = document.getElementById('mmExcepcionError');
        e.textContent = texto || '';
        e.hidden = !texto;
    }
    // Valor marcado de un grupo de radios del modal ('' si ninguno).
    function radioExcepcion(nombre) {
        var r = formExcepcion.querySelector('input[name="' + nombre + '"]:checked');
        return r ? r.value : '';
    }
    function valorExcepcion(id) { return document.getElementById(id).value.trim(); }
    // El nombre del jefe sólo con "Sí"; el "¿Cuál?" sólo con "Otro".
    function mostrarExtrasExcepcion() {
        document.getElementById('mmExcepcionJefe').hidden = radioExcepcion('conoce_jefe') !== '1';
        document.getElementById('mmExcepcionSituacionOtro').hidden = radioExcepcion('situacion_laboral') !== 'otro';
    }
    function pedirExcepcion(id, folio) {
        citaExcepcion = id;
        formExcepcion.reset();
        mostrarExtrasExcepcion();
        excepcionError('');
        formExcepcion.querySelector('button[type="submit"]').disabled = false;
        document.getElementById('mmExcepcionFolio').textContent = folio;
        modalExcepcion.show();
    }
    if (modalExcepcion) {
        formExcepcion.addEventListener('change', function () { excepcionError(''); mostrarExtrasExcepcion(); });
        formExcepcion.addEventListener('submit', function (e) {
            e.preventDefault();
            var tipos = Array.prototype.map.call(formExcepcion.querySelectorAll('input[name="tipos[]"]:checked'), function (i) { return i.value; });
            var descripcion = document.getElementById('mmExcepcionDescripcion');
            if (!tipos.length) { excepcionError('Marca al menos un tipo de situación.'); return; }
            if (!descripcion.value.trim()) { excepcionError('Escribe brevemente qué pasó.'); descripcion.focus(); return; }
            var enviar = formExcepcion.querySelector('button[type="submit"]');
            enviar.disabled = true;
            fetch(URL_EXCEPCION.replace('__ID__', citaExcepcion), {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-TOKEN': TOKEN, 'X-Requested-With': 'XMLHttpRequest' },
                body: JSON.stringify({
                    tipos: tipos,
                    descripcion: descripcion.value.trim(),
                    nota: valorExcepcion('mmExcepcionNota'),
                    empresa: valorExcepcion('mmExcepcionEmpresa'),
                    area_adscripcion: valorExcepcion('mmExcepcionArea'),
                    puesto: valorExcepcion('mmExcepcionPuesto'),
                    conoce_jefe: radioExcepcion('conoce_jefe'),
                    jefe_inmediato: radioExcepcion('conoce_jefe') === '1' ? valorExcepcion('mmExcepcionJefe') : '',
                    frecuencia: radioExcepcion('frecuencia'),
                    situacion_laboral: radioExcepcion('situacion_laboral'),
                    situacion_otro: radioExcepcion('situacion_laboral') === 'otro' ? valorExcepcion('mmExcepcionSituacionOtro') : '',
                    resultado: radioExcepcion('resultado')
                })
            })
                .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j, status: r.status }; }); })
                .then(function (res) {
                    enviar.disabled = false;
                    if (res.ok) { modalExcepcion.hide(); mensaje(res.j.mensaje || 'Enviado.'); actualizar(); return; }
                    if (res.status === 419) { excepcionError('La sesión expiró; recarga la página.'); return; }
                    var errores = res.j.errors ? Object.keys(res.j.errors).map(function (k) { return res.j.errors[k][0]; }) : [];
                    excepcionError(errores[0] || res.j.message || 'No se pudo enviar.');
                })
                .catch(function () { enviar.disabled = false; excepcionError('Sin conexión; intenta de nuevo.'); });
        });
    }
    // "Caso de excepción": primero se elige entre retornar al departamento o atender de todos modos.
    var elModalExcOpcion = document.getElementById('mmModalExcOpcion');
    var modalExcOpcion = elModalExcOpcion && modalExcepcion ? bootstrap.Modal.getOrCreateInstance(elModalExcOpcion) : null;
    var excOpcion = { id: null, folio: '', alFormato: false };
    function excVer(id, visible) { document.getElementById(id).hidden = !visible; }
    function excOpcionError(texto) {
        var e = document.getElementById('mmExcOpcionError');
        e.textContent = texto || '';
        e.hidden = !texto;
    }
    // paso: 'opciones', 'sinHorario' o 'nuevoHorario'.
    function excPaso(paso) {
        excVer('mmExcOpciones', paso === 'opciones');
        excVer('mmExcSinHorario', paso === 'sinHorario');
        excVer('mmExcNuevoHorario', paso === 'nuevoHorario');
        excVer('mmExcIrFormato', paso === 'sinHorario');
        excVer('mmExcListo', paso === 'nuevoHorario');
        excVer('mmExcCancelar', paso !== 'nuevoHorario');
    }
    function elegirExcepcion(id, folio) {
        var cita = (datos && datos.citas || []).filter(function (c) { return String(c.id) === String(id); })[0];
        // Ya atendida: sólo se puede llenar el formato.
        var puedeRetornar = !!cita && vigente(cita);
        excOpcion = { id: id, folio: folio, alFormato: false };
        document.getElementById('mmExcOpcionFolio').textContent = folio;
        document.getElementById('mmExcRetornar').disabled = !puedeRetornar;
        excVer('mmExcRetornarNota', !puedeRetornar);
        document.getElementById('mmExcAtender').disabled = false;
        excOpcionError('');
        excPaso('opciones');
        modalExcOpcion.show();
    }
    // Cambia al formulario cuando el primer modal termine de cerrarse (dos fondos oscuros se encimarían).
    function excIrAlFormulario() {
        excOpcion.alFormato = true;
        modalExcOpcion.hide();
    }
    if (modalExcOpcion) {
        elModalExcOpcion.addEventListener('hidden.bs.modal', function () {
            if (excOpcion.alFormato) {
                excOpcion.alFormato = false;
                pedirExcepcion(excOpcion.id, excOpcion.folio);
            }
        });
        document.getElementById('mmExcAtender').addEventListener('click', excIrAlFormulario);
        document.getElementById('mmExcIrFormato').addEventListener('click', excIrAlFormulario);
        document.getElementById('mmExcRetornar').addEventListener('click', function () {
            var retornar = this;
            var atender = document.getElementById('mmExcAtender');
            retornar.disabled = true;
            atender.disabled = true;
            excOpcionError('');
            fetch(URL_EXCEPCION_DEPTO.replace('__ID__', excOpcion.id), {
                method: 'POST',
                headers: { 'Accept': 'application/json', 'X-CSRF-TOKEN': TOKEN, 'X-Requested-With': 'XMLHttpRequest' }
            })
                .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j, status: r.status }; }); })
                .then(function (res) {
                    retornar.disabled = false;
                    atender.disabled = false;
                    if (res.ok && res.j.horario) {
                        var h = res.j.horario;
                        document.getElementById('mmExcHorarioHora').textContent = h.hora + (h.hora_fin ? ' – ' + h.hora_fin : '');
                        document.getElementById('mmExcHorarioDonde').textContent = h.modulo + (h.persona ? ' · la atiende ' + h.persona : '');
                        excPaso('nuevoHorario');
                        mensaje(res.j.mensaje || 'Se retornó al departamento.', false, true);
                        actualizar();
                        return;
                    }
                    if (res.status === 409 && res.j.sinHorario) {
                        document.getElementById('mmExcSinHorarioTexto').textContent = res.j.message || 'Tienes que atender tú el caso.';
                        excPaso('sinHorario');
                        return;
                    }
                    if (res.status === 419) { excOpcionError('La sesión expiró; recarga la página.'); return; }
                    excOpcionError(res.j.message || 'No se pudo retornar al departamento.');
                })
                .catch(function () { retornar.disabled = false; atender.disabled = false; excOpcionError('Sin conexión; intenta de nuevo.'); });
        });
    }
    // Un solo escuchador: los botones se repintan en cada actualización.
    document.querySelector('.tn .section-body').addEventListener('click', function (e) {
        var boton = e.target.closest('button[data-accion]');
        if (!boton || boton.disabled) { return; }
        var folio = boton.getAttribute('data-folio');
        var accion = boton.getAttribute('data-accion');
        if (accion === 'excepcion') {
            if (modalExcOpcion) { elegirExcepcion(boton.getAttribute('data-id'), folio); }
            else if (modalExcepcion) { pedirExcepcion(boton.getAttribute('data-id'), folio); }
        } else if (accion === 'ausente') {
            confirmar('¿No se presentó?', 'El folio ' + folio + ' quedará como expirado y saldrá de la pantalla.', function () { ejecutar(boton); });
        } else if (accion === 'terminar') {
            var cita = (datos.citas || []).filter(function (x) { return String(x.id) === boton.getAttribute('data-id'); })[0];
            if (cita && cita.pideMotivo && modalTermino) {
                pedirMotivo(boton, folio);
            } else {
                confirmar('¿Terminar la atención?', 'El folio ' + folio + ' quedará como atendido.', function () { ejecutar(boton); });
            }
        } else {
            ejecutar(boton);
        }
    });

    // "Continuar como Solicitud" (asesoría): confirma antes de ir a la captura.
    document.querySelector('.tn .section-body').addEventListener('submit', function (e) {
        var form = e.target.closest('form[data-continuar]');
        if (!form || form.dataset.confirmado) { return; }
        e.preventDefault();
        confirmar('¿Continuar como solicitud?', 'Se abrirá la captura de la solicitud con los datos de la asesoría ' + form.getAttribute('data-continuar') + '. Al guardarla, la cita quedará como atendida.', function () {
            form.dataset.confirmado = '1';
            // La lista se repinta cada 20 s: si ya no está en la página, se vuelve a poner para enviarlo.
            if (!form.isConnected) { form.hidden = true; document.body.appendChild(form); }
            form.submit();
        });
    });

    pintar();
    setInterval(actualizar, 20000);
    @if (session('aviso_ratificacion'))
        avisoSinRatificacion(@json(session('aviso_ratificacion')));
    @endif

    // Fase 3: las notificaciones del sistema operativo piden permiso con un clic.
    var permiso = document.getElementById('mmPermiso');
    if ('Notification' in window && Notification.permission === 'default') {
        permiso.hidden = false;
        permiso.addEventListener('click', function () {
            Notification.requestPermission().then(function () { permiso.hidden = true; });
        });
    }
})();
</script>
@endif
@endsection
