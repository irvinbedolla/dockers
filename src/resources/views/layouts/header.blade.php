<form class="form-inline me-auto mb-0" action="#">
    <ul class="navbar-nav me-3 mb-0 d-flex align-items-center">
        <li class="nav-item">
            {{-- Botón de menú: tres rayas dibujadas con <span>, no un glifo de
                 icono, para poder animarlas al abrir y cerrar. --}}
            <a href="#" data-toggle="sidebar" role="button" class="nav-link nav-link-lg boton-menu"
               aria-label="Mostrar u ocultar el menú" aria-expanded="true" aria-controls="sidebar-wrapper">
                <span class="boton-menu__cajon" aria-hidden="true">
                    <span class="boton-menu__raya"></span>
                    <span class="boton-menu__raya"></span>
                    <span class="boton-menu__raya"></span>
                </span>
            </a>
        </li>
    </ul>
</form>

<ul class="navbar-nav navbar-right ms-auto mb-0 d-flex align-items-center">
    @if(\Illuminate\Support\Facades\Auth::user())
        @php
            $usuarioBarra = \Illuminate\Support\Facades\Auth::user();
            // users.name viene en mayúsculas y con espacios de sobra.
            $nombreBarra  = \Illuminate\Support\Str::title(preg_replace('/\s+/', ' ', trim($usuarioBarra->name)));
            $rolBarra     = $usuarioBarra->getRoleNames()->first();
            // Nombres de rol que se muestran distinto al usuario final.
            $rolesMostrados = [
                'Enlace'      => 'Enlace Administrativo',
                'Estadistica' => 'Enlace Técnico',
                'Turnos' => 'Recepcion',
            ];
            $rolBarra = $rolesMostrados[$rolBarra] ?? $rolBarra;
        @endphp

        {{-- "Ver como" (sólo Super Usuario; también mientras ve como otra persona): App\Support\VerComo. --}}
        @php $vcRealBarra = \App\Support\VerComo::real() ?? $usuarioBarra; @endphp
        @if (\App\Support\VerComo::puede($vcRealBarra))
            <li class="nav-item me-1">
                <a href="#" class="nav-link vc-ojo {{ \App\Support\VerComo::activo() ? 'is-activo' : '' }}" data-bs-toggle="modal" data-bs-target="#vcModal"
                   title="{{ \App\Support\VerComo::activo() ? 'Estás viendo como otra persona: cambiar o salir' : 'Ver como otra persona o rol' }}" aria-label="Ver como">
                    <i class="bi {{ \App\Support\VerComo::activo() ? 'bi-eye-fill' : 'bi-eye' }}" aria-hidden="true"></i>
                </a>
            </li>
            @push('modals')
                @include('ver_como._modal')
            @endpush
        @endif

        <li class="dropdown nav-item">
            <a href="#" data-bs-toggle="dropdown" class="nav-link dropdown-toggle nav-link-lg nav-link-user d-flex align-items-center text-white">
                {{-- La máscara es el <span>: la foto que el usuario suba, con
                     cualquier proporción, se recorta al círculo por object-fit. --}}
                {{-- En diciembre y enero, con el anillo de "Tu año en el CCL" (App\Support\ResumenAnual). --}}
                @php $raBarra = \App\Support\ResumenAnual::paraVista($usuarioBarra); @endphp
                @if ($raBarra)
                    <span class="me-2 d-inline-flex">
                        <x-resumen-anual.anillo :ra="$raBarra" tam="barra">
                            <span class="avatar-usuario">
                                <img src="{{ $usuarioBarra->avatar_url }}" alt="Foto de {{ $nombreBarra }}">
                            </span>
                        </x-resumen-anual.anillo>
                    </span>
                @else
                    <span class="avatar-usuario me-2">
                        <img src="{{ $usuarioBarra->avatar_url }}" alt="Foto de {{ $nombreBarra }}">
                    </span>
                @endif
                <span class="usuario-barra d-none d-lg-flex">
                    <span class="usuario-barra__nombre">{{ $nombreBarra }}</span>
                    @if ($rolBarra)
                        <span class="usuario-barra__rol">{{ $rolBarra }}</span>
                    @endif
                </span>
            </a>

            <div class="dropdown-menu dropdown-menu-end shadow-sm">
                @if ($raBarra)
                    <a href="#" class="dropdown-item d-flex align-items-center" data-ra-abrir>
                        <i class="bi bi-stars me-2" style="color: #CEA845;"></i> Ver mi {{ $raBarra['anio'] }} en el CCL
                    </a>
                    <div class="dropdown-divider"></div>
                @endif
                <a href="{{ route('perfil') }}" class="dropdown-item d-flex align-items-center">
                    <i class="bi bi-person-circle me-2 text-success"></i> Mi perfil
                </a>
                <div class="dropdown-divider"></div>
                <form id="logout-form" action="{{ route('logout') }}" method="POST" class="m-0">
                    @csrf
                    <button type="submit" class="dropdown-item text-danger d-flex align-items-center">
                        <i class="bi bi-door-open me-2"></i> Salir
                    </button>
                </form>
            </div>
        </li>
    @endif
</ul>