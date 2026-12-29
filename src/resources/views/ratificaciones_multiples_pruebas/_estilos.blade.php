@include('turnos._estilos')
<style>
    .rmp-migas { font-size: 12.5px; color: var(--tn-tenue); }
    .rmp-prueba { display: inline-block; margin-left: 6px; padding: 2px 8px; border-radius: 999px; background: #FDECEA; color: #B42318; font-size: 11px; font-weight: 800; letter-spacing: .5px; vertical-align: middle; }
    .rmp-aviso { border-radius: 10px; padding: 10px 14px; background: #FBF4E1; color: #6B5310; font-size: 13px; }
    .rmp-error { border-radius: 10px; padding: 10px 14px; background: #FDECEA; color: #8A1C12; font-size: 13px; }
    .rmp-etq { display: block; font-size: 11.5px; font-weight: 700; color: var(--tn-suave); margin-bottom: 5px; }
    .rmp-form { display: grid; grid-template-columns: repeat(auto-fill, minmax(190px, 1fr)); gap: 12px 16px; align-items: end; }
    .rmp-form .rmp-ancho { grid-column: 1 / -1; }
    .rmp-num { text-align: right; font-variant-numeric: tabular-nums; white-space: nowrap; }
    .rmp-tabla td, .rmp-tabla th { vertical-align: middle; font-size: 13px; }
    .rmp-tabla th { font-size: 11.5px; color: var(--tn-suave); white-space: nowrap; }
    .rmp-chip { display: inline-flex; align-items: center; gap: 4px; padding: 2px 8px; border-radius: 999px; font-size: 11.5px; font-weight: 700; white-space: nowrap; }
    .rmp-chip--ok { background: #E7F4EC; color: #1E6B3A; }
    .rmp-chip--error { background: #FDECEA; color: #B42318; }
    .rmp-chip--aviso { background: #FBF4E1; color: #6B5310; }
    .rmp-docs { display: flex; flex-wrap: wrap; gap: 6px; }
    .rmp-docs .btn { font-size: 12px; padding: 3px 9px; }
    .rmp-detalle { font-size: 12.5px; margin: 6px 0 0; padding-left: 18px; }
    .rmp-resumen { display: grid; grid-template-columns: repeat(auto-fill, minmax(180px, 1fr)); gap: 10px 18px; font-size: 13px; }
    .rmp-resumen b { display: block; font-size: 11.5px; color: var(--tn-suave); font-weight: 700; }
    .rmp-acciones { display: flex; flex-wrap: wrap; gap: 10px; align-items: center; }
</style>
