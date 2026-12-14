@extends('layouts.app')
@section('title', 'Por notificar')

{{--
    "Por notificar" del notificador (AtenderNotificacionesController::porAtender):
    un renglón por expediente con citados que tiene asignados y siguen
    pendientes. "Atender" abre sus citados para marcar cuáles se atienden con
    la misma diligencia; lo marcado viaja al formulario (notificaciones.atender).
--}}

@php
    $urlCon = fn (array $cambios) => route('notificaciones.por_atender', array_filter(
        array_merge(request()->only(['buscar', 'orden', 'plazo']), $cambios),
        fn ($v) => $v !== null && $v !== ''
    ));
    $ordenesVista = [
        'recientes' => 'Asignados más recientes',
        'audiencia' => 'Audiencia más próxima',
        'antiguos'  => 'Asignados más antiguos',
        'nue'       => 'Expediente',
    ];
    $plazos = [
        ''           => 'Todos',
        'urgentes'   => 'Urgentes (2 días o menos)',
        'proximos'   => 'En 3 a 5 días',
        'con_tiempo' => 'Con más tiempo',
    ];
    // Mismo domicilio = misma visita: si todos comparten domicilio se muestra una vez.
    $claveDomicilio = fn ($c) => mb_strtoupper(preg_replace('/\s+/', ' ', trim(implode(' ', [
        $c->tipo_vialidad, $c->calle, $c->n_ext, $c->n_int, $c->colonia, $c->municipio,
    ]))));
@endphp

