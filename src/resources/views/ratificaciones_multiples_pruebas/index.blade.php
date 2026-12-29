@extends('layouts.app')
@section('title', 'Ratificaciones Múltiples (prueba)')

{{--
    Trámites > Ratificaciones Múltiples (RatificacionMultiplePruebasController).
    En prueba: sólo Super Usuario. Se sube el Excel y se generan los documentos
    simulados; nada de esto toca citas, turnos, pagos ni folios reales.
--}}

@section('page_css')
    @include('ratificaciones_multiples_pruebas._estilos')
@endsection

@section('content')
<section class="section tn">
    <div class="section-header d-flex justify-content-between align-items-end flex-wrap gap-2 mb-3">
        <div>
            <span class="rmp-migas">Trámites</span>
            <h3 class="page__heading mb-0">Ratificaciones Múltiples <span class="rmp-prueba">EN PRUEBA</span></h3>
            <span class="small" style="color: var(--tn-tenue);">Sube el Excel de la empresa y mira cómo saldrían el acuse, los convenios, las actas y las constancias. Todo es simulado.</span>
        </div>
    </div>

    <div class="section-body">
        <div class="rmp-aviso mb-3">
            <i class="bi bi-shield-check"></i>
            <b>Modo prueba.</b> Lo que hagas aquí se guarda aparte y no crea citas, ratificaciones, pagos ni folios reales.
            Los documentos salen marcados como <b>SIMULACIÓN</b> y puedes borrar las pruebas cuando quieras.
        </div>

        <div class="tn-tarjeta mb-3 d-flex flex-wrap gap-3 align-items-center justify-content-between">
            <div style="font-size:13px; flex: 1; min-width: 260px;">
                <b>Probar como empresa:</b> llena el formulario público <b>/ratificacion-multiple</b> tal cual lo verá la empresa.
                Con tu sesión entra en modo prueba: no pide la constancia de situación fiscal, no agenda ni manda correo y la prueba aparece aquí.
            </div>
            <a class="btn btn-outline-primary" href="{{ $enLinea }}" target="_blank" rel="noopener"><i class="bi bi-box-arrow-up-right"></i> Abrir /ratificacion-multiple en modo prueba</a>
        </div>

        @if ($errors->any())
            <div class="rmp-error mb-3">
                <b><i class="bi bi-exclamation-triangle"></i> No se pudo cargar el archivo:</b>
                <ul class="mb-0 mt-1">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
            </div>
        @endif

        <form class="tn-tarjeta" method="POST" action="{{ route('rm_pruebas.guardar') }}" enctype="multipart/form-data" id="rmpForm">
            @csrf
            <h4 class="tn-titulo-seccion" style="font-size:16px;font-weight:800;margin:0 0 12px;">Nueva prueba</h4>
            <div class="rmp-form">
                <div class="rmp-ancho">
                    <label class="rmp-etq" for="rmpExcel">Excel de ratificación múltiple (.xlsx)</label>
                    <input type="file" class="form-control" id="rmpExcel" name="excel" accept=".xlsx" required>
                    <span class="small" style="color: var(--tn-tenue);">El mismo formato que descargan las empresas en <a href="{{ \App\Http\Controllers\RatificacionMultipleController::urlFormato() }}">/ratificacion-multiple</a>.</span>
                </div>
                <div>
                    <label class="rmp-etq" for="rmpSede">Delegación</label>
                    <select class="form-select" id="rmpSede" name="delegacion" required>
                        @foreach ($sedes as $s)<option value="{{ $s }}" @selected(old('delegacion', auth()->user()->delegacion ?: 'Morelia') === $s)>{{ $s }}</option>@endforeach
                    </select>
                </div>
                <div>
                    <label class="rmp-etq" for="rmpFecha">Fecha de la audiencia (simulada)</label>
                    <input type="date" class="form-control" id="rmpFecha" name="fecha" value="{{ old('fecha', now()->toDateString()) }}" required>
                </div>
                <div>
                    <label class="rmp-etq" for="rmpHora">Primera audiencia</label>
                    <input type="time" class="form-control" id="rmpHora" name="hora" value="{{ old('hora', '09:00') }}" required>
                </div>
                <div>
                    <label class="rmp-etq" for="rmpMin">Minutos por trabajador</label>
                    <input type="number" class="form-control" id="rmpMin" name="minutos" min="5" max="60" value="{{ old('minutos', \App\Support\RatificacionMultiple::MINUTOS_CITA) }}" required>
                </div>
                <div>
                    <label class="rmp-etq" for="rmpConc">Conciliador(a) que firma</label>
                    <select class="form-select" id="rmpConc" name="conciliador_id">
                        <option value="">De prueba</option>
                        @foreach ($conciliadores as $sede => $lista)
                            <optgroup label="{{ $sede }}">
                                @foreach ($lista as $c)<option value="{{ $c['id'] }}" @selected((int) old('conciliador_id') === $c['id'])>{{ $c['name'] }}</option>@endforeach
                            </optgroup>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="rmp-etq" for="rmpPoder">Folio de representación (opcional)</label>
                    <input type="text" inputmode="numeric" class="form-control" id="rmpPoder" name="poder_folio" maxlength="10" value="{{ old('poder_folio') }}" placeholder="Si existe, se usan sus datos">
                </div>
                <div>
                    <button type="submit" class="btn btn-primary w-100"><i class="bi bi-upload"></i> Cargar y revisar</button>
                </div>
            </div>
        </form>

        <div class="tn-tarjeta mt-3">
            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-2">
                <h4 class="tn-titulo-seccion" style="font-size:16px;font-weight:800;margin:0;">Pruebas anteriores</h4>
                @if ($pruebas->isNotEmpty())
                    <form method="POST" action="{{ route('rm_pruebas.borrar_todas') }}" class="rmp-confirmar"
                          data-titulo="¿Borrar todas las pruebas?" data-texto="Se borran las {{ $pruebas->count() }} pruebas y sus Excel. No afecta nada real.">
                        @csrf @method('DELETE')
                        <button type="submit" class="btn btn-outline-danger btn-sm"><i class="bi bi-trash3"></i> Borrar todas las pruebas</button>
                    </form>
                @endif
            </div>
            @if ($pruebas->isEmpty())
                <p class="mb-0" style="color: var(--tn-tenue); font-size: 13px;">Todavía no hay pruebas. Sube un Excel para empezar.</p>
            @else
                <div class="table-responsive">
                    <table class="table rmp-tabla mb-0">
                        <thead><tr><th>Folio</th><th>Empresa</th><th>Sede</th><th>Audiencia</th><th class="rmp-num">Trabajadores</th><th class="rmp-num">Neto total</th><th>Cargó</th><th></th></tr></thead>
                        <tbody>
                            @foreach ($pruebas as $p)
                                <tr>
                                    <td><a href="{{ route('rm_pruebas.ver', $p) }}"><b>{{ $p->folio }}</b></a></td>
                                    <td>{{ $p->empresa ?: '—' }}<div class="small" style="color: var(--tn-tenue);">{{ $p->archivo_nombre }}</div></td>
                                    <td>{{ $p->delegacion }}</td>
                                    <td>{{ $p->fecha_audiencia->format('d/m/Y') }}</td>
                                    <td class="rmp-num">{{ $p->trabajadores }}</td>
                                    <td class="rmp-num">${{ number_format((float) $p->monto_total, 2) }}</td>
                                    <td>{{ $p->usuario->name ?? '—' }}<div class="small" style="color: var(--tn-tenue);">{{ $p->created_at->format('d/m/Y h:i a') }}</div></td>
                                    <td class="text-end" style="white-space: nowrap;">
                                        <a class="btn btn-outline-secondary btn-sm" href="{{ route('rm_pruebas.ver', $p) }}"><i class="bi bi-eye"></i> Ver</a>
                                        <form method="POST" action="{{ route('rm_pruebas.borrar', $p) }}" class="d-inline rmp-confirmar"
                                              data-titulo="¿Borrar la prueba {{ $p->folio }}?" data-texto="Se borra esta prueba y su Excel. No afecta nada real.">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger btn-sm" aria-label="Borrar {{ $p->folio }}"><i class="bi bi-trash3"></i></button>
                                        </form>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>
</section>
@endsection

@section('scripts')
    @include('ratificaciones_multiples_pruebas._scripts')
@endsection
