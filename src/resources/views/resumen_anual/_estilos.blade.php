{{--
    Estilos del anillo de "Tu año en el CCL" (components/resumen-anual/anillo).
    Van en el <head> (layouts/app) y no al final con el visor: si llegan tarde,
    al cargar la página se alcanzaba a ver el círculo del SVG en negro y la
    foto a tamaño completo antes de acomodarse.
--}}
<style>
    /* Anillo */
    .ra-ava { position: relative; display: inline-grid; place-items: center; flex: none; border: 0; padding: 0; background: none; border-radius: 50%; }
    button.ra-ava { cursor: pointer; }
    .ra-ava > svg { position: absolute; inset: 0; width: 100%; height: 100%; overflow: visible; pointer-events: none; }
    .ra-ava--barra { width: 46px; height: 46px; }
    .ra-ava--barra .avatar-usuario { margin: 0 !important; box-shadow: none; }
    .ra-ava--grande { width: 116px; height: 116px; margin: 0 auto 14px; }
    .ra-ava--grande .ra-ava__foto { width: 98px; height: 98px; border-radius: 50%; overflow: hidden; border: 3px solid #fff; display: block; background: #EEF2F2; }
    .ra-ava--grande .ra-ava__foto img { width: 100%; height: 100%; object-fit: cover; display: block; }
    .ra-anillo { fill: none; stroke-linecap: round; transform: rotate(-90deg); transform-origin: 50% 50%; transition: opacity .25s; }
    .ra-anillo--visto { stroke: #C3CDCC; opacity: 0; }
    .ra-ava.is-nuevo .ra-anillo--nuevo { animation: ra-rellenar 1.3s cubic-bezier(.65,0,.35,1) .3s both; }
    .ra-ava.is-visto .ra-anillo--nuevo { opacity: 0; }
    .ra-ava.is-visto .ra-anillo--visto { opacity: 1; }
    .ra-ava.is-cargando .ra-anillo--nuevo { opacity: 1; stroke-dasharray: 6 7 !important; stroke-dashoffset: 0 !important; animation: ra-girar .7s linear infinite; }
    .ra-ava.is-cargando .ra-anillo--visto { opacity: 0; }
    @keyframes ra-rellenar { from { stroke-dashoffset: var(--c); } to { stroke-dashoffset: 0; } }
    @keyframes ra-girar { to { transform: rotate(270deg); } }
    .ra-ava__chip { position: absolute; bottom: -6px; left: 50%; transform: translateX(-50%); background: #CEA845; color: #121C1C; font-weight: 800; font-size: 11px; padding: 2px 9px; border-radius: 999px; border: 2px solid #fff; white-space: nowrap; line-height: 1.4; }
    .ra-ava.is-visto .ra-ava__chip { background: #fff; color: #6B7A7B; border-color: #DCE4E3; }

    /* En la barra no se repite el "relleno" en cada página: sólo en el Inicio. */
    .ra-ava--barra.is-nuevo:not(.is-cargando) .ra-anillo--nuevo { animation: none; }
    @media (prefers-reduced-motion: reduce) {
        .ra-ava.is-nuevo .ra-anillo--nuevo, .ra-ava.is-cargando .ra-anillo--nuevo { animation: none; }
    }
</style>
