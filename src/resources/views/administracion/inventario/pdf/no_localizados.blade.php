{{-- Relación de dispositivos no localizados, con la explicación de cada uno. Ver InventarioController::noLocalizadosPdf. --}}
@extends('administracion.inventario.pdf._listado')

@section('titulo', 'RELACIÓN DE BIENES NO LOCALIZADOS')

@section('resumen')
    <strong>TOTAL DE BIENES NO LOCALIZADOS:</strong> {{ $dispositivos->count() }}
@endsection

@section('encabezados')
    <th style="width: 4%;">NUM.</th>
    <th style="width: 11%;">DESCRIPCIÓN</th>
    <th style="width: 8%;">MARCA</th>
    <th style="width: 9%;">MODELO</th>
    <th style="width: 9%;">NO. DE SERIE</th>
    <th style="width: 10%;">ÚLTIMA UBICACIÓN REGISTRADA</th>
    <th style="width: 15%;">RESGUARDANTE</th>
    <th style="width: 22%;">EXPLICACIÓN</th>
    <th style="width: 12%;">REPORTADO</th>
@endsection

@section('renglones')
    @forelse ($dispositivos as $i => $d)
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
@endsection
