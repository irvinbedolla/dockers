{{--
    Menú "Documentos" de una audiencia en el índice: lo usan la tabla
    (computadora) y las tarjetas (móvil). Recibe $audiencia, $estatus y $puede.
--}}
<ul class="dropdown-menu dropdown-menu-end shadow-sm">
    <li>
        <button type="button" class="dropdown-item btn-cargar-lista-docs" data-id="{{ $audiencia->id_solicitud }}" data-doc-url="{{ signedDocRoute('VerDocumentosAudiencia', ['id' => $audiencia->id_solicitud]) }}">
            Documentos Digitales
        </button>
    </li>

    @if($estatus == "Archivada en Audiencia")
        <li><a class="dropdown-item" href="{{ route('PDFfalltaInteres', $audiencia->id_solicitud) }}" target="_blank">Acta de Archivo</a></li>
        <li><a class="dropdown-item" href="{{ route('VerPDFAudiencia', $audiencia->id_solicitud) . '?audiencia_id=' . $audiencia->id }}" target="_blank">Acta de Audiencia</a></li>
    @elseif($estatus == "Archivada")
        <li><a class="dropdown-item" href="{{ route('PDFfalltaInteres', $audiencia->id_solicitud) }}" target="_blank">Acta de Archivo</a></li>
    @elseif($estatus == "Incompetencia")
        <li><a class="dropdown-item" href="{{ route('PDFincompetencia', $audiencia->id_solicitud) }}" target="_blank">Incompetencia</a></li>
    @elseif($estatus == "Comparecencia")
        <li><a class="dropdown-item" href="{{ route('PDFinteres', $audiencia->id_solicitud) }}" target="_blank">Acta de incomparecencia</a></li>
    @elseif($estatus == "Reagendada" || $estatus == "No conciliacion reagendada")
        <li><a class="dropdown-item" href="{{ route('PDFnotificacion_solicitante', $audiencia->id_solicitud) }}" target="_blank">Notificación al solicitante</a></li>
    @elseif($estatus == "No conciliacion")
        <li><a class="dropdown-item" href="{{ route('PDFno_conciliacion', $audiencia->id_solicitud) . '?audiencia_id=' . $audiencia->id }}" target="_blank">Constancias de no conciliación (En un solo archivo)</a></li>
        <li><button type="button" class="dropdown-item" data-bs-toggle="modal" data-bs-target="#noConciliacion" data-id="{{ $audiencia->id_solicitud }}" data-audiencia-id="{{ $audiencia->id }}">Constancias de no conciliación</button></li>
    @elseif($estatus == "Incumplimiento")
        <li><a class="dropdown-item" href="{{ route('PDFincumplimientoAudiencia', $audiencia->id_solicitud) }}" target="_blank">Constancia de Incumplimiento</a></li>
    @elseif(in_array($estatus, ['Conciliacion', 'Concluida', 'Reinstalacion']))
        <li><a class="dropdown-item" href="{{ route('VerPDFAudiencia', $audiencia->id_solicitud) . '?audiencia_id=' . $audiencia->id }}" target="_blank">Acta de Audiencia</a></li>
        <li>
            <a class="dropdown-item"
               href="{{ ($audiencia->tienePTU ? route('PDFconvenioPTU_SI_S', $audiencia->id_solicitud) : ($estatus == 'Reinstalacion' ? route('PDFconvenioreinstalacion', $audiencia->id_solicitud) : route('PDFconveniosolicitud', $audiencia->id_solicitud))) . '?audiencia_id=' . $audiencia->id }}"
               target="_blank">Convenio</a>
        </li>
        @if($audiencia->constancia == 0)
            <li><a class="dropdown-item" href="{{ route('PDFcumplimientoTotal', $audiencia->id_solicitud) }}" target="_blank">Constancia de cumplimiento</a></li>
        @endif
    @elseif($estatus == "Desistimiento")
        <li><a class="dropdown-item" href="{{ route('PDFfalltaInteres', $audiencia->id_solicitud) }}" target="_blank">Acta de Desistimiento</a></li>
    @endif

    @if ($puede['audiencias_ver_citatorios'])
        <li><button type="button" class="dropdown-item btn-mostrar-registros" data-bs-toggle="modal" data-bs-target="#documentos" data-id="{{ $audiencia->id_solicitud }}" data-audiencia-id="{{ $audiencia->id }}">Citatorios</button></li>
    @endif
</ul>
