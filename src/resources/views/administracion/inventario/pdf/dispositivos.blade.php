{{-- Inventario de dispositivos verificados, para firma. Parte de pdf/listado (InventarioExportarController). --}}
@php use App\Models\InventarioDispositivo; @endphp

@include('administracion.inventario.pdf._titulos', ['titulo' => 'INVENTARIO DE MOBILIARIO Y EQUIPO DE OFICINA'])

<div class="datos">
    <strong>FECHA:</strong> {{ $fecha }} &nbsp;&nbsp;&nbsp;
    @if (! empty($delegacion))<strong>DELEGACIÓN:</strong> {{ mb_strtoupper($delegacion) }} &nbsp;&nbsp;&nbsp;@endif
    <strong>TOTAL DE BIENES:</strong> {{ $dispositivos->count() }} &nbsp;&nbsp;&nbsp;
    @foreach (InventarioDispositivo::ESTADOS as $clave => $texto)
        <strong>{{ mb_strtoupper($texto) }}:</strong> {{ $dispositivos->where('estado_uso', $clave)->count() }} &nbsp;&nbsp;
    @endforeach
</div>

<table class="lista">
    <thead>
        <tr>
            <th style="width: 3%;">NUM.</th>
            <th style="width: 8%;">DESCRIPCIÓN</th>
            <th style="width: 6%;">MARCA</th>
            <th style="width: 7%;">MODELO</th>
            <th style="width: 8%;">NO. DE SERIE</th>
            <th style="width: 5%;">ESTADO DE USO</th>
            <th style="width: 8%;">DELEGACIÓN</th>
            <th style="width: 8%;">UBICACIÓN FÍSICA</th>
            <th style="width: 17%;">RESGUARDANTE</th>
            <th style="width: 11%;">CARACTERÍSTICAS ESPECÍFICAS</th>
            <th style="width: 19%;">OBSERVACIONES ADICIONALES</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($dispositivos as $i => $d)
            <tr>
                <td>{{ $i + 1 }}</td>
                <td>{{ $d->descripcion }}</td>
                <td>{{ $d->marca }}</td>
                <td>{{ $d->modelo }}</td>
                <td>{{ $d->numero_serie ?: 'SN' }}</td>
                <td>{{ mb_strtoupper(InventarioDispositivo::ESTADOS[$d->estado_uso] ?? $d->estado_uso) }}</td>
                <td>{{ mb_strtoupper($d->delegacion ?? '') }}</td>
                <td>{{ $d->ubicacion }}</td>
                <td>
                    {{ $d->resguardante_nombre ?: 'SIN RESGUARDANTE' }}
                    @if ($d->resguardante_puesto)<br><span class="chico">{{ $d->resguardante_puesto }}</span>@endif
                </td>
                <td class="texto">{{ $d->caracteristicas }}</td>
                <td class="texto">
                    @if ($d->estado_uso === 'malo' && $d->razon_malo)<strong>MAL ESTADO:</strong> {{ $d->razon_malo }}@if ($d->observaciones)<br>@endif @endif
                    {{ $d->observaciones }}
                </td>
            </tr>
        @empty
            <tr><td colspan="11" class="vacio">No hay dispositivos verificados.</td></tr>
        @endforelse
    </tbody>
</table>
