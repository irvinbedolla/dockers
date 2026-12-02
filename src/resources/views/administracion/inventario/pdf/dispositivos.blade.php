{{-- Inventario de dispositivos verificados, para firma. Ver InventarioController::pdf. --}}
@extends('administracion.inventario.pdf._listado')

@php use App\Models\InventarioDispositivo; @endphp

@section('titulo', 'INVENTARIO DE MOBILIARIO Y EQUIPO DE OFICINA')

@section('resumen')
    <strong>TOTAL DE BIENES:</strong> {{ $dispositivos->count() }} &nbsp;&nbsp;&nbsp;
    @foreach (InventarioDispositivo::ESTADOS as $clave => $texto)
        <strong>{{ mb_strtoupper($texto) }}:</strong> {{ $dispositivos->where('estado_uso', $clave)->count() }} &nbsp;&nbsp;
    @endforeach
@endsection

@section('encabezados')
    <th style="width: 4%;">NUM.</th>
    <th style="width: 10%;">DESCRIPCIÓN</th>
    <th style="width: 7%;">MARCA</th>
    <th style="width: 8%;">MODELO</th>
    <th style="width: 9%;">NO. DE SERIE</th>
    <th style="width: 6%;">ESTADO DE USO</th>
    <th style="width: 9%;">UBICACIÓN FÍSICA</th>
    <th style="width: 15%;">RESGUARDANTE</th>
    <th style="width: 14%;">CARACTERÍSTICAS ESPECÍFICAS</th>
    <th style="width: 18%;">OBSERVACIONES ADICIONALES</th>
@endsection

@section('renglones')
    @forelse ($dispositivos as $i => $d)
        <tr>
            <td>{{ $i + 1 }}</td>
            <td>{{ $d->descripcion }}</td>
            <td>{{ $d->marca }}</td>
            <td>{{ $d->modelo }}</td>
            <td>{{ $d->numero_serie ?: 'SN' }}</td>
            <td>{{ mb_strtoupper(InventarioDispositivo::ESTADOS[$d->estado_uso] ?? $d->estado_uso) }}</td>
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
        <tr><td colspan="10" class="vacio">No hay dispositivos verificados.</td></tr>
    @endforelse
@endsection
