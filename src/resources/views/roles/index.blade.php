@extends('layouts.app')
@section('title', 'Gestión de Roles')

{{--
    Cada rol con los usuarios que lo tienen, sus permisos y las áreas a las que
    entra: tabla en computadora, tarjetas en móvil (la misma tabla, con CSS).
    El área sale del primer tramo del nombre del permiso
    (solicitudes_ver → Solicitudes).
--}}

@php
    use Illuminate\Support\Str;

    // Sólo los prefijos que no se leen bien tal cual; los demás van capitalizados.
    $nombresArea = [
        'asesoria'   => 'Asesoría',
        'audiencia'  => 'Audiencias',
        'bloqueo'    => 'Bloqueo de sede',
        'cambiar'    => 'Cambio de fechas',
        'casos'      => 'Casos de excepción',
        'excepcion'  => 'Casos de excepción',
        'incidencia' => 'Incidencias',
        'oficialia'  => 'Oficialía',
        'por'        => 'Por notificar',
        'retroceso'  => 'Retrocesos',
        'sinotifico' => 'SiNotifico',
    ];
    $areasDe = fn ($role) => $role->permissions
        ->countBy(function ($permiso) use ($nombresArea) {
            $prefijo = Str::before($permiso->name, '_');
            return $nombresArea[$prefijo] ?? Str::ucfirst($prefijo);
        })
        ->sortDesc();
    // Un icono distinto por rol, para ubicarlo de un vistazo. La clave es el nombre
    // en slug; un rol que no esté aquí (nuevo o renombrado) lleva el escudo.
    $iconosRol = [
        'super-usuario'                  => 'key',
        'administrador'                  => 'person-gear',
        'auxiliar'                       => 'person-badge',
        'auxiliar-cumplimientos'         => 'clipboard-check',
        'auxiliar-poderes'               => 'file-earmark-person',
        'auxiliar-ratificaciones'        => 'patch-check',
        'auxiliar-solicitudes'           => 'file-earmark-text',
        'capacitacion-admin'             => 'easel',
        'capacitacion-usuario'           => 'mortarboard',
        'conciliacion-genero-e-igualdad' => 'gender-ambiguous',
        'conciliador'                    => 'people',
        'cumplimientos'                  => 'cash-coin',
        'delegado'                       => 'building',
        'directivo'                      => 'briefcase',
        'enlace'                         => 'link-45deg',
        'estadistica'                    => 'bar-chart-line',
        'excepcion'                      => 'exclamation-triangle',
        'notificador'                    => 'envelope-paper',
        'orientador'                     => 'compass',
        'particular'                     => 'person-vcard',
        'recepcion-general'              => 'bell',
        'recepcion-morelia-01'           => 'headset',
        'recepcion-morelia-02'           => 'headset',
        'registro'                       => 'journal',
        'solicitante'                    => 'person-raised-hand',
        'tercer-encuentro'               => 'calendar-event',
        'turnos'                         => 'ticket-perforated',
    ];
    $chipsVisibles = 4;
    $porPagina = 12;
@endphp

