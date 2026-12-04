{{-- Relación de consumibles no localizados, con la explicación de cada uno. Parte de pdf/listado (InventarioExportarController). --}}
@include('administracion.inventario.pdf._titulos', ['titulo' => 'RELACIÓN DE CONSUMIBLES NO LOCALIZADOS'])

<div class="datos">
    <strong>FECHA:</strong> {{ $fecha }} &nbsp;&nbsp;&nbsp;
    @if (! empty($delegacion))<strong>DELEGACIÓN:</strong> {{ mb_strtoupper($delegacion) }} &nbsp;&nbsp;&nbsp;@endif
    <strong>TOTAL DE CONSUMIBLES NO LOCALIZADOS:</strong> {{ $consumiblesNoLocalizados->count() }}
</div>

<table class="lista">
    <thead>
        <tr>
            <th style="width: 3%;">NUM.</th>
            <th style="width: 10%;">DESCRIPCIÓN</th>
            <th style="width: 7%;">MARCA</th>
            <th style="width: 7%;">MODELO</th>
            <th style="width: 8%;">EXISTENCIA REGISTRADA</th>
            <th style="width: 8%;">DELEGACIÓN</th>
            <th style="width: 8%;">ÚLTIMA UBICACIÓN REGISTRADA</th>
            <th style="width: 15%;">PERSONA A CARGO</th>
            <th style="width: 24%;">EXPLICACIÓN</th>
            <th style="width: 10%;">REPORTADO</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($consumiblesNoLocalizados as $i => $c)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $c->descripcion }}</td>
                <td>{{ $c->marca }}</td>
                <td>{{ $c->modelo }}</td>
                <td>{{ $c->cantidad }} {{ $c->unidad }}</td>
                <td>{{ mb_strtoupper($c->delegacion ?? '') }}</td>
                <td>{{ $c->ubicacion }}</td>
                <td>
                    {{ $c->responsable_nombre ?: 'SIN RESPONSABLE' }}
                    @if ($c->responsable_puesto)<br><span class="chico">{{ $c->responsable_puesto }}</span>@endif
                </td>
                <td class="texto">{{ $c->no_localizado_motivo }}</td>
                <td>
                    {{ $c->no_localizado_at?->format('d/m/Y') }}
                    @if ($c->reportoNoLocalizado)<br><span class="chico">{{ mb_strtoupper($c->reportoNoLocalizado->name) }}</span>@endif
                </td>
            </tr>
        @empty
            <tr><td colspan="10" class="vacio">No hay consumibles marcados como no localizados.</td></tr>
        @endforelse
    </tbody>
</table>
