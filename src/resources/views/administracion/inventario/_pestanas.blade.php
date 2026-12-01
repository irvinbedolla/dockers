{{-- Pestañas de Administración → Inventario. --}}
@php
    $pestanas = [
        ['ruta' => 'inventario.index',             'icono' => 'bi-pc-display',   'texto' => 'Dispositivos'],
        ['ruta' => 'inventario.consumibles.index', 'icono' => 'bi-battery-half', 'texto' => 'Consumibles'],
    ];
@endphp
<nav class="inv-pestanas" aria-label="Inventario">
    @foreach ($pestanas as $p)
        @php $activa = request()->routeIs($p['ruta']); @endphp
        <a href="{{ route($p['ruta']) }}" class="inv-pestana {{ $activa ? 'is-activa' : '' }}" @if ($activa) aria-current="page" @endif>
            <i class="bi {{ $p['icono'] }}"></i> {{ $p['texto'] }}
        </a>
    @endforeach
</nav>
