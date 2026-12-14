{{-- Inventario de consumibles verificados, para firma. Parte de pdf/listado (InventarioExportarController). --}}
@php $niveles = ['ok' => 'SUFICIENTE', 'bajo' => 'POR AGOTARSE', 'agotado' => 'AGOTADO']; @endphp

@include('administracion.inventario.pdf._titulos', ['titulo' => 'INVENTARIO DE CONSUMIBLES'])

<div class="datos">
    <strong>FECHA:</strong> {{ $fecha }} &nbsp;&nbsp;&nbsp;
    @if (! empty($delegacion))<strong>DELEGACIÓN:</strong> {{ mb_strtoupper($delegacion) }} &nbsp;&nbsp;&nbsp;@endif
    <strong>TOTAL DE ARTÍCULOS:</strong> {{ $consumibles->count() }} &nbsp;&nbsp;&nbsp;
    <strong>POR AGOTARSE:</strong> {{ $consumibles->filter(fn ($c) => $c->nivel() === 'bajo')->count() }} &nbsp;&nbsp;
    <strong>AGOTADOS:</strong> {{ $consumibles->filter(fn ($c) => $c->nivel() === 'agotado')->count() }}
</div>

<table class="lista">
    <thead>
        <tr>
            <th style="width: 3%;">NUM.</th>
            <th style="width: 13%;">DESCRIPCIÓN</th>
            <th style="width: 9%;">MARCA</th>
            <th style="width: 8%;">MODELO</th>
            <th style="width: 8%;">EXISTENCIA</th>
            <th style="width: 6%;">MÍNIMO</th>
            <th style="width: 8%;">NIVEL DE EXISTENCIA</th>
            <th style="width: 8%;">DELEGACIÓN</th>
            <th style="width: 8%;">UBICACIÓN FÍSICA</th>
            <th style="width: 16%;">PERSONA A CARGO</th>
            <th style="width: 13%;">OBSERVACIONES ADICIONALES</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($consumibles as $i => $c)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $c->descripcion }}</td>
                <td>{{ $c->marca }}</td>
                <td>{{ $c->modelo }}</td>
                <td><strong>{{ $c->cantidad }}</strong> {{ $c->unidad }}</td>
                <td>{{ $c->minimo !== null ? $c->minimo.' '.$c->unidad : '' }}</td>
                <td>{{ $niveles[$c->nivel()] }}</td>
                <td>{{ mb_strtoupper($c->delegacion ?? '') }}</td>
                <td>{{ $c->ubicacion }}</td>
                <td>
                    {{ $c->responsable_nombre ?: 'SIN RESPONSABLE' }}
                    @if ($c->responsable_puesto)<br><span class="chico">{{ $c->responsable_puesto }}</span>@endif
                </td>
                <td class="texto">{{ $c->observaciones }}</td>
            </tr>
        @empty
            <tr><td colspan="11" class="vacio">No hay consumibles verificados.</td></tr>
        @endforelse
    </tbody>
</table>
