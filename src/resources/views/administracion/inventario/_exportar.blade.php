{{--
    Modal "Exportar datos" de Inventario (Dispositivos y Consumibles): se elige
    PDF para firma o Excel, qué tablas salen y, opcionalmente, una delegación y
    un departamento (el departamento filtra pero no se imprime), y si sólo van los
    dispositivos encontrados en la documentación del SERMICH. En PDF se puede
    escribir quién revisará el inventario (firma de Revisó). Todo va en un solo archivo.
    $actual: la tabla que viene marcada (la de la pestaña donde se está).
    El botón que lo abre: data-bs-target="#inv-modal-exportar".
    Usa el datalist #inv-usuarios de la página para proponer nombres.
    Servidor: App\Http\Controllers\InventarioExportarController.
--}}
@php
    use App\Http\Controllers\InventarioExportarController;
    use App\Models\InventarioDispositivo;

    $exportables = [
        'dispositivos'   => ['icono' => 'bi-pc-display', 'nota' => 'verificados'],
        'consumibles'    => ['icono' => 'bi-box-seam', 'nota' => 'verificados'],
        'no_localizados' => ['icono' => 'bi-geo-alt', 'nota' => 'con su explicación'],
    ];
    // Conteos por delegación, departamento y marca del SERMICH: el modal los suma según el filtro elegido.
    // Los consumibles no llevan la marca del SERMICH (null): ese filtro no los toca.
    $cuentasExportar = [];
    foreach (array_keys(InventarioExportarController::TABLAS) as $clave) {
        $conSermich = $clave !== 'consumibles';
        $cuentasExportar[$clave] = InventarioExportarController::consulta($clave)
            ->selectRaw('delegacion, departamento, '.($conSermich ? 'sermich' : 'NULL AS sermich').', COUNT(*) AS n')
            ->groupBy(array_merge(['delegacion', 'departamento'], $conSermich ? ['sermich'] : []))
            ->get()
            ->map(fn ($r) => [$r->delegacion, $r->departamento, $r->sermich === null ? null : (bool) $r->sermich, (int) $r->n])
            ->all();
    }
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

                <div class="row g-2 mb-3">
                    <div class="col-sm-6">
                        <label class="form-label fw-semibold" for="inv-exportar-delegacion">Delegación</label>
                        <select class="form-select js-exportar-filtro" id="inv-exportar-delegacion" name="delegacion">
                            <option value="">Todas</option>
                            @foreach (InventarioDispositivo::DELEGACIONES as $delegacion)
                                <option value="{{ $delegacion }}">{{ $delegacion }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label fw-semibold" for="inv-exportar-departamento">Departamento</label>
                        <select class="form-select js-exportar-filtro" id="inv-exportar-departamento" name="departamento">
                            <option value="">Todos</option>
                            @foreach (InventarioDispositivo::DEPARTAMENTOS as $departamento)
                                <option value="{{ $departamento }}">{{ $departamento }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div class="form-check mb-3">
                    <input class="form-check-input js-exportar-filtro" type="checkbox" id="inv-exportar-sermich" name="sermich" value="1">
                    <label class="form-check-label" for="inv-exportar-sermich">
                        Sólo los encontrados en la documentación del SERMICH
                        <span class="d-block small text-muted">Aplica a dispositivos y no localizados; los consumibles no llevan esta marca.</span>
                    </label>
                </div>

                <p class="form-label fw-semibold mb-2">¿Qué tablas incluir?</p>
                <div class="list-group mb-3">
                    @foreach (InventarioExportarController::TABLAS as $clave => $texto)
                        <label class="list-group-item d-flex align-items-center gap-2">
                            <input class="form-check-input m-0 js-exportar-tabla" type="checkbox" name="tablas[]" value="{{ $clave }}" @checked($clave === $actual)>
                            <i class="bi {{ $exportables[$clave]['icono'] }}"></i>
                            <span class="me-auto">{{ $texto }} <small class="text-muted">({{ $exportables[$clave]['nota'] }})</small></span>
                            <span class="badge rounded-pill text-bg-light border js-exportar-cuenta" data-tabla="{{ $clave }}">
                                {{ collect($cuentasExportar[$clave])->sum(3) }}
                            </span>
                        </label>
                    @endforeach
                </div>

                <div id="inv-exportar-firma">
                    <label class="form-label fw-semibold" for="inv-exportar-reviso">¿Quién revisará el inventario? <span class="text-muted fw-normal">(opcional)</span></label>
                    <input type="text" class="form-control" id="inv-exportar-reviso" name="reviso" maxlength="191" list="inv-usuarios"
                           placeholder="Persona que revisará el inventario" autocomplete="off">
                    <div class="form-text mb-3">Sale en el PDF, en la firma de «Revisó». Si lo dejas vacío, queda la línea para escribirlo a mano.</div>
                </div>

                <p class="small text-muted mb-0" id="inv-exportar-ayuda">
                    Todo sale en un solo archivo. En PDF, cada tabla en su propia hoja con espacio para firmas;
                    en Excel, cada tabla en su propia hoja del libro. El departamento sólo filtra: no se imprime.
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
    var CUENTAS = @json($cuentasExportar); // tabla → [[delegación, departamento, sermich (null en consumibles), n], …]
    var form = document.getElementById('inv-exportar-form');
    var tablas = form.querySelectorAll('.js-exportar-tabla');
    var error = document.getElementById('inv-exportar-error');
    var reviso = document.getElementById('inv-exportar-reviso');

    function hayTablas() {
        return Array.prototype.some.call(tablas, function (c) { return c.checked; });
    }

    function esPdf() {
        return form.querySelector('input[name="formato"]:checked').value === 'pdf';
    }

    /* Cuántos registros saldrían de cada tabla con la delegación, el departamento y la marca del SERMICH elegidos. */
    function contar() {
        var del = form.elements.delegacion.value, dep = form.elements.departamento.value;
        var soloSermich = form.elements.sermich.checked;
        form.querySelectorAll('.js-exportar-cuenta').forEach(function (b) {
            b.textContent = (CUENTAS[b.dataset.tabla] || []).reduce(function (suma, r) {
                var pasa = (!del || r[0] === del) && (!dep || r[1] === dep) && (!soloSermich || r[2] === null || r[2]);
                return suma + (pasa ? r[3] : 0);
            }, 0);
        });
    }

    /* El nombre de quien revisa sólo va en el PDF. */
    function pintarFormato() {
        document.getElementById('inv-exportar-firma').hidden = !esPdf();
    }

    Array.prototype.forEach.call(tablas, function (c) {
        c.addEventListener('change', function () { if (hayTablas()) { error.hidden = true; } });
    });
    form.querySelectorAll('.js-exportar-filtro').forEach(function (s) { s.addEventListener('change', contar); });
    form.querySelectorAll('input[name="formato"]').forEach(function (r) { r.addEventListener('change', pintarFormato); });
    reviso.addEventListener('input', function () {
        var ini = reviso.selectionStart, fin = reviso.selectionEnd, mayus = reviso.value.toUpperCase();
        if (reviso.value !== mayus) { reviso.value = mayus; try { reviso.setSelectionRange(ini, fin); } catch (_) {} }
    });

    form.addEventListener('submit', function (e) {
        if (!hayTablas()) {
            e.preventDefault();
            error.hidden = false;
            return;
        }
        // El nombre de quien revisa no viaja en el Excel; los filtros vacíos tampoco.
        reviso.disabled = !esPdf() || !reviso.value.trim();
        form.elements.delegacion.disabled = !form.elements.delegacion.value;
        form.elements.departamento.disabled = !form.elements.departamento.value;
        // El PDF se abre en otra pestaña para verlo e imprimirlo; el Excel sólo se descarga.
        form.target = esPdf() ? '_blank' : '_self';
        setTimeout(function () {
            reviso.disabled = form.elements.delegacion.disabled = form.elements.departamento.disabled = false;
        }, 0);
        bootstrap.Modal.getOrCreateInstance(document.getElementById('inv-modal-exportar')).hide();
    });

    pintarFormato();
})();
</script>
