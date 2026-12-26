{{--
    Visor de documentos para cuando SICONCILIO se usa como app (agregado a
    la pantalla de inicio del celular).

    Por qué existe: en modo app el teléfono no muestra barra del navegador.
    Los PDF se abren con target="_blank", y en ese modo el documento ocupa
    toda la pantalla sin botón de atrás ni de cerrar: la única salida era
    cerrar la app. Aquí esos enlaces se interceptan y el documento se
    muestra encima de la página, con botón "Cerrar" y "Compartir".

    Sólo actúa en modo app; en el navegador normal (PC o celular) todo sigue
    abriendo en otra pestaña como siempre. Cubre enlaces con target="_blank",
    formularios con target="_blank" y window.open() hacia el propio sistema.
    Los PDF se dibujan con PDF.js (copia local en assets/vendor/pdfjs), porque
    el visor nativo del iPhone dentro de un iframe sólo enseña la 1.ª hoja.
--}}
<div id="visorDoc" class="visor-doc" role="dialog" aria-modal="true" aria-labelledby="visorDocTitulo" hidden>
    <div class="visor-doc__barra">
        <button type="button" class="visor-doc__btn visor-doc__cerrar" data-visor="cerrar" aria-label="Cerrar documento">
            <i class="bi bi-x-lg"></i><span>Cerrar</span>
        </button>
        <div id="visorDocTitulo" class="visor-doc__titulo">Documento</div>
        <button type="button" class="visor-doc__btn" data-visor="menos" aria-label="Alejar" hidden><i class="bi bi-zoom-out"></i></button>
        <button type="button" class="visor-doc__btn" data-visor="mas" aria-label="Acercar" hidden><i class="bi bi-zoom-in"></i></button>
        <button type="button" class="visor-doc__btn" data-visor="compartir" aria-label="Compartir o guardar" hidden><i class="bi bi-box-arrow-up"></i></button>
    </div>
    <div id="visorDocCuerpo" class="visor-doc__cuerpo"></div>
