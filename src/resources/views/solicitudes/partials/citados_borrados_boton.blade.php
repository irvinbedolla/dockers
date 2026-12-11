{{--
    Botón "Citados borrados" de una solicitud (Revisar audiencia). Sólo Super Usuario.
    Parámetro: $idSolicitud.
    Abre el modal de solicitudes.partials.citados_borrados_modal (incluirlo una vez en la página).
--}}
@if(auth()->user()?->hasRole('Super Usuario'))
    @php $total = \App\Models\CitadoBorrado::where('id_solicitud', $idSolicitud)->count(); @endphp
    <button type="button" class="btn btn-sm {{ $total > 0 ? 'btn-outline-danger' : 'btn-outline-secondary' }} js-ver-citados-borrados mb-3" data-solicitud="{{ $idSolicitud }}">
        <i class="bi bi-person-x"></i> Citados borrados
        @if($total > 0)<span class="badge bg-danger ms-1">{{ $total }}</span>@endif
    </button>
@endif