@section('page_css')
    @include('turnos._estilos')
    <style>
        .rl-nuevo {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 9px 18px;
            border-radius: 8px;
            background: var(--tn-dorado);
            color: var(--tn-tinta);
            font-weight: 700;
            text-decoration: none;
        }
        .rl-nuevo:hover { background: #BD9738; color: var(--tn-tinta); text-decoration: none; }

        .rl-barra {
            display: flex;
            flex-wrap: wrap;
            align-items: center;
            justify-content: space-between;
            gap: 12px;
            margin-bottom: 16px;
        }
        .rl-buscar { position: relative; flex: 0 1 360px; }
        .rl-buscar i {
            position: absolute;
            left: 14px;
            top: 50%;
            transform: translateY(-50%);
            color: var(--tn-tenue);
            pointer-events: none;
        }
        .rl-buscar input {
            width: 100%;
            height: 42px;
            padding: 0 14px 0 40px;
            border: 1px solid var(--tn-borde);
            border-radius: 10px;
            background: #fff;
            color: var(--tn-tinta);
        }
        .rl-buscar input:focus {
            outline: none;
            border-color: var(--tn-verde);
            box-shadow: 0 0 0 3px rgba(73, 97, 99, .15);
        }
        .rl-conteo { color: var(--tn-suave); font-size: 13.5px; }

        /* Sin overflow: hidden, para no recortar el menú de los tres puntos. */
        .rl-tabla {
            width: 100%;
            /* Anchos fijos: las columnas no se mueven al cambiar de página. */
            table-layout: fixed;
            border: 1px solid var(--tn-borde);
            border-radius: 12px;
            border-collapse: separate;
            border-spacing: 0;
            background: #fff;
        }
        .rl-tabla th {
            padding: 13px 16px;
            background: var(--tn-verde);
            color: #fff;
            font-size: 13px;
            font-weight: 700;
            white-space: nowrap;
        }
        .rl-tabla th:first-child { width: 30%; border-top-left-radius: 11px; }
        .rl-tabla th:last-child { border-top-right-radius: 11px; }
        .rl-tabla td { padding: 12px 16px; border-bottom: 1px solid #EEF2F2; vertical-align: middle; }
        .rl-tabla th:first-child, .rl-tabla td:first-child { padding-left: 20px; }
        .rl-tabla th:last-child, .rl-tabla td:last-child { padding-right: 20px; }
        .rl-tabla .rl-dato { width: 98px; text-align: right; white-space: nowrap; }
        .rl-tabla th.rl-areas, .rl-tabla td.rl-areas { padding-left: 32px; }
        .rl-tabla .rl-acciones { width: 172px; text-align: right; }
        .rl-rol { transition: background-color .15s ease; }
        .rl-rol:hover { background: #FAFBFB; }
        .rl-tabla[hidden], .rl-rol[hidden], .rl-chip[hidden], .rl-vacio[hidden], .rl-paginas[hidden] { display: none; }

        .rl-cabeza { display: flex; align-items: center; gap: 12px; }
        .rl-icono {
            flex: 0 0 auto;
            display: grid;
            place-items: center;
            width: 40px;
            height: 40px;
            border-radius: 10px;
            background: #456061;
            color: var(--tn-dorado);
            font-size: 18px;
        }
        .rl-nombre {
            min-width: 0;
            color: var(--tn-tinta);
            font-size: 15px;
            font-weight: 700;
            line-height: 1.25;
            overflow-wrap: anywhere;
        }
        .rl-mas {
            width: 34px;
            height: 34px;
            border: 0;
            border-radius: 8px;
            background: transparent;
            color: var(--tn-suave);
        }
        .rl-mas:hover, .rl-mas[aria-expanded="true"] { background: #EEF2F2; color: var(--tn-tinta); }
        .rl-eliminar, .rl-eliminar:hover, .rl-eliminar:focus { color: #8C1D40; }
        .rl-eliminar:hover, .rl-eliminar:focus, .rl-eliminar:active { background: #F6E4EA; color: #8C1D40; }

        .rl-dato strong { color: var(--tn-tinta); font-size: 15px; }
        .rl-dato span { display: none; }

        .rl-chips { display: flex; flex-wrap: wrap; gap: 6px; }
        .rl-chip {
            padding: 3px 10px;
            border: 0;
            border-radius: 6px;
            background: #EEF2F2;
            color: var(--tn-verde);
            font-size: 12px;
            font-weight: 600;
            line-height: 1.5;
        }
        .rl-chip--mas { background: #FBF4E1; color: #7A5D10; }
        .rl-chip--mas:hover { background: #F4E7C0; }
        .rl-sin { color: var(--tn-suave); font-size: 12.5px; }

        .rl-botones { display: flex; align-items: center; justify-content: flex-end; gap: 6px; }
        .rl-editar {
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            padding: 6px 14px;
            border: 1px solid var(--tn-verde);
            border-radius: 8px;
            color: var(--tn-verde);
            font-weight: 600;
            text-decoration: none;
        }
        .rl-editar:hover { background: var(--tn-verde); color: #fff; text-decoration: none; }

        .rl-borrar {
            display: grid;
            place-items: center;
            width: 36px;
            height: 36px;
            border: 1px solid #E3C3CE;
            border-radius: 8px;
            background: #fff;
            color: #8C1D40;
        }
        .rl-borrar:hover { background: #8C1D40; border-color: #8C1D40; color: #fff; }
        .rl-botones .dropdown { display: none; }

        .rl-nuevo:focus-visible, .rl-editar:focus-visible, .rl-borrar:focus-visible, .rl-mas:focus-visible, .rl-chip--mas:focus-visible {
            outline: 2px solid var(--tn-dorado);
            outline-offset: 2px;
        }
        .rl-paginas { display: flex; flex-wrap: wrap; justify-content: center; gap: 6px; margin-top: 22px; }
        .rl-pagina {
            min-width: 38px;
            height: 38px;
            padding: 0 10px;
            border: 1px solid var(--tn-borde);
            border-radius: 8px;
            background: #fff;
            color: var(--tn-verde);
            font-weight: 600;
        }
        .rl-pagina:hover:not(:disabled) { border-color: var(--tn-verde); }
        .rl-pagina[aria-current] { background: var(--tn-verde); border-color: var(--tn-verde); color: #fff; }
        .rl-pagina:disabled { opacity: .45; }
        .rl-pagina:focus-visible { outline: 2px solid var(--tn-dorado); outline-offset: 2px; }

        .rl-vacio { padding: 48px 20px; text-align: center; color: var(--tn-suave); }

        /* Móvil: cada fila se acomoda como tarjeta y el encabezado sólo se lee en voz alta. */
        @media (max-width: 767.98px) {
            .rl-buscar { flex: 1 1 100%; }

            .rl-tabla:not([hidden]) { display: block; border: 0; background: none; }
            .rl-tabla thead { position: absolute; width: 1px; height: 1px; overflow: hidden; clip-path: inset(50%); }
            .rl-tabla tbody {
                display: grid;
                grid-template-columns: repeat(auto-fill, minmax(min(100%, 320px), 1fr));
                gap: 14px;
            }
            .rl-rol:not([hidden]) {
                position: relative;
                display: grid;
                grid-template-columns: repeat(2, minmax(0, 1fr));
                grid-template-rows: auto auto 1fr auto;
                gap: 14px 10px;
                padding: 18px 20px;
                border: 1px solid var(--tn-borde);
                border-radius: 12px;
                background: #fff;
            }
            .rl-tabla .rl-rol td { display: block; width: auto; padding: 0; border: 0; }
            .rl-tabla .rl-rol td:not(.rl-dato) { grid-column: 1 / -1; }

            .rl-cabeza { min-height: 40px; padding-right: 40px; }
            .rl-nombre { font-size: 16px; }

            .rl-tabla .rl-rol td.rl-dato {
                padding: 8px 12px;
                border-radius: 8px;
                background: var(--tn-fondo);
                color: var(--tn-suave);
                font-size: 12.5px;
                text-align: left;
            }
            .rl-dato strong { display: block; font-size: 18px; line-height: 1.3; }
            .rl-dato span { display: inline; }

            .rl-editar { flex: 1 1 auto; min-height: 44px; }
            /* Los tres puntos suben a la esquina de la tarjeta. */
            .rl-borrar { display: none; }
            .rl-botones .dropdown { display: block; position: absolute; top: 16px; right: 12px; }
            .rl-mas { width: 44px; height: 44px; }
        }
    </style>
@endsection

@section('content')
    <section class="section tn">
        <div class="section-header d-flex justify-content-between align-items-center mb-4">
            <h3 class="page__heading mb-0">Gestión de Roles</h3>
            @can('roles_crear')
                <a class="rl-nuevo" href="{{ route('roles.create') }}" onclick="crear_rol();">
                    <i class="bi bi-plus-lg"></i> Nuevo Rol
                </a>
            @endcan
        </div>

        <div class="section-body">
            <div class="rl-barra">
                <div class="rl-buscar">
                    <i class="bi bi-search"></i>
                    <input type="search" id="rl-buscar" placeholder="Buscar por rol o área" aria-label="Buscar por rol o área" autocomplete="off">
                </div>
                <span class="rl-conteo" id="rl-conteo" aria-live="polite">{{ $roles->count() }} {{ $roles->count() === 1 ? 'rol' : 'roles' }}</span>
            </div>

            <table class="rl-tabla" id="rl-tabla" @if ($roles->isEmpty()) hidden @endif>
                <thead>
                    <tr>
                        <th scope="col">Rol</th>
                        <th scope="col" class="rl-dato">Usuarios</th>
                        <th scope="col" class="rl-dato">Permisos</th>
                        <th scope="col" class="rl-areas">Áreas</th>
                        @canany(['roles_editar', 'roles_eliminar'])
                            <th scope="col" class="rl-acciones">Acciones</th>
                        @endcanany
                    </tr>
                </thead>
                <tbody>
                    @foreach ($roles as $role)
                        @php
                            $areas = $areasDe($role);
                            $permisos = $role->permissions->count();
                            $ocultos = max(0, $areas->count() - $chipsVisibles);
                        @endphp
                        <tr class="rl-rol" data-buscar="{{ $role->name }} {{ $areas->keys()->implode(' ') }}" @if ($loop->index >= $porPagina) hidden @endif>
                            <td>
                                <div class="rl-cabeza">
                                    <span class="rl-icono"><i class="bi bi-{{ $iconosRol[Str::slug($role->name)] ?? 'shield-lock' }}"></i></span>
                                    <span class="rl-nombre">{{ $role->name }}</span>
                                </div>
                            </td>
                            <td class="rl-dato">
                                <strong>{{ number_format($role->users_count) }}</strong>
                                <span>{{ $role->users_count === 1 ? 'usuario' : 'usuarios' }}</span>
                            </td>
                            <td class="rl-dato">
                                <strong>{{ $permisos }}</strong>
                                <span>{{ $permisos === 1 ? 'permiso' : 'permisos' }}</span>
                            </td>
                            <td class="rl-areas">
                                <div class="rl-chips">
                                    @forelse ($areas as $area => $cuantos)
                                        <span class="rl-chip" title="{{ $cuantos }} {{ $cuantos === 1 ? 'permiso' : 'permisos' }}" @if ($loop->index >= $chipsVisibles) hidden @endif>{{ $area }}</span>
                                    @empty
                                        <span class="rl-sin">Sin permisos asignados</span>
                                    @endforelse
                                    @if ($ocultos)
                                        <button type="button" class="rl-chip rl-chip--mas" aria-expanded="false" aria-label="Ver {{ $ocultos }} áreas más" data-mas="+{{ $ocultos }}">+{{ $ocultos }}</button>
                                    @endif
                                </div>
                            </td>
                            @canany(['roles_editar', 'roles_eliminar'])
                                <td class="rl-acciones">
                                    <div class="rl-botones">
                                        @can('roles_editar')
                                            <a class="rl-editar" href="{{ route('roles.edit', $role->id) }}" onclick="editar_rol();">
                                                <i class="bi bi-pencil-square"></i> Editar
                                            </a>
                                        @endcan
                                        @can('roles_eliminar')
                                            {{-- En computadora va a la vista; en móvil, dentro de los tres puntos. Ambos envían el mismo formulario. --}}
                                            <button type="submit" form="rl-eliminar-{{ $role->id }}" class="rl-borrar" title="Eliminar" aria-label="Eliminar {{ $role->name }}">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                            <div class="dropdown">
                                                <button type="button" class="rl-mas" data-bs-toggle="dropdown" aria-expanded="false" aria-label="Más opciones de {{ $role->name }}">
                                                    <i class="bi bi-three-dots-vertical"></i>
                                                </button>
                                                <div class="dropdown-menu dropdown-menu-end">
                                                    <form method="POST" action="{{ route('roles.destroy', $role->id) }}" class="mb-0" id="rl-eliminar-{{ $role->id }}"
                                                          data-eliminar-rol="{{ $role->name }}" data-usuarios="{{ $role->users_count }}">
                                                        @csrf
                                                        @method('DELETE')
                                                        <button type="submit" class="dropdown-item rl-eliminar">
                                                            <i class="bi bi-trash me-2"></i>Eliminar
                                                        </button>
                                                    </form>
                                                </div>
                                            </div>
                                        @endcan
                                    </div>
                                </td>
                            @endcanany
                        </tr>
                    @endforeach
                </tbody>
            </table>

            <nav class="rl-paginas" id="rl-paginas" aria-label="Páginas de roles" hidden></nav>

            <div class="tn-tarjeta rl-vacio" id="rl-vacio" @if ($roles->isNotEmpty()) hidden @endif>No se encontraron roles.</div>
        </div>
    </section>
@endsection

@push('body_end')
<div id="menu_carga" style="display: none;">
    <div>.</div>
    <div class="loader"></div>
</div>
@endpush

@section('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script src="{{ asset('assets/js/general/menu.js') }}"></script>
    <script>
        (function () {
            // Se compara sin acentos ni mayúsculas: "asesoria" encuentra "Asesoría".
            function normal(texto) {
                return texto.normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
            }

            var filas = Array.prototype.map.call(document.querySelectorAll('.rl-rol'), function (el) {
                return { el: el, texto: normal(el.dataset.buscar) };
            });
            var buscador = document.getElementById('rl-buscar');

            var paginas = document.getElementById('rl-paginas');
            var POR_PAGINA = {{ $porPagina }};
            var pagina = 1;

            function botonPagina(contenido, etiqueta, destino, apagado) {
                var b = document.createElement('button');
                b.type = 'button';
                b.className = 'rl-pagina';
                b.innerHTML = contenido;
                b.setAttribute('aria-label', etiqueta);
                b.disabled = apagado;
                b.addEventListener('click', function () {
                    pagina = destino;
                    pintar();
                    window.scrollTo({ top: 0, behavior: 'smooth' });
                    // Los botones se rehacen: se devuelve el foco a la página actual.
                    var actual = paginas.querySelector('[aria-current]');
                    if (actual) { actual.focus({ preventScroll: true }); }
                });
                paginas.appendChild(b);
                return b;
            }

            // Primero se busca en todos los roles y luego se pagina lo encontrado.
            function pintar() {
                var busqueda = normal(buscador.value);
                var encontradas = filas.filter(function (t) { return t.texto.indexOf(busqueda) !== -1; });
                var n = encontradas.length;
                var ultima = Math.max(1, Math.ceil(n / POR_PAGINA));
                pagina = Math.min(pagina, ultima);
                var desde = (pagina - 1) * POR_PAGINA;
                var hasta = Math.min(desde + POR_PAGINA, n);

                filas.forEach(function (t) { t.el.hidden = true; });
                encontradas.slice(desde, hasta).forEach(function (t) { t.el.hidden = false; });

                var total = n + (n === 1 ? ' rol' : ' roles') + (busqueda ? (n === 1 ? ' encontrado' : ' encontrados') : '');
                document.getElementById('rl-conteo').textContent = ultima > 1
                    ? 'Mostrando ' + (desde + 1) + ' a ' + hasta + ' de ' + total
                    : total;
                document.getElementById('rl-vacio').hidden = n > 0;
                document.getElementById('rl-tabla').hidden = n === 0;

                paginas.textContent = '';
                paginas.hidden = ultima === 1;
                if (ultima === 1) { return; }
                botonPagina('<i class="bi bi-chevron-left"></i>', 'Página anterior', pagina - 1, pagina === 1);
                for (var i = 1; i <= ultima; i++) {
                    var b = botonPagina(i, 'Página ' + i, i, false);
                    if (i === pagina) { b.setAttribute('aria-current', 'page'); }
                }
                botonPagina('<i class="bi bi-chevron-right"></i>', 'Página siguiente', pagina + 1, pagina === ultima);
            }

            buscador.addEventListener('input', function () { pagina = 1; pintar(); });
            // Al volver con "atrás" el navegador puede restaurar lo escrito.
            window.addEventListener('pageshow', pintar);
            pintar();

            document.querySelectorAll('.rl-chip--mas').forEach(function (boton) {
                var extras = boton.parentNode.querySelectorAll('.rl-chip[hidden]');
                var etiqueta = boton.getAttribute('aria-label');
                boton.addEventListener('click', function () {
                    var abrir = boton.getAttribute('aria-expanded') !== 'true';
                    extras.forEach(function (chip) { chip.hidden = !abrir; });
                    boton.setAttribute('aria-expanded', abrir);
                    boton.setAttribute('aria-label', abrir ? 'Ver menos áreas' : etiqueta);
                    boton.textContent = abrir ? 'Ver menos' : boton.dataset.mas;
                });
            });

            document.querySelectorAll('[data-eliminar-rol]').forEach(function (form) {
                form.addEventListener('submit', function (e) {
                    e.preventDefault();
                    var n = Number(form.dataset.usuarios);
                    var aviso = n === 0 ? 'Ningún usuario tiene este rol.'
                        : n === 1 ? '1 usuario tiene este rol y lo perderá.'
                        : n.toLocaleString('es-MX') + ' usuarios tienen este rol y lo perderán.';
                    Swal.fire({
                        icon: 'warning',
                        title: '¿Eliminar este rol?',
                        text: form.dataset.eliminarRol + '. ' + aviso + ' Esta acción no se puede deshacer.',
                        showCancelButton: true,
                        confirmButtonText: 'Sí, eliminar',
                        cancelButtonText: 'Cancelar',
                        reverseButtons: true,
                        focusCancel: true,
                        confirmButtonColor: '#8C1D40',
                        cancelButtonColor: '#496163'
                    }).then(function (r) {
                        if (!r.isConfirmed) { return; }
                        $('#menu_carga').show();
                        form.submit();
                    });
                });
            });
        })();
    </script>
@endsection
