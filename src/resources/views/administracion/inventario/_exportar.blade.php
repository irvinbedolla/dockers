{{--
    Modal "Exportar datos" de Inventario (Dispositivos y Consumibles): se elige
    PDF para firma o Excel y qué tablas salen; todo va en un solo archivo.
    $actual: la tabla que viene marcada (la de la pestaña donde se está).
    El botón que lo abre: data-bs-target="#inv-modal-exportar".
    Servidor: App\Http\Controllers\InventarioExportarController.
--}}
@php
    use App\Http\Controllers\InventarioExportarController;
    use App\Models\InventarioConsumible;
    use App\Models\InventarioDispositivo;

    $exportables = [
        'dispositivos'   => ['icono' => 'bi-pc-display', 'cuenta' => InventarioDispositivo::activos()->where('verificado', true)->count(), 'nota' => 'verificados'],
        'consumibles'    => ['icono' => 'bi-box-seam', 'cuenta' => InventarioConsumible::where('verificado', true)->count(), 'nota' => 'verificados'],
        'no_localizados' => ['icono' => 'bi-geo-alt', 'cuenta' => InventarioDispositivo::activos()->where('no_localizado', true)->count(), 'nota' => 'con su explicación'],
    ];
@endphp

<div class="modal fade" data-bs-backdrop="static" data-bs-keyboard="false" id="inv-modal-exportar" tabindex="-1" aria-labelledby="inv-exportar-titulo" aria-hidden="true">
    <div class="modal-dialog">
        <form class="modal-content" id="inv-exportar-form" method="GET" action="{{ route('inventario.exportar') }}">
            <div class="modal-header">
                <h5 class="modal-title" id="inv-exportar-titulo"><i class="bi bi-download"></i> Exportar datos</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
            </div>
            <div class="modal-body">
                <p class="form-label fw-semibold mb-2">Formato</p>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <input type="radio" class="btn-check" name="formato" value="pdf" id="inv-exportar-pdf" checked>
                        <label class="btn btn-outline-danger w-100 py-2" for="inv-exportar-pdf">
                            <i class="bi bi-file-earmark-pdf fs-4 d-block"></i> PDF
                        </label>
                    </div>
                    <div class="col-6">
                        <input type="radio" class="btn-check" name="formato" value="excel" id="inv-exportar-excel">
                        <label class="btn btn-outline-success w-100 py-2" for="inv-exportar-excel">
                            <i class="bi bi-file-earmark-excel fs-4 d-block"></i> Excel
                        </label>
                    </div>
                </div>

                <p class="form-label fw-semibold mb-2">¿Qué tablas incluir?</p>
                <div class="list-group mb-2">
                    @foreach (InventarioExportarController::TABLAS as $clave => $texto)
                        <label class="list-group-item d-flex align-items-center gap-2">
                            <input class="form-check-input m-0 js-exportar-tabla" type="checkbox" name="tablas[]" value="{{ $clave }}" @checked($clave === $actual)>
                            <i class="bi {{ $exportables[$clave]['icono'] }}"></i>
                            <span class="me-auto">{{ $texto }} <small class="text-muted">({{ $exportables[$clave]['nota'] }})</small></span>
                            <span class="badge rounded-pill text-bg-light border">{{ $exportables[$clave]['cuenta'] }}</span>
                        </label>
                    @endforeach
                </div>
                <p class="small text-muted mb-0" id="inv-exportar-ayuda">
                    Todo sale en un solo archivo. En PDF, cada tabla en su propia hoja con espacio para firmas;
                    en Excel, cada tabla en su propia hoja del libro.
                    Lo dado de baja nunca sale.
                </p>
                <p class="small text-danger mb-0 mt-2" id="inv-exportar-error" hidden>Elige al menos una tabla.</p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancelar</button>
                <button type="submit" class="btn btn-primary" id="inv-exportar-ir"><i class="bi bi-download"></i> Exportar</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    var form = document.getElementById('inv-exportar-form');
    var tablas = form.querySelectorAll('.js-exportar-tabla');
    var error = document.getElementById('inv-exportar-error');

    function hayTablas() {
        return Array.prototype.some.call(tablas, function (c) { return c.checked; });
    }

    Array.prototype.forEach.call(tablas, function (c) {
        c.addEventListener('change', function () { if (hayTablas()) { error.hidden = true; } });
    });

    form.addEventListener('submit', function (e) {
        if (!hayTablas()) {
            e.preventDefault();
            error.hidden = false;
            return;
        }
        // El PDF se abre en otra pestaña para verlo e imprimirlo; el Excel sólo se descarga.
        form.target = form.querySelector('input[name="formato"]:checked').value === 'pdf' ? '_blank' : '_self';
        bootstrap.Modal.getOrCreateInstance(document.getElementById('inv-modal-exportar')).hide();
    });
})();
</script>
