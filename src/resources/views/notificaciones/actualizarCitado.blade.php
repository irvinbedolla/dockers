@extends('layouts.app')
@section('title', 'Atender notificación')

{{--
    Diligencia del notificador (AtenderNotificacionesController::formulario).
    Lo capturado se guarda igual en todos los citados que se marcaron en
    "Por notificar" (van en citados[]).

    "Revisar y guardar" no envía: valida y abre un resumen con lo que se va a
    guardar y la vista previa de los documentos que se generan
    (notificaciones.atender.vista_previa, que no guarda nada). Sólo
    "Confirmar y guardar" envía el formulario a seer.cambioEstatus.

    Qué bloques se ven depende de lo elegido (reglas en el script). Un bloque
    oculto deshabilita sus campos: ni se validan ni se envían (quedan vacíos).
--}}

@php
    $quienAtiende = [
        'CITADO O REPRESENTANTE' => 'El citado o representante legal',
        'OTRA PERSONA'           => 'Otra persona',
        'NADIE'                  => 'Nadie',
        'EXHORTO'                => 'Exhorto',
    ];
    // Valores de App\Support\Sinotifico\Catalogos (el servidor sólo acepta esos).
    $medios = [
        'PLACAS OFICIALES' => 'Placas oficiales', 'NÚMERO VISIBLE' => 'Número visible', 'NUMERACIÓN CONSISTENTE' => 'Numeración consistente',
        'INFORMES DE VECINOS' => 'Informes de vecinos', 'RÓTULOS VISIBLES' => 'Rótulos visibles',
    ];
    $vialidades = [
        'AMPLIACION' => 'Ampliación', 'ANDADOR' => 'Andador', 'AUTOPISTA' => 'Autopista', 'AVENIDA' => 'Avenida', 'BOULEVARD' => 'Boulevard',
        'CALLE' => 'Calle', 'CALLEJÓN' => 'Callejón', 'CALZADA' => 'Calzada', 'CARRETERA' => 'Carretera', 'CERRADA' => 'Cerrada',
        'CIRCUITO' => 'Circuito', 'CIRCUNVALACIÓN' => 'Circunvalación', 'CONTINUACIÓN' => 'Continuación', 'CORREDOR' => 'Corredor',
        'DIAGONAL' => 'Diagonal', 'EJE VIAL' => 'Eje vial', 'PERIFÉRICO' => 'Periférico', 'PROLONGACIÓN' => 'Prolongación',
        'PRIVADA' => 'Privada', 'RETORNO' => 'Retorno', 'VIADUCTO' => 'Viaducto',
    ];
    $relaciones = ['RESIDE' => 'Reside', 'TRABAJA' => 'Trabaja'];
    $identificaciones = [
        'NO PROPORCIONA' => 'No proporciona', 'NO ATIENDE PRESENCIALMENTE' => 'No atiende presencialmente (persona no visible)',
        'CREDENCIAL PARA VOTAR' => 'Credencial para votar', 'LICENCIA O PERMISO PARA CONDUCIR' => 'Licencia o permiso para conducir',
        'CREDENCIAL DE IDENTIFICACION LABORAL' => 'Credencial de identificación laboral', 'CREDENCIAL DE INSTITUCIÓN DE SALUD' => 'Credencial de institución de salud',
        'CREDENCIAL DE INSTITUCIÓN ESCOLAR' => 'Credencial de institución escolar', 'CARTILLA DE SERVICIO MILITAR' => 'Cartilla de servicio militar',
        'PASAPORTE' => 'Pasaporte', 'CÉDULA PROFESIONAL' => 'Cédula profesional', 'RFC' => 'RFC', 'OTRA IDENTIFICACIÓN' => 'Otra identificación',
    ];
    $generos = ['MASCULINO' => 'Masculino', 'FEMENINO' => 'Femenino'];
    $firmas = ['NO FIRMA' => 'No firma', 'FIRMA' => 'Firma', 'SELLA' => 'Sella', 'FIRMA Y SELLA' => 'Firma y sella', 'NO APLICA' => 'No aplica'];
    $problemasSeConstituye = [
        'Domicilio'       => ['CERRADO' => 'Cerrado', 'NO ACCESO AL INMUEBLE' => 'No acceso al inmueble'],
        'Número'          => [
            'NO SEÑALA INTERIOR' => 'No señala interior',
            'NÚMERO INTERIOR SEÑALADO NO SE LOCALIZÓ EN DOMICILIO' => 'Número interior señalado no se localizó en domicilio',
            'NO LOGRO LOCALIZAR EL NÚMERO' => 'No logró localizar el número',
            'NO SE LOCALIZA EL INMUEBLE CON NÚMERO, MANZANA, LOTE, ETC. SEALADOS' => 'No se localiza el inmueble con número, manzana, lote, etc. señalados',
        ],
        'Calle'           => ['NO EXISTE EN COLONIA' => 'No existe en colonia'],
        'Colonia'         => ['NO EXISTE EN MUNICIPIO' => 'No existe en municipio'],
        'Alguien atiende' => ['RAZÓN SOCIAL DIVERSA' => 'Razón social diversa'],
        'Otros'           => ['OTROS' => 'Otros'],
    ];
    $problemasNoSeConstituye = [
        'Domicilio incompleto' => ['OMITE NÚMERO' => 'Omite número', 'OMITE VIALIDAD' => 'Omite vialidad', 'OMITE COLONIA' => 'Omite colonia', 'OMITE MUNICIPIO' => 'Omite municipio'],
        'Domicilio'            => ['FUERA DE LA JURISDICCIÓN' => 'Fuera de la jurisdicción'],
        'Copias'               => ['NO HAY COPIAS SUFICIENTES' => 'No hay copias suficientes'],
    ];
    $medioElegido = (array) old('medio', []);
    $cuantos = $citados->count();
    $paraQuienes = $cuantos === 1 ? 'este citado' : "los {$cuantos} citados";
    $ahora = now();
    $citadosJs = $citados->map(fn ($c) => ['id' => $c->id, 'nombre' => $c->nombre_completo, 'tipo' => $c->tipo_notificacion])->values();
