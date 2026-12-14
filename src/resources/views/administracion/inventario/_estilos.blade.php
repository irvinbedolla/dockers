{{-- Estilos de Administración → Inventario (Dispositivos y Consumibles). --}}
@include('turnos._estilos')
<style>
    .inv-barra { display: flex; flex-wrap: wrap; gap: 12px 18px; align-items: center; justify-content: space-between; }
    .inv-progreso { min-width: 220px; flex: 1 1 260px; max-width: 420px; }
    .inv-progreso-texto { font-size: 13px; color: var(--tn-suave); margin-bottom: 5px; }
    .inv-progreso-texto strong { color: var(--tn-tinta); }
    .inv-progreso .progress { height: 8px; background: var(--tn-fondo); }
    .inv-progreso .progress-bar { background: var(--tn-verde); }

    .inv-filtros { display: flex; flex-wrap: wrap; gap: 6px; }
    .inv-filtro {
        padding: 5px 12px; border-radius: 999px; border: 1px solid var(--tn-borde);
        background: #fff; color: var(--tn-suave); font-size: 12.5px; font-weight: 600;
    }
    .inv-filtro:hover { border-color: var(--tn-verde-claro); color: var(--tn-verde); }
    .inv-filtro.is-activo { background: var(--tn-verde); border-color: var(--tn-verde); color: #fff; }
    .inv-filtro .inv-cuenta { opacity: .75; font-variant-numeric: tabular-nums; margin-left: 3px; }
    .inv-buscar { max-width: 280px; }

    .inv-tabla-caja { margin-top: 14px; padding: 0; overflow: hidden; }
    .inv-scroll { overflow-x: auto; max-height: calc(100vh - 260px); }
    .inv-tabla { margin: 0; font-size: 13px; min-width: 1680px; }
    .inv-tabla thead th {
        position: sticky; top: 0; z-index: 2; background: var(--tn-fondo); color: var(--tn-suave);
        font-size: 11.5px; font-weight: 700; text-transform: uppercase; letter-spacing: .04em;
        white-space: nowrap; border-bottom: 1px solid var(--tn-borde); padding: 10px 6px;
    }
    .inv-tabla td { padding: 6px; vertical-align: top; border-color: var(--tn-borde); }
    .inv-tabla .inv-col-check { position: sticky; left: 0; z-index: 1; background: #fff; text-align: center; width: 44px; }
    .inv-tabla thead .inv-col-check { z-index: 3; background: var(--tn-fondo); }
    .inv-col-check .form-check-input { width: 1.3em; height: 1.3em; margin: 6px 0 0; cursor: pointer; }
    .inv-col-num { color: var(--tn-tenue); font-variant-numeric: tabular-nums; padding-top: 12px !important; width: 40px; }

    .inv-tabla .form-control, .inv-tabla .form-select { font-size: 13px; padding: 4px 7px; min-height: 31px; }
    .inv-tabla textarea.form-control { resize: vertical; field-sizing: content; min-height: 31px; max-height: 140px; }
    .inv-w-s  { min-width: 110px; }
    .inv-w-m  { min-width: 150px; }
    .inv-w-l  { min-width: 200px; }

    /* Renglón verificado: los campos se ven como texto, no como formulario. */
    .inv-fila.is-verificado td { background: #F3F8F4; }
    .inv-fila.is-verificado .inv-col-check { background: #F3F8F4; }
    .inv-fila.is-verificado .form-control:disabled,
    .inv-fila.is-verificado .form-select:disabled {
        background: transparent; border-color: transparent; color: var(--tn-tinta); opacity: 1;
        -webkit-appearance: none; appearance: none; padding-left: 0;
    }
    /* Con cambios sin guardar. */
    .inv-fila.is-sucio td { background: #FFF9E6; }
    .inv-fila.is-sucio .inv-col-check { background: #FFF9E6; }
    .inv-in.is-cambiado { border-color: #CEA845; box-shadow: 0 0 0 .15rem rgba(206, 168, 69, .2); }
    /* Marcado para revisión: franja a la izquierda. */
    .inv-fila.is-revisar .inv-col-check { box-shadow: inset 4px 0 0 #D9822B; }
    .inv-fila.is-guardando { opacity: .6; pointer-events: none; }
    .inv-fila.is-nuevo td { animation: inv-nuevo 2.4s ease-out; }
    @keyframes inv-nuevo { from { background: #DDEFE2; } }

    .inv-estado-malo { color: #A3162E; font-weight: 600; }
    .inv-estado-regular { color: #8A6A12; font-weight: 600; }
    .inv-razon { margin-top: 4px; }
    .inv-razon[hidden] { display: none; }

    .inv-acciones { white-space: nowrap; text-align: right; width: 1%; }
    .inv-acciones .btn { padding: 3px 8px; }
    .inv-guardar-grupo { display: none; }
    .inv-fila.is-sucio .inv-guardar-grupo { display: inline-flex; gap: 4px; }
    .inv-btn-bandera.is-activa { color: #D9822B; }
    .inv-meta { display: block; font-size: 11px; color: var(--tn-tenue); white-space: normal; margin-top: 3px; text-align: right; max-width: 190px; margin-left: auto; }
    .inv-meta--revisar { color: #B4530F; }

    .inv-vacio { text-align: center; color: var(--tn-tenue); padding: 30px !important; }

    /* Historial */
    .inv-mov { border-left: 3px solid var(--tn-borde); padding: 6px 0 10px 12px; margin-bottom: 4px; }
    .inv-mov--alta { border-left-color: #1E7B3C; }
    .inv-mov--edicion { border-left-color: #CEA845; }
    .inv-mov--verificacion { border-left-color: #496163; }
    .inv-mov--revision { border-left-color: #D9822B; }
    .inv-mov-cabeza { font-size: 13px; color: var(--tn-tinta); }
    .inv-mov-cabeza small { color: var(--tn-tenue); }
    .inv-mov ul { margin: 4px 0 0; padding-left: 18px; font-size: 12.5px; color: var(--tn-suave); }
    .inv-antes { color: #A3162E; text-decoration: line-through; }
    .inv-despues { color: #1E7B3C; }

    /* Avisos */
    .inv-avisos { position: fixed; right: 18px; bottom: 18px; z-index: 2000; display: flex; flex-direction: column; gap: 8px; }
    .inv-aviso {
        padding: 10px 14px; border-radius: 10px; font-size: 13px; color: #fff; background: var(--tn-verde);
        box-shadow: 0 6px 18px rgba(0, 0, 0, .15); max-width: 360px;
    }
    .inv-aviso--error { background: #A3162E; }

    @media (prefers-reduced-motion: reduce) { .inv-fila.is-nuevo td { animation: none; } }

    /* Pestañas Dispositivos | Consumibles */
    .inv-pestanas { display: flex; gap: 4px; margin-top: 10px; border-bottom: 1px solid var(--tn-borde); }
    .inv-pestana {
        padding: 8px 16px; font-size: 14px; font-weight: 600; color: var(--tn-suave); text-decoration: none;
        border-bottom: 3px solid transparent; margin-bottom: -1px;
    }
    .inv-pestana:hover { color: var(--tn-verde); }
    .inv-pestana.is-activa { color: var(--tn-verde); border-bottom-color: var(--tn-verde); }

    /* Consumibles: existencia y nivel */
    .inv-existencia { display: inline-flex; align-items: baseline; gap: 5px; padding-top: 5px; white-space: nowrap; }
    .inv-existencia strong { font-size: 16px; font-variant-numeric: tabular-nums; color: var(--tn-tinta); }
    .inv-existencia small { color: var(--tn-tenue); }
    .inv-nivel { display: inline-block; margin-top: 3px; padding: 1px 8px; border-radius: 999px; font-size: 11px; font-weight: 700; }
    .inv-nivel[hidden] { display: none; }
    .inv-nivel--bajo { background: #FBF4E1; color: #8A6A12; }
    .inv-nivel--agotado { background: #FBE4E6; color: #A3162E; }
    .inv-fila.is-bajo .inv-existencia strong { color: #8A6A12; }
    .inv-fila.is-agotado .inv-existencia strong { color: #A3162E; }
    .inv-fila.is-bajo .inv-col-check { box-shadow: inset 4px 0 0 #CEA845; }
    .inv-fila.is-agotado .inv-col-check { box-shadow: inset 4px 0 0 #A3162E; }
    .inv-w-xs { min-width: 80px; max-width: 90px; }
    .inv-btn-mov { font-weight: 700; min-width: 30px; }
    .inv-mov--entrada { border-left-color: #1E7B3C; }
    .inv-mov--salida { border-left-color: #A3162E; }
    .inv-mov--ajuste { border-left-color: #CEA845; }
    .inv-mov-cantidad { font-variant-numeric: tabular-nums; font-weight: 700; }
    .inv-mov-cantidad--mas { color: #1E7B3C; }
    .inv-mov-cantidad--menos { color: #A3162E; }
    .inv-quedan { font-size: 13px; color: var(--tn-suave); }
    .inv-quedan strong { color: var(--tn-tinta); font-size: 15px; }

    /* Dispositivos: titular / Vo. Bo., disponible, no localizado y baja */
    .inv-w-sel { min-width: 145px; }
    .inv-tabla--dispositivos { min-width: 1450px; }
    .inv-tabla--dispositivos .inv-w-m { min-width: 170px; }
    .inv-tabla--dispositivos td:nth-child(4) { width: 26%; } /* descripción */
    .inv-etiqueta { display: inline-block; margin-top: 4px; padding: 1px 8px; border-radius: 999px; font-size: 11px; font-weight: 700; text-transform: uppercase; }
    .inv-etiqueta[hidden] { display: none; }
    .inv-etiqueta--no-localizado { background: #FBE4E6; color: #A3162E; }
    .inv-etiqueta--baja { background: #E9ECEC; color: #5B6B6C; }
    .inv-etiqueta--disponible { background: #DDEFE2; color: #1E7B3C; }

    .inv-fila.is-no-localizado .inv-col-check { box-shadow: inset 4px 0 0 #A3162E; }
    .inv-btn-localizacion.is-activa { color: #A3162E; }
    .inv-meta--situacion { color: #A3162E; }

    .inv-fila.is-baja td, .inv-fila.is-baja .inv-col-check { background: #F4F5F5; }
    .inv-fila.is-baja .form-control:disabled,
    .inv-fila.is-baja .form-select:disabled {
        background: transparent; border-color: transparent; color: var(--tn-tenue); opacity: 1;
        -webkit-appearance: none; appearance: none; padding-left: 0; text-decoration: line-through;
    }
    .inv-fila.is-baja .inv-meta--situacion { color: var(--tn-tenue); }

    .inv-mov--disponible { border-left-color: #2E7D9A; }
    .inv-mov--sermich { border-left-color: #6A4C93; }
    .inv-tabla .inv-col-sermich { text-align: center; width: 64px; }
    .inv-col-sermich .form-check-input { width: 1.2em; height: 1.2em; margin: 6px 0 0; cursor: pointer; }
    .inv-mov--localizacion { border-left-color: #A3162E; }
    .inv-mov--baja { border-left-color: #5B6B6C; }
</style>
