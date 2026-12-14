@extends('layouts.app')
@section('title', 'Módulos y citas')

{{--
    Administración → Módulos. Arriba se elige sede, día y origen; abajo, una
    tarjeta por módulo con quién lo atiende, qué recibe y sus citas del día.
    Editar un módulo cambia la asignación automática de aquí en adelante.
--}}

@php
    use Illuminate\Support\Carbon;
    use Illuminate\Support\Str;

    $fechaLarga = Str::ucfirst(Carbon::parse($fecha)->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY'));
    $anterior   = Carbon::parse($fecha)->subDay()->toDateString();
    $siguiente  = Carbon::parse($fecha)->addDay()->toDateString();
    $url = fn (array $cambios) => route('modulos.index', array_filter(
        array_merge(['sede' => $sede, 'fecha' => $fecha, 'origen' => $origen], $cambios),
        fn ($v) => $v !== null && $v !== ''
    ));
    $iniciales = function (?string $nombre) {
        $partes = preg_split('/\s+/', trim((string) $nombre));
        return mb_strtoupper(mb_substr($partes[0] ?? '', 0, 1).mb_substr($partes[1] ?? '', 0, 1));
    };
    $nombreBonito = fn (?string $n) => $n ? Str::title(mb_strtolower(preg_replace('/\s+/', ' ', trim($n)))) : null;
    $sexos = ['H' => 'Hombre', 'M' => 'Mujer', 'NB' => 'No binario', 'LGBTTTIQ' => 'LGBTTTIQ'];
    $horasComida = [];
    for ($t = strtotime('08:30'); $t <= strtotime('17:30'); $t += 1800) { $horasComida[] = date('H:i', $t); }
    $sinModulo = $porModulo->get('sin', collect());
@endphp

@section('page_css')
    @include('turnos._estilos')
    <style>
        .md-barra {
            display: flex;
            flex-wrap: wrap;
            gap: 12px 18px;
            align-items: center;
            justify-content: space-between;
        }
        .md-sedes { display: flex; flex-wrap: wrap; gap: 6px; }
        .md-sede {
            padding: 6px 14px;
            border-radius: 999px;
            border: 1px solid var(--tn-borde);
            background: #fff;
            color: var(--tn-suave);
            font-size: 13px;
            font-weight: 600;
            text-decoration: none;
        }
        .md-sede:hover { color: var(--tn-verde); border-color: var(--tn-verde-claro); }
        .md-sede.is-activa { background: var(--tn-verde); border-color: var(--tn-verde); color: #fff; }

        .md-dia { display: flex; align-items: center; gap: 6px; }
        .md-dia .form-control { width: 160px; }

        .md-resumen { display: flex; flex-wrap: wrap; align-items: baseline; justify-content: space-between; gap: 10px; margin: 18px 0 12px; }
        .md-resumen h4 { margin: 0; font-size: 18px; font-weight: 700; color: var(--tn-tinta); }
        .md-filtros { display: flex; flex-wrap: wrap; gap: 6px; }

        .md-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(330px, 1fr));
            gap: 14px;
            align-items: start;
        }

        .md-modulo { padding: 0; overflow: hidden; }
        .md-modulo.is-inactivo { opacity: .65; }
        .md-cabeza { padding: 16px 18px 12px; border-bottom: 1px solid var(--tn-borde); }
        .md-cabeza__fila { display: flex; justify-content: space-between; align-items: flex-start; gap: 8px; }
        .md-nombre { margin: 0; font-size: 16px; font-weight: 700; color: var(--tn-tinta); }
        .md-num {
            min-width: 26px;
            padding: 1px 8px;
            border-radius: 999px;
            background: var(--tn-fondo);
            color: var(--tn-verde);
            font-size: 12.5px;
            font-weight: 700;
            text-align: center;
        }

        .md-persona { display: flex; align-items: center; gap: 10px; margin-top: 10px; }
        .md-avatar {
            flex: 0 0 auto;
            width: 34px;
            height: 34px;
            border-radius: 50%;
            display: grid;
            place-items: center;
            background: #E7ECEC;
            color: var(--tn-verde);
            font-size: 12px;
            font-weight: 700;
        }
        .md-avatar--vacio { background: #FDEBDD; color: #B4530F; }
        .md-persona__nombre { font-size: 13.5px; font-weight: 600; color: var(--tn-tinta); line-height: 1.2; }
        .md-persona__nota { font-size: 12px; color: var(--tn-tenue); }

        .md-chips { display: flex; flex-wrap: wrap; gap: 4px; margin-top: 10px; }
        .md-chip {
            padding: 1px 8px;
            border-radius: 6px;
            background: #EEF2F2;
            color: var(--tn-verde);
            font-size: 11.5px;
            font-weight: 700;
        }
        .md-chip--respaldo { background: #fff; border: 1px dashed var(--tn-verde-claro); color: var(--tn-suave); font-weight: 600; }
        .md-chip--comida { background: #FBF4E1; color: #8A6A12; }
        .md-chip--inactivo { background: #F6E4EA; color: #8C1D40; }
        .md-chip--excepcion { background: #EDE7F6; color: #5B3F99; }
        .md-modulo.is-excepcion { border-top: 3px solid #7B5EA7; }
        .md-chip--apoyo { background: #E3F0FA; color: #1F5F8B; }
        .md-modulo.is-apoyo { border-top: 3px solid #2E7DB5; }
        .md-switches { display: flex; flex-wrap: wrap; gap: 6px 24px; }
        .md-clase { display: flex; flex-wrap: wrap; gap: 6px 16px; }

        /* Switch "Recibe citas" de cada módulo y qué se pausa. */
        .md-linea {
            display: flex; align-items: center; flex-wrap: wrap; gap: 4px 10px;
            margin: 12px 0 0; padding: 7px 10px; border-radius: 8px;
            background: #EEF6F0; border: 1px solid #CFE6D6;
        }
        .md-linea .form-check { display: flex; align-items: center; gap: 8px; min-height: 0; padding-left: 0; }
        .md-linea .form-check-input { margin: 0; float: none; width: 2.3em; height: 1.2em; cursor: pointer; }
        .md-linea .form-check-input:checked { background-color: #2E8B57; border-color: #2E8B57; }
        .md-linea .form-check-label { font-size: 13px; font-weight: 700; color: var(--tn-tinta); cursor: pointer; }
        .md-linea__nota { font-size: 12px; color: var(--tn-tenue); }
        .md-linea.is-pausa { background: #F6E4EA; border-color: #EBC3D0; }
        .md-linea.is-pausa .md-linea__nota { color: #8C1D40; font-weight: 600; }
        .md-linea.is-pausa-todo { background: #F9D6DD; border-color: #E09AAD; }
        .md-linea + .md-linea { margin-top: 6px; }
        .md-linea.is-programada { background: #FBF4E1; border-color: #EBDDB0; }
        .md-linea.is-programada .md-linea__nota { color: #8A6A12; font-weight: 600; }
        .md-linea.is-heredado { background: #F3F5F5; border-color: #E0E5E5; }
        .md-linea__fecha { width: auto; min-width: 150px; padding: 2px 8px; font-size: 12.5px; }
        .md-linea__acciones { flex-basis: 100%; display: flex; align-items: center; gap: 8px; }
        .md-linea__acciones .btn { font-size: 12px; padding: 2px 10px; }
        /* "Días bloqueados" de cada tarjeta (aparte de "Recibe citas" y "Acepta reasignaciones"). */
        .md-bloqueos { flex-direction: column; align-items: stretch; gap: 6px; background: #F5F7F7; border-color: #E0E5E5; }
        .md-bloqueos__cab { display: flex; align-items: center; flex-wrap: wrap; gap: 4px 10px; }
        .md-bloqueos__titulo { font-size: 13px; font-weight: 700; color: var(--tn-tinta); }
        .md-bloqueos__titulo i { color: #8C1D40; }
        .md-bloqueos__abrir { font-size: 12.5px; font-weight: 700; color: #496163; text-decoration: none; }
        .md-bloqueos__dias { display: flex; flex-wrap: wrap; gap: 5px; align-items: center; }
        .md-bloq { display: inline-flex; align-items: center; gap: 4px; margin: 0; padding: 2px 4px 2px 9px; border-radius: 999px;
            background: #fff; border: 1px solid #EBC3D0; color: #8C1D40; font-size: 12px; font-weight: 700; }
        .md-bloq small { font-weight: 500; color: #7A5A66; }
        .md-bloq.is-hoy { background: #8C1D40; border-color: #8C1D40; color: #fff; }
        .md-bloq.is-hoy small { color: #F3D9E2; }
        .md-bloq button { border: 0; background: transparent; color: inherit; font-size: 15px; line-height: 1; padding: 0 3px; cursor: pointer; opacity: .75; }
        .md-bloq button:hover { opacity: 1; }
        .md-bloq button:disabled { cursor: wait; opacity: 1; }
        .md-bloq__spin { width: 11px; height: 11px; border-width: 2px; vertical-align: -1px; }
        .md-bloqueos__todos { font-size: 12px; color: #8C1D40; }
        .md-bloqueos__form { display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; padding-top: 6px; border-top: 1px dashed #DCE3E3; }
        .md-bloqueos__form label { display: inline-flex; align-items: center; gap: 6px; margin: 0; font-size: 12.5px; font-weight: 700; color: var(--tn-suave); }
        .md-bloqueos__motivo { flex: 1 1 180px; font-size: 12.5px; }
        .md-bloqueos__form .md-linea__nota { flex-basis: 100%; }
        /* Bloqueo por horas: modo (día completo / por horas) y rejilla de horarios del módulo. */
        .md-bloqueos__modo { flex-basis: 100%; display: flex; flex-wrap: wrap; gap: 4px 14px; }
        .md-bloqueos__modo label { font-weight: 600; color: var(--tn-tinta); }
        .md-bloqueos__campos { flex-basis: 100%; display: flex; flex-wrap: wrap; align-items: center; gap: 6px 10px; border: 0; margin: 0; padding: 0; min-width: 0; }
        .md-bloqueos__campos[disabled] { display: none; }
        .md-horas { flex-basis: 100%; }
        .md-horas__grupo { font-size: 12px; font-weight: 700; color: var(--tn-suave); margin: 4px 0 3px; display: flex; gap: 8px; align-items: center; }
        .md-horas__grupo button { font-size: 11.5px; }
        .md-horas__lista { display: flex; flex-wrap: wrap; gap: 5px; }
        .md-hora { position: relative; margin: 0 !important; }
        .md-hora input { position: absolute; opacity: 0; pointer-events: none; }
        .md-hora span { display: inline-block; padding: 3px 8px; border: 1px solid #CBD5D5; border-radius: 999px; background: #fff; font-size: 12px; font-weight: 600; color: var(--tn-tinta); cursor: pointer; user-select: none; }
        .md-hora input:checked + span { background: #8C1D40; border-color: #8C1D40; color: #fff; }
        .md-hora input:focus-visible + span { outline: 2px solid #496163; outline-offset: 1px; }
        .md-hora input:disabled + span { opacity: .45; cursor: not-allowed; text-decoration: line-through; }
        .md-bloq__hora { font-weight: 700; }
        /* Diálogo "Reasignar antes de bloquear". */
        .md-breasig__cita { border: 1px solid #E3E8E8; border-radius: 12px; padding: 10px 12px; margin-bottom: 12px; }
        .md-breasig__cita.is-lista { border-color: #496163; }
        .md-breasig__cab { font-weight: 700; font-size: 14px; margin-bottom: 6px; }
        .md-breasig__cab small { font-weight: 600; color: var(--tn-suave, #5E6E6F); }
        .md-breasig__nadie { color: #B4530F; font-size: 13px; margin: 0; }
        /* .d-flex lleva !important: sin esto el aviso no se oculta. */
        #mdAvisoPausa[hidden] { display: none !important; }
        .md-linea__modo { flex-basis: 100%; display: flex; flex-wrap: wrap; align-items: center; gap: 4px 14px; font-size: 12.5px; color: var(--tn-suave); }
        .md-linea__modo b { font-weight: 700; color: var(--tn-tinta); }
        .md-linea__op { display: inline-flex; align-items: center; gap: 5px; cursor: pointer; margin: 0; }
        .md-linea__op input { margin: 0; accent-color: #8C1D40; cursor: pointer; }
        .md-linea.is-error .md-linea__nota { color: #A3162E; font-weight: 600; }
        .md-linea.is-guardando { opacity: .6; }

        .md-citas { list-style: none; margin: 0; padding: 0; }
        .md-cita { border-top: 1px solid var(--tn-borde); }
        .md-cita:first-child { border-top: 0; }
        .md-cita summary {
            display: grid;
            grid-template-columns: 48px minmax(0, 1fr) auto;
            gap: 10px;
            align-items: center;
            padding: 10px 18px;
            cursor: pointer;
            list-style: none;
        }
        .md-cita summary::-webkit-details-marker { display: none; }
        .md-cita summary:hover { background: #FAFBFB; }
        .md-cita[open] summary { background: var(--tn-fondo); }
        .md-hora { font-weight: 700; font-size: 14px; color: var(--tn-verde); font-variant-numeric: tabular-nums; }
        .md-quien { min-width: 0; }
        .md-quien__nombre { display: block; font-size: 13.5px; font-weight: 600; color: var(--tn-tinta); overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
        .md-quien__detalle { display: flex; flex-wrap: wrap; gap: 4px 6px; align-items: center; font-size: 12px; color: var(--tn-tenue); }

        .md-datos { padding: 4px 18px 14px; background: var(--tn-fondo); }
        .md-datos dl {
            display: grid;
            grid-template-columns: 110px minmax(0, 1fr);
            gap: 4px 10px;
            margin: 0 0 10px;
            font-size: 12.5px;
        }
        .md-datos dt { color: var(--tn-tenue); font-weight: 600; }
        .md-datos dd { margin: 0; color: var(--tn-tinta); word-break: break-word; }
        .md-acciones { display: flex; flex-wrap: wrap; gap: 6px; }

        .md-vacio { padding: 16px 18px; margin: 0; font-size: 13px; color: var(--tn-tenue); }

        .md-nuevo {
            display: grid;
            place-items: center;
            gap: 6px;
            min-height: 160px;
            border: 2px dashed var(--tn-borde);
            border-radius: 12px;
            background: transparent;
            color: var(--tn-suave);
            font-weight: 600;
        }
        .md-nuevo:hover { border-color: var(--tn-verde-claro); color: var(--tn-verde); }
        .md-nuevo i { font-size: 24px; }

        /* Límite de citas en línea (_limite_citas) */
        .md-limite__cab { display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 10px 16px; }
        .md-limite__titulo { margin: 0 0 4px; font-size: 16px; font-weight: 700; color: var(--tn-tinta); display: flex; align-items: center; flex-wrap: wrap; gap: 8px; }
        .md-limite__titulo .bi { color: var(--tn-verde); }
        .md-limite__texto { font-size: 13.5px; color: var(--tn-suave); }
        .md-limite__acciones { display: flex; flex-wrap: wrap; gap: 6px; }
        .md-limite__hoy { display: flex; flex-wrap: wrap; gap: 6px 18px; margin-top: 12px; padding-top: 10px; border-top: 1px solid var(--tn-borde); font-size: 13px; color: var(--tn-suave); }
        .md-limite__hoy b { color: var(--tn-tinta); }
        .md-limite__alerta, .md-limite__alerta b { color: #9A3A22 !important; }
        .md-limite__nota { font-size: 12.5px; color: #7A5D10; background: #FBF4E1; border-radius: 8px; padding: 8px 10px; }
        .md-limite__texto .md-chip { margin-top: 6px; }
        .md-lim-tabla { border: 1px solid var(--tn-borde); border-radius: 10px; overflow: hidden; }
        .md-lim-tabla__cab, .md-lim-tabla__fila { display: grid; grid-template-columns: minmax(0, 1.2fr) 120px minmax(0, 1.6fr); gap: 10px; align-items: center; padding: 8px 12px; }
        .md-lim-tabla--alcance .md-lim-tabla__cab, .md-lim-tabla--alcance .md-lim-tabla__fila { grid-template-columns: minmax(0, 1.1fr) 96px minmax(0, 1.5fr) minmax(0, 1.1fr) minmax(0, 1fr); }
        .md-lim-tabla--tramites .md-lim-tabla__cab, .md-lim-tabla--tramites .md-lim-tabla__fila { grid-template-columns: minmax(0, 1fr) 84px minmax(0, 1.45fr) minmax(0, 1fr) minmax(0, .95fr) minmax(0, 1fr); }
        .md-lim-tabla__etq { display: none; font-size: 12px; font-weight: 700; color: var(--tn-suave); margin-bottom: 2px; }
        .md-lim-sedes__boton { overflow: hidden; white-space: nowrap; text-overflow: ellipsis; }
        .md-lim-sedes__menu { min-width: 220px; padding: 8px 12px; }
        .md-lim-sedes__menu .form-check { margin: 4px 0; }
        .md-lim-tabla__cab { background: #F4F7F7; font-size: 12px; font-weight: 700; color: var(--tn-suave); text-transform: uppercase; letter-spacing: .02em; }
        .md-lim-tabla__fila + .md-lim-tabla__fila { border-top: 1px solid var(--tn-borde); }
        @media (max-width: 575.98px) {
            .md-lim-tabla__cab { display: none; }
            .md-lim-tabla__fila, .md-lim-tabla--alcance .md-lim-tabla__fila, .md-lim-tabla--tramites .md-lim-tabla__fila { grid-template-columns: 84px minmax(0, 1fr); }
            .md-lim-tabla__fila > div:nth-child(6) { grid-column: 1 / -1; }
            .md-lim-tabla__etq { display: block; }
            .md-lim-tabla__fila > div:nth-child(4) { grid-column: 1 / -1; }
            .md-lim-tabla__fila > div:nth-child(5) { grid-column: 1 / -1; }
            .md-lim-tabla__fila > div:first-child { grid-column: 1 / -1; }
        }
    </style>
@endsection

@section('content')
    <section class="section tn">
        <div class="section-header d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
            <div>
                <a href="{{ route('configuracion') }}" class="text-decoration-none small" style="color: var(--tn-verde-claro);">
                    <i class="bi bi-arrow-left"></i> Administración
                </a>
                <h3 class="page__heading mb-0">Módulos y citas</h3>
            </div>
        </div>

        <div class="section-body">
            @if (session('success'))
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    {{ session('success') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
                </div>
            @endif
            @if (session('error'))
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    {{ session('error') }}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
                </div>
            @endif
            @if ($errors->any())
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <ul class="mb-0">@foreach ($errors->all() as $e)<li>{{ $e }}</li>@endforeach</ul>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Cerrar"></button>
                </div>
            @endif

            @include('administracion.modulos._limite_citas')

            <div class="tn-tarjeta md-barra">
                <nav class="md-sedes" aria-label="Sede">
                    @foreach ($sedes as $s)
                        <a class="md-sede {{ $s === $sede ? 'is-activa' : '' }}" href="{{ $url(['sede' => $s]) }}">{{ $s }}</a>
                    @endforeach
                </nav>

                <form method="GET" action="{{ route('modulos.index') }}" class="md-dia" id="mdDia">
                    <input type="hidden" name="sede" value="{{ $sede }}">
                    @if ($origen)<input type="hidden" name="origen" value="{{ $origen }}">@endif
                    <a class="btn btn-outline-secondary" href="{{ $url(['fecha' => $anterior]) }}" aria-label="Día anterior"><i class="bi bi-chevron-left"></i></a>
                    <input type="date" name="fecha" class="form-control" value="{{ $fecha }}" aria-label="Día">
                    <a class="btn btn-outline-secondary" href="{{ $url(['fecha' => $siguiente]) }}" aria-label="Día siguiente"><i class="bi bi-chevron-right"></i></a>
                    @if ($fecha !== $hoy)
                        <a class="btn btn-outline-secondary" href="{{ $url(['fecha' => $hoy]) }}">Hoy</a>
                    @endif
                </form>
            </div>

            <div class="md-resumen">
                <h4>{{ $fechaLarga }} · {{ $sede }}</h4>
                <div class="md-filtros">
                    <a class="tn-atajo {{ $origen ? '' : 'is-activo' }}" href="{{ $url(['origen' => null]) }}">Todas · {{ $conteo['total'] }}</a>
                    <a class="tn-atajo {{ $origen === 'linea' ? 'is-activo' : '' }}" href="{{ $url(['origen' => 'linea']) }}">En línea · {{ $conteo['linea'] }}</a>
                    <a class="tn-atajo {{ $origen === 'ventanilla' ? 'is-activo' : '' }}" href="{{ $url(['origen' => 'ventanilla']) }}">Ventanilla · {{ $conteo['ventanilla'] }}</a>
                </div>
            </div>

            @if ($enLineaMigrado)
                <div class="alert alert-warning d-flex gap-2 align-items-start py-2 mb-3" id="mdAvisoPausa" role="status" @if (! $sinEnLinea && ! $sinVentanilla) hidden @endif>
                    <i class="bi bi-pause-circle-fill mt-1" aria-hidden="true"></i>
                    <div>
                        <div data-canal="linea" @if (! $sinEnLinea) hidden @endif>
                            <b>En línea:</b> en {{ $sede }} todos los módulos que atienden <b data-lista>{{ implode(', ', $sinEnLinea) }}</b> están en pausa; el formulario público no ofrece horarios para eso.
                        </div>
                        <div data-canal="ventanilla" @if (! $sinVentanilla) hidden @endif>
                            <b>Ventanilla:</b> en {{ $sede }} todos los módulos que atienden <b data-lista>{{ implode(', ', $sinVentanilla) }}</b> están en pausa total; recepción no puede agendarlo.
                        </div>
                        <small class="d-block">Prende al menos un módulo para volver a ofrecer horarios.</small>
                    </div>
                </div>
            @endif

            @if ($excepcionSinModulo)
                {{-- Citas de excepción de antes de armar el módulo: van a sus personas sin cambiar día ni hora. --}}
                <div class="alert alert-warning d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
                    <span>
                        <i class="bi bi-shield-heart me-1"></i>
                        Hay <b>{{ $excepcionSinModulo }}</b> {{ $excepcionSinModulo === 1 ? 'cita' : 'citas' }} de excepción de {{ $sede }}, de hoy en adelante, que no están en un módulo de casos de excepción.
                        Se reparten entre las personas libres a su misma hora; no cambian de día ni de hora y no se le avisa a la persona.
                    </span>
                    <form method="POST" action="{{ route('modulos.pasar_excepcion') }}" class="m-0"
                          data-confirmar="¿Pasar estas citas de excepción?"
                          data-confirmar-texto="Se pasan a los módulos de casos de excepción de {{ $sede }}. No cambian de día ni de hora y no se le avisa a la persona."
                          data-confirmar-boton="Sí, pasarlas" data-confirmar-cargando="Pasando…">
                        @csrf
                        <input type="hidden" name="sede" value="{{ $sede }}">
                        <input type="hidden" name="fecha_vista" value="{{ $fecha }}">
                        <input type="hidden" name="origen_vista" value="{{ $origen }}">
                        <button type="submit" class="btn btn-sm btn-dark"><i class="bi bi-arrow-right-circle me-1"></i>Pasarlas a los módulos de excepción</button>
                    </form>
                </div>
            @endif

            <div class="md-grid">
                @foreach ($modulos as $modulo)
                    @php
                        $susCitas = $porModulo->get($modulo->id, collect());
                        $persona  = $modulo->persona;
                        $datosModulo = [
                            'id' => $modulo->id, 'nombre' => $modulo->nombre, 'user_id' => $modulo->user_id,
                            'tramites' => $modulo->tramites ?? [], 'respaldo' => $modulo->respaldo ?? [],
                            'hora_comida' => $modulo->hora_comida ? substr($modulo->hora_comida, 0, 5) : '',
                            'activo' => $modulo->activo, 'orden' => $modulo->orden,
                            'clase' => $modulo->clase(),
                            'asigna_citas' => $modulo->asignaCitas(), 'acepta_retorno' => $modulo->aceptaRetorno(),
                            'accion' => route('modulos.actualizar', $modulo),
                        ];
                    @endphp
                    <article class="tn-tarjeta md-modulo {{ $modulo->activo ? '' : 'is-inactivo' }} {{ $modulo->esDeExcepcion() ? 'is-excepcion' : '' }} {{ $modulo->esDeApoyo() ? 'is-apoyo' : '' }}">
                        <header class="md-cabeza">
                            <div class="md-cabeza__fila">
                                <div>
                                    <h5 class="md-nombre">{{ $modulo->nombre }}</h5>
                                </div>
                                <div class="d-flex align-items-center gap-2">
                                    <span class="md-num" title="Citas este día">{{ $susCitas->count() }}</span>
                                    <button type="button" class="btn btn-sm btn-outline-secondary" title="Editar módulo"
                                            data-bs-toggle="modal" data-bs-target="#mdModalModulo"
                                            data-modulo="{{ json_encode($datosModulo, JSON_UNESCAPED_UNICODE) }}">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="md-persona">
                                @if ($persona)
                                    <span class="md-avatar" aria-hidden="true">{{ $iniciales($persona->name) }}</span>
                                    <span>
                                        <span class="md-persona__nombre d-block">{{ $nombreBonito($persona->name) }}</span>
                                        @if ($persona->estatus !== 'Activo')
                                            <span class="md-persona__nota" style="color:#B4530F;">Cuenta inactiva: no recibe citas</span>
                                        @endif
                                    </span>
                                @else
                                    <span class="md-avatar md-avatar--vacio" aria-hidden="true"><i class="bi bi-person-dash"></i></span>
                                    <span class="md-persona__nombre" style="color:#B4530F;">Sin persona asignada</span>
                                @endif
                            </div>

                            <div class="md-chips">
                                @if (! $modulo->activo)<span class="md-chip md-chip--inactivo">Inactivo</span>@endif
                                @if ($modulo->esDeApoyo())
                                    <span class="md-chip md-chip--apoyo" title="No recibe citas nuevas; sí se le reasignan solicitudes y ratificaciones, sin que se encimen."> Módulo de apoyo</span>
                                @elseif (! $modulo->asignaCitas())
                                    <span class="md-chip md-chip--inactivo" title="Switch «Asignar en línea» apagado (edita el módulo)">Sin citas nuevas</span>
                                @endif
                                @if (! $modulo->aceptaRetorno())
                                    <span class="md-chip md-chip--respaldo" title="Switch «Retornar» apagado (edita el módulo): no se le reasignan citas">Sin retornos</span>
                                @endif
                                @foreach ($modulo->tramites ?? [] as $t)
                                    @if ($t === \App\Support\AsignadorModulos::TRAMITE_EXCEPCION)
                                        <span class="md-chip md-chip--excepcion" title="Recibe los casos de excepción de {{ $modulo->delegacion }}"><i class="bi bi-shield-heart"></i> Casos de excepción</span>
                                    @else
                                        <span class="md-chip">{{ $t }}</span>
                                    @endif
                                @endforeach
                                @foreach ($modulo->respaldo ?? [] as $t)<span class="md-chip md-chip--respaldo" title="Sólo si los demás están ocupados">{{ $t }} · respaldo</span>@endforeach
                                @if ($modulo->hora_comida)<span class="md-chip md-chip--comida"><i class="bi bi-cup-hot"></i> {{ substr($modulo->hora_comida, 0, 5) }}</span>@endif
                                @foreach (\App\Http\Controllers\ModulosController::tramitesSinPermiso($modulo) as $t)
                                    <span class="md-chip md-chip--inactivo" title="Su rol no tiene permisos para atender {{ $t }}. Asígnale la especialidad en Usuarios.">
                                        <i class="bi bi-exclamation-triangle"></i> Sin permiso: {{ $t }}
                                    </span>
                                @endforeach
                            </div>

                            @if ($enLineaMigrado && ! $modulo->asignaCitas())
                                <div class="md-linea is-programada">
                                    <span class="md-linea__nota">
                                        {{ $modulo->esDeApoyo() ? 'Módulo de apoyo: no' : 'No' }} se le asignan citas en línea ni internas{{ $modulo->aceptaRetorno() ? '; sólo las que se le reasignan' : '' }}.
                                    </span>
                                </div>
                            @elseif ($enLineaMigrado)
                                @php $pausa = $modulo->pausa(); @endphp
                                {{-- Apagado: desde ese momento no se le asignan citas nuevas en línea (o tampoco de ventanilla). --}}
                                <form method="POST" action="{{ route('modulos.en_linea', $modulo) }}"
                                      class="md-linea js-pausa {{ $pausa ? 'is-pausa' : '' }} {{ $pausa === 'todas' ? 'is-pausa-todo' : '' }}">
                                    @csrf
                                    @method('PUT')
                                    <input type="hidden" name="fecha_vista" value="{{ $fecha }}">
                                    <input type="hidden" name="origen_vista" value="{{ $origen }}">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" role="switch" data-switch
                                               id="mdRecibe{{ $modulo->id }}" @checked(! $pausa)
                                               title="Apágalo para que ya no le lleguen citas nuevas">
                                        <label class="form-check-label" for="mdRecibe{{ $modulo->id }}">Recibe citas</label>
                                    </div>
                                    <span class="md-linea__nota" aria-live="polite">{{ $modulo->notaPausa() }}</span>
                                    <div class="md-linea__modo" role="radiogroup" aria-label="Qué se pausa" @if (! $pausa) hidden @endif>
                                        <b>Pausar:</b>
                                        <label class="md-linea__op"><input type="radio" name="modo{{ $modulo->id }}" value="linea" @checked($pausa !== 'todas')> Sólo citas en línea</label>
                                        @if ($ventanillaMigrada)
                                            <label class="md-linea__op"><input type="radio" name="modo{{ $modulo->id }}" value="todas" @checked($pausa === 'todas')> Todas, también ventanilla</label>
                                        @endif
                                    </div>
                                    <noscript>
                                        <select name="pausa" class="form-select form-select-sm w-auto">
                                            <option value="ninguna" @selected(! $pausa)>Recibe todas</option>
                                            <option value="linea" @selected($pausa === 'linea')>Pausar sólo en línea</option>
                                            @if ($ventanillaMigrada)<option value="todas" @selected($pausa === 'todas')>Pausar todas</option>@endif
                                        </select>
                                        <button class="btn btn-sm btn-link p-0">Guardar</button>
                                    </noscript>
                                </form>
                            @endif

                            @if ($reasignacionMigrada)
                                @php
                                    $bloqueo = $modulo->bloqueoReasignacion();
                                    $bloqueoDesde = $modulo->no_reasignar_desde?->toDateString();
                                    $porPausa = $modulo->pausa() === 'todas';
                                @endphp
                                {{-- Aparte de la pausa: desde ahora o una fecha ya no se le pueden mover citas (Reasignar, reagenda). --}}
                                <form method="POST" action="{{ route('modulos.reasignacion', $modulo) }}"
                                      data-desde="{{ $bloqueoDesde }}" data-bloqueo="{{ $bloqueo }}"
                                      class="md-linea js-reasig {{ $porPausa ? 'is-heredado' : ($bloqueo === 'vigente' ? 'is-pausa' : ($bloqueo === 'programado' ? 'is-programada' : '')) }}">
                                    @csrf
                                    @method('PUT')
                                    <input type="hidden" name="fecha_vista" value="{{ $fecha }}">
                                    <input type="hidden" name="origen_vista" value="{{ $origen }}">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" role="switch" data-switch
                                               id="mdReasig{{ $modulo->id }}" @checked(! $bloqueo)
                                               title="Apágalo para que ya no se le puedan mover citas desde una fecha">
                                        <label class="form-check-label" for="mdReasig{{ $modulo->id }}">Acepta reasignaciones</label>
                                    </div>
                                    <span class="md-linea__nota" aria-live="polite">{{ $modulo->notaReasignacion() }}</span>
                                    <div class="md-linea__modo" data-cuando @if (! $bloqueo) hidden @endif>
                                        <b>Desde:</b>
                                        <label class="md-linea__op"><input type="radio" name="cuando{{ $modulo->id }}" value="ahora" @checked($bloqueo !== 'programado')> Ahora</label>
                                        <label class="md-linea__op"><input type="radio" name="cuando{{ $modulo->id }}" value="fecha" @checked($bloqueo === 'programado')> Una fecha</label>
                                        <input type="date" class="form-control form-control-sm md-linea__fecha" data-fecha min="{{ $hoy }}"
                                               value="{{ $bloqueo === 'programado' ? $bloqueoDesde : '' }}" aria-label="Fecha desde la que ya no se le reasigna"
                                               @if ($bloqueo !== 'programado') hidden @endif>
                                    </div>
                                    <div class="md-linea__acciones" data-acciones hidden>
                                        <button type="button" class="btn btn-sm btn-dark" data-aplicar>Bloquear reasignaciones</button>
                                        <button type="button" class="btn btn-sm btn-link p-0" data-cancelar>Cancelar</button>
                                    </div>
                                    <noscript>
                                        <select name="bloquear" class="form-select form-select-sm w-auto">
                                            <option value="0" @selected(! $bloqueo)>Acepta reasignaciones</option>
                                            <option value="1" @selected($bloqueo)>No acepta desde…</option>
                                        </select>
                                        <input type="date" name="desde" min="{{ $hoy }}" value="{{ $bloqueo === 'programado' ? $bloqueoDesde : '' }}" class="form-control form-control-sm w-auto">
                                        <button class="btn btn-sm btn-link p-0">Guardar</button>
                                    </noscript>
                                </form>
                            @endif

                            @if ($bloqueosMigrado && $modulo->user_id)
                                @php
                                    $susBloqueos = $bloqueos->get((int) $modulo->user_id, collect());
                                    $vistaBloqueada = $susBloqueos->contains(fn ($b) => $b->fecha->toDateString() === $fecha && $b->esDiaEntero());
                                    $vistaHoras = ! $vistaBloqueada && $susBloqueos->contains(fn ($b) => $b->fecha->toDateString() === $fecha);
                                    $horariosBloqueo = $porHorasMigrado ? \App\Support\BloqueoHorarios::horarios($modulo) : [];
                                @endphp
                                {{-- Días u horarios bloqueados en el calendario de su persona: ahí no recibe citas
                                     (en línea ni ventanilla) ni reasignaciones. App\Models\BloqueoCita. --}}
                                <div class="md-linea md-bloqueos {{ $vistaBloqueada ? 'is-pausa' : ($susBloqueos->isNotEmpty() ? 'is-programada' : '') }}">
                                    <div class="md-bloqueos__cab">
                                        <span class="md-bloqueos__titulo"><i class="bi bi-calendar-x"></i> Días bloqueados</span>
                                        <span class="md-linea__nota">
                                            @if ($vistaBloqueada)
                                                Este día está bloqueado: no recibe citas ni reasignaciones
                                            @elseif ($vistaHoras)
                                                Este día tiene horarios bloqueados: en esas horas no recibe citas ni reasignaciones
                                            @elseif ($susBloqueos->isEmpty())
                                                Ninguno: recibe citas todos los días
                                            @else
                                                En lo bloqueado no recibe citas en línea ni de ventanilla, ni reasignaciones
                                            @endif
                                        </span>
                                        <button type="button" class="btn btn-sm btn-link p-0 ms-auto md-bloqueos__abrir" data-bloq-abrir>
                                            <i class="bi bi-plus-lg"></i> Bloquear
                                        </button>
                                    </div>
                                    @if ($susBloqueos->isNotEmpty())
                                        <div class="md-bloqueos__dias">
                                            @foreach ($susBloqueos as $b)
                                                @php $rango = $b->rangoTexto(); @endphp
                                                <form method="POST" action="{{ route('modulos.bloqueos.quitar', $modulo) }}" class="md-bloq {{ $b->fecha->toDateString() === $fecha ? 'is-hoy' : '' }}"
                                                      title="{{ $b->motivo ? 'Motivo: '.$b->motivo : 'Sin motivo' }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <input type="hidden" name="fecha_vista" value="{{ $fecha }}">
                                                    <input type="hidden" name="origen_vista" value="{{ $origen }}">
                                                    @if ($rango)
                                                        <input type="hidden" name="id" value="{{ $b->id }}">
                                                    @else
                                                        <input type="hidden" name="fecha" value="{{ $b->fecha->toDateString() }}">
                                                    @endif
                                                    <span>{{ \Illuminate\Support\Str::ucfirst($b->fecha->locale('es')->isoFormat('ddd D MMM')) }}@if ($rango) <span class="md-bloq__hora">{{ $rango }}</span>@endif @if ($b->motivo)<small> · {{ \Illuminate\Support\Str::limit($b->motivo, 22) }}</small>@endif</span>
                                                    <button type="submit" aria-label="Desbloquear {{ $b->fecha->format('d/m/Y') }}{{ $rango ? ' '.$rango : '' }}" title="{{ $rango ? 'Desbloquear este horario' : 'Desbloquear este día' }}">&times;</button>
                                                </form>
                                            @endforeach
                                            @if ($susBloqueos->count() > 1)
                                                <form method="POST" action="{{ route('modulos.bloqueos.quitar', $modulo) }}" class="d-inline"
                                                      data-confirmar="¿Quitar todos sus bloqueos?"
                                                      data-confirmar-texto="{{ $nombreBonito(optional($modulo->persona)->name ?? $modulo->nombre) }} volverá a recibir citas esos días y horarios."
                                                      data-confirmar-boton="Sí, quitarlos">
                                                    @csrf
                                                    @method('DELETE')
                                                    <input type="hidden" name="fecha_vista" value="{{ $fecha }}">
                                                    <input type="hidden" name="origen_vista" value="{{ $origen }}">
                                                    <input type="hidden" name="todos" value="1">
                                                    <button type="submit" class="btn btn-sm btn-link p-0 md-bloqueos__todos" data-bloq-todos>Quitar todos</button>
                                                </form>
                                            @endif
                                        </div>
                                    @endif
                                    {{-- Al enviar, primero se pregunta al servidor si ya tiene citas ahí
                                         (modulos.bloqueos.verificar): si tiene, hay que reasignarlas antes. --}}
                                    <form method="POST" action="{{ route('modulos.bloqueos.guardar', $modulo) }}" class="md-bloqueos__form" data-bloq-form hidden
                                          data-verificar="{{ route('modulos.bloqueos.verificar', $modulo) }}"
                                          data-persona="{{ $nombreBonito(optional($modulo->persona)->name ?? $modulo->nombre) }}">
                                        @csrf
                                        <input type="hidden" name="fecha_vista" value="{{ $fecha }}">
                                        <input type="hidden" name="origen_vista" value="{{ $origen }}">
                                        @if ($horariosBloqueo)
                                            <div class="md-bloqueos__modo" role="radiogroup" aria-label="Qué se bloquea">
                                                <label><input type="radio" name="bloqueo_modo" value="dia" checked data-bloq-modo> Día completo</label>
                                                <label><input type="radio" name="bloqueo_modo" value="horas" data-bloq-modo> Por horas</label>
                                            </div>
                                        @endif
                                        <fieldset class="md-bloqueos__campos" data-bloq-campos="dia">
                                            <label>Desde <input type="date" class="form-control form-control-sm md-linea__fecha" name="bloqueo_desde" min="{{ $hoy }}" required data-bloq-desde></label>
                                            <label>Hasta <input type="date" class="form-control form-control-sm md-linea__fecha" name="bloqueo_hasta" min="{{ $hoy }}" data-bloq-hasta></label>
                                        </fieldset>
                                        @if ($horariosBloqueo)
                                            <fieldset class="md-bloqueos__campos" data-bloq-campos="horas" disabled>
                                                <label>Día <input type="date" class="form-control form-control-sm md-linea__fecha" name="bloqueo_fecha" min="{{ $hoy }}" required data-bloq-fecha data-hoy="{{ $hoy }}"></label>
                                                <div class="md-horas" data-bloq-horas>
                                                    @foreach ($horariosBloqueo as $g)
                                                        <div class="md-horas__grupo">
                                                            <span>{{ $g['etiqueta'] }}</span>
                                                            <button type="button" class="btn btn-link btn-sm p-0" data-bloq-todas>Todas</button>
                                                        </div>
                                                        <div class="md-horas__lista">
                                                            @foreach ($g['horas'] as $h)
                                                                <label class="md-hora" title="De {{ $h['inicio'] }} a {{ $h['fin'] }}">
                                                                    <input type="checkbox" name="bloqueo_horas[]" value="{{ $h['inicio'] }}-{{ $h['fin'] }}" data-inicio="{{ $h['inicio'] }}">
                                                                    <span>{{ $h['inicio'] }}</span>
                                                                </label>
                                                            @endforeach
                                                        </div>
                                                    @endforeach
                                                </div>
                                            </fieldset>
                                        @endif
                                        <input type="text" class="form-control form-control-sm md-bloqueos__motivo" name="bloqueo_motivo" maxlength="120" placeholder="Motivo (vacaciones, permiso, cita médica…)">
                                        <div class="md-linea__acciones">
                                            <button type="submit" class="btn btn-sm btn-dark" data-bloq-enviar>Bloquear</button>
                                            <button type="button" class="btn btn-sm btn-link p-0" data-bloq-cancelar>Cancelar</button>
                                        </div>
                                        <span class="md-linea__nota">
                                            Día completo: sin "Hasta" se bloquea sólo ese día; sábados y domingos no cuentan.
                                            @if ($horariosBloqueo) Por horas: los horarios de citas de los trámites de este módulo. @endif
                                            Si ya tiene citas ahí, primero hay que reasignarlas a alguien más.
                                        </span>
                                    </form>
                                </div>
                            @endif

                            @if ($modulo->esDeExcepcion() && \App\Models\Modulo::turnarMigrado())
                                {{-- Apagado: quien atiende no turna; si no es caso de excepción, levanta la solicitud. --}}
                                <form method="POST" action="{{ route('modulos.turnar', $modulo) }}" class="md-linea js-turnar {{ $modulo->puedeTurnar() ? '' : 'is-programada' }}">
                                    @csrf
                                    @method('PUT')
                                    <input type="hidden" name="fecha_vista" value="{{ $fecha }}">
                                    <input type="hidden" name="origen_vista" value="{{ $origen }}">
                                    <input type="hidden" name="turnar" value="0">
                                    <div class="form-check form-switch">
                                        <input class="form-check-input" type="checkbox" role="switch" name="turnar" value="1" data-switch
                                               id="mdTurnar{{ $modulo->id }}" @checked($modulo->puedeTurnar())>
                                        <label class="form-check-label" for="mdTurnar{{ $modulo->id }}">Puede turnar</label>
                                    </div>
                                    <span class="md-linea__nota" aria-live="polite">{{ \App\Http\Controllers\ModulosController::notaTurnar($modulo->puedeTurnar()) }}</span>
                                    <noscript><button class="btn btn-sm btn-link p-0">Guardar</button></noscript>
                                </form>
                            @endif
                        </header>

                        @if ($susCitas->isEmpty())
                            <p class="md-vacio">Sin citas este día.</p>
                        @else
                            <ul class="md-citas">
                                @foreach ($susCitas as $cita)
                                    @include('administracion.modulos._cita', ['cita' => $cita])
                                @endforeach
                            </ul>
                        @endif
                    </article>
                @endforeach

                @if ($sinModulo->isNotEmpty())
                    <article class="tn-tarjeta md-modulo">
                        <header class="md-cabeza">
                            <div class="md-cabeza__fila">
                                <h5 class="md-nombre">Sin módulo del catálogo</h5>
                                <span class="md-num">{{ $sinModulo->count() }}</span>
                            </div>
                            <p class="md-persona__nota mt-2 mb-0">Casos de excepción, turnos viejos de ventanilla o módulos que ya no existen.</p>
                        </header>
                        <ul class="md-citas">
                            @foreach ($sinModulo as $cita)
                                @include('administracion.modulos._cita', ['cita' => $cita, 'mostrarLugar' => true])
                            @endforeach
                        </ul>
                    </article>
                @endif

                <button type="button" class="md-nuevo" data-bs-toggle="modal" data-bs-target="#mdModalModulo" data-modulo="">
                    <i class="bi bi-plus-circle" aria-hidden="true"></i>
                    Nuevo módulo en {{ $sede }}
                </button>
            </div>
        </div>
    </section>

    {{-- Crear / editar módulo --}}
    <div class="modal fade" id="mdModalModulo" tabindex="-1" aria-labelledby="mdModalModuloTitulo" aria-hidden="true">
        <div class="modal-dialog modal-dialog-scrollable">
            <form class="modal-content" method="POST" id="mdFormModulo" action="{{ route('modulos.crear') }}">
                @csrf
                <input type="hidden" name="_method" value="POST" id="mdMetodo">
                <input type="hidden" name="delegacion" value="{{ $sede }}">
                <input type="hidden" name="fecha_vista" value="{{ $fecha }}">
                <input type="hidden" name="origen_vista" value="{{ $origen }}">
                <div class="modal-header">
                    <h5 class="modal-title" id="mdModalModuloTitulo">Nuevo módulo</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-8">
                            <label class="form-label" for="mdNombre">Nombre</label>
                            <input type="text" class="form-control" id="mdNombre" name="nombre" maxlength="60" required placeholder="Modulo 6">
                        </div>
                        <div class="col-4">
                            <label class="form-label" for="mdOrden">Orden</label>
                            <input type="number" class="form-control" id="mdOrden" name="orden" min="0" max="999">
                        </div>
                        <div class="col-12">
                            <span class="form-label d-block">Tipo de módulo</span>
                            <div class="md-clase">
                                <label class="form-check m-0"><input class="form-check-input" type="radio" name="clase" value="normal" id="mdClaseNormal" checked> Normal (citas y turnos)</label>
                                <label class="form-check m-0"><input class="form-check-input" type="radio" name="clase" value="excepcion" id="mdClaseExc"> <i class="bi bi-shield-heart" style="color:#7B5EA7"></i> Casos de excepción</label>
                                @if ($apoyoMigrado)
                                    <label class="form-check m-0"><input class="form-check-input" type="radio" name="clase" value="apoyo" id="mdClaseApoyo"> Módulo de apoyo</label>
                                @endif
                            </div>
                            <div class="form-text" id="mdClaseAyuda" hidden>Recibe las citas de casos de excepción de {{ $sede }}, en línea y de ventanilla. Sólo lo puede atender quien tiene el rol de Conciliación, Género e Igualdad o el distintivo de Enlace de Género e Igualdad (Usuarios).</div>
                            <div class="form-text" id="mdClaseAyudaApoyo" hidden>No se le asignan citas en línea ni internas, pero sí se le pueden reasignar las ya registradas, normales y de casos de excepción (aquí o en Turnos → Todos); un caso de excepción que se le pasa deja de serlo y queda como cita normal. Sólo recibe solicitudes (orientadores) y ratificaciones (auxiliares): como no empiezan a las mismas horas, sólo se le pasa una cita si no se encima con otra suya.</div>
                        </div>
                        @if ($apoyoMigrado)
                            <div class="col-12">
                                <span class="form-label d-block">Asignación de citas</span>
                                <div class="md-switches">
                                    <div class="form-check form-switch m-0">
                                        <input type="hidden" name="asigna_citas" value="0">
                                        <input class="form-check-input" type="checkbox" role="switch" id="mdAsigna" name="asigna_citas" value="1" checked>
                                        <label class="form-check-label" for="mdAsigna" title="Se le asignan citas nuevas: del formulario en línea y las que se generan de manera interna">Asignar en línea</label>
                                    </div>
                                    <div class="form-check form-switch m-0">
                                        <input type="hidden" name="acepta_retorno" value="0">
                                        <input class="form-check-input" type="checkbox" role="switch" id="mdRetorno" name="acepta_retorno" value="1" checked>
                                        <label class="form-check-label" for="mdRetorno" title="Se le pueden reasignar citas ya registradas (Reasignar, Turnos → Todos)">Retornar</label>
                                    </div>
                                </div>
                                <div class="form-text"><b>Asignar en línea:</b> le llegan citas nuevas, en línea e internas. <b>Retornar:</b> se le pueden reasignar citas ya registradas. Cada tipo de módulo trae los suyos.</div>
                            </div>
                        @endif
                        <div class="col-12">
                            <label class="form-label" for="mdPersona">Quién lo atiende</label>
                            <select class="form-select" id="mdPersona" name="user_id">
                                <option value="">Sin persona (no recibe citas)</option>
                                @foreach ($personal as $delegacion => $gente)
                                    <optgroup label="{{ $delegacion ?: 'Sin sede' }}">
                                        @foreach ($gente as $p)
                                            <option value="{{ $p->id }}">{{ $nombreBonito($p->name) }}</option>
                                        @endforeach
                                    </optgroup>
                                @endforeach
                            </select>
                            <select class="form-select" id="mdPersonaExc" name="user_id" disabled hidden>
                                <option value="">Sin persona (no recibe citas)</option>
                                @forelse ($personalExcepcion as $delegacion => $gente)
                                    <optgroup label="{{ $delegacion ?: 'Sin sede' }}">
                                        @foreach ($gente as $p)
                                            <option value="{{ $p->id }}">{{ $nombreBonito($p->name) }}</option>
                                        @endforeach
                                    </optgroup>
                                @empty
                                    <option value="" disabled>Nadie tiene el rol ni el distintivo todavía (Usuarios)</option>
                                @endforelse
                            </select>
                            <div class="form-text">Al cambiar a la persona, sus citas pendientes de hoy en adelante pasan a quien elijas.</div>
                        </div>
                        <div class="col-12 col-sm-6" data-solo-normal>
                            <span class="form-label d-block">Recibe</span>
                            @foreach ($tramites as $t)
                                <div class="form-check" @unless (in_array($t, $tramitesApoyo, true)) data-no-apoyo @endunless>
                                    <input class="form-check-input md-tramite" type="checkbox" name="tramites[]" value="{{ $t }}" id="mdT{{ $loop->index }}">
                                    <label class="form-check-label" for="mdT{{ $loop->index }}">{{ $t }}</label>
                                </div>
                            @endforeach
                        </div>
                        <div class="col-12 col-sm-6" data-solo-normal>
                            <span class="form-label d-block">De respaldo <i class="bi bi-info-circle text-muted" title="Sólo cuando ningún módulo que lo recibe de primera mano está libre"></i></span>
                            @foreach ($tramites as $t)
                                <div class="form-check" @unless (in_array($t, $tramitesApoyo, true)) data-no-apoyo @endunless>
                                    <input class="form-check-input md-respaldo" type="checkbox" name="respaldo[]" value="{{ $t }}" id="mdR{{ $loop->index }}">
                                    <label class="form-check-label" for="mdR{{ $loop->index }}">{{ $t }}</label>
                                </div>
                            @endforeach
                        </div>
                        <div class="col-12 col-sm-6">
                            <label class="form-label" for="mdComida">Hora de comida</label>
                            <select class="form-select" id="mdComida" name="hora_comida">
                                <option value="">Ninguna</option>
                                @foreach ($horasComida as $h)<option value="{{ $h }}">{{ $h }} – {{ date('H:i', strtotime($h) + 1800) }}</option>@endforeach
                            </select>
                        </div>
                        <div class="col-12 col-sm-6 d-flex align-items-end">
                            <div class="form-check form-switch mb-2">
                                <input type="hidden" name="activo" value="0">
                                <input class="form-check-input" type="checkbox" role="switch" id="mdActivo" name="activo" value="1" checked>
                                <label class="form-check-label" for="mdActivo">Activo</label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                    <button type="submit" class="btn tn-boton-dorado">Guardar</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Reasignar cita --}}
    @include('turnos._modal_reasignar', [
        'opciones'      => $opciones,
        'urlReasignar'  => route('modulos.reasignar', ['id' => '__ID__']),
        'camposOcultos' => ['fecha_vista' => $fecha, 'origen_vista' => $origen],
    ])

    {{-- Reasignar antes de bloquear: las citas que ya tiene en lo que se bloquea. Cada una
         necesita a quién pasar; hasta entonces no se puede confirmar el bloqueo. --}}
    @push('modals')
        <div class="modal fade" id="mdModalBloqueoReasignar" tabindex="-1" aria-labelledby="mdBloqReasigTitulo" aria-hidden="true" data-bs-backdrop="static">
            <div class="modal-dialog modal-lg modal-dialog-scrollable">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="mdBloqReasigTitulo">Reasignar citas antes de bloquear</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Cerrar"></button>
                    </div>
                    <div class="modal-body">
                        <p class="mb-3" id="mdBloqReasigResumen"></p>
                        <div id="mdBloqReasigCitas"></div>
                        <p class="small mb-0" id="mdBloqReasigNota" style="color: var(--tn-suave, #5E6E6F);"></p>
                    </div>
                    <div class="modal-footer">
                        <span class="small me-auto" id="mdBloqReasigFaltan" style="color: #B4530F;"></span>
                        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancelar</button>
                        <button type="button" class="btn tn-boton-dorado" id="mdBloqReasigConfirmar" disabled>Reasignar y bloquear</button>
                    </div>
                </div>
            </div>
        </div>
    @endpush
@endsection

@section('scripts')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script>
        // Confirmaciones con SweetAlert (nunca el confirm del navegador): cualquier
        // <form data-confirmar="Título" data-confirmar-texto data-confirmar-boton data-confirmar-cargando>.
        // Va en captura: se detiene el envío antes que los demás scripts (loaders) y,
        // si se acepta, se vuelve a enviar con requestSubmit para que ellos sí corran.
        document.addEventListener('submit', function (e) {
            var form = e.target;
            if (!form.matches || !form.matches('[data-confirmar]') || form.dataset.confirmado) { return; }
            e.preventDefault();
            e.stopPropagation();
            var submitter = e.submitter || null;
            var seguir = function () {
                form.dataset.confirmado = '1';
                var boton = submitter || form.querySelector('button[type=submit]');
                if (form.dataset.confirmarCargando && boton && !form.closest('.md-bloqueos')) {
                    form.requestSubmit(boton);
                    boton.disabled = true;
                    boton.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> ' + form.dataset.confirmarCargando;
                    return;
                }
                form.requestSubmit(boton);
            };
            if (typeof Swal === 'undefined') {
                if (window.confirm(form.dataset.confirmar + (form.dataset.confirmarTexto ? '\n' + form.dataset.confirmarTexto : ''))) { seguir(); }
                return;
            }
            Swal.fire({
                icon: 'question',
                title: form.dataset.confirmar,
                text: form.dataset.confirmarTexto || '',
                showCancelButton: true,
                confirmButtonText: form.dataset.confirmarBoton || 'Sí, continuar',
                cancelButtonText: 'Cancelar',
                reverseButtons: true,
                focusCancel: true,
                confirmButtonColor: '#496163'
            }).then(function (r) { if (r.isConfirmed) { seguir(); } });
        }, true);
    </script>
    <script>
        (function () {
            // Elegir otro día recarga.
            var dia = document.querySelector('#mdDia input[name="fecha"]');
            if (dia) dia.addEventListener('change', function () { this.form.submit(); });

            // --- Módulo: el mismo formulario crea y edita.
            var modalModulo = document.getElementById('mdModalModulo');
            var form = document.getElementById('mdFormModulo');
            var urlCrear = form.getAttribute('action');

            // Normal, casos de excepción o de apoyo: cambia qué se pide, a quién se puede
            // elegir y los switches "Asignar en línea" / "Retornar" que trae cada tipo.
            var SWITCHES = @json($switchesPorClase);
            var swAsigna = document.getElementById('mdAsigna'), swRetorno = document.getElementById('mdRetorno');
            // El de apoyo lo atienden orientadores y auxiliares: la misma lista que el normal.
            var selects = { normal: 'mdPersona', excepcion: 'mdPersonaExc', apoyo: 'mdPersona' };
            function ponerClase(clase) {
                var esExc = clase === 'excepcion';
                ['mdPersona', 'mdPersonaExc'].forEach(function (id) {
                    var s = document.getElementById(id);
                    s.hidden = s.disabled = id !== selects[clase];
                });
                document.getElementById('mdClaseAyuda').hidden = !esExc;
                document.getElementById('mdClaseAyudaApoyo').hidden = clase !== 'apoyo';
                form.querySelectorAll('[data-solo-normal]').forEach(function (d) { d.hidden = esExc; });
                form.querySelectorAll('.md-tramite').forEach(function (c) { c.disabled = esExc; });
                // Módulo de apoyo: sólo Solicitud y Ratificación.
                form.querySelectorAll('[data-no-apoyo]').forEach(function (d) {
                    var c = d.querySelector('input');
                    d.hidden = clase === 'apoyo';
                    if (clase === 'apoyo') { c.checked = false; }
                    c.disabled = clase === 'apoyo' || (esExc && c.classList.contains('md-tramite'));
                });
                // Un módulo de apoyo no recibe citas nuevas: ese switch no se puede prender.
                if (swAsigna) { swAsigna.disabled = clase === 'apoyo'; }
            }
            // Al elegir el tipo se ponen sus switches; al editar, los que tiene guardados.
            function ponerSwitches(clase, asigna, retorno) {
                if (!swAsigna) { return; }
                var def = SWITCHES[clase] || SWITCHES.normal;
                swAsigna.checked = clase === 'apoyo' ? false : (asigna === undefined ? def.asigna_citas : !!asigna);
                swRetorno.checked = retorno === undefined ? def.acepta_retorno : !!retorno;
            }
            form.querySelectorAll('input[name="clase"]').forEach(function (r) {
                r.addEventListener('change', function () {
                    if (!r.checked) { return; }
                    ponerClase(r.value);
                    ponerSwitches(r.value);
                });
            });

            modalModulo.addEventListener('show.bs.modal', function (e) {
                var crudo = e.relatedTarget ? e.relatedTarget.getAttribute('data-modulo') : '';
                var m = crudo ? JSON.parse(crudo) : null;

                form.reset();
                document.getElementById('mdModalModuloTitulo').textContent = m ? 'Editar ' + m.nombre : 'Nuevo módulo';
                form.setAttribute('action', m ? m.accion : urlCrear);
                document.getElementById('mdMetodo').value = m ? 'PUT' : 'POST';
                document.getElementById('mdNombre').value = m ? m.nombre : '';
                document.getElementById('mdOrden').value = m ? m.orden : '';
                var clase = m ? m.clase : 'normal';
                var radio = form.querySelector('input[name="clase"][value="' + clase + '"]');
                if (!radio) { clase = 'normal'; radio = document.getElementById('mdClaseNormal'); }
                radio.checked = true;
                ponerClase(clase);
                ponerSwitches(clase, m ? m.asigna_citas : undefined, m ? m.acepta_retorno : undefined);
                document.getElementById(selects[clase]).value = m && m.user_id ? String(m.user_id) : '';
                document.getElementById('mdComida').value = m ? m.hora_comida : '';
                document.getElementById('mdActivo').checked = m ? !!m.activo : true;
                form.querySelectorAll('.md-tramite').forEach(function (c) { c.checked = !!(m && m.tramites.indexOf(c.value) !== -1); });
                form.querySelectorAll('.md-respaldo').forEach(function (c) { c.checked = !!(m && m.respaldo.indexOf(c.value) !== -1); });
            });

            // --- Switch "Recibe citas" y qué se pausa: se guarda al momento, sin recargar.
            var avisoPausa = document.getElementById('mdAvisoPausa');
            function pintarAviso(canal, lista) {
                if (!avisoPausa) return;
                var linea = avisoPausa.querySelector('[data-canal="' + canal + '"]');
                linea.hidden = !lista.length;
                linea.querySelector('[data-lista]').textContent = lista.join(', ');
                avisoPausa.hidden = Array.prototype.every.call(avisoPausa.querySelectorAll('[data-canal]'), function (d) { return d.hidden; });
            }
            document.querySelectorAll('.js-pausa').forEach(function (f) {
                var sw = f.querySelector('[data-switch]');
                var nota = f.querySelector('.md-linea__nota');
                var modo = f.querySelector('.md-linea__modo');
                var radios = f.querySelectorAll('.md-linea__modo input[type="radio"]');
                var actual = sw.checked ? 'ninguna' : ((f.querySelector('.md-linea__modo input:checked') || {}).value || 'linea');
                function pintar(p) {
                    sw.checked = p === 'ninguna';
                    modo.hidden = p === 'ninguna';
                    f.classList.toggle('is-pausa', p !== 'ninguna');
                    f.classList.toggle('is-pausa-todo', p === 'todas');
                    radios.forEach(function (r) { if (p !== 'ninguna') r.checked = r.value === p; });
                }
                function guardar(pausa) {
                    sw.disabled = true;
                    radios.forEach(function (r) { r.disabled = true; });
                    f.classList.add('is-guardando');
                    f.classList.remove('is-error');
                    fetch(f.getAttribute('action'), {
                        method: 'PUT',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': f.querySelector('input[name="_token"]').value
                        },
                        body: JSON.stringify({ pausa: pausa })
                    })
                        .then(function (r) {
                            return r.json().catch(function () { return {}; }).then(function (j) {
                                if (!r.ok) throw new Error(j.message || 'No se pudo guardar; intenta de nuevo.');
                                return j;
                            });
                        })
                        .then(function (j) {
                            actual = j.pausa;
                            pintar(actual);
                            nota.textContent = j.nota;
                            // La pausa total también bloquea reasignaciones: se avisa al switch de abajo.
                            var hermano = f.parentNode.querySelector('.js-reasig');
                            if (hermano && j.notaReasignacion) {
                                hermano.dispatchEvent(new CustomEvent('pausa', { detail: { todas: j.pausa === 'todas', nota: j.notaReasignacion } }));
                            }
                            pintarAviso('linea', j.sinEnLinea || []);
                            pintarAviso('ventanilla', j.sinVentanilla || []);
                        })
                        .catch(function (e) {
                            pintar(actual);
                            f.classList.add('is-error');
                            nota.textContent = e.message;
                        })
                        .finally(function () {
                            sw.disabled = false;
                            radios.forEach(function (r) { r.disabled = false; });
                            f.classList.remove('is-guardando');
                        });
                }
                // Al apagar se pausa lo que esté marcado abajo (de inicio, sólo en línea).
                sw.addEventListener('change', function () {
                    var marcado = f.querySelector('.md-linea__modo input:checked');
                    guardar(sw.checked ? 'ninguna' : (marcado ? marcado.value : 'linea'));
                });
                radios.forEach(function (r) {
                    r.addEventListener('change', function () { if (r.checked && !sw.checked) guardar(r.value); });
                });
            });

            // --- Switch "Acepta reasignaciones" (aparte de la pausa): desde ahora o una fecha.
            // Volver a aceptar se guarda al momento; bloquear, con el botón.
            document.querySelectorAll('.js-reasig').forEach(function (f) {
                var sw = f.querySelector('[data-switch]');
                var nota = f.querySelector('.md-linea__nota');
                var panel = f.querySelector('[data-cuando]');
                var cuandos = f.querySelectorAll('input[name^="cuando"]');
                var fecha = f.querySelector('[data-fecha]');
                var acciones = f.querySelector('[data-acciones]');
                var aplicar = f.querySelector('[data-aplicar]');
                var actual = { bloqueo: f.dataset.bloqueo || '', desde: f.dataset.desde || '' };
                var porFecha = function () { var r = Array.prototype.find.call(cuandos, function (x) { return x.checked; }); return !!r && r.value === 'fecha'; };

                function pintar(e) {
                    var activo = !!e.bloqueo;
                    sw.checked = !activo;
                    panel.hidden = !activo;
                    if (!f.classList.contains('is-heredado')) {
                        f.classList.toggle('is-pausa', e.bloqueo === 'vigente');
                        f.classList.toggle('is-programada', e.bloqueo === 'programado');
                    }
                    cuandos.forEach(function (r) { r.checked = r.value === (e.bloqueo === 'programado' ? 'fecha' : 'ahora'); });
                    fecha.value = e.bloqueo === 'programado' ? e.desde : '';
                    fecha.hidden = !porFecha();
                    acciones.hidden = true;
                }
                function revisar() {
                    fecha.hidden = !porFecha();
                    var desde = porFecha() ? fecha.value : '';
                    var mismo = actual.bloqueo && ((actual.bloqueo === 'programado') === porFecha()) && (!porFecha() || desde === actual.desde);
                    acciones.hidden = !!mismo;
                    aplicar.textContent = actual.bloqueo ? 'Guardar cambios' : 'Bloquear reasignaciones';
                }
                function bloquear(si) {
                    f.querySelectorAll('input:not([type="hidden"]), button').forEach(function (x) { x.disabled = si; });
                    f.classList.toggle('is-guardando', si);
                }
                function guardar(datos) {
                    bloquear(true);
                    f.classList.remove('is-error');
                    fetch(f.getAttribute('action'), {
                        method: 'PUT',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': f.querySelector('input[name="_token"]').value
                        },
                        body: JSON.stringify(datos)
                    })
                        .then(function (r) {
                            return r.json().catch(function () { return {}; }).then(function (j) {
                                if (!r.ok) throw new Error(j.message || 'No se pudo guardar; intenta de nuevo.');
                                return j;
                            });
                        })
                        .then(function (j) {
                            actual = { bloqueo: j.bloqueo || '', desde: j.desde || '' };
                            pintar(actual);
                            nota.textContent = j.nota;
                        })
                        .catch(function (e) {
                            pintar(actual);
                            f.classList.add('is-error');
                            nota.textContent = e.message;
                        })
                        .finally(function () { bloquear(false); });
                }

                sw.addEventListener('change', function () {
                    if (sw.checked) {
                        if (actual.bloqueo) { guardar({ bloquear: false }); } else { pintar(actual); }
                        return;
                    }
                    panel.hidden = false;
                    revisar();
                });
                cuandos.forEach(function (r) { r.addEventListener('change', function () { if (!sw.checked) revisar(); }); });
                fecha.addEventListener('change', function () { if (!sw.checked) revisar(); });
                aplicar.addEventListener('click', function () {
                    if (porFecha() && !fecha.value) {
                        f.classList.add('is-error');
                        nota.textContent = 'Elige en el calendario la fecha desde la que ya no se le reasignan citas.';
                        fecha.focus();
                        return;
                    }
                    guardar({ bloquear: true, desde: porFecha() ? fecha.value : null });
                });
                f.querySelector('[data-cancelar]').addEventListener('click', function () { f.classList.remove('is-error'); pintar(actual); });
                f.addEventListener('pausa', function (e) {
                    f.classList.toggle('is-heredado', e.detail.todas);
                    if (e.detail.todas) { f.classList.remove('is-pausa', 'is-programada'); }
                    pintar(actual);
                    nota.textContent = e.detail.nota;
                });
            });

            // --- Switch "Puede turnar" (módulos de casos de excepción): se guarda al momento.
            document.querySelectorAll('.js-turnar').forEach(function (f) {
                var sw = f.querySelector('[data-switch]');
                var nota = f.querySelector('.md-linea__nota');
                sw.addEventListener('change', function () {
                    var turnar = sw.checked;
                    sw.disabled = true;
                    f.classList.remove('is-error');
                    fetch(f.getAttribute('action'), {
                        method: 'PUT',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-Requested-With': 'XMLHttpRequest',
                            'X-CSRF-TOKEN': f.querySelector('input[name="_token"]').value
                        },
                        body: JSON.stringify({ turnar: turnar })
                    })
                        .then(function (r) {
                            return r.json().catch(function () { return {}; }).then(function (j) {
                                if (!r.ok) throw new Error(j.message || 'No se pudo guardar; intenta de nuevo.');
                                return j;
                            });
                        })
                        .then(function (j) {
                            sw.checked = !!j.turnar;
                            f.classList.toggle('is-programada', !j.turnar);
                            nota.textContent = j.nota;
                        })
                        .catch(function (e) {
                            sw.checked = !turnar;
                            f.classList.add('is-error');
                            nota.textContent = e.message;
                        })
                        .finally(function () { sw.disabled = false; });
                });
            });
        })();
    </script>
    <script>
        // "Días bloqueados" de cada tarjeta: abre el formulario y "Hasta" no puede ser antes de "Desde".
        document.addEventListener('click', function (e) {
            var abrir = e.target.closest('[data-bloq-abrir]');
            var cancelar = e.target.closest('[data-bloq-cancelar]');
            var caja = (abrir || cancelar) && (abrir || cancelar).closest('.md-bloqueos');
            if (!caja) { return; }
            var form = caja.querySelector('[data-bloq-form]');
            form.hidden = !!cancelar;
            if (abrir) {
                var d = form.querySelector('[data-bloq-campos]:not([disabled]) input[type=date]');
                try { d.focus(); d.showPicker && d.showPicker(); } catch (err) {}
            }
        });
        document.addEventListener('change', function (e) {
            if (!e.target.matches('[data-bloq-desde]')) { return; }
            var hasta = e.target.closest('form').querySelector('[data-bloq-hasta]');
            hasta.min = e.target.value || hasta.min;
            if (hasta.value && hasta.value < e.target.value) { hasta.value = e.target.value; }
        });

        // Modo "Día completo" / "Por horas": sólo se envían (y se validan) los campos del modo elegido.
        document.addEventListener('change', function (e) {
            if (!e.target.matches('[data-bloq-modo]')) { return; }
            var form = e.target.closest('form');
            form.querySelectorAll('[data-bloq-campos]').forEach(function (f) {
                f.disabled = f.getAttribute('data-bloq-campos') !== e.target.value;
            });
        });

        // Por horas, hoy: los horarios que ya empezaron no se ofrecen.
        function horasPasadas(form) {
            var fecha = form.querySelector('[data-bloq-fecha]');
            if (!fecha) { return; }
            var ahora = new Date();
            var hhmm = ('0' + ahora.getHours()).slice(-2) + ':' + ('0' + ahora.getMinutes()).slice(-2);
            var esHoy = fecha.value && fecha.value === fecha.getAttribute('data-hoy');
            form.querySelectorAll('[data-bloq-horas] input[type=checkbox]').forEach(function (c) {
                c.disabled = esHoy && c.getAttribute('data-inicio') < hhmm;
                if (c.disabled) { c.checked = false; }
            });
        }
        document.addEventListener('change', function (e) {
            if (e.target.matches('[data-bloq-fecha]')) { horasPasadas(e.target.closest('form')); }
        });
        // "Todas": marca (o desmarca, si ya estaban todas) los horarios del grupo.
        document.addEventListener('click', function (e) {
            var b = e.target.closest('[data-bloq-todas]');
            if (!b) { return; }
            var lista = b.closest('.md-horas__grupo').nextElementSibling;
            var casillas = Array.prototype.filter.call(lista.querySelectorAll('input[type=checkbox]'), function (c) { return !c.disabled; });
            var todas = casillas.every(function (c) { return c.checked; });
            casillas.forEach(function (c) { c.checked = !todas; });
        });

        // Bloquear: primero se pregunta al servidor si ya tiene citas en lo que se bloquea.
        // Si no tiene, se guarda. Si tiene, se avisa (Aceptar / Cancelar) y, al aceptar,
        // hay que elegir a quién pasar cada una; sin eso no se guarda el bloqueo.
        (function () {
            var TEXTOS = {
                actual: 'Aquí está ahora',
                libre: 'Libre a esa hora',
                ocupado: 'Ocupado: ',
                comida: 'Hora de comida',
                inactivo: 'Módulo inactivo',
                pausa: 'En pausa: no recibe citas nuevas',
                sin_reasignar: 'No acepta reasignaciones para esa fecha',
                sin_retorno: 'No acepta citas reasignadas («Retornar» apagado)',
                bloqueado: 'Tiene bloqueado ese día u horario en su calendario',
                sin_persona: 'Sin persona asignada',
                misma_persona: 'Es la misma persona a la que se le bloquea'
            };
            var modalEl = document.getElementById('mdModalBloqueoReasignar');
            var confirmar = document.getElementById('mdBloqReasigConfirmar');
            var formActual = null;

            function el(tag, clase, texto) {
                var n = document.createElement(tag);
                if (clase) { n.className = clase; }
                if (texto !== undefined && texto !== null) { n.textContent = texto; }
                return n;
            }
            function boton(form) { return form.querySelector('[data-bloq-enviar]'); }
            function ocupado(form, si, texto) {
                var b = boton(form);
                b.disabled = si;
                b.innerHTML = si ? '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> ' + texto : 'Bloquear';
            }
            function avisar(titulo, texto) {
                if (typeof Swal === 'undefined') { window.alert(titulo + (texto ? '\n' + texto : '')); return; }
                Swal.fire({ icon: 'error', title: titulo, text: texto || '', confirmButtonColor: '#496163' });
            }
            function guardar(form) {
                form.dataset.verificado = '1';
                ocupado(form, false);
                form.requestSubmit(boton(form));
            }
            function lineaCita(c) {
                return c.folio + ' · ' + c.fecha + ' ' + c.hora + ' · ' + c.tipo + ' · ' + (c.solicitante || 'Sin nombre');
            }

            document.addEventListener('submit', function (e) {
                var form = e.target;
                if (!form.matches || !form.matches('[data-bloq-form]') || form.dataset.verificado === '1') { return; }
                e.preventDefault();
                e.stopPropagation();

                if (!form.reportValidity()) { return; }
                var porHoras = form.querySelector('[data-bloq-modo]:checked');
                if (porHoras && porHoras.value === 'horas' && !form.querySelector('[data-bloq-horas] input:checked')) {
                    avisar('Elige al menos un horario', 'Marca los horarios en que no va a estar.');
                    return;
                }
                form.querySelectorAll('input[name^="reasignar["]').forEach(function (i) { i.remove(); });

                ocupado(form, true, 'Revisando…');
                fetch(form.getAttribute('data-verificar'), {
                    method: 'POST',
                    body: new FormData(form),
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin'
                })
                    .then(function (r) { return r.json().catch(function () { return {}; }).then(function (j) { return { ok: r.ok, j: j }; }); })
                    .then(function (res) {
                        if (!res.ok) {
                            var errores = res.j.errors ? Object.values(res.j.errors).map(function (v) { return v[0]; }).join(' ') : '';
                            ocupado(form, false);
                            avisar('No se puede bloquear', errores || res.j.message || 'Recarga la página e intenta de nuevo.');
                            return;
                        }
                        if (!res.j.conflictos || !res.j.conflictos.length) { guardar(form); return; }
                        advertir(form, res.j);
                    })
                    .catch(function () {
                        ocupado(form, false);
                        avisar('No se pudo revisar', 'Revisa tu conexión e intenta de nuevo.');
                    });
            }, true);

            // Primero el aviso: qué citas ya tiene y que, para seguir, hay que reasignarlas.
            function advertir(form, datos) {
                var n = datos.conflictos.length;
                var cuerpo = el('div', 'text-start');
                cuerpo.appendChild(el('p', null, form.getAttribute('data-persona') + ' ya tiene ' + (n === 1 ? 'una cita' : n + ' citas')
                    + ' en lo que quieres bloquear (' + datos.texto + '):'));
                var ul = el('ul', 'small');
                datos.conflictos.forEach(function (c) { ul.appendChild(el('li', null, lineaCita(c))); });
                cuerpo.appendChild(ul);
                cuerpo.appendChild(el('p', 'mb-0', 'Si deseas continuar, ' + (n === 1 ? 'esa cita se debe' : 'esas citas se deben')
                    + ' reasignar a alguien más. Al aceptar eliges a quién; el bloqueo se guarda sólo cuando todas tengan a quién pasar.'));

                var seguir = function () { abrirReasignar(form, datos); };
                var cancelar = function () { ocupado(form, false); };
                if (typeof Swal === 'undefined') {
                    if (window.confirm(cuerpo.textContent)) { seguir(); } else { cancelar(); }
                    return;
                }
                Swal.fire({
                    icon: 'warning',
                    title: n === 1 ? 'Ya tiene una cita ahí' : 'Ya tiene ' + n + ' citas ahí',
                    html: cuerpo,
                    showCancelButton: true,
                    confirmButtonText: 'Aceptar',
                    cancelButtonText: 'Cancelar',
                    reverseButtons: true,
                    focusCancel: true,
                    confirmButtonColor: '#496163'
                }).then(function (r) { if (r.isConfirmed) { seguir(); } else { cancelar(); } });
            }

            // Luego, a quién pasar cada cita (las mismas opciones de "Reasignar módulo").
            function abrirReasignar(form, datos) {
                formActual = form;
                var caja = document.getElementById('mdBloqReasigCitas');
                caja.textContent = '';
                document.getElementById('mdBloqReasigResumen').textContent = 'Elige a quién pasar cada cita. Después se bloquea '
                    + datos.texto + ' a ' + form.getAttribute('data-persona') + '.';
                document.getElementById('mdBloqReasigNota').textContent = datos.conflictos.some(function (c) { return c.linea; })
                    ? 'A las citas en línea se les reenvía el acuse actualizado a su correo.' : '';

                datos.conflictos.forEach(function (c) {
                    var bloque = el('div', 'md-breasig__cita');
                    bloque.setAttribute('data-cita', c.id);
                    bloque.setAttribute('data-cuando', c.fecha + ' ' + c.hora);
                    var cab = el('div', 'md-breasig__cab', c.folio + ' · ' + (c.solicitante || 'Sin nombre') + ' ');
                    cab.appendChild(el('small', null, c.tipo + ' · ' + c.fecha + ' a las ' + c.hora));
                    bloque.appendChild(cab);

                    var hayLibre = false;
                    (datos.opciones[c.id] || []).forEach(function (op) {
                        if (op.estado === 'actual') { return; }
                        var elegible = op.estado === 'libre';
                        hayLibre = hayLibre || elegible;
                        var etiqueta = el('label', 'md-opcion' + (elegible ? '' : ' is-bloqueada'));
                        var radio = el('input', 'form-check-input');
                        radio.type = 'radio';
                        radio.name = 'br_' + c.id;
                        radio.value = op.id;
                        radio.disabled = !elegible;
                        radio.setAttribute('data-libre', elegible ? '1' : '0');
                        var cuerpo = el('span');
                        cuerpo.appendChild(el('span', 'md-opcion__titulo d-block', op.nombre + (op.persona ? ' · ' + op.persona : '')));
                        cuerpo.appendChild(el('span', 'md-opcion__nota ' + (elegible ? 'md-opcion__nota--ok' : 'md-opcion__nota--mal'), (TEXTOS[op.estado] || op.estado) + (op.choque || '')));
                        if (elegible && op.quitaExcepcion) {
                            cuerpo.appendChild(el('span', 'md-opcion__nota md-opcion__nota--mal', 'Módulo de apoyo: deja de ser caso de excepción y queda como cita normal.'));
                        }
                        if (elegible && !op.recibe) {
                            cuerpo.appendChild(el('span', 'md-opcion__nota md-opcion__nota--mal', 'Normalmente no recibe ' + c.tipo + '.'));
                        }
                        etiqueta.appendChild(radio);
                        etiqueta.appendChild(cuerpo);
                        bloque.appendChild(etiqueta);
                    });
                    if (!hayLibre) {
                        bloque.appendChild(el('p', 'md-breasig__nadie', 'Nadie más está libre a esa hora: mientras tenga esta cita no se puede bloquear este horario.'));
                    }
                    caja.appendChild(bloque);
                });

                revisar();
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            }

            // Una persona no puede recibir dos citas a la misma hora: lo que eligió una cita
            // se apaga en las otras de ese mismo horario. Confirmar, sólo con todas elegidas.
            function revisar() {
                var bloques = Array.prototype.slice.call(document.querySelectorAll('#mdBloqReasigCitas [data-cita]'));
                var tomados = {};
                bloques.forEach(function (b) {
                    var sel = b.querySelector('input:checked');
                    if (sel) { (tomados[b.getAttribute('data-cuando')] = tomados[b.getAttribute('data-cuando')] || []).push({ cita: b.getAttribute('data-cita'), modulo: sel.value }); }
                });
                var faltan = 0;
                bloques.forEach(function (b) {
                    var cuando = b.getAttribute('data-cuando');
                    b.querySelectorAll('input[type=radio]').forEach(function (r) {
                        var deOtra = (tomados[cuando] || []).some(function (t) { return t.modulo === r.value && t.cita !== b.getAttribute('data-cita'); });
                        r.disabled = r.getAttribute('data-libre') !== '1' || deOtra;
                        if (r.disabled) { r.checked = false; }
                    });
                    var lista = !!b.querySelector('input:checked');
                    b.classList.toggle('is-lista', lista);
                    if (!lista) { faltan++; }
                });
                confirmar.disabled = faltan > 0;
                document.getElementById('mdBloqReasigFaltan').textContent = faltan
                    ? (faltan === 1 ? 'Falta elegir a quién pasar 1 cita.' : 'Falta elegir a quién pasar ' + faltan + ' citas.') : '';
            }
            modalEl.addEventListener('change', function (e) { if (e.target.matches('input[type=radio]')) { revisar(); } });

            confirmar.addEventListener('click', function () {
                if (!formActual || confirmar.disabled) { return; }
                var form = formActual;
                document.querySelectorAll('#mdBloqReasigCitas [data-cita]').forEach(function (b) {
                    var sel = b.querySelector('input:checked');
                    var oculto = el('input');
                    oculto.type = 'hidden';
                    oculto.name = 'reasignar[' + b.getAttribute('data-cita') + ']';
                    oculto.value = sel.value;
                    form.appendChild(oculto);
                });
                formActual = null;
                confirmar.disabled = true;
                bootstrap.Modal.getOrCreateInstance(modalEl).hide();
                guardar(form);
            });
            // Cerrar sin confirmar: no se guarda nada.
            modalEl.addEventListener('hidden.bs.modal', function () {
                if (formActual) { ocupado(formActual, false); formActual = null; }
            });
        })();

        document.addEventListener('submit', function (e) {
            var form = e.target;
            // Bloquear / quitar: un solo envío. El botón queda con loader hasta que recarga la página.
            if (!form.closest('.md-bloqueos')) { return; }
            if (form.dataset.enviando) { e.preventDefault(); return; }
            form.dataset.enviando = '1';
            var boton = form.querySelector('[data-bloq-enviar], [data-bloq-todos], button[type=submit]');
            if (boton) {
                boton.disabled = true;
                boton.setAttribute('aria-busy', 'true');
                if (boton.hasAttribute('data-bloq-enviar')) {
                    boton.innerHTML = '<span class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span> Bloqueando…';
                } else if (boton.hasAttribute('data-bloq-todos')) {
                    boton.textContent = 'Quitando…';
                } else {
                    boton.innerHTML = '<span class="spinner-border md-bloq__spin" role="status" aria-hidden="true"></span>';
                }
            }
            var cancelar = form.querySelector('[data-bloq-cancelar]');
            if (cancelar) { cancelar.disabled = true; }
        });
    </script>
@endsection
