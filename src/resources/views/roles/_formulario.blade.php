{{--
    Formulario de rol, compartido por crear y editar.
    Recibe $role (null al crear), $permission (todos los permisos) y
    $seleccionados (ids que ya tiene el rol). Los permisos van agrupados por
    área (App\Support\AreasPermiso) en tarjetas que se despliegan.
--}}

@php
    use App\Support\AreasPermiso;
    use Illuminate\Support\Str;

    $areas = AreasPermiso::agrupar($permission);
    // Si la validación regresa al formulario, se respeta lo que el usuario había marcado.
    $marcados = array_flip(array_map('intval', (array) old('permission', $seleccionados)));
    $iconosArea = [
        'Asesoría'           => 'chat-left-text',
        'Audiencias'         => 'people',
        'Bloqueo de sede'    => 'slash-circle',
        'Cambio de fechas'   => 'calendar2-week',
        'Casos de excepción' => 'exclamation-triangle',
        'Cumplimientos'      => 'cash-coin',
        'Incidencias'        => 'flag',
        'Notificaciones'     => 'envelope-paper',
        'Oficialía'          => 'inbox',
        'Poderes'            => 'buildings',
        'Por notificar'      => 'send',
        'Ratificaciones'     => 'patch-check',
        'Reportes'           => 'bar-chart-line',
        'Retrocesos'         => 'arrow-counterclockwise',
        'Roles'              => 'shield-lock',
        'SiNotifico'         => 'bell',
        'Solicitudes'        => 'file-earmark-text',
        'Turnos'             => 'ticket-perforated',
        'Usuarios'           => 'person-gear',
    ];
@endphp

