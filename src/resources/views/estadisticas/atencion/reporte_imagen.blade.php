<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $titulo }} · {{ $periodo }}</title>
    {{-- Imagen (PNG) del reporte de atención del trámite: la misma hoja del PDF sin comentarios ni alertas, convertida con html2canvas. --}}
    <style>
        body { margin: 0; background: #E9EEEE; font-family: Arial, sans-serif; }
        .barra { position: sticky; top: 0; z-index: 2; display: flex; gap: 10px; align-items: center; justify-content: space-between; flex-wrap: wrap; padding: 10px 16px; background: #354647; color: #fff; font-size: 13px; }
        .barra button { border: 0; border-radius: 8px; padding: 8px 14px; font-weight: bold; cursor: pointer; background: #CEA845; color: #2E3C3D; font-size: 13px; }
        .barra button[disabled] { opacity: .6; cursor: wait; }
        .hoja { width: 1100px; margin: 16px auto; padding: 26px; background: #fff; box-shadow: 0 2px 10px rgba(0,0,0,.08); }
        .hoja .ra { font-size: 11px; }
        .hoja .ra-t th { font-size: 10px; padding: 6px 4px; }
        .hoja .ra-t td { padding: 5px 4px; }
        .hoja .ra-cifras b { font-size: 19px; }
        .hoja .ra-cifras span { font-size: 10px; }
        .hoja .ra-cifras small, .hoja .ra-glo td, .hoja .ra-nota { font-size: 9.5px; }
        .hoja .ra-sec { font-size: 13px; }
        .hoja .ra-h1 { font-size: 22px; }
        .hoja .ra-h2 { font-size: 13px; }
        .hoja .ra-nombre { font-size: 14px; }
        .hoja .ra-punt { font-size: 28px; line-height: 28px; }
        .hoja .ra-porque, .hoja .ra-sub { font-size: 10px; }
        .hoja .ra-met td, .hoja .ra-meta, .hoja .ra-cita { font-size: 9.5px; }
    </style>
</head>
<body>
    <div class="barra">
        <span id="raEstado">Preparando la imagen…</span>
        <button type="button" id="raDescargar" disabled>Descargar imagen (PNG)</button>
    </div>
    <div class="hoja" id="raHoja">
        @include('estadisticas.atencion._reporte', ['esPdf' => false])
    </div>

    {{-- La misma librería que usan las demás imágenes (estadisticas/turnos/imagen). --}}
    <script src="https://cdnjs.cloudflare.com/ajax/libs/html2canvas/1.4.1/html2canvas.min.js"></script>
    <script>
    (function () {
        var boton = document.getElementById('raDescargar');
        var estado = document.getElementById('raEstado');
        var hoja = document.getElementById('raHoja');
        var nombre = {!! json_encode($archivo.'.png') !!};

        function descargar() {
            if (typeof html2canvas === 'undefined') {
                estado.textContent = 'No se pudo cargar el generador de imágenes. Descarga el PDF.';
                return;
            }
            boton.disabled = true;
            estado.textContent = 'Generando la imagen…';
            var escala = Math.min(2, 30000 / Math.max(hoja.scrollHeight, 1));
            html2canvas(hoja, { scale: escala, backgroundColor: '#ffffff', useCORS: true }).then(function (lienzo) {
                lienzo.toBlob(function (blob) {
                    var a = document.createElement('a');
                    a.href = URL.createObjectURL(blob);
                    a.download = nombre;
                    document.body.appendChild(a);
                    a.click();
                    setTimeout(function () { URL.revokeObjectURL(a.href); a.remove(); }, 1000);
                    estado.textContent = 'Listo: se descargó ' + nombre + '. Puedes cerrar esta pestaña.';
                    boton.disabled = false;
                }, 'image/png');
            }).catch(function () {
                estado.textContent = 'No se pudo generar la imagen. Descarga el PDF.';
                boton.disabled = false;
            });
        }

        boton.addEventListener('click', descargar);
        window.addEventListener('load', function () { boton.disabled = false; descargar(); });
    })();
    </script>
</body>
</html>
