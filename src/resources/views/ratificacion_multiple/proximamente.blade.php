@extends('ratificacion_multiple._layout')
@section('titulo', 'Próximamente')
{{--
    /ratificacion-multiple mientras RatificacionMultipleController::EN_LINEA
    sea false: la solicitud real todavía no está abierta. Sólo funciona el
    modo prueba (?prueba=1 con sesión de Super Usuario).
--}}
@section('contenido')
<div class="rm-card">
    <div class="rm-card__cab">
        <h1><i class="bi bi-people-fill me-2"></i>Solicitud patronal de ratificación múltiple de convenios</h1>
    </div>
    <div class="p-5 text-center">
        <i class="bi bi-hourglass-split" style="font-size: 48px; color: var(--rm-verde);"></i>
        <h2 class="mt-3 mb-2" style="font-size: 26px; font-weight: 700; color: var(--rm-tinta);">Próximamente</h2>
        <p class="rm-ayuda mx-auto mb-4" style="max-width: 520px; font-size: 15px;">
            Muy pronto podrás solicitar en línea la ratificación de convenios de varios trabajadores en una sola solicitud.
            Mientras tanto, agenda una cita de ratificación por cada trabajador.
        </p>
        <a href="{{ route('citas') }}" class="btn btn-rm"><i class="bi bi-calendar-plus me-1"></i> Ir a citas en línea</a>
    </div>
</div>
@endsection
