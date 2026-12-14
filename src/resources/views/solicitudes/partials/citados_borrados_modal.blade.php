{{--
    Modal "Citados borrados". Sólo Super Usuario.
    Incluir una vez por página; los botones .js-ver-citados-borrados
    (solicitudes.partials.citados_borrados_boton) lo abren con su data-solicitud.
--}}
@if(auth()->user()?->hasRole('Super Usuario'))
<div class="modal fade" id="modalCitadosBorrados" tabindex="-1" aria-labelledby="modalCitadosBorradosTitulo" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalCitadosBorradosTitulo"><i class="bi bi-person-x"></i> Citados borrados de la solicitud</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body" data-cb-contenido></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cerrar</button>
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        var listaEl = document.getElementById('modalCitadosBorrados');
        if (!listaEl || typeof bootstrap === 'undefined') { return; }
        // Directo en <body>: dentro de un contenedor de la página el fondo oscuro
        // de Bootstrap queda encima del modal y la pantalla se bloquea.
        document.body.appendChild(listaEl);

        var lista = bootstrap.Modal.getOrCreateInstance(listaEl);
        var contenido = listaEl.querySelector('[data-cb-contenido]');
        var urlLista = @json(route('citados_borrados.lista', ['idSolicitud' => '__ID__']));

        // Abrir el historial de una solicitud.
        document.addEventListener('click', function (e) {
            var b = e.target.closest('.js-ver-citados-borrados');
            if (!b) { return; }
            e.preventDefault();
            contenido.innerHTML = '<div class="text-center py-4"><span class="spinner-border spinner-border-sm"></span> Cargando…</div>';
            lista.show();
            fetch(urlLista.replace('__ID__', b.getAttribute('data-solicitud')), { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(function (r) { if (!r.ok) { throw new Error(r.status); } return r.text(); })
                .then(function (html) { contenido.innerHTML = html; })
                .catch(function () {
                    contenido.innerHTML = '<p class="text-danger mb-0"><i class="bi bi-exclamation-circle"></i> No se pudo cargar el historial. Recarga la página e intenta de nuevo.</p>';
                });
        });
    });
</script>
@endif