@endphp

@section('page_css')
    @include('turnos._cita_estilos')
    @include('notificaciones._estilos')
    <style>
        .at-tarjeta { max-width: 1000px; }
        .at-tarjeta .card-body { padding: 24px; }
        @media (max-width: 576px) { .at-tarjeta .card-body { padding: 16px; } }
        .gc-num i { font-size: 15px; }

        /* Expediente y citados que se atienden. */
        .at-meta { display: grid; grid-template-columns: repeat(auto-fit, minmax(170px, 1fr)); gap: 10px 18px; margin: 0 0 14px; }
        .at-meta dt { font-size: 12.5px; font-weight: 600; color: #8A9899; }
        .at-meta dd { margin: 0; font-weight: 700; color: #2E3C3D; }
        .at-citados { list-style: none; padding: 0; margin: 0 0 10px; display: grid; gap: 8px; }
        .at-citado { padding: 12px 14px; border: 1px solid #E3E8E8; border-radius: 10px; background: #F7F9F9; }
        .at-citado__cabeza { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 8px; margin-bottom: 4px; }
        .at-citado__nombre { font-weight: 700; color: #2E3C3D; line-height: 1.3; }
        .at-citado .nt-direccion { max-width: none; min-width: 0; font-size: 14px; }
        .at-citado__dato { display: block; font-size: 13px; color: #5E6E6F; margin-top: 4px; }
        .at-citado__enlaces { display: flex; flex-wrap: wrap; gap: 4px 16px; margin-top: 6px; font-size: 13px; }
        .at-citado__enlaces a { font-weight: 600; color: var(--color-guinda); text-decoration: none; }
        .at-citado__enlaces a:hover { text-decoration: underline; }
        .at-cambiar { font-size: 13.5px; font-weight: 600; color: var(--color-guinda); text-decoration: none; }

        /* Medios (select2) con el mismo alto y foco que los demás campos. */
        .gc-form .select2-container { width: 100% !important; }
        .gc-form .select2-container--default .select2-selection--multiple {
            min-height: 46px; padding: 4px 8px; border: 1px solid #dee2e6; border-radius: .375rem; font-size: 16px;
        }
        .gc-form .select2-container--default.select2-container--focus .select2-selection--multiple {
            border-color: var(--color-oro); box-shadow: 0 0 0 .2rem rgba(206, 168, 69, .25);
        }
        .gc-form .select2-container--default .select2-selection--multiple .select2-selection__choice {
            background: #F2F6F6; border-color: #C9D3D3; color: #2E3C3D; font-size: 14px; padding: 2px 8px;
        }
        .gc-form.was-validated select:invalid + .select2-container .select2-selection { border-color: #dc3545; }

        .at-ayuda-quien { margin-top: 8px; padding: 8px 12px; border-radius: 8px; background: #F2F6F6; color: #496163; font-size: 13.5px; }
        .at-ayuda-quien.is-exhorto { background: #E4EFF5; color: #2F6F8F; }

        .at-foto { height: 100%; padding: 12px; border: 1px dashed #C9D3D3; border-radius: 10px; }
        .at-foto .form-control { min-height: 0; font-size: 14px; }
        .at-foto__vista { display: block; width: 100%; max-height: 150px; margin-top: 8px; border-radius: 8px; object-fit: cover; }

        /* Resumen antes de guardar. */
        .at-advertencia {
            display: flex; gap: 12px; align-items: flex-start; padding: 12px 16px; margin-bottom: 18px;
            border: 1px solid #EBDDB4; border-radius: 10px; background: #FBF4E1; color: #6B5310; font-size: 14.5px;
        }
        .at-advertencia i { font-size: 22px; line-height: 1; color: #B58A12; }
        .at-res__principal { display: grid; gap: 8px; padding: 12px 14px; margin-bottom: 16px; border: 1px solid #C9D3D3; border-radius: 10px; background: #F2F6F6; }
        .at-res__principal span { display: block; font-size: 12px; font-weight: 600; color: #5E6E6F; }
        .at-res__principal strong { display: block; font-size: 16px; color: #2E3C3D; line-height: 1.3; }
        .at-res__grupo { margin-bottom: 16px; }
        .at-res__grupo h6 { margin: 0 0 6px; font-size: 12.5px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase; color: var(--color-guinda); }
        .at-res__lista { display: grid; grid-template-columns: minmax(110px, 40%) minmax(0, 1fr); gap: 4px 12px; margin: 0; font-size: 13.5px; }
        .at-res__lista dt { font-weight: 600; color: #5E6E6F; }
        .at-res__lista dd { margin: 0; color: #2E3C3D; overflow-wrap: anywhere; }
        .at-res__vacio { color: #8A9899; font-style: italic; }
        .at-res__foto { display: block; width: 96px; height: 96px; margin-top: 4px; border: 1px solid #E3E8E8; border-radius: 8px; object-fit: cover; }

        .at-doc { display: flex; align-items: center; justify-content: space-between; gap: 10px; padding: 10px 12px; margin-bottom: 8px; border: 1px solid #E3E8E8; border-radius: 10px; }
        .at-doc.is-activo { border-color: var(--color-guinda); box-shadow: inset 0 0 0 1px var(--color-guinda); }
        .at-doc__nombre { display: block; font-weight: 700; color: #2E3C3D; line-height: 1.3; }
        .at-doc__tipo { display: block; font-size: 12.5px; color: #1E7B3C; font-weight: 600; }
        .at-doc__sin { display: block; font-size: 12.5px; color: #8A9899; }
        .at-doc .btn { white-space: nowrap; }
        .at-nota-doc { padding: 10px 12px; margin-bottom: 8px; border-radius: 10px; background: #E4EFF5; color: #2F6F8F; font-size: 13.5px; }
        .at-visor { margin-top: 10px; overflow: hidden; border: 1px solid #E3E8E8; border-radius: 10px; }
        .at-visor__barra { display: flex; justify-content: space-between; align-items: center; gap: 8px; min-height: 44px; padding: 6px 12px; background: #F7F9F9; border-bottom: 1px solid #E3E8E8; font-size: 13.5px; }
        .at-visor__cuerpo { position: relative; height: 62vh; min-height: 360px; background: #EEF2F2; }
        .at-visor__cuerpo iframe { display: block; width: 100%; height: 100%; border: 0; }
        .at-visor__estado { position: absolute; inset: 0; display: grid; place-items: center; padding: 16px; text-align: center; color: #5E6E6F; font-size: 14px; }
        .at-visor__estado.is-error { color: #A3162E; }
        .at-visor__estado:empty { display: none; }
    </style>
@endsection

@section('content')
    <section class="section">
        <div class="section-header mb-3">
            <div>
                <a href="{{ route('notificaciones.por_atender') }}" class="text-decoration-none small" style="color: #829A9C;">
                    <i class="bi bi-arrow-left"></i> Por notificar
                </a>
                <h3 class="page__heading mb-0">Atender notificación</h3>
            </div>
        </div>

        <div class="section-body">
            @if (session('error'))
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    {{ session('error') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
                </div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <strong>No se guardó. Revisa los campos:</strong>
                    <ul class="mb-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                    <small>Las fotos no se conservan: vuelve a elegirlas.</small>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
                </div>
            @endif

            <div class="card shadow-sm border-0 at-tarjeta">
                <div class="card-header card-header-guinda py-3">
                    <h4 class="m-0 fs-5"><i class="bi bi-envelope-paper me-2"></i>Registrar diligencia de notificación</h4>
                </div>
                <div class="card-body">
                    <form class="gc-form" novalidate id="atForm" method="POST" action="{{ route('seer.cambioEstatus') }}" enctype="multipart/form-data">
                        @csrf
                        @foreach ($citados as $c)
                            <input type="hidden" name="citados[]" value="{{ $c->id }}">
                        @endforeach

                        <p class="gc-intro">
                            Lo marcado con <span class="gc-req">*</span> es obligatorio.
                            @if ($cuantos > 1) Lo que captures se guardará igual para <strong>{{ $paraQuienes }}</strong>. @endif
                            Antes de guardar verás un resumen con los documentos que se generan.
                        </p>

                        {{-- Expediente y citados --}}
                        <section class="gc-seccion">
                            <h2 class="gc-titulo"><span class="gc-num"><i class="bi bi-folder2-open" aria-hidden="true"></i></span> Expediente {{ $expediente->NUE ?? '' }}</h2>
                            <dl class="at-meta">
                                <div><dt>Solicitante</dt><dd>{{ $solicitante ?: 'Sin solicitante' }}</dd></div>
                                <div><dt>Sede</dt><dd>{{ $expediente->delegacion ?? '—' }}</dd></div>
                                <div><dt>Citados que atiendes</dt><dd>{{ $cuantos }}</dd></div>
                            </dl>
                            <ul class="at-citados">
                                @foreach ($citados as $c)
                                    <li class="at-citado">
                                        <div class="at-citado__cabeza">
                                            <span class="at-citado__nombre">{{ $c->nombre_completo }}</span>
                                            @if ($c->tipo_notificacion)
                                                <span class="nt-tipo {{ $c->tipo_notificacion === 'Multa' ? 'nt-tipo--multa' : '' }}">{{ $c->tipo_notificacion }}</span>
                                            @endif
                                            @if ($c->fecha_audiencia)
                                                @php $p = \App\Http\Controllers\AtenderNotificacionesController::plazo($c->fecha_audiencia); @endphp
                                                <span class="nt-estatus nt-estatus--{{ $p['color'] }}">
                                                    Audiencia {{ \Illuminate\Support\Carbon::parse($c->fecha_audiencia)->format('d-m-Y') }}{{ $c->hora_audiencia ? ' '.substr((string) $c->hora_audiencia, 0, 5) : '' }}
                                                </span>
                                            @endif
                                        </div>
                                        @include('notificaciones._direccion', ['n' => $c])
                                        @if ($c->referencia)
                                            <span class="at-citado__dato"><i class="bi bi-signpost me-1" aria-hidden="true"></i>{{ $c->referencia }}</span>
                                        @endif
                                        <div class="at-citado__enlaces">
                                            @foreach (['imagen_domicilio1' => 'Referencia 1', 'imagen_domicilio2' => 'Referencia 2'] as $campo => $texto)
                                                @if (! empty($c->$campo) && $c->$campo !== 'Sin documento')
                                                    <a href="{{ signedDocRoute('documentos.ver', ['tipo' => 'solicitud', 'id' => $c->id_solicitud, 'archivo' => $c->$campo]) }}" target="_blank" rel="noopener">
                                                        <i class="bi bi-image me-1" aria-hidden="true"></i>{{ $texto }}
                                                    </a>
                                                @endif
                                            @endforeach
                                            <a href="{{ route('seer_detalles', $c->id) }}" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Detalles</a>
                                        </div>
                                    </li>
                                @endforeach
                            </ul>
                            <a class="at-cambiar" href="{{ route('notificaciones.por_atender', ['buscar' => $expediente->NUE ?? null]) }}">
                                <i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>Cambiar los citados
                            </a>
                        </section>

                        {{-- Quién atiende --}}
                        <section class="gc-seccion" data-resumen="Diligencia">
                            <h2 class="gc-titulo"><span class="gc-num"><i class="bi bi-person-check" aria-hidden="true"></i></span> ¿Quién atiende?</h2>
                            <div class="row g-3">
                                <div class="col-md-7">
                                    <label class="form-label" for="atQuien">¿Quién atiende? <span class="gc-req">*</span></label>
                                    <select id="atQuien" name="quien_atiende" class="form-select" data-etiqueta="Quién atiende" data-principal required>
                                        <option value="">Elige una opción</option>
                                        @foreach ($quienAtiende as $valor => $texto)
                                            <option value="{{ $valor }}" @selected(old('quien_atiende') === $valor)>{{ $texto }}</option>
                                        @endforeach
                                    </select>
                                    <div class="invalid-feedback">Elige quién atiende.</div>
                                    <div class="at-ayuda-quien" id="atQuienAyuda" aria-live="polite"></div>
                                </div>
                            </div>
                        </section>

                        {{-- Cercioramiento del domicilio --}}
                        <section class="gc-seccion" data-bloque="cercioramiento" data-resumen="Cercioramiento del domicilio">
                            <h2 class="gc-titulo"><span class="gc-num"><i class="bi bi-house-check" aria-hidden="true"></i></span> Cercioramiento del domicilio</h2>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="atMedio">Medios de cercioramiento <span class="gc-req">*</span></label>
                                    <select id="atMedio" name="medio[]" class="form-select" multiple data-etiqueta="Medios de cercioramiento" required>
                                        @foreach ($medios as $valor => $texto)
                                            <option value="{{ $valor }}" @selected(in_array($valor, $medioElegido, true))>{{ $texto }}</option>
                                        @endforeach
                                    </select>
                                    <div class="invalid-feedback">Elige al menos un medio.</div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="atVialidad">Tipo de vialidad <span class="gc-req">*</span></label>
                                    <select id="atVialidad" name="vialidad_notificacion" class="form-select" data-etiqueta="Tipo de vialidad" required>
                                        <option value="">Elige una opción</option>
                                        @foreach ($vialidades as $valor => $texto)
                                            <option value="{{ $valor }}" @selected(old('vialidad_notificacion') === $valor)>{{ $texto }}</option>
                                        @endforeach
                                    </select>
                                    <div class="invalid-feedback">Elige el tipo de vialidad.</div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="atArea">Abundar área <span class="gc-req">*</span></label>
                                    <textarea id="atArea" name="abundar_area" class="form-control gc-mayus" rows="3" data-etiqueta="Abundar área" required>{{ old('abundar_area') }}</textarea>
                                    <div class="invalid-feedback">Describe el área.</div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="atInmueble">Abundar inmueble <span class="gc-req">*</span></label>
                                    <textarea id="atInmueble" name="abundar_inmueble" class="form-control gc-mayus" rows="3" data-etiqueta="Abundar inmueble" required>{{ old('abundar_inmueble') }}</textarea>
                                    <div class="invalid-feedback">Describe el inmueble.</div>
                                </div>
                            </div>
                        </section>

                        {{-- Quién recibe --}}
                        <section class="gc-seccion" data-bloque="recibe" data-resumen="Quién recibe">
                            <h2 class="gc-titulo"><span class="gc-num"><i class="bi bi-person-vcard" aria-hidden="true"></i></span> Datos de quien recibe</h2>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="atNombreRecibe">Nombre <span class="gc-opcional">(opcional)</span></label>
                                    <input type="text" id="atNombreRecibe" name="nombre_notificacion" class="form-control gc-mayus" maxlength="255" autocomplete="off" data-etiqueta="Nombre" value="{{ old('nombre_notificacion') }}">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="atRelacion">Relación con el domicilio <span class="gc-opcional">(opcional)</span></label>
                                    <select id="atRelacion" name="relacion_notificacion" class="form-select" data-etiqueta="Relación con el domicilio">
                                        <option value="">Elige una opción</option>
                                        @foreach ($relaciones as $valor => $texto)
                                            <option value="{{ $valor }}" @selected(old('relacion_notificacion') === $valor)>{{ $texto }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-5">
                                    <label class="form-label" for="atPuesto">Puesto <span class="gc-opcional">(opcional)</span></label>
                                    <input type="text" id="atPuesto" name="puesto" class="form-control gc-mayus" maxlength="255" autocomplete="off" data-etiqueta="Puesto" value="{{ old('puesto') }}">
                                </div>
                                <div class="col-md-7">
                                    <label class="form-label" for="atIdentificacion">Identificación <span class="gc-opcional">(opcional)</span></label>
                                    <select id="atIdentificacion" name="identificacion_notificacion" class="form-select" data-etiqueta="Identificación">
                                        <option value="">Elige una opción</option>
                                        @foreach ($identificaciones as $valor => $texto)
                                            <option value="{{ $valor }}" @selected(old('identificacion_notificacion') === $valor)>{{ $texto }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-12" data-bloque="num-identificacion">
                                    <label class="form-label" for="atNumIdentificacion">Número de identificación <span class="gc-opcional">(opcional)</span></label>
                                    <input type="text" id="atNumIdentificacion" name="num_identificacion" class="form-control gc-mayus" maxlength="50" autocomplete="off" data-etiqueta="Núm. de identificación" value="{{ old('num_identificacion') }}">
                                </div>
                                <div class="col-12" data-bloque="motivo-identificacion">
                                    <label class="form-label" for="atMotivoIdentificacion">Motivo de la no identificación <span class="gc-opcional">(opcional)</span></label>
                                    <textarea id="atMotivoIdentificacion" name="motivo_identificacion" class="form-control gc-mayus" rows="3" data-etiqueta="Motivo de la no identificación">{{ old('motivo_identificacion') }}</textarea>
                                </div>
                            </div>
                        </section>

                        {{-- Media filiación: sólo si quien recibe no se identificó --}}
                        <section class="gc-seccion" data-bloque="filiacion" data-resumen="Media filiación de quien recibe">
                            <h2 class="gc-titulo"><span class="gc-num"><i class="bi bi-person-bounding-box" aria-hidden="true"></i></span> Media filiación de quien recibe</h2>
                            <p class="form-text mt-0 mb-3">Se pide porque quien recibe no proporcionó identificación.</p>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="atGenero">Género</label>
                                    <select id="atGenero" name="genero" class="form-select" data-etiqueta="Género">
                                        <option value="">Elige una opción</option>
                                        @foreach ($generos as $valor => $texto)
                                            <option value="{{ $valor }}" @selected(old('genero') === $valor)>{{ $texto }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                @foreach (['tez' => 'Tez', 'edad_filiacion' => 'Edad', 'altura' => 'Altura', 'complexion' => 'Complexión', 'cabello' => 'Cabello', 'ojos' => 'Ojos'] as $campo => $texto)
                                    <div class="col-md-6">
                                        <label class="form-label" for="at_{{ $campo }}">{{ $texto }}</label>
                                        <input type="text" id="at_{{ $campo }}" name="{{ $campo }}" class="form-control gc-mayus" maxlength="255" autocomplete="off" data-etiqueta="{{ $texto }}" value="{{ old($campo) }}">
                                    </div>
                                @endforeach
                                <div class="col-12">
                                    <label class="form-label" for="atParticulares">Señas particulares</label>
                                    <input type="text" id="atParticulares" name="particulares" class="form-control gc-mayus" maxlength="255" autocomplete="off" data-etiqueta="Señas particulares" value="{{ old('particulares') }}">
                                </div>
                            </div>
                        </section>

                        {{-- Resultado --}}
                        <section class="gc-seccion" data-bloque="resultado" data-resumen="Resultado">
                            <h2 class="gc-titulo"><span class="gc-num"><i class="bi bi-flag" aria-hidden="true"></i></span> Resultado de la diligencia</h2>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <label class="form-label" for="atEstatus">Finalización de la diligencia <span class="gc-req">*</span></label>
                                    <select id="atEstatus" name="estatus" class="form-select" data-etiqueta="Resultado" data-principal required>
                                        <option value="">Elige una opción</option>
                                        @foreach ($resultados as $valor => $texto)
                                            <option value="{{ $valor }}" @selected(old('estatus') === $valor)>{{ $texto }}</option>
                                        @endforeach
                                    </select>
                                    <div class="invalid-feedback">Elige cómo terminó la diligencia.</div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="atGiro">Giro comercial <span class="gc-req">*</span></label>
                                    <input type="text" id="atGiro" name="giro_comercial" class="form-control gc-mayus" maxlength="255" autocomplete="off" data-etiqueta="Giro comercial" value="{{ old('giro_comercial') }}" required>
                                    <div class="invalid-feedback">Escribe el giro comercial.</div>
                                </div>
                                <div class="col-md-6" data-bloque="firma">
                                    <label class="form-label" for="atFirma">Firma <span class="gc-opcional">(opcional)</span></label>
                                    <select id="atFirma" name="firma" class="form-select" data-etiqueta="Firma">
                                        <option value="">Elige una opción</option>
                                        @foreach ($firmas as $valor => $texto)
                                            <option value="{{ $valor }}" @selected(old('firma') === $valor)>{{ $texto }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-6" data-bloque="problema1">
                                    <label class="form-label" for="atProblema1">Tipo de problema <span class="gc-opcional">(opcional)</span></label>
                                    <select id="atProblema1" name="problema_diligencia" class="form-select" data-etiqueta="Tipo de problema">
                                        <option value="">Elige una opción</option>
                                        @foreach ($problemasSeConstituye as $grupo => $opciones)
                                            <optgroup label="{{ $grupo }}">
                                                @foreach ($opciones as $valor => $texto)
                                                    <option value="{{ $valor }}" @selected(old('problema_diligencia') === $valor)>{{ $texto }}</option>
                                                @endforeach
                                            </optgroup>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-md-6" data-bloque="problema2">
                                    <label class="form-label" for="atProblema2">Tipo de problema <span class="gc-opcional">(opcional)</span></label>
                                    <select id="atProblema2" name="problema_diligencia" class="form-select" data-etiqueta="Tipo de problema">
                                        <option value="">Elige una opción</option>
                                        @foreach ($problemasNoSeConstituye as $grupo => $opciones)
                                            <optgroup label="{{ $grupo }}">
                                                @foreach ($opciones as $valor => $texto)
                                                    <option value="{{ $valor }}" @selected(old('problema_diligencia') === $valor)>{{ $texto }}</option>
                                                @endforeach
                                            </optgroup>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-12" data-bloque="abundar-motivo">
                                    <label class="form-label" for="atEspecificar">Abundar motivo <span class="gc-opcional">(opcional)</span></label>
                                    <textarea id="atEspecificar" name="especificar" class="form-control gc-mayus" rows="3" data-etiqueta="Abundar motivo">{{ old('especificar') }}</textarea>
                                </div>
                                <div class="col-12" data-bloque="observaciones">
                                    <label class="form-label" for="atObservaciones">Especificar motivo <span class="gc-req">*</span></label>
                                    <textarea id="atObservaciones" name="observaciones" class="form-control gc-mayus" rows="3" data-etiqueta="Especificar motivo" required>{{ old('observaciones') }}</textarea>
                                    <div class="invalid-feedback">Especifica el motivo.</div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="atFecha">Fecha de notificación <span class="gc-req">*</span></label>
                                    <input type="date" id="atFecha" name="fecha_notificacion" class="form-control" max="{{ $ahora->toDateString() }}" data-principal
                                           value="{{ old('fecha_notificacion', $ahora->toDateString()) }}" required>
                                    <div class="invalid-feedback">Elige la fecha; no puede ser posterior a hoy.</div>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label" for="atHora">Hora de notificación <span class="gc-req">*</span></label>
                                    <input type="time" id="atHora" name="hora_notificacion" class="form-control" data-principal
                                           value="{{ old('hora_notificacion', $ahora->format('H:i')) }}" required>
                                    <div class="invalid-feedback">Escribe la hora de la diligencia.</div>
                                </div>
                                @foreach (['foto' => 'Imagen 1', 'foto1' => 'Imagen 2', 'foto2' => 'Imagen 3'] as $campo => $texto)
                                    <div class="col-md-4">
                                        <div class="at-foto">
                                            <label class="form-label" for="at_{{ $campo }}">
                                                {{ $texto }}
                                                @if ($campo === 'foto') <span class="gc-req">*</span> @else <span class="gc-opcional">(opcional)</span> @endif
                                            </label>
                                            <input type="file" id="at_{{ $campo }}" name="{{ $campo }}" class="form-control" accept="image/*" data-etiqueta="{{ $texto }}" @required($campo === 'foto')>
                                            <div class="invalid-feedback">Sube al menos una imagen de la diligencia.</div>
                                            <img class="at-foto__vista" id="at_{{ $campo }}Vista" alt="Vista de la {{ mb_strtolower($texto) }}" hidden>
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </section>

                        <div class="gc-error text-center mb-3" id="atErrorForm" hidden>
                            <i class="bi bi-exclamation-circle" aria-hidden="true"></i> Revisa los campos marcados en rojo.
                        </div>
                        <div class="gc-enviar">
                            <button type="submit" class="btn btn-oro btn-lg gc-enviar__boton">
                                <i class="bi bi-clipboard-check me-1" aria-hidden="true"></i> Revisar y guardar
                            </button>
                            <p class="gc-enviar__nota">Verás un resumen con los documentos antes de que se guarde.</p>
                            <a href="{{ route('notificaciones.por_atender') }}" class="btn btn-link text-secondary">Cancelar</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </section>
@endsection

@push('modals')
    {{-- Resumen antes de guardar: lo capturado y la vista previa de los documentos. --}}
    <div class="modal fade" id="atResumen" tabindex="-1" aria-labelledby="atResumenTitulo" aria-hidden="true" data-bs-backdrop="static">
        <div class="modal-dialog modal-xl modal-dialog-scrollable modal-fullscreen-lg-down">
            <div class="modal-content">
                <div class="modal-header card-header-guinda">
                    <div>
                        <h5 class="modal-title" id="atResumenTitulo"><i class="bi bi-clipboard-check me-2" aria-hidden="true"></i>Revisa antes de guardar</h5>
                        <small>Expediente {{ $expediente->NUE ?? '' }} · {{ $cuantos }} {{ $cuantos === 1 ? 'citado' : 'citados' }}</small>
                    </div>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="at-advertencia" role="alert">
                        <i class="bi bi-exclamation-triangle-fill" aria-hidden="true"></i>
                        <div>
                            <strong>Revisa bien cada dato antes de confirmar.</strong>
                            Se guardará igual para {{ $paraQuienes }} y con estos datos se generan los documentos de la notificación.
                            Una vez guardada, ya no podrás corregirla desde tu bandeja.
                        </div>
                    </div>
                    <div class="row g-4">
                        <div class="col-lg-5">
                            <p class="tn-titulo-seccion" style="color:#8A9899;font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;">Lo que vas a guardar</p>
                            <div id="atResumenDatos"></div>
                        </div>
                        <div class="col-lg-7">
                            <p class="tn-titulo-seccion" style="color:#8A9899;font-size:12px;font-weight:700;letter-spacing:.08em;text-transform:uppercase;">Documentos que se generan</p>
                            <div id="atResumenDocs"></div>
                            <div class="at-visor" id="atVisor" hidden>
                                <div class="at-visor__barra">
                                    <strong id="atVisorTitulo">Vista previa</strong>
                                    <a class="btn btn-sm btn-outline-secondary" id="atVisorAbrir" target="_blank" rel="noopener" hidden>
                                        <i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Abrir en otra pestaña
                                    </a>
                                </div>
                                <div class="at-visor__cuerpo">
                                    <iframe id="atVisorMarco" title="Vista previa del documento" hidden></iframe>
                                    <div class="at-visor__estado" id="atVisorEstado" aria-live="polite"></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal" id="atVolver">
                        <i class="bi bi-pencil me-1" aria-hidden="true"></i>Volver a corregir
                    </button>
                    <button type="button" class="btn btn-oro" id="atConfirmar">
                        <i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Confirmar y guardar
                    </button>
                </div>
            </div>
        </div>
    </div>
@endpush

@section('scripts')
    <script>
    // Con el ready de jQuery y no con DOMContentLoaded: así corre después del de
    // assets/js/scripts.js, que hace $(".select2").select2() en toda la página.
    // Si el select2 de Medios se crea antes, su contenedor (que lleva la clase
    // "select2") recibe un segundo select2 vacío encima.
    jQuery(function () {
        'use strict';
        var form = document.getElementById('atForm');
        if (!form) return;

        var AT = {
            previa: @json(route('notificaciones.atender.vista_previa')),
            citados: @json($citadosJs),
            // Resultado → tipo de notificación → nombre del documento.
            documentos: @json($documentos),
            sinIdentificacion: ['NO PROPORCIONA', 'NO ATIENDE PRESENCIALMENTE'],
            sinExito: ['No exitosa se constituye', 'No exitosa no se constituye'],
            atiendeAlguien: ['CITADO O REPRESENTANTE', 'OTRA PERSONA']
        };
        var AYUDA_QUIEN = {
            '': 'Según quién atienda se piden unos datos u otros.',
            'CITADO O REPRESENTANTE': 'Captura los datos de quien recibe. Si no se identifica, se pide su media filiación.',
            'OTRA PERSONA': 'Captura los datos de quien recibe. Si no se identifica, se pide su media filiación.',
            'NADIE': 'No se piden datos de quien recibe.',
            'EXHORTO': 'Se turna al notificador de exhortos de la sede del citado. No se captura nada más ni se genera razón de notificación.'
        };

        function valor(id) { var el = document.getElementById(id); return el ? el.value : ''; }
        function esta(lista, v) { return lista.indexOf(v) !== -1; }

        // Qué bloque se ve según lo elegido (las mismas reglas del formulario anterior).
        var REGLAS = {
            'cercioramiento':        function (v) { return v.quien !== 'EXHORTO'; },
            'recibe':                function (v) { return v.quien !== 'EXHORTO' && v.quien !== 'NADIE'; },
            'filiacion':             function (v) { return esta(AT.atiendeAlguien, v.quien) && v.iden === 'NO PROPORCIONA'; },
            'resultado':             function (v) { return v.quien !== 'EXHORTO'; },
            'num-identificacion':    function (v) { return !esta(AT.sinIdentificacion, v.iden); },
            'motivo-identificacion': function (v) { return esta(AT.sinIdentificacion, v.iden); },
            'firma':                 function (v) { return !esta(AT.sinExito, v.estatus); },
            'problema1':             function (v) { return v.estatus === 'No exitosa se constituye'; },
            'problema2':             function (v) { return v.estatus === 'No exitosa no se constituye'; },
            'abundar-motivo':        function (v) { return esta(AT.sinExito, v.estatus); },
            'observaciones':         function (v) { return v.estatus === 'Exitosa por Instructivo'; }
        };

        function aplicarReglas() {
            var v = { quien: valor('atQuien'), estatus: valor('atEstatus'), iden: valor('atIdentificacion') };
            form.querySelectorAll('[data-bloque]').forEach(function (bloque) {
                bloque.hidden = !REGLAS[bloque.getAttribute('data-bloque')](v);
            });
            // Lo oculto no se valida ni se envía: se guarda vacío.
            form.querySelectorAll('[name]').forEach(function (campo) {
                if (campo.type !== 'hidden') campo.disabled = !!campo.closest('[hidden]');
            });
            var ayuda = document.getElementById('atQuienAyuda');
            ayuda.textContent = AYUDA_QUIEN[v.quien] || '';
            ayuda.classList.toggle('is-exhorto', v.quien === 'EXHORTO');
        }

        ['atQuien', 'atEstatus', 'atIdentificacion'].forEach(function (id) {
            document.getElementById(id).addEventListener('change', aplicarReglas);
        });

        // Mayúsculas al salir del campo (al teclear movía el cursor al final).
        form.querySelectorAll('.gc-mayus').forEach(function (campo) {
            campo.addEventListener('change', function () { campo.value = campo.value.toUpperCase(); });
        });

        // Medios: varios a la vez.
        if (window.jQuery && jQuery.fn.select2) {
            jQuery('#atMedio').select2({
                placeholder: 'Elige uno o más medios',
                width: '100%',
                closeOnSelect: false,
                language: { noResults: function () { return 'Sin resultados'; } }
            }).on('change', function () {
                if (form.classList.contains('was-validated')) this.checkValidity();
            });
        }

        // Fotos: se ven antes de enviarlas.
        form.querySelectorAll('input[type="file"]').forEach(function (input) {
            var vista = document.getElementById(input.id + 'Vista');
            vista.addEventListener('error', function () { vista.hidden = true; }); // p. ej. HEIC: el navegador no la muestra
            input.addEventListener('change', function () {
                if (vista.dataset.url) URL.revokeObjectURL(vista.dataset.url);
                var archivo = input.files && input.files[0];
                if (!archivo) { vista.hidden = true; vista.removeAttribute('src'); delete vista.dataset.url; return; }
                vista.dataset.url = URL.createObjectURL(archivo);
                vista.src = vista.dataset.url;
                vista.hidden = false;
            });
        });

        aplicarReglas();

        // ------------------------------------------------------------------
        // Revisar y guardar: valida y abre el resumen; no envía.
        // ------------------------------------------------------------------
        var avisoForm = document.getElementById('atErrorForm');
        var modalEl = document.getElementById('atResumen');
        var modal = bootstrap.Modal.getOrCreateInstance(modalEl);

        form.addEventListener('submit', function (evento) {
            evento.preventDefault();
            aplicarReglas();
            var valido = form.checkValidity();
            form.classList.add('was-validated');
            avisoForm.hidden = valido;
            if (!valido) {
                var primero = form.querySelector(':invalid');
                if (primero) {
                    var conSelect2 = primero.classList.contains('select2-hidden-accessible');
                    (conSelect2 ? primero.nextElementSibling : primero).scrollIntoView({ behavior: 'smooth', block: 'center' });
                    if (!conSelect2) primero.focus({ preventScroll: true });
                }
                return;
            }
            pintarDatos();
            pintarDocumentos();
            modal.show();
        });

        function nodo(etiqueta, clase, texto) {
            var n = document.createElement(etiqueta);
            if (clase) n.className = clase;
            if (texto !== undefined && texto !== null) n.textContent = texto;
            return n;
        }

        function textoDe(campo) {
            if (campo.tagName === 'SELECT') {
                return Array.prototype.filter.call(campo.options, function (o) { return o.selected && o.value !== ''; })
                    .map(function (o) { return o.textContent.trim(); }).join(', ');
            }
            if (campo.type === 'file') return campo.files && campo.files[0] ? campo.files[0].name : '';
            return campo.value.trim();
        }

        function fechaLarga(iso) {
            var p = iso.split('-');
            var texto = new Date(+p[0], +p[1] - 1, +p[2]).toLocaleDateString('es-MX', { weekday: 'long', day: 'numeric', month: 'long', year: 'numeric' });
            return texto.charAt(0).toUpperCase() + texto.slice(1);
        }

        function pintarDatos() {
            var cont = document.getElementById('atResumenDatos');
            cont.replaceChildren();
            var exhorto = valor('atQuien') === 'EXHORTO';

            // Lo principal, arriba y grande.
            var principal = nodo('div', 'at-res__principal');
            var renglones = [['Quién atiende', textoDe(document.getElementById('atQuien'))]];
            if (exhorto) {
                renglones.push(['Resultado', 'Se turna a exhorto']);
            } else {
                renglones.push(['Resultado', textoDe(document.getElementById('atEstatus'))]);
                renglones.push(['Fecha y hora de la diligencia', fechaLarga(valor('atFecha')) + ', ' + valor('atHora') + ' hrs.']);
            }
            renglones.forEach(function (r) {
                var d = nodo('div');
                d.appendChild(nodo('span', null, r[0]));
                d.appendChild(nodo('strong', null, r[1]));
                principal.appendChild(d);
            });
            cont.appendChild(principal);

            // Cada bloque visible, con sus campos (vacíos incluidos, para que se note lo que falta).
            form.querySelectorAll('section[data-resumen]').forEach(function (seccion) {
                if (seccion.hidden) return;
                var campos = Array.prototype.filter.call(seccion.querySelectorAll('[name][data-etiqueta]'), function (c) {
                    return !c.disabled && !c.hasAttribute('data-principal');
                });
                if (!campos.length) return;
                var grupo = nodo('div', 'at-res__grupo');
                grupo.appendChild(nodo('h6', null, seccion.getAttribute('data-resumen')));
                var lista = nodo('dl', 'at-res__lista');
                campos.forEach(function (campo) {
                    lista.appendChild(nodo('dt', null, campo.getAttribute('data-etiqueta')));
                    var texto = textoDe(campo);
                    var dd = texto ? nodo('dd', null, texto) : nodo('dd', 'at-res__vacio', 'Sin capturar');
                    var vista = campo.type === 'file' ? document.getElementById(campo.id + 'Vista') : null;
                    if (vista && !vista.hidden && vista.dataset.url) {
                        var img = nodo('img', 'at-res__foto');
                        img.src = vista.dataset.url;
                        img.alt = campo.getAttribute('data-etiqueta');
                        dd.appendChild(img);
                    }
                    lista.appendChild(dd);
                });
                grupo.appendChild(lista);
                cont.appendChild(grupo);
            });
        }

        // ------------------------------------------------------------------
        // Documentos: vista previa con lo capturado (el servidor no guarda nada).
        // ------------------------------------------------------------------
        var visor = document.getElementById('atVisor');
        var marco = document.getElementById('atVisorMarco');
        var estado = document.getElementById('atVisorEstado');
        var abrir = document.getElementById('atVisorAbrir');
        var pdfs = {};
        var pedido = 0;

        function mostrarEstado(html, esError) {
            marco.hidden = true;
            abrir.hidden = true;
            estado.classList.toggle('is-error', !!esError);
            estado.innerHTML = html;
        }

        function mostrarPdf(url) {
            estado.innerHTML = '';
            marco.src = url;
            marco.hidden = false;
            abrir.href = url;
            abrir.hidden = false;
        }

        function pintarDocumentos() {
            var cont = document.getElementById('atResumenDocs');
            cont.replaceChildren();
            var exhorto = valor('atQuien') === 'EXHORTO';
            var porTipo = exhorto ? {} : (AT.documentos[valor('atEstatus')] || {});
            var hay = false;

            if (exhorto) {
                cont.appendChild(nodo('div', 'at-nota-doc', 'Al ser exhorto no se genera razón de notificación: los citados pasan al notificador de exhortos de su sede.'));
            }
            AT.citados.forEach(function (c) {
                var documento = porTipo[c.tipo] || null;
                var fila = nodo('div', 'at-doc');
                var info = nodo('div');
                info.appendChild(nodo('span', 'at-doc__nombre', c.nombre));
                info.appendChild(documento
                    ? nodo('span', 'at-doc__tipo', documento)
                    : nodo('span', 'at-doc__sin', exhorto ? 'Sin documento' : 'Con este resultado no se genera documento'));
                fila.appendChild(info);
                if (documento) {
                    hay = true;
                    var boton = nodo('button', 'btn btn-sm btn-outline-secondary');
                    boton.type = 'button';
                    boton.innerHTML = '<i class="bi bi-eye me-1" aria-hidden="true"></i>Ver documento';
                    boton.addEventListener('click', function () { verDocumento(c, documento, fila); });
                    fila.appendChild(boton);
                }
                cont.appendChild(fila);
            });

            visor.hidden = !hay;
            document.getElementById('atVisorTitulo').textContent = 'Vista previa';
            if (hay) mostrarEstado('Elige <strong>Ver documento</strong> para revisarlo aquí antes de guardar.');
        }

        function verDocumento(c, documento, fila) {
            document.querySelectorAll('#atResumenDocs .at-doc').forEach(function (f) { f.classList.toggle('is-activo', f === fila); });
            document.getElementById('atVisorTitulo').textContent = documento + ' · ' + c.nombre;
            var este = ++pedido;
            if (pdfs[c.id]) { mostrarPdf(pdfs[c.id]); return; }

            mostrarEstado('<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Generando el documento con lo que capturaste…');
            var datos = new FormData(form);
            datos.append('citado_documento', c.id);
            fetch(AT.previa, {
                method: 'POST',
                body: datos,
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
            }).then(function (r) {
                if (r.ok && (r.headers.get('Content-Type') || '').indexOf('application/pdf') !== -1) return r.blob();
                if (r.ok || r.status === 401 || r.status === 419) throw new Error('Tu sesión expiró. Recarga la página e inicia sesión otra vez.');
                return r.json().catch(function () { return {}; }).then(function (j) {
                    var primero = j.errors ? Object.keys(j.errors).map(function (k) { return j.errors[k][0]; })[0] : null;
                    throw new Error(primero || j.message || 'No se pudo generar el documento. Intenta de nuevo.');
                });
            }).then(function (pdf) {
                pdfs[c.id] = URL.createObjectURL(pdf);
                if (este === pedido) mostrarPdf(pdfs[c.id]);
            }).catch(function (error) {
                if (este !== pedido) return;
                mostrarEstado('', true);
                estado.textContent = error.message || 'No se pudo generar el documento.';
            });
        }

        // Al volver a corregir, lo generado ya no sirve.
        modalEl.addEventListener('hidden.bs.modal', function () {
            pedido++;
            Object.keys(pdfs).forEach(function (id) { URL.revokeObjectURL(pdfs[id]); });
            pdfs = {};
            marco.removeAttribute('src');
            marco.hidden = true;
        });

        // Sólo aquí se envía (form.submit() no vuelve a pasar por el resumen).
        document.getElementById('atConfirmar').addEventListener('click', function () {
            this.disabled = true;
            this.innerHTML = '<span class="spinner-border spinner-border-sm me-2" aria-hidden="true"></span>Guardando…';
            document.getElementById('atVolver').disabled = true;
            form.submit();
        });
    });
    </script>
@endsection
