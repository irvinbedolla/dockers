{{--
    Contenido del modal "Citados borrados" (CitadosBorradosController@lista).
    Se carga con fetch dentro de solicitudes.partials.citados_borrados_modal.
--}}
@php
    $notificacionLegible = fn ($d) => ($d['tipo_notificacion'] ?? null) === 'Multa'
        ? 'Multa'
        : (['Centro' => 'La hace el Centro', 'Trabajador' => 'La entrega el solicitante', 'Exhorto' => 'Por exhorto', 'Ambos' => 'Ambos'][$d['notificacion'] ?? ''] ?? ($d['notificacion'] ?? '—'));
    $domicilio = fn ($d) => trim(preg_replace('/\s+/', ' ', ($d['tipo_vialidad'] ?? '') . ' ' . ($d['calle'] ?? '') . ' ' . ($d['n_ext'] ?? '') . (!empty($d['n_int']) ? ' Int. ' . $d['n_int'] : '') . ', ' . ($d['colonia'] ?? '') . (!empty($d['cp']) ? ', C.P. ' . $d['cp'] : '')), ' ,') ?: '—';
@endphp

@if($registros->isEmpty())
    <p class="text-muted mb-0"><i class="bi bi-info-circle"></i> A esta solicitud no se le ha borrado ningún citado.</p>
@else
    <div class="list-group">
        @foreach($registros as $r)
            @php $d = $r->datos_citado ?? []; @endphp
            <div class="list-group-item">
                <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap">
                    <div>
                        <div class="fw-semibold">{{ $r->nombre_citado ?: 'Citado sin nombre' }}</div>
                        <div class="small text-muted">
                            Borrado el {{ optional($r->borrado_at)->format('d/m/Y H:i') ?? '—' }}
                            por {{ $r->user_name ?: 'usuario desconocido' }}
                            · {{ $r->pantalla ?: 'pantalla desconocida' }}
                        </div>
                    </div>
                    <span class="badge bg-danger"><i class="bi bi-trash"></i> Borrado</span>
                </div>

                <div class="mt-2"><span class="fw-semibold small">Motivo:</span> <span class="small">{{ $r->motivo }}</span></div>

                <details class="mt-1 small">
                    <summary class="text-primary" style="cursor:pointer">Datos del citado como estaba</summary>
                    <dl class="row mb-0 mt-1">
                        <dt class="col-sm-4">Tipo de persona</dt><dd class="col-sm-8">{{ $d['tipo_persona'] ?? '—' }}</dd>
                        <dt class="col-sm-4">CURP</dt><dd class="col-sm-8">{{ ($d['curp'] ?? '') ?: '—' }}</dd>
                        <dt class="col-sm-4">RFC</dt><dd class="col-sm-8">{{ ($d['rfc'] ?? '') ?: '—' }}</dd>
                        <dt class="col-sm-4">Domicilio</dt><dd class="col-sm-8">{{ $domicilio($d) }}</dd>
                        <dt class="col-sm-4">Notificación</dt><dd class="col-sm-8">{{ $notificacionLegible($d) }}</dd>
                        <dt class="col-sm-4">Id del citado</dt><dd class="col-sm-8">{{ $r->id_citado }}</dd>
                        <dt class="col-sm-4">IP</dt><dd class="col-sm-8">{{ $r->ip ?: '—' }}</dd>
                    </dl>
                </details>
            </div>
        @endforeach
    </div>
@endif
