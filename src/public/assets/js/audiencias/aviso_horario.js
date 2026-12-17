/*
 * Calendarios de reagenda: horarios que el conciliador no tiene marcados en su
 * agenda (Administración → Conciliadores). El servidor los manda con
 * extendedProps.fuera_horario = texto del aviso (AgendaAudiencias::fueraDeHorario).
 *
 * Se pueden elegir, pero se avisa: hay personas que sólo pueden venir a cierta hora.
 *   AvisoHorario.montar(info)          en eventDidMount: los pinta rayados.
 *   AvisoHorario.antes(info, seguir)   en eventClick: avisa y luego corre seguir().
 *   AvisoHorario.mensaje(evento)       el texto (HTML) o '' si sí lo atiende.
 */
(function (global) {
    var ESTILO_ID = 'aviso-horario-estilos';

    function estilos() {
        if (document.getElementById(ESTILO_ID)) { return; }
        var tag = document.createElement('style');
        tag.id = ESTILO_ID;
        tag.textContent = '.fc .fc-event.fuera-horario{background-image:repeating-linear-gradient(45deg,rgba(0,0,0,.28) 0 5px,transparent 5px 11px) !important;}'
            + '.fc .fc-event.fuera-horario .fc-event-title{white-space:normal;}';
        document.head.appendChild(tag);
    }

    function esc(t) {
        var d = document.createElement('div');
        d.textContent = t == null ? '' : String(t);
        return d.innerHTML;
    }

    function mensaje(evento) {
        var p = (evento && evento.extendedProps) || {};
        return p.fuera_horario ? esc(p.fuera_horario) : '';
    }

    function montar(info) {
        var p = info.event.extendedProps || {};
        if (!p.fuera_horario) { return; }
        estilos();
        info.el.classList.add('fuera-horario');
        info.el.setAttribute('title', p.fuera_horario);
    }

    function antes(info, seguir) {
        var texto = mensaje(info.event);
        if (!texto || !global.Swal || typeof global.Swal.fire !== 'function') { seguir(); return; }

        // Este aviso reemplaza al de empalme, así que también lo dice.
        var n = Number((info.event.extendedProps || {}).audiencias_en_slot || 0);
        var empalme = n > 0
            ? '<br><br>Además ya tiene ' + (n > 1 ? '<b>' + n + ' audiencias</b>' : '<b>una audiencia</b>') + ' en ese horario: si continúas, <b>se empalmará</b>.'
            : '';
        global.Swal.fire({
            icon: 'warning',
            title: 'Fuera de su horario',
            html: texto + empalme + '<br><br>Puedes agendarla de todos modos si la persona sólo puede venir a esa hora.',
            confirmButtonText: 'Entendido'
        }).then(seguir);
    }

    global.AvisoHorario = { mensaje: mensaje, montar: montar, antes: antes };
})(window);
