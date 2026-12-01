@extends('layouts.app')
@section('title', 'Inicio')

{{--
    Pantalla de Inicio. Nace deslindada del resto a propósito: es donde más
    adelante van a vivir los datos y las notificaciones de cada rol, así que
    tiene su propio controlador y su propia vista.

    Por ahora sólo saluda y muestra la agenda, incluida desde el mismo parcial
    que usa /agenda para no mantener dos calendarios.
--}}

@section('page_css')
    @unless(in_array('Directivo', $userRole))
        @include('agenda._estilos')
    @endunless

    <style>
        .inicio-saludo {
            background: #fff;
            border: 1px solid #E3E8E8;
            border-radius: 12px;
            padding: 26px 24px;
            margin-bottom: 18px;
            text-align: center;
        }

        /* El logo vive aquí, no en el parcial del calendario: es la bienvenida
           del sistema y no tiene por qué repetirse en /agenda. */
        .inicio-saludo__logo {
            display: block;
            max-height: 68px;
            width: auto;
            margin: 0 auto 18px;
        }

        .inicio-saludo h2 {
            font-size: 20px;
            font-weight: 600;
            color: #496163;
            margin: 0 0 4px;
        }

        .inicio-saludo p {
            margin: 0;
            font-size: 13.5px;
            color: #7B8A8B;
        }
    </style>
@endsection

@section('content')
    @php
        // users.name guarda el nombre completo en un solo campo y en mayúsculas,
        // a veces con espacios de más: se normaliza para el saludo.
        $nombre = \Illuminate\Support\Str::title(preg_replace('/\s+/', ' ', trim($usuario->name)));
    @endphp

    <section class="section">
        <div class="section-body">
            <div class="inicio-saludo">
                {{-- Del 15 de diciembre al 15 de enero, la foto con el anillo de "Tu año en el CCL" en lugar del logo (App\Support\ResumenAnual). --}}
                @php $raInicio = \App\Support\ResumenAnual::paraVista($usuario); @endphp
                @if ($raInicio)
                    <x-resumen-anual.anillo :ra="$raInicio" tam="grande" :boton="true">
                        <span class="ra-ava__foto"><img src="{{ $usuario->avatar_url }}" alt=""></span>
                    </x-resumen-anual.anillo>
                @else
                    <img class="inicio-saludo__logo" src="{{ asset('assets/images/ccl-r.png') }}"
                         alt="SiConcilio — Sistema Integral para la Conciliación">
                @endif
                <h2>Hola, {{ $nombre }}</h2>
                {{-- "Buenas tardes, Conciliadora". El rol sólo aparece
                     cuando se puede escribir bien; si no, queda el saludo a
                     secas. Lo resuelve App\Support\Saludo. --}}
                <p>{{ $saludo }}</p>
                @if ($raInicio)
                    @php $raVisto = 'Tu resumen de '.$raInicio['anio'].' sigue aquí hasta el 15 de enero: toca tu foto para volver a verlo.'; @endphp
                    <p class="mt-2" data-ra-texto="{{ $raVisto }}">{{ $raInicio['visto'] ? $raVisto : 'Ya está tu resumen de '.$raInicio['anio'].': toca tu foto para verlo.' }}</p>
                    @if ($raInicio['previa'])
                        <span class="ra-previa">Vista previa: el resto del personal la verá a partir del 15 de diciembre.</span>
                    @endif
                @endif

                {{-- Recepción: accesos rápidos en la misma tarjeta del saludo. --}}
                @if (! empty($accesos))
                    @include('inicio._accesos_recepcion')
                @endif
                {{-- Conciliación, Género e Igualdad: sus casos de excepción. --}}
                @if (! empty($casos))
                    @include('inicio._accesos_excepcion')
                @endif
                {{-- Orientadores y auxiliares con módulo: quién sigue y su día. --}}
                @if (! empty($orientador))
                    @include('inicio._accesos_orientador')
                @endif
                {{-- Conciliadores: su siguiente audiencia, su día y los próximos días. --}}
                @if (! empty($conciliador))
                    @include('inicio._accesos_conciliador')
                @endif
            </div>

            {{-- Tabla de posiciones para todos los roles menos recepción (que
                 tiene sus accesos arriba): va antes de la bifurcación de
                 abajo, que separa al Directivo del resto. Las tarjetas de
                 cifras del mes viven en el Panel estadístico. --}}
            @if (! empty($posiciones))
                @include('inicio._tarjeta_posiciones')
            @endif
        </div>

        @if(in_array('Directivo', $userRole))
            @include('inicio._mapa')
            @include('inicio._panel_directivo')
        @else
            @include('agenda._calendario')
        @endif
    </section>

    @push('body_end')
        <div id="menu_carga" style="display: none;">
            <div>.</div>
            <div class="loader"></div>
        </div>
    @endpush
@endsection

@section('scripts')
    @if(in_array('Directivo', $userRole))
        @include('inicio._mapa_scripts')
        @include('inicio._panel_directivo_scripts')
    @else
        @include('agenda._scripts')
    @endif
@endsection
