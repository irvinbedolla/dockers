{{--
    Índice de audiencias en móvil: una tarjeta por audiencia, agrupadas por
    fecha. Los grupos (y las tarjetas de cada uno) respetan el orden elegido.
    Usa las variables de todas_audiencias.blade.php.

    El servidor manda 100 audiencias por página (las de la tabla); aquí se ven
    de $porTarjetas en $porTarjetas. El paginador numera sobre el total y, al
    pasar de las que ya están cargadas, pide la siguiente página del servidor.
--}}
@php
    $porTarjetas = 10;
    $posicion = 0;
@endphp
<div class="d-md-none" id="auTarjetas" data-por-pagina="{{ $porTarjetas }}" data-por-servidor="{{ $audiencias->perPage() }}"
     data-pagina="{{ $audiencias->currentPage() }}" data-total="{{ $audiencias->total() }}">
    @foreach ($audiencias->groupBy(fn ($a) => \Carbon\Carbon::parse($a->fecha)->toDateString()) as $dia => $delDia)
        <section class="au-grupo" @if ($posicion >= $porTarjetas) hidden @endif>
        <h5 class="au-dia">{{ $fechaLarga($dia) }}</h5>
        <div class="au-lista">
            @foreach ($delDia as $audiencia)
                @php
                    $estatus = $audiencia->estatus_modelo;
                    $hora = \Carbon\Carbon::parse($audiencia->hora)->format('H:i').' hrs.';
                @endphp
                <article class="au-card" @if ($posicion++ >= $porTarjetas) hidden @endif>
                    <div class="au-cabeza">
                        <span class="au-icono" aria-hidden="true"><i class="bi bi-people"></i></span>
                        <div>
                            <h6 class="au-nue">{{ $audiencia->NUE }}</h6>
                            <p class="au-nombre">{{ $audiencia->nombre }}</p>
                        </div>
                        <div class="au-linea">
                            <span class="tn-estatus {{ $tonoEstatus($estatus) }}">{{ $estatus }}</span>
                            <span class="au-hora"><i class="bi bi-clock me-1" aria-hidden="true"></i>{{ $hora }}</span>
                        </div>
                        <button type="button" class="au-abrir" data-bs-toggle="collapse" data-bs-target="#auDetalle{{ $audiencia->id }}"
                                aria-expanded="false" aria-controls="auDetalle{{ $audiencia->id }}" aria-label="Detalles de {{ $audiencia->NUE }}">
                            <i class="bi bi-chevron-down" aria-hidden="true"></i>
                        </button>
                        <div class="dropdown au-opciones">
                            <button type="button" class="au-mas" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Más opciones de {{ $audiencia->NUE }}">
                                <i class="bi bi-three-dots-vertical" aria-hidden="true"></i>
                            </button>
                            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                                <li>
                                    <button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#auSolicitud"
                                            data-url="{{ route('todas_audiencias.solicitud', $audiencia->id_solicitud) }}"
                                            data-nue="{{ $audiencia->NUE }}" data-nombre="{{ $audiencia->nombre }}">
                                        <i class="bi bi-file-earmark-text me-2"></i>Ver solicitud
                                    </button>
                                </li>
                                @if ($puede['audiencias_revisar'])
                                    <li>
                                        <a class="dropdown-item" href="{{ route('solicitud_audiencia', $audiencia->id_solicitud) }}?isAudiencia=Si&audiencia_id={{ $audiencia->id }}">
                                            <i class="bi bi-eye me-2"></i>Revisar
                                        </a>
                                    </li>
                                @endif
                                @if ($puede['audiencias_subir_documentos'])
                                    <li>
                                        <button type="button" class="dropdown-item open-expediente-modal" data-bs-toggle="modal" data-bs-target="#expediente" data-id="{{ $audiencia->id_solicitud }}">
                                            <i class="bi bi-upload me-2"></i>Subir documento
                                        </button>
                                    </li>
                                @endif
                            </ul>
                        </div>
                    </div>

                    <div class="collapse" id="auDetalle{{ $audiencia->id }}">
                        <div class="au-detalle">
                            <dl class="au-datos">
                                <div><dt>Expediente</dt><dd>{{ $audiencia->NUE }}</dd></div>
                                <div><dt>Solicitante</dt><dd>{{ $audiencia->nombre }}</dd></div>
                                <div><dt>Conciliador</dt><dd>{{ $audiencia->conciliador_nombre }}</dd></div>
                                <div><dt>Fecha</dt><dd>{{ \Carbon\Carbon::parse($dia)->format('d-m-Y') }}</dd></div>
                                <div><dt>Hora</dt><dd>{{ $hora }}</dd></div>
                                <div><dt>Estatus</dt><dd>{{ $estatus }}</dd></div>
                            </dl>

                            <div class="au-botones">
                                @if ($puede['audiencias_iniciar'])
                                    @if ($estatus == 'Pendiente')
                                        <a class="btn btn-sm au-boton au-boton--iniciar" href="{{ route('inicioAudiencia', $audiencia->id_solicitud) }}?audiencia_id={{ $audiencia->id }}">
                                            <i class="bi bi-play-fill me-1"></i> Iniciar
                                        </a>
                                    @endif
                                @endif
                                @if (in_array($estatus, ['Conciliacion', 'Reinstalacion', 'Concluida Pagos']))
                                    <a class="btn btn-sm au-boton au-boton--cumplimiento" href="{{ route('audiencia_cumplimientos', $audiencia->id_solicitud) }}">
                                        <i class="bi bi-receipt me-1"></i> Cumplimiento
                                    </a>
                                @endif
                                @if ($puede['audiencia_ver_documento_digital'])
                                    @if (in_array($estatus, $estatusConDocumentos))
                                        <div class="dropdown">
                                            <button class="btn btn-sm au-boton au-boton--revisar dropdown-toggle w-100" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                                                <i class="bi bi-folder2-open me-1"></i> Documentos
                                            </button>
                                            @include('audiencias._menu_documentos')
                                        </div>
                                    @endif
                                @endif
                            </div>
                        </div>
                    </div>
                </article>
            @endforeach
        </div>
        </section>
    @endforeach

    <div class="au-pie">
        <span id="auConteo" aria-live="polite"></span>
        <nav aria-label="Páginas de audiencias"><ul class="pagination mb-0" id="auPaginas"></ul></nav>
    </div>
</div>