@section('page_css')
    @include('notificaciones._estilos')
    <style>
        .at-filtros { display: grid; grid-template-columns: minmax(0, 2fr) minmax(0, 1fr) auto; gap: 12px; align-items: end; }
        @media (max-width: 768px) { .at-filtros { grid-template-columns: 1fr; } }
        .at-filtros label { display: block; font-size: 11.5px; font-weight: 600; color: var(--tn-tenue); margin-bottom: 4px; }
        .at-buscar { position: relative; }
        .at-buscar i { position: absolute; left: 12px; top: 50%; transform: translateY(-50%); color: var(--tn-tenue); }
        .at-buscar input { padding-left: 36px; }

        .at-atajos { display: flex; flex-wrap: wrap; gap: 6px; margin-top: 12px; }
        .at-atajo {
            padding: 4px 12px; border-radius: 999px; border: 1px solid var(--tn-borde); background: #fff;
            color: var(--tn-suave); font-size: 12.5px; font-weight: 600; text-decoration: none;
        }
        .at-atajo:hover { border-color: var(--tn-verde-claro); color: var(--tn-verde); }
        .at-atajo.is-activo { background: var(--tn-verde); border-color: var(--tn-verde); color: #fff; }

        .at-encabezado { display: flex; align-items: baseline; justify-content: space-between; gap: 12px; flex-wrap: wrap; margin-bottom: 4px; }
        .at-encabezado h4 { margin: 0; font-size: 18px; font-weight: 700; color: var(--tn-tinta); }
        .at-encabezado span { font-size: 13px; color: var(--tn-tenue); }

        .nt-tabla td { padding-top: 10px; padding-bottom: 10px; }
        .at-fecha { display: block; font-weight: 600; white-space: nowrap; font-variant-numeric: tabular-nums; }
        .at-hora { display: block; font-size: 12px; color: var(--tn-tenue); white-space: nowrap; margin-bottom: 4px; }
        .at-principal { display: block; font-weight: 700; color: var(--tn-tinta); line-height: 1.25; max-width: 260px; }
        .at-nombres { list-style: none; margin: 0; padding: 0; display: grid; gap: 4px; }
        .at-nombres li { display: flex; gap: 6px; align-items: baseline; }
        .at-mas { font-size: 12px; color: var(--tn-tenue); font-weight: 600; }
        .at-cuantos {
            display: inline-grid; place-items: center; min-width: 26px; height: 26px; padding: 0 8px; border-radius: 999px;
            background: #FBF4E1; color: #8A6A12; font-weight: 800; font-size: 13px; font-variant-numeric: tabular-nums;
        }

        /* Botón principal con su color pese a style.css (mismo truco que .au-boton de Audiencias). */
        .at-boton {
            --bs-btn-color: #fff; --bs-btn-bg: #1E7B3C; --bs-btn-border-color: #1E7B3C;
            --bs-btn-hover-color: #fff; --bs-btn-hover-bg: #186632; --bs-btn-hover-border-color: #186632;
            --bs-btn-active-color: #fff; --bs-btn-active-bg: #13522A; --bs-btn-active-border-color: #13522A;
            --bs-btn-disabled-color: #fff; --bs-btn-disabled-bg: #1E7B3C; --bs-btn-disabled-border-color: #1E7B3C;
            font-weight: 600; white-space: nowrap;
        }
        .btn.at-boton:not(.btn-social):not(.btn-social-icon):focus { background-color: #1E7B3C; border-color: #1E7B3C !important; color: #fff; }
        .btn.at-boton:not(.btn-social):not(.btn-social-icon):hover { background-color: #186632; border-color: #186632 !important; color: #fff; }
        .btn.at-boton:not(.btn-social):not(.btn-social-icon):active { background-color: #13522A; border-color: #13522A !important; color: #fff; }
        .btn.at-boton:focus-visible { outline: 2px solid #186632; outline-offset: 2px; }

        /* Modal: lista de citados para marcar. */
        .at-ayuda { font-size: 14px; color: var(--tn-suave); margin: 0 0 12px; }
        .at-todos { display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 8px 12px; margin-bottom: 10px; border-radius: 10px; background: var(--tn-fondo); font-size: 13.5px; }
        .at-todos[hidden] { display: none; }
        .at-todos label { font-weight: 600; color: var(--tn-tinta); cursor: pointer; }
        .at-todos span { color: var(--tn-tenue); font-weight: 600; }
        .at-lista { display: grid; gap: 8px; }
        .at-citado {
            display: grid; grid-template-columns: auto minmax(0, 1fr) auto; gap: 12px; align-items: start;
            padding: 12px 14px; border: 1px solid var(--tn-borde); border-radius: 12px; background: #fff; transition: border-color .15s, background .15s;
        }
        .at-citado.is-marcado { border-color: var(--tn-verde); background: #F2F6F6; box-shadow: inset 0 0 0 1px var(--tn-verde); }
        .at-citado .form-check-input { width: 1.35em; height: 1.35em; margin-top: 2px; cursor: pointer; }
        .at-citado .form-check-input:checked { background-color: var(--tn-verde); border-color: var(--tn-verde); }
        .at-citado__cuerpo { cursor: pointer; margin: 0; min-width: 0; }
        .at-citado__nombre { display: block; font-weight: 700; color: var(--tn-tinta); line-height: 1.3; margin-bottom: 4px; }
        .at-citado__chips { display: flex; flex-wrap: wrap; gap: 6px; margin-bottom: 6px; }
        .at-citado__dato { display: block; font-size: 12.5px; color: var(--tn-suave); margin-top: 4px; }
        .at-citado .nt-direccion { max-width: none; min-width: 0; font-size: 13.5px; color: var(--tn-tinta); }
        .at-citado__ver { color: var(--tn-verde-claro); font-size: 18px; line-height: 1; padding: 2px; }
        .at-citado__ver:hover { color: var(--tn-verde); }
    </style>
@endsection

@section('content')
    <section class="section tn">
        <div class="section-header d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div>
                <a href="{{ route('index_notificaciones') }}" class="text-decoration-none small" style="color: var(--tn-verde-claro);">
                    <i class="bi bi-arrow-left"></i> Notificaciones
                </a>
                <h3 class="page__heading mb-0">Por notificar</h3>
                <span class="small" style="color: var(--tn-tenue);">Expedientes con citados que tienes asignados. Elige uno para atender a sus citados.</span>
            </div>
            <a href="{{ route('Historial_Notificacador') }}" class="btn btn-outline-secondary"><i class="bi bi-person-check me-1"></i> Mis notificaciones</a>
        </div>

        <div class="section-body">
            @if (session('success'))
                <div class="alert alert-success alert-dismissible fade show mb-3" role="alert">
                    <i class="bi bi-check-circle-fill me-1"></i> {{ session('success') }}
                    @if (session('documentos_notificacion'))
                        <div class="mt-2 d-flex flex-wrap gap-2">
                            @foreach (session('documentos_notificacion') as $doc)
                                <a class="btn btn-sm btn-success" href="{{ $doc['url'] }}" target="_blank" rel="noopener"><i class="bi bi-file-earmark-pdf me-1"></i> {{ $doc['nombre'] }}</a>
                            @endforeach
                        </div>
                    @endif
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
                </div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger alert-dismissible fade show mb-3" role="alert">
                    {{ session('error') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
                </div>
            @endif

            <div class="tn-tarjeta">
                {{-- Filtros en el servidor. GET: la URL guarda la vista. --}}
                <form action="{{ route('notificaciones.por_atender') }}" method="GET" id="atFiltros">
                    @if ($plazo)<input type="hidden" name="plazo" value="{{ $plazo }}">@endif
                    <div class="at-filtros">
                        <div>
                            <label for="atBuscar">Buscar</label>
                            <div class="at-buscar">
                                <i class="bi bi-search" aria-hidden="true"></i>
                                <input type="search" id="atBuscar" name="buscar" class="form-control" placeholder="Expediente, solicitante, citado o domicilio" value="{{ request('buscar') }}">
                            </div>
                        </div>
                        <div>
                            <label for="atOrden">Ordenar</label>
                            <select id="atOrden" name="orden" class="form-select">
                                @foreach ($ordenesVista as $clave => $texto)
                                    <option value="{{ $clave }}" @selected($orden === $clave)>{{ $texto }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn tn-boton-dorado"><i class="bi bi-funnel me-1"></i> Filtrar</button>
                            @if (request('buscar') || $plazo || $orden !== 'recientes')
                                <a href="{{ route('notificaciones.por_atender') }}" class="btn btn-outline-secondary" title="Quitar filtros">Limpiar</a>
                            @endif
                        </div>
                    </div>

                    <div class="at-atajos" aria-label="Plazo para notificar">
                        @foreach ($plazos as $clave => $texto)
                            <a class="at-atajo {{ (string) $plazo === $clave ? 'is-activo' : '' }}" href="{{ $urlCon(['plazo' => $clave ?: null]) }}">{{ $texto }}</a>
                        @endforeach
                    </div>
                </form>
            </div>

            <div class="tn-tarjeta mt-3">
                <div class="at-encabezado" aria-live="polite">
                    <h4>{{ $plazos[(string) $plazo] === 'Todos' ? 'Expedientes por notificar' : $plazos[(string) $plazo] }}</h4>
                    <span>
                        {{ number_format($expedientes->total()) }} {{ $expedientes->total() === 1 ? 'expediente' : 'expedientes' }}
                        · {{ number_format($totalCitados) }} {{ $totalCitados === 1 ? 'citado' : 'citados' }}@if(request('buscar')) que coinciden con "{{ request('buscar') }}"@endif
                    </span>
                </div>

                @if ($expedientes->isEmpty())
                    <div class="nt-vacio">
                        <i class="bi bi-inbox" aria-hidden="true"></i>
                        {{ request('buscar') || $plazo ? 'No hay expedientes con estos filtros.' : 'No tienes notificaciones pendientes.' }}
                    </div>
                @else
                    <div class="table-responsive mt-2">
                        <table class="table table-hover nt-tabla w-100">
                            <thead>
                                <tr>
                                    <th>Expediente</th>
                                    <th>Audiencia</th>
                                    <th>Solicitante</th>
                                    <th>Citados por notificar</th>
                                    <th>Domicilio</th>
                                    <th class="text-center">Acción</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($expedientes as $e)
                                    @php
                                        $domicilios = $e->citados->unique($claveDomicilio);
                                        $tipos = $e->citados->pluck('tipo_notificacion')->filter()->unique();
                                    @endphp
                                    <tr>
                                        <td>
                                            <span class="nt-nue">{{ $e->NUE ?: 'Sin expediente' }}</span>
                                            <span class="nt-sub">{{ $e->delegacion }}</span>
                                        </td>
                                        <td>
                                            @if ($e->audiencia)
                                                <span class="at-fecha">{{ \Illuminate\Support\Carbon::parse($e->audiencia->fecha_audiencia)->format('d-m-Y') }}</span>
                                                @if ($e->audiencia->hora_audiencia)
                                                    <span class="at-hora">{{ substr((string) $e->audiencia->hora_audiencia, 0, 5) }} hrs.</span>
                                                @endif
                                            @endif
                                            <span class="nt-estatus nt-estatus--{{ $e->plazo['color'] }}">{{ $e->plazo['texto'] }}</span>
                                        </td>
                                        <td><span class="at-principal">{{ $e->solicitante ?: 'Sin solicitante' }}</span></td>
                                        <td>
                                            <ul class="at-nombres">
                                                @foreach ($e->citados->take(2) as $c)
                                                    <li><span class="nt-citado" title="{{ $c->nombre_completo }}">{{ $c->nombre_completo }}</span></li>
                                                @endforeach
                                            </ul>
                                            @if ($e->citados->count() > 2)
                                                <span class="at-mas">y {{ $e->citados->count() - 2 }} más</span>
                                            @endif
                                            <div class="d-flex flex-wrap gap-1 mt-1">
                                                @foreach ($tipos as $tipo)
                                                    <span class="nt-tipo {{ $tipo === 'Multa' ? 'nt-tipo--multa' : '' }}">{{ $tipo }}</span>
                                                @endforeach
                                            </div>
                                        </td>
                                        <td>
                                            @if ($domicilios->count() === 1)
                                                @include('notificaciones._direccion', ['n' => $domicilios->first()])
                                            @else
                                                <span class="fw-semibold">{{ $domicilios->count() }} domicilios distintos</span>
                                                <span class="nt-sub">{{ $e->citados->pluck('municipio')->filter()->unique()->implode(' · ') }}</span>
                                            @endif
                                        </td>
                                        <td class="text-center">
                                            <button type="button" class="btn btn-sm at-boton"
                                                    data-bs-toggle="modal" data-bs-target="#atExpediente"
                                                    data-solicitud="{{ $e->id_solicitud }}" data-nue="{{ $e->NUE }}" data-solicitante="{{ $e->solicitante }}">
                                                <i class="bi bi-pencil-square me-1"></i> Atender
                                                <span class="at-cuantos ms-1" aria-label="{{ $e->citados->count() }} citados">{{ $e->citados->count() }}</span>
                                            </button>

                                            {{-- Citados del expediente para el modal (se clonan al abrirlo). --}}
                                            <template id="atCitados{{ $e->id_solicitud }}">
                                                @foreach ($e->citados as $c)
                                                    <div class="at-citado">
                                                        <input class="form-check-input" type="checkbox" name="citados[]" value="{{ $c->id }}" id="atC{{ $c->id }}" @checked($e->citados->count() === 1)>
                                                        <label class="at-citado__cuerpo" for="atC{{ $c->id }}">
                                                            <span class="at-citado__nombre">{{ $c->nombre_completo }}</span>
                                                            <span class="at-citado__chips">
                                                                @if ($c->tipo_notificacion)
                                                                    <span class="nt-tipo {{ $c->tipo_notificacion === 'Multa' ? 'nt-tipo--multa' : '' }}">{{ $c->tipo_notificacion }}</span>
                                                                @endif
                                                                @if ($c->fecha_audiencia)
                                                                    @php $p = \App\Http\Controllers\AtenderNotificacionesController::plazo($c->fecha_audiencia); @endphp
                                                                    <span class="nt-estatus nt-estatus--{{ $p['color'] }}">Audiencia {{ \Illuminate\Support\Carbon::parse($c->fecha_audiencia)->format('d-m-Y') }}</span>
                                                                @endif
                                                            </span>
                                                            @include('notificaciones._direccion', ['n' => $c])
                                                            @if ($c->referencia)
                                                                <span class="at-citado__dato"><i class="bi bi-signpost me-1" aria-hidden="true"></i>{{ $c->referencia }}</span>
                                                            @endif
                                                        </label>
                                                        <a class="at-citado__ver" href="{{ route('seer_detalles', $c->id) }}" target="_blank" rel="noopener" title="Ver detalles del citado" aria-label="Ver detalles de {{ $c->nombre_completo }}">
                                                            <i class="bi bi-box-arrow-up-right" aria-hidden="true"></i>
                                                        </a>
                                                    </div>
                                                @endforeach
                                            </template>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>

                    <div class="nt-pie">
                        <span>Mostrando {{ number_format($expedientes->firstItem()) }}–{{ number_format($expedientes->lastItem()) }} de {{ number_format($expedientes->total()) }}</span>
                        @include('turnos._paginacion', ['pagina' => $expedientes])
                    </div>
                @endif
            </div>
        </div>
    </section>
@endsection

@push('modals')
    {{-- Citados del expediente: se marcan los que se atienden con la misma diligencia. --}}
    <div class="modal fade" id="atExpediente" tabindex="-1" aria-labelledby="atExpedienteTitulo" aria-hidden="true">
        <div class="modal-dialog modal-lg modal-dialog-scrollable modal-fullscreen-sm-down">
            <form class="modal-content tn" method="GET" action="{{ route('notificaciones.atender') }}" id="atExpedienteForm">
                <div class="modal-header">
                    <div>
                        <h5 class="modal-title" id="atExpedienteTitulo">Expediente</h5>
                        <small id="atExpedienteSub" style="color: #8A9899;"></small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <p class="at-ayuda">
                        Marca los citados que vas a atender con la <strong>misma diligencia</strong> (misma visita y domicilio).
                        Lo que captures se guardará igual para todos los que marques.
                    </p>
                    <div class="at-todos" id="atTodosCaja" hidden>
                        <div class="form-check m-0">
                            <input type="checkbox" class="form-check-input" id="atTodos">
                            <label class="form-check-label" for="atTodos">Marcar todos</label>
                        </div>
                        <span id="atConteo" aria-live="polite"></span>
                    </div>
                    <div class="at-lista" id="atLista"></div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn at-boton" id="atAtender" disabled>
                        <i class="bi bi-pencil-square me-1" aria-hidden="true"></i> <span>Atender</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
@endpush

@section('scripts')
    <script>
    document.addEventListener('DOMContentLoaded', function () {
        'use strict';

        // Elegir un orden ya filtra; no hace falta el botón.
        var orden = document.getElementById('atOrden');
        if (orden) orden.addEventListener('change', function () { orden.form.submit(); });

        var modal = document.getElementById('atExpediente');
        if (!modal) return;
        var lista = document.getElementById('atLista');
        var todos = document.getElementById('atTodos');
        var todosCaja = document.getElementById('atTodosCaja');
        var conteo = document.getElementById('atConteo');
        var boton = document.getElementById('atAtender');

        function casillas() { return Array.prototype.slice.call(lista.querySelectorAll('input[name="citados[]"]')); }

        function pintar() {
            var todas = casillas();
            var marcadas = todas.filter(function (c) { return c.checked; }).length;
            todas.forEach(function (c) { c.closest('.at-citado').classList.toggle('is-marcado', c.checked); });
            todos.checked = todas.length > 0 && marcadas === todas.length;
            todos.indeterminate = marcadas > 0 && marcadas < todas.length;
            conteo.textContent = marcadas + ' de ' + todas.length + ' marcados';
            boton.disabled = marcadas === 0;
            boton.querySelector('span').textContent = marcadas > 1 ? 'Atender ' + marcadas + ' citados' : 'Atender';
        }

        modal.addEventListener('show.bs.modal', function (evento) {
            var origen = evento.relatedTarget;
            if (!origen) return;
            var plantilla = document.getElementById('atCitados' + origen.getAttribute('data-solicitud'));
            lista.replaceChildren(plantilla.content.cloneNode(true));
            document.getElementById('atExpedienteTitulo').textContent = 'Expediente ' + (origen.getAttribute('data-nue') || '');
            document.getElementById('atExpedienteSub').textContent = origen.getAttribute('data-solicitante') || '';
            todosCaja.hidden = casillas().length < 2;
            pintar();
        });

        lista.addEventListener('change', pintar);
        todos.addEventListener('change', function () {
            casillas().forEach(function (c) { c.checked = todos.checked; });
            pintar();
        });
        document.getElementById('atExpedienteForm').addEventListener('submit', function () {
            boton.disabled = true;
        });
    });
    </script>
@endsection
