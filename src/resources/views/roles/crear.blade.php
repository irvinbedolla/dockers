@extends('layouts.app')
@section('title', 'Nuevo rol')

@section('content')
    <section class="section">
        <div class="section-header">
            <div class="rp-encabezado">
                <a class="rp-volver" href="{{ route('roles') }}" aria-label="Volver a roles"><i class="bi bi-arrow-left"></i></a>
                <div>
                    <h3 class="page__heading mb-0">Nuevo rol</h3>
                    <span class="text-muted small">Elige qué puede hacer quien tenga este rol.</span>
                </div>
            </div>
        </div>
        <div class="section-body">
            @include('roles._formulario', ['role' => null, 'seleccionados' => []])
        </div>
    </section>
@endsection

@push('body_end')
<div id="menu_carga" style="display: none;">
    <div>.</div>
    <div class="loader"></div>
</div>
@endpush
