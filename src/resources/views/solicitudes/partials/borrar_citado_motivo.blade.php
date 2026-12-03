{{--
    Motivo para eliminar un citado (Editar solicitud y Corrección de solicitud).
    Cada botón .js-borrar-citado está dentro de su formulario a borrar_citado_edicion,
    que lleva un <input type="hidden" name="motivo">. El motivo es obligatorio y queda
    en el historial de citados borrados (App\Support\CitadosBorrados).
--}}
<div class="modal fade" id="modalMotivoBorrarCitado" tabindex="-1" aria-labelledby="modalMotivoBorrarCitadoTitulo" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="modalMotivoBorrarCitadoTitulo"><i class="bi bi-exclamation-triangle" style="color:#9A3A22"></i> ¿Eliminar este citado?</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="mb-3">Vas a quitar de la solicitud a <b data-motivo-nombre></b>.</p>
                <label for="motivoBorrarCitado" class="form-label fw-semibold">Motivo por el que se elimina <span class="text-danger">*</span></label>
                <textarea id="motivoBorrarCitado" class="form-control" rows="3" maxlength="1000" placeholder="Ej.: se capturó dos veces el mismo citado"></textarea>
                <div class="invalid-feedback">Escribe el motivo (al menos 10 caracteres). Queda en el historial de citados borrados.</div>
                <p class="text-muted small mt-2 mb-0"><i class="bi bi-info-circle"></i> Se borra definitivamente al guardar la solicitud; si no guardas, el citado se queda.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancelar</button>
                <button type="button" class="btn btn-danger" data-motivo-confirmar><i class="bi bi-trash"></i> Sí, eliminar</button>
            </div>
        </div>
    </div>
</div>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        var modalEl = document.getElementById('modalMotivoBorrarCitado');
        if (!modalEl || typeof bootstrap === 'undefined') { return; }
        var modal = bootstrap.Modal.getOrCreateInstance(modalEl);
        var motivo = document.getElementById('motivoBorrarCitado');
        var boton = modalEl.querySelector('[data-motivo-confirmar]');
        var formulario = null;

        document.addEventListener('click', function (e) {
            var b = e.target.closest('.js-borrar-citado');
            if (!b) { return; }
            e.preventDefault();
            formulario = b.closest('form');
            modalEl.querySelector('[data-motivo-nombre]').textContent = b.getAttribute('data-nombre') || 'este citado';
            motivo.value = '';
            motivo.classList.remove('is-invalid');

            // Si la lista de citados está en un modal abierto, se cierra antes de abrir este.
            var lista = b.closest('.modal.show');
            if (lista) {
                lista.addEventListener('hidden.bs.modal', function abrir() {
                    lista.removeEventListener('hidden.bs.modal', abrir);
                    modal.show();
                });
                bootstrap.Modal.getOrCreateInstance(lista).hide();
            } else {
                modal.show();
            }
        });

        modalEl.addEventListener('shown.bs.modal', function () { motivo.focus(); });

        boton.addEventListener('click', function () {
            if (!formulario) { return; }
            if (motivo.value.trim().length < 10) {
                motivo.classList.add('is-invalid');
                motivo.focus();
                return;
            }
            formulario.querySelector('[name="motivo"]').value = motivo.value.trim();
            boton.disabled = true;
            boton.innerHTML = '<span class="spinner-border spinner-border-sm"></span> Eliminando…';
            window.raSaltarAvisoSalida = true;
            var carga = document.getElementById('menu_carga');
            if (carga) { carga.style.display = ''; }
            formulario.submit();
        });
    });
</script>
