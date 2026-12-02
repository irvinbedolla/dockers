{{-- Relación de dispositivos no localizados, con la explicación de cada uno. Parte de pdf/listado (InventarioExportarController). --}}
@include('administracion.inventario.pdf._titulos', ['titulo' => 'RELACIÓN DE BIENES NO LOCALIZADOS'])

<div class="datos">
    <strong>FECHA:</strong> {{ $fecha }} &nbsp;&nbsp;&nbsp;
    <strong>TOTAL DE BIENES NO LOCALIZADOS:</strong> {{ $noLocalizados->count() }}
</div>

<table class="lista">
    <thead>
        <tr>
            <th style="width: 3%;">NUM.</th>
            <th style="width: 10%;">DESCRIPCIÓN</th>
            <th style="width: 7%;">MARCA</th>
            <th style="width: 8%;">MODELO</th>
            <th style="width: 8%;">NO. DE SERIE</th>
            <th style="width: 9%;">ÚLTIMA UBICACIÓN REGISTRADA</th>
            <th style="width: 19%;">RESGUARDANTE</th>
            <th style="width: 25%;">EXPLICACIÓN</th>
            <th style="width: 11%;">REPORTADO</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($noLocalizados as $i => $d)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $d->descripcion }}</td>
                <td>{{ $d->marca }}</td>
                <td>{{ $d->modelo }}</td>
                <td>{{ $d->numero_serie ?: 'SN' }}</td>
                <td>{{ $d->ubicacion }}</td>
                <td>
                    {{ $d->resguardante_nombre ?: 'SIN RESGUARDANTE' }}
                    @if ($d->resguardante_puesto)<br><span class="chico">{{ $d->resguardante_puesto }}</span>@endif
                </td>
                <td class="texto">{{ $d->no_localizado_motivo }}</td>
                <td>
                    {{ $d->no_localizado_at?->format('d/m/Y') }}
                    @if ($d->reportoNoLocalizado)<br><span class="chico">{{ mb_strtoupper($d->reportoNoLocalizado->name) }}</span>@endif
                </td>
            </tr>
        @empty
            <tr><td colspan="9" class="vacio">No hay bienes marcados como no localizados.</td></tr>
        @endforelse
    </tbody>
</table>
