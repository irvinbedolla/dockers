@extends('layouts.app')
@section('title', 'Prueba '.$prueba->folio)

@php
    use App\Support\RatificacionMultipleSimulacion as Sim;
    $mon = fn ($v) => '$'.number_format((float) $v, 2);
    $dom = $prueba->encabezado['domicilio'] ?? [];
@endphp

@section('page_css')
    @include('ratificaciones_multiples_pruebas._estilos')
@endsection

@section('content')
<section class="section tn">
    <div class="section-header d-flex justify-content-between align-items-end flex-wrap gap-2 mb-3">
        <div>
            <a class="rmp-migas" href="{{ route('rm_pruebas.index') }}"><i class="bi bi-arrow-left"></i> Ratificaciones Múltiples</a>
            <h3 class="page__heading mb-0">{{ $prueba->folio }} <span class="rmp-prueba">SIMULACIÓN</span></h3>
            <span class="small" style="color: var(--tn-tenue);">{{ $prueba->empresa ?: 'Empresa sin nombre en el Excel' }} · {{ $prueba->archivo_nombre }}</span>
        </div>
        <form method="POST" action="{{ route('rm_pruebas.borrar', $prueba) }}" class="rmp-confirmar"
              data-titulo="¿Borrar la prueba {{ $prueba->folio }}?" data-texto="Se borra esta prueba y su Excel. No afecta nada real.">
            @csrf @method('DELETE')
            <button type="submit" class="btn btn-outline-danger"><i class="bi bi-trash3"></i> Borrar esta prueba</button>
        </form>
    </div>

    <div class="section-body">
        <div class="tn-tarjeta">
            <div class="rmp-resumen mb-3">
                <div><b>Empresa / solicitante</b>{{ $prueba->empresa ?: '—' }}</div>
                <div><b>Domicilio</b>{{ implode(', ', array_filter([$dom['calle'] ?? null, $dom['numero'] ?? null, $dom['colonia'] ?? null, isset($dom['cp']) ? 'C.P. '.$dom['cp'] : null, $dom['municipio'] ?? null, $dom['estado'] ?? null])) ?: '—' }}</div>
                <div><b>Folio de representación</b>{{ $prueba->poder_folio ?: ($prueba->encabezado['folio'] ?? '') ?: '—' }}</div>
                <div><b>Delegación</b>{{ $prueba->delegacion }}</div>
                <div><b>Citas (simuladas)</b>{{ $dias->map(fn ($d) => $d->format('d/m/Y'))->implode(', ') }}</div>
                <div><b>Ratificadores</b>{{ $ratificadores->count() ?: '—' }} {{ $ratificadores->count() === 1 ? 'persona' : 'personas' }}</div>
                <div><b>Conciliadores (al azar)</b>{{ $conciliadores->count() }} {{ $conciliadores->count() === 1 ? 'persona' : 'personas' }}</div>
                <div><b>Trabajadores</b>{{ $prueba->renglones->count() }}</div>
                <div><b>Neto total</b>{{ $mon($prueba->monto_total) }}</div>
            </div>

            @if ($prueba->errores || $conErrores)
                <div class="rmp-error mb-3">
                    <b><i class="bi bi-exclamation-triangle"></i> La solicitud en línea rechazaría este archivo.</b>
                    En la prueba puedes generar los documentos igual; esto es lo que vería la empresa:
                    <ul class="mb-0 mt-1">
                        @foreach ($prueba->errores ?? [] as $e)<li>{{ $e }}</li>@endforeach
                        @if ($conErrores)<li>{{ $conErrores === 1 ? '1 trabajador tiene' : $conErrores.' trabajadores tienen' }} observaciones (abajo, en rojo).</li>@endif
                    </ul>
                </div>
            @else
                <div class="rmp-aviso mb-3" style="background:#E7F4EC;color:#1E6B3A;"><i class="bi bi-check-circle"></i> El archivo pasa las mismas revisiones que la solicitud en línea.</div>
            @endif

            <div class="rmp-acciones">
                <a class="btn tn-boton-dorado" href="{{ route('rm_pruebas.lote', $prueba) }}" target="_blank" id="rmpLote"><i class="bi bi-files"></i> Todo el lote en un PDF</a>
                <a class="btn btn-outline-secondary" href="{{ route('rm_pruebas.solicitud', $prueba) }}" target="_blank"><i class="bi bi-file-earmark-text"></i> Solicitud</a>
                <a class="btn btn-outline-secondary" href="{{ route('rm_pruebas.acuse', $prueba) }}" target="_blank"><i class="bi bi-receipt"></i> Acuse del lote</a>
                <span class="small" style="color: var(--tn-tenue);">El lote completo junta la solicitud, el acuse y los {{ count(Sim::DOCUMENTOS) }} documentos de cada trabajador; con muchos trabajadores tarda un poco.</span>
            </div>
        </div>

        <div class="tn-tarjeta mt-3">
            <h4 class="tn-titulo-seccion" style="font-size:16px;font-weight:800;margin:0 0 10px;">Trabajadores</h4>
            <div class="table-responsive">
                <table class="table rmp-tabla mb-0">
                    <thead><tr><th>No.</th><th>Trabajador</th><th>Cita</th><th>Ratificador(a)</th><th>Conciliador(a)</th><th class="rmp-num">Total bruto</th><th class="rmp-num">Impuesto</th><th class="rmp-num">Neto</th><th>Revisión</th><th>Documentos simulados</th></tr></thead>
                    <tbody>
                        @foreach ($prueba->renglones as $i => $t)
                            @php $d = $t->datos; $errs = $d['errores'] ?? []; $avs = $d['avisos'] ?? []; $c = Sim::cita($prueba, $t); @endphp
                            <tr>
                                <td>{{ $t->numero }}</td>
                                <td>
                                    <b>{{ $t->nombre_completo }}</b>
                                    <div class="small" style="color: var(--tn-tenue);">{{ $d['puesto'] ?? '' }} · {{ Sim::nue($prueba, $t) }}</div>
                                    @if ($errs || $avs)
                                        <ul class="rmp-detalle">
                                            @foreach ($errs as $e)<li style="color:#B42318">{{ $e }}</li>@endforeach
                                            @foreach ($avs as $a)<li style="color:#6B5310">{{ $a }}</li>@endforeach
                                        </ul>
                                    @endif
                                </td>
                                <td style="white-space: nowrap;">{{ $c['fecha']->format('d/m/Y') }}<div class="small" style="color: var(--tn-tenue);">{{ $c['hora']->format('h:i a') }}</div></td>
                                <td>{{ $c['ratificador'] ?: '—' }}@if ($c['modulo'])<div class="small" style="color: var(--tn-tenue);">{{ $c['modulo'] }}</div>@endif</td>
                                <td>{{ $c['conciliador'] ?: '—' }}</td>
                                <td class="rmp-num">{{ $mon($d['total'] ?? 0) }}</td>
                                <td class="rmp-num">{{ $mon($d['impuesto'] ?? 0) }}</td>
                                <td class="rmp-num"><b>{{ $mon($d['neto'] ?? 0) }}</b></td>
                                <td>
                                    @if ($errs)<span class="rmp-chip rmp-chip--error"><i class="bi bi-x-circle"></i> {{ count($errs) }} {{ count($errs) === 1 ? 'error' : 'errores' }}</span>
                                    @elseif ($avs)<span class="rmp-chip rmp-chip--aviso"><i class="bi bi-info-circle"></i> Avisos</span>
                                    @else<span class="rmp-chip rmp-chip--ok"><i class="bi bi-check-circle"></i> Correcto</span>@endif
                                </td>
                                <td>
                                    <div class="rmp-docs">
                                        @foreach (Sim::DOCUMENTOS as $k => $nombre)
                                            <a class="btn btn-outline-secondary" href="{{ route('rm_pruebas.documento', [$prueba, $t, $k]) }}" target="_blank">{{ $nombre }}</a>
                                        @endforeach
                                        <a class="btn btn-outline-primary" href="{{ route('rm_pruebas.trabajador', [$prueba, $t]) }}" target="_blank"><i class="bi bi-files"></i> Todos</a>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="small mt-2 mb-0" style="color: var(--tn-tenue);">
                Los documentos usan las mismas plantillas de la ratificación y llevan como fecha de captura el día en que se subió el Excel ({{ $prueba->created_at->format('d/m/Y') }}). Lo que el Excel no trae y se captura en ventanilla
                (identificación del trabajador, horario, días de descanso) aparece como <b>[POR CAPTURAR]</b>.
            </p>
        </div>
    </div>
</section>
@endsection

@section('scripts')
    @include('ratificaciones_multiples_pruebas._scripts')
@endsection
