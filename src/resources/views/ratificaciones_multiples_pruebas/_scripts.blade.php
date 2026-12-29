<script>
    // Borrar con confirmación (SweetAlert2, nunca el confirm del navegador).
    document.addEventListener('submit', function (e) {
        var f = e.target;
        if (!f.classList.contains('rmp-confirmar') || f.dataset.confirmado) { return; }
        e.preventDefault();
        Swal.fire({
            icon: 'warning',
            title: f.dataset.titulo,
            text: f.dataset.texto,
            showCancelButton: true,
            confirmButtonText: 'Sí, borrar',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#dc3545',
            cancelButtonColor: '#496163',
            reverseButtons: true
        }).then(function (r) {
            if (r.isConfirmed) { f.dataset.confirmado = '1'; f.submit(); }
        });
    });
    @if (session('aviso'))
        Swal.fire({ icon: 'success', title: 'Prueba guardada', text: @json(session('aviso')), confirmButtonColor: '#496163', confirmButtonText: 'Aceptar' });
    @endif
    @if (session('borrado'))
        Swal.fire({ icon: 'success', title: 'Listo', text: @json(session('borrado')), confirmButtonColor: '#496163', confirmButtonText: 'Aceptar', timer: 3000 });
    @endif
</script>