</div>
<style>
    .visor-doc { position: fixed; inset: 0; z-index: 3100; display: flex; flex-direction: column; background: #e9ecef; }
    .visor-doc[hidden] { display: none; }
    .visor-doc__barra {
        display: flex; align-items: center; gap: .35rem; flex: 0 0 auto;
        padding: calc(env(safe-area-inset-top, 0px) + .4rem) calc(env(safe-area-inset-right, 0px) + .5rem) .4rem calc(env(safe-area-inset-left, 0px) + .5rem);
        background: #496163; color: #fff; box-shadow: 0 2px 6px rgba(0, 0, 0, .2);
    }
    .visor-doc__titulo { flex: 1 1 0; min-width: 0; padding: 0 .25rem; font-weight: 600; font-size: .85rem; line-height: 1.2; overflow: hidden; display: -webkit-box; -webkit-box-orient: vertical; -webkit-line-clamp: 2; word-break: break-word; }
    .visor-doc__btn { flex: 0 0 auto; display: inline-flex; align-items: center; gap: .35rem; min-width: 44px; min-height: 44px; padding: 0 .6rem; border: 0; border-radius: .5rem; background: transparent; color: #fff; font-size: 1.15rem; }
    .visor-doc__btn span { font-size: .9rem; font-weight: 600; white-space: nowrap; }
    @media (max-width: 360px) { .visor-doc__cerrar span { display: none; } }
    .visor-doc__btn:active { background: rgba(255, 255, 255, .18); }
    .visor-doc__btn[hidden] { display: none; }
    .visor-doc__cerrar { background: rgba(255, 255, 255, .14); }
    .visor-doc__cuerpo { flex: 1 1 auto; overflow: auto; -webkit-overflow-scrolling: touch; padding: .75rem .5rem calc(env(safe-area-inset-bottom, 0px) + 1rem); }
    .visor-doc__hoja { display: block; margin: 0 auto .75rem; background: #fff; box-shadow: 0 1px 4px rgba(0, 0, 0, .25); }
    .visor-doc__img { display: block; max-width: 100%; margin: 0 auto; }
    .visor-doc__aviso { max-width: 26rem; margin: 3rem auto; padding: 1.25rem; border-radius: .75rem; background: #fff; text-align: center; color: #333; }
    .visor-doc__aviso .btn { margin-top: .75rem; }
    body.visor-doc-abierto { overflow: hidden; }
</style>
<script>
(function () {
    var esApp = (window.matchMedia && (matchMedia('(display-mode: standalone)').matches || matchMedia('(display-mode: fullscreen)').matches))
        || window.navigator.standalone === true;
    if (!esApp) { return; }

    var PDFJS = @json(asset('assets/vendor/pdfjs/pdf.min.js'));
    var PDFJS_WORKER = @json(asset('assets/vendor/pdfjs/pdf.worker.min.js'));

    var visor = document.getElementById('visorDoc');
    var cuerpo = document.getElementById('visorDocCuerpo');
    var titulo = document.getElementById('visorDocTitulo');
    var btn = function (n) { return visor.querySelector('[data-visor="' + n + '"]'); };

    var estado = null; // { archivo, pdf, zoom, blobUrl, turno, historial }
    var turno = 0;

    function mismoSistema(url) {
        try { return new URL(url, location.href).origin === location.origin; } catch (e) { return false; }
    }

    function cargarPdfJs() {
        if (window.pdfjsLib) { return Promise.resolve(window.pdfjsLib); }
        return new Promise(function (ok, mal) {
            var s = document.createElement('script');
            s.src = PDFJS;
            s.onload = function () {
                if (!window.pdfjsLib) { mal(new Error('PDF.js no cargó')); return; }
                window.pdfjsLib.GlobalWorkerOptions.workerSrc = PDFJS_WORKER;
                ok(window.pdfjsLib);
            };
            s.onerror = function () { mal(new Error('No se pudo cargar el visor de PDF')); };
            document.head.appendChild(s);
        });
    }

    function nombreDe(resp, url) {
        var cd = resp.headers.get('Content-Disposition') || '';
        var m = /filename\*=UTF-8''([^;]+)/i.exec(cd) || /filename="?([^";]+)"?/i.exec(cd);
        if (m) { try { return decodeURIComponent(m[1]); } catch (e) { return m[1]; } }
        var ruta = '';
        try { ruta = new URL(url, location.href).pathname.split('/').filter(Boolean).pop() || ''; } catch (e) {}
        return ruta && !/^\d+$/.test(ruta) ? ruta : 'documento';
    }

    function aviso(html) {
        cuerpo.innerHTML = '<div class="visor-doc__aviso">' + html + '</div>';
    }

    function abrir(url, opciones) {
        opciones = opciones || {};
        var mio = ++turno;
        limpiar();
        estado = { zoom: 1, turno: mio, historial: false };
        titulo.textContent = 'Abriendo documento…';
        ['menos', 'mas', 'compartir'].forEach(function (n) { btn(n).hidden = true; });
        aviso('<div class="spinner-border text-secondary" role="status"></div><p class="mt-2 mb-0">Cargando…</p>');
        visor.hidden = false;
        document.body.classList.add('visor-doc-abierto');
        if (window.cargaPagina) { window.cargaPagina.ocultar(); }
        try { history.pushState({ visorDoc: mio }, ''); estado.historial = true; } catch (e) {}
        btn('cerrar').focus();

        fetch(url, { method: opciones.method || 'GET', body: opciones.body || undefined, credentials: 'same-origin', headers: opciones.headers || {} })
            .then(function (resp) {
                if (!estado || estado.turno !== mio) { return; }
                var tipo = (resp.headers.get('Content-Type') || '').toLowerCase();
                var nombre = nombreDe(resp, resp.url || url);
                if (!resp.ok) { throw new Error(resp.status === 404 ? 'El documento no existe (404).' : resp.status === 403 ? 'No tienes permiso o el enlace ya venció (403).' : 'Error ' + resp.status); }
                if (tipo.indexOf('text/html') === 0) {
                    // Una página (o la sesión expiró y mandó al login): se abre normal.
                    if ((opciones.method || 'GET').toUpperCase() === 'GET') {
                        cerrar();
                        location.href = resp.url || url;
                        return;
                    }
                    throw new Error('El enlace no devolvió un documento');
                }
                return resp.blob().then(function (blob) {
                    if (!estado || estado.turno !== mio) { return; }
                    var esPdf = tipo.indexOf('application/pdf') === 0 || (!tipo && /\.pdf$/i.test(nombre));
                    if (esPdf && !/\.pdf$/i.test(nombre)) { nombre += '.pdf'; }
                    estado.archivo = new File([blob], nombre, { type: blob.type || (esPdf ? 'application/pdf' : 'application/octet-stream') });
                    titulo.textContent = nombre.replace(/\.pdf$/i, '');
                    btn('compartir').hidden = false;
                    if (esPdf) { return mostrarPdf(blob, mio); }
                    if (tipo.indexOf('image/') === 0) {
                        estado.blobUrl = URL.createObjectURL(blob);
                        cuerpo.innerHTML = '';
                        var img = document.createElement('img');
                        img.className = 'visor-doc__img';
                        img.alt = nombre;
                        img.src = estado.blobUrl;
                        cuerpo.appendChild(img);
                        return;
                    }
                    aviso('<i class="bi bi-file-earmark-arrow-down" style="font-size:2rem"></i>' +
                        '<p class="mt-2 mb-0">Este archivo no se puede ver aquí. Usa <strong>Compartir</strong> para guardarlo o abrirlo en otra app.</p>' +
                        '<button type="button" class="btn btn-primary" data-visor="compartir">Compartir o guardar</button>');
                });
            })
            .catch(function (err) {
                if (!estado || estado.turno !== mio) { return; }
                titulo.textContent = 'Documento';
                aviso('<i class="bi bi-exclamation-triangle text-warning" style="font-size:2rem"></i>' +
                    '<p class="mt-2 mb-0">No se pudo abrir el documento.</p><p class="small text-muted mb-0">' +
                    String(err && err.message || err).replace(/[<>&]/g, '') + '</p>' +
                    '<button type="button" class="btn btn-secondary" data-visor="cerrar">Cerrar</button>');
            });
    }

    function mostrarPdf(blob, mio) {
        return Promise.all([cargarPdfJs(), blob.arrayBuffer()]).then(function (r) {
            return r[0].getDocument({ data: new Uint8Array(r[1]) }).promise;
        }).then(function (pdf) {
            if (!estado || estado.turno !== mio) { pdf.destroy(); return; }
            estado.pdf = pdf;
            btn('menos').hidden = false;
            btn('mas').hidden = false;
            return dibujar();
        });
    }

    // Dibuja todas las hojas al ancho de la pantalla × zoom.
    function dibujar() {
        var pdf = estado.pdf;
        var mio = estado.turno;
        var zoom = estado.zoom;
        var ancho = Math.max(200, cuerpo.clientWidth - 16) * zoom;
        var dpr = Math.min(window.devicePixelRatio || 1, 2.5);
        btn('menos').disabled = zoom <= 1;
        btn('mas').disabled = zoom >= 3;
        cuerpo.innerHTML = '';
        var hojas = [];
        for (var i = 1; i <= pdf.numPages; i++) {
            var c = document.createElement('canvas');
            c.className = 'visor-doc__hoja';
            c.setAttribute('aria-label', 'Hoja ' + i + ' de ' + pdf.numPages);
            cuerpo.appendChild(c);
            hojas.push(c);
        }
        var cadena = Promise.resolve();
        hojas.forEach(function (c, idx) {
            cadena = cadena.then(function () {
                if (!estado || estado.turno !== mio || estado.zoom !== zoom) { return; }
                return pdf.getPage(idx + 1).then(function (hoja) {
                    var base = hoja.getViewport({ scale: 1 });
                    var escala = ancho / base.width;
                    var vp = hoja.getViewport({ scale: escala * dpr });
                    c.width = Math.floor(vp.width);
                    c.height = Math.floor(vp.height);
                    c.style.width = Math.floor(vp.width / dpr) + 'px';
                    c.style.height = Math.floor(vp.height / dpr) + 'px';
                    return hoja.render({ canvasContext: c.getContext('2d'), viewport: vp }).promise;
                });
            });
        });
        return cadena;
    }

    function compartir() {
        if (!estado || !estado.archivo) { return; }
        var f = estado.archivo;
        if (navigator.canShare && navigator.canShare({ files: [f] })) {
            navigator.share({ files: [f], title: f.name }).catch(function () {});
            return;
        }
        var u = URL.createObjectURL(f);
        var a = document.createElement('a');
        a.href = u;
        a.download = f.name;
        document.body.appendChild(a);
        a.click();
        a.remove();
        setTimeout(function () { URL.revokeObjectURL(u); }, 60000);
    }

    function limpiar() {
        if (!estado) { return; }
        if (estado.pdf) { try { estado.pdf.destroy(); } catch (e) {} }
        if (estado.blobUrl) { URL.revokeObjectURL(estado.blobUrl); }
        cuerpo.innerHTML = '';
    }

    function cerrar(desdeHistorial) {
        if (!estado) { return; }
        var conHistorial = estado.historial;
        limpiar();
        estado = null;
        turno++;
        visor.hidden = true;
        document.body.classList.remove('visor-doc-abierto');
        if (conHistorial && !desdeHistorial && history.state && history.state.visorDoc) { history.back(); }
    }

    visor.addEventListener('click', function (e) {
        var b = e.target.closest('[data-visor]');
        if (!b) { return; }
        var que = b.getAttribute('data-visor');
        if (que === 'cerrar') { cerrar(); }
        else if (que === 'compartir') { compartir(); }
        else if (estado && estado.pdf && (que === 'mas' || que === 'menos')) {
            estado.zoom = Math.max(1, Math.min(3, estado.zoom + (que === 'mas' ? .5 : -.5)));
            dibujar();
        }
    });
    document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && estado) { cerrar(); } });
    // Gesto o botón "atrás" (Android, deslizar en iPhone): cierra el visor en lugar de salir.
    window.addEventListener('popstate', function () { if (estado) { cerrar(true); } });

    // Enlaces que abren en otra pestaña (incluidos los que se agregan por AJAX).
    document.addEventListener('click', function (e) {
        if (e.defaultPrevented || e.button !== 0) { return; }
        var a = e.target.closest('a[href]');
        if (!a || a.closest('#visorDoc') || a.hasAttribute('download') || a.hasAttribute('data-sin-visor')) { return; }
        var t = (a.getAttribute('target') || '').toLowerCase();
        if (!t || t === '_self' || t === '_top' || t === '_parent') { return; }
        var href = a.getAttribute('href') || '';
        if (href === '' || href.charAt(0) === '#' || /^(javascript|mailto|tel):/i.test(href) || !mismoSistema(a.href)) { return; }
        e.preventDefault();
        abrir(a.href);
    }, true);

    // Formularios que generan el documento en otra pestaña.
    document.addEventListener('submit', function (e) {
        if (e.defaultPrevented) { return; }
        var f = e.target;
        var quien = e.submitter;
        var t = ((quien && quien.getAttribute('formtarget')) || f.getAttribute('target') || '').toLowerCase();
        if (!t || t === '_self' || f.hasAttribute('data-sin-visor')) { return; }
        var accion = (quien && quien.getAttribute('formaction')) || f.action || location.href;
        if (!mismoSistema(accion)) { return; }
        var metodo = ((quien && quien.getAttribute('formmethod')) || f.method || 'GET').toUpperCase();
        var datos = new FormData(f);
        if (quien && quien.name) { datos.append(quien.name, quien.value); }
        e.preventDefault();
        if (metodo === 'GET') {
            var u = new URL(accion, location.href);
            datos.forEach(function (v, k) { if (typeof v === 'string') { u.searchParams.append(k, v); } });
            abrir(u.toString());
        } else {
            abrir(accion, { method: 'POST', body: datos });
        }
    });

    // window.open hacia el sistema (p. ej. abrir la ventana vacía y después
    // asignarle .location): devuelve una "ventana" que en realidad es el visor.
    var abrirOriginal = window.open;
    window.open = function (url, nombre, rasgos) {
        var u = url == null ? '' : String(url);
        var vacia = u === '' || u === 'about:blank';
        if (!vacia && !mismoSistema(u)) { return abrirOriginal.apply(window, arguments); }
        if (!vacia) { abrir(new URL(u, location.href).toString()); }
        var falsa = {
            closed: false,
            close: function () { falsa.closed = true; if (vacia && !falsa._usada) { return; } cerrar(); },
            focus: function () {},
            blur: function () {},
            document: { write: function () {}, writeln: function () {}, close: function () {}, open: function () {} },
            _usada: !vacia
        };
        var ir = function (v) { falsa._usada = true; abrir(new URL(String(v), location.href).toString()); };
        var loc = { replace: ir, assign: ir };
        Object.defineProperty(loc, 'href', { get: function () { return ''; }, set: ir });
        Object.defineProperty(falsa, 'location', { get: function () { return loc; }, set: ir });
        return falsa;
    };

    window.visorDocumentos = { abrir: abrir, cerrar: cerrar };
})();
</script>