@include('turnos._estilos')
<style>
    .rp-encabezado { display: flex; align-items: center; gap: 14px; }
    .rp-volver {
        display: grid;
        place-items: center;
        width: 38px;
        height: 38px;
        border: 1px solid var(--tn-borde);
        border-radius: 10px;
        background: var(--tn-fondo);
        color: var(--tn-verde);
        text-decoration: none;
    }
    .rp-volver:hover { border-color: var(--tn-verde); color: var(--tn-verde); }

    .rp-error {
        margin-bottom: 16px;
        padding: 12px 16px;
        border: 1px solid #E8C4D0;
        border-radius: 10px;
        background: #F6E4EA;
        color: #8C1D40;
    }
    .rp-error ul { margin: 6px 0 0; padding-left: 18px; }

    .rp-bloque { margin-bottom: 16px; }
    .rp-etiqueta { display: block; margin-bottom: 6px; color: var(--tn-tinta); font-weight: 700; }
    .rp-nombre {
        width: 100%;
        max-width: 520px;
        height: 44px;
        padding: 0 14px;
        border: 1px solid var(--tn-borde);
        border-radius: 10px;
        color: var(--tn-tinta);
    }
    .rp-nombre:focus { outline: none; border-color: var(--tn-verde); box-shadow: 0 0 0 3px rgba(73, 97, 99, .15); }

    .rp-barra {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px 20px;
        margin-bottom: 16px;
    }
    .rp-barra h4 { margin: 0; color: var(--tn-tinta); font-size: 17px; font-weight: 700; }
    .rp-resumen { color: var(--tn-suave); font-size: 13.5px; }
    .rp-herramientas { display: flex; flex-wrap: wrap; align-items: center; gap: 10px; }

    /* Casillas dibujadas a mano: con las del navegador no se puede elegir el
       color de la palomita, y aquí va blanca sobre dorado. */
    .rp-check {
        appearance: none;
        -webkit-appearance: none;
        flex: 0 0 auto;
        width: 18px;
        height: 18px;
        margin: 0;
        border: 1.5px solid #A9B8B9;
        border-radius: 4px;
        background: #fff center / 12px 12px no-repeat;
        cursor: pointer;
        transition: background-color .12s ease, border-color .12s ease;
    }
    .rp-check:hover { border-color: #496163; }
    .rp-check:checked, .rp-check:indeterminate { border-color: var(--tn-dorado); background-color: var(--tn-dorado); }
    .rp-check:checked {
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 12 12'%3E%3Cpath d='M2.5 6.2 5 8.6l4.5-5' fill='none' stroke='%23fff' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
    }
    .rp-check:indeterminate {
        background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 12 12'%3E%3Cpath d='M3 6h6' stroke='%23fff' stroke-width='2' stroke-linecap='round'/%3E%3C/svg%3E");
    }
    /* Sobre el fondo verde de "Seleccionar todos" el borde gris no se ve. */
    .rp-todos .rp-check:not(:checked):not(:indeterminate) { border-color: #fff; }

    .rp-todos {
        display: inline-flex;
        align-items: center;
        gap: 10px;
        margin: 0;
        padding: 9px 14px;
        border-radius: 8px;
        background: var(--tn-verde);
        color: #fff;
        font-weight: 600;
        cursor: pointer;
    }
    .rp-expandir {
        padding: 9px 14px;
        border: 1px solid var(--tn-borde);
        border-radius: 8px;
        background: #fff;
        color: var(--tn-verde);
        font-weight: 600;
    }
    .rp-expandir:hover { border-color: var(--tn-verde); }

    .rp-areas {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(min(100%, 300px), 1fr));
        gap: 12px;
        align-items: start;
        /* Rellena el hueco que deja un área abierta al pasar a su propia fila. */
        grid-auto-flow: row dense;
    }
    /* Misma paleta que las tarjetas de Administración: borde gris verdoso,
       icono en verde claro que se rellena al pasar el mouse o al abrir. */
    .rp-area {
        border: 1px solid #E3E8E8;
        border-radius: 12px;
        background: #fff;
        transition: border-color .18s ease, box-shadow .18s ease;
    }
    .rp-area:hover, .rp-area:focus-within { border-color: #496163; box-shadow: 0 6px 18px rgba(73, 97, 99, .16); }
    .rp-area.tiene-marcados { border-color: #A9B8B9; }
    .rp-area.tiene-marcados:hover, .rp-area.tiene-marcados:focus-within { border-color: #496163; }
    /* Abierta ocupa toda la fila: así no deja huecos junto a las demás tarjetas
       y sus permisos se reparten en columnas. */
    .rp-area.is-abierta { grid-column: 1 / -1; border-color: #496163; box-shadow: 0 6px 18px rgba(73, 97, 99, .16); }

    .rp-area__cabeza { display: flex; align-items: center; gap: 12px; padding: 12px 14px; }
    .rp-area__abrir {
        display: flex;
        flex: 1 1 auto;
        align-items: center;
        gap: 12px;
        min-width: 0;
        padding: 0;
        border: 0;
        background: none;
        color: #496163;
        text-align: left;
    }
    .rp-area__icono {
        flex: 0 0 auto;
        display: grid;
        place-items: center;
        width: 40px;
        height: 40px;
        border-radius: 10px;
        background: #EDF1F1;
        color: #496163;
        font-size: 18px;
        transition: background-color .18s ease, color .18s ease;
    }
    .rp-area:hover .rp-area__icono, .rp-area:focus-within .rp-area__icono, .is-abierta .rp-area__icono {
        background: #496163;
        color: #fff;
    }
    .rp-area__nombre { flex: 1 1 auto; min-width: 0; font-size: 14.5px; font-weight: 600; line-height: 1.25; }
    .rp-area__conteo {
        flex: 0 0 auto;
        padding: 2px 9px;
        border-radius: 999px;
        background: #EDF1F1;
        color: #7B8A8B;
        font-size: 12px;
        font-weight: 700;
    }
    .tiene-marcados .rp-area__conteo { background: #DCE5E5; color: #496163; }
    .todos-marcados .rp-area__conteo { background: #FBF4E1; color: #7A5D10; }
    .rp-area__flecha { flex: 0 0 auto; color: #7B8A8B; transition: transform .2s ease; }
    .is-abierta .rp-area__flecha { transform: rotate(180deg); }

    .rp-area__lista {
        display: grid;
        grid-template-columns: repeat(auto-fill, minmax(min(100%, 230px), 1fr));
        gap: 2px 8px;
        padding: 8px 8px 10px;
        border-top: 1px solid #E3E8E8;
    }
    .rp-area__lista[hidden] { display: none; }
    .rp-permiso {
        display: flex;
        align-items: center;
        gap: 10px;
        margin: 0;
        padding: 8px 8px;
        border-radius: 8px;
        color: #496163;
        font-size: 14px;
        cursor: pointer;
    }
    .rp-permiso:hover { background: #F5F7F7; }
    .rp-permiso:has(:checked) { background: #EDF1F1; }

    /* Guardar siempre a la mano, también con la lista desplegada. */
    .rp-acciones {
        position: sticky;
        bottom: 0;
        z-index: 5;
        display: flex;
        justify-content: flex-end;
        gap: 10px;
        margin-top: 16px;
        padding: 12px 0;
        background: #f4f6f9;
    }
    .rp-cancelar, .rp-guardar {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        min-height: 44px;
        padding: 0 22px;
        border-radius: 8px;
        font-weight: 700;
        text-decoration: none;
    }
    .rp-cancelar { border: 1px solid var(--tn-borde); background: #fff; color: var(--tn-suave); }
    .rp-cancelar:hover { border-color: var(--tn-verde-claro); color: var(--tn-tinta); text-decoration: none; }
    .rp-guardar { border: 0; background: var(--tn-verde); color: #fff; }
    .rp-guardar:hover { background: #354647; }

    .rp-volver:focus-visible, .rp-expandir:focus-visible, .rp-area__abrir:focus-visible,
    .rp-cancelar:focus-visible, .rp-guardar:focus-visible, .rp-check:focus-visible {
        outline: 2px solid var(--tn-dorado);
        outline-offset: 2px;
    }

    @media (max-width: 767.98px) {
        .rp-herramientas, .rp-todos, .rp-expandir { flex: 1 1 auto; justify-content: center; }
        .rp-nombre { max-width: none; }
        .rp-acciones > * { flex: 1 1 0; }
    }
    @media (prefers-reduced-motion: reduce) {
        .rp-area, .rp-area__flecha, .rp-area__icono, .rp-check { transition: none; }
    }
</style>

<div class="tn">
    @if ($errors->any())
        <div class="rp-error" role="alert">
            <strong>Revisa los campos:</strong>
            <ul>
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="POST" id="form_roles" action="{{ $role ? route('roles.update', $role->id) : route('roles.store') }}">
        @csrf
        @if ($role)
            @method('PATCH')
        @endif

        <div class="tn-tarjeta rp-bloque">
            <label class="rp-etiqueta" for="rp-nombre">Nombre del rol</label>
            <input type="text" class="rp-nombre" id="rp-nombre" name="name" value="{{ old('name', $role?->name) }}" required autocomplete="off">
        </div>

        <div class="rp-barra">
            <div>
                <h4>Permisos</h4>
                <span class="rp-resumen" id="rp-resumen" aria-live="polite"></span>
            </div>
            <div class="rp-herramientas">
                <button type="button" class="rp-expandir" id="rp-expandir">Expandir todo</button>
                <label class="rp-todos">
                    <input type="checkbox" class="rp-check" id="rp-todos">
                    Seleccionar todos
                </label>
            </div>
        </div>

        <div class="rp-areas">
            @foreach ($areas as $area => $permisos)
                @php $id = 'rp-area-'.Str::slug($area); @endphp
                <section class="rp-area" data-area>
                    <div class="rp-area__cabeza">
                        <input type="checkbox" class="rp-check" data-area-todos aria-label="Seleccionar todos los permisos de {{ $area }}">
                        <button type="button" class="rp-area__abrir" aria-expanded="false" aria-controls="{{ $id }}">
                            <span class="rp-area__icono"><i class="bi bi-{{ $iconosArea[$area] ?? 'grid' }}"></i></span>
                            <span class="rp-area__nombre">{{ $area }}</span>
                            <span class="rp-area__conteo" data-area-conteo></span>
                            <i class="bi bi-chevron-down rp-area__flecha"></i>
                        </button>
                    </div>
                    <div class="rp-area__lista" id="{{ $id }}" hidden>
                        @foreach ($permisos as $permiso)
                            <label class="rp-permiso" title="{{ $permiso->name }}">
                                <input type="checkbox" class="rp-check" name="permission[]" value="{{ $permiso->id }}" @checked(isset($marcados[$permiso->id]))>
                                <span>{{ $permiso->accion }}</span>
                            </label>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>

        <div class="rp-acciones">
            <a class="rp-cancelar" href="{{ route('roles') }}">Cancelar</a>
            <button type="submit" class="rp-guardar"><i class="bi bi-check2"></i> Guardar</button>
        </div>
    </form>
</div>

<script>
    (function () {
        var form = document.getElementById('form_roles');
        var todos = document.getElementById('rp-todos');
        var expandir = document.getElementById('rp-expandir');
        var areas = Array.prototype.map.call(form.querySelectorAll('[data-area]'), function (el) {
            return {
                el: el,
                todos: el.querySelector('[data-area-todos]'),
                conteo: el.querySelector('[data-area-conteo]'),
                abrir: el.querySelector('.rp-area__abrir'),
                lista: el.querySelector('.rp-area__lista'),
                casillas: Array.prototype.slice.call(el.querySelectorAll('input[name="permission[]"]'))
            };
        });

        // Casilla de grupo: marcada si están todos, a medias si sólo algunos.
        function reflejar(casilla, marcados, total) {
            casilla.checked = total > 0 && marcados === total;
            casilla.indeterminate = marcados > 0 && marcados < total;
        }

        function actualizar() {
            var marcados = 0, total = 0;
            areas.forEach(function (a) {
                var n = a.casillas.filter(function (c) { return c.checked; }).length;
                reflejar(a.todos, n, a.casillas.length);
                a.conteo.textContent = n + '/' + a.casillas.length;
                a.el.classList.toggle('tiene-marcados', n > 0);
                a.el.classList.toggle('todos-marcados', n === a.casillas.length);
                marcados += n;
                total += a.casillas.length;
            });
            reflejar(todos, marcados, total);
            document.getElementById('rp-resumen').textContent = marcados + ' de ' + total + ' seleccionados';
        }

        function abrir(a, abierta) {
            a.lista.hidden = !abierta;
            a.abrir.setAttribute('aria-expanded', abierta);
            a.el.classList.toggle('is-abierta', abierta);
        }

        function textoExpandir() {
            var abiertas = areas.every(function (a) { return !a.lista.hidden; });
            expandir.textContent = abiertas ? 'Contraer todo' : 'Expandir todo';
        }

        areas.forEach(function (a) {
            a.abrir.addEventListener('click', function () { abrir(a, a.lista.hidden); textoExpandir(); });
            a.todos.addEventListener('change', function () {
                a.casillas.forEach(function (c) { c.checked = a.todos.checked; });
                actualizar();
            });
        });

        todos.addEventListener('change', function () {
            areas.forEach(function (a) { a.casillas.forEach(function (c) { c.checked = todos.checked; }); });
            actualizar();
        });

        expandir.addEventListener('click', function () {
            var abrirTodas = areas.some(function (a) { return a.lista.hidden; });
            areas.forEach(function (a) { abrir(a, abrirTodas); });
            textoExpandir();
        });

        form.addEventListener('change', function (e) {
            if (e.target.name === 'permission[]') { actualizar(); }
        });
        form.addEventListener('submit', function () { $('#menu_carga').show(); });
        // Al volver con "atrás" el navegador restaura las casillas y quita el aviso de carga.
        window.addEventListener('pageshow', function () { $('#menu_carga').hide(); actualizar(); });

        actualizar();
    })();
</script>
