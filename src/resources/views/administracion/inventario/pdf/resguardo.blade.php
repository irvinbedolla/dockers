{{--
    Tarjeta de resguardo interno de un dispositivo (dompdf, carta horizontal).
    Réplica del formato en papel de la Delegación Administrativa. Número de
    resguardo, Nº de inventario interno y precio se dejan en blanco para
    llenarse a mano. Ver InventarioController::resguardo.
--}}
@php
    use App\Models\InventarioDispositivo;
    $articulo = trim($d->descripcion.' '.$d->marca);
    $caracteristicas = $d->caracteristicas ?: trim($d->descripcion.' '.$d->marca.' '.$d->modelo);
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Resguardo · {{ $d->nombreCorto() }}</title>
    <style>
        @page { margin: 14mm 14mm 12mm; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 10pt; color: #000; margin: 0; }

        .encabezado { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
        .encabezado td { vertical-align: middle; padding: 0; }
        .encabezado img { height: 52px; }
        .delegacion { text-align: right; font-size: 17pt; font-weight: bold; font-style: italic; }

        table.tarjeta { width: 100%; border-collapse: collapse; table-layout: fixed; }
        .tarjeta td { border: 1px solid #000; text-align: center; vertical-align: middle; padding: 2px 6px; }
        .tarjeta .gris { background: #C9C9C9; font-weight: bold; font-size: 8.5pt; height: 13px; }
        .tarjeta .titulo { background: #C9C9C9; font-weight: bold; font-size: 13pt; height: 30px; }
        .tarjeta .valor { font-size: 10.5pt; height: 20px; }
        .tarjeta .alto { height: 50px; vertical-align: bottom; padding-bottom: 4px; }
        .tarjeta .firma { height: 72px; }
        .tarjeta tr.medidas td { border: 0; padding: 0; height: 0; }

        .leyenda { border: 1px solid #000; border-top: 0; padding: 4px 6px; font-size: 7.3pt; line-height: 1.3; text-align: justify; }
        .leyenda p { margin: 0; }
    </style>
</head>
<body>
    <table class="encabezado">
        <tr>
            <td style="width: 45%;">@if ($logo)<img src="{{ $logo }}" alt="Centro de Conciliación Laboral de Michoacán">@endif</td>
            <td class="delegacion">DELEGACIÓN ADMINISTRATIVA</td>
        </tr>
    </table>

    <table class="tarjeta">
        {{-- dompdf toma los anchos del primer renglón: éste fija las cinco columnas y no se ve. --}}
        <tr class="medidas"><td style="width: 25%"></td><td style="width: 25%"></td><td style="width: 15%"></td><td style="width: 20%"></td><td style="width: 15%"></td></tr>
        <tr>
            <td class="titulo" colspan="4" rowspan="2">TARJETA DE RESGUARDO INTERNO</td>
            <td class="gris">FECHA</td>
        </tr>
        <tr><td class="valor">{{ $fecha }}</td></tr>

        <tr>
            <td class="gris" colspan="3">ARTÍCULO</td>
            <td class="gris" colspan="2">NÚMERO RESGUARDO</td>
        </tr>
        <tr>
            <td class="valor alto" colspan="3">{{ $articulo }}</td>
            <td class="valor alto" colspan="2"></td>
        </tr>

        <tr>
            <td class="gris" colspan="3">CARACTERÍSTICAS</td>
            <td class="gris" colspan="2">Nº INVENTARIO INTERNO</td>
        </tr>
        <tr>
            <td class="valor alto" colspan="3">{{ $caracteristicas }}</td>
            <td class="valor alto" colspan="2"></td>
        </tr>

        <tr>
            <td class="gris">MARCA</td>
            <td class="gris">MODELO</td>
            <td class="gris" colspan="2">Nº SERIE</td>
            <td class="gris">PRECIO</td>
        </tr>
        <tr>
            <td class="valor">{{ $d->marca }}</td>
            <td class="valor">{{ $d->modelo }}</td>
            <td class="valor" colspan="2">{{ $d->numero_serie ?: 'SN' }}</td>
            <td class="valor"></td>
        </tr>

        <tr>
            <td class="gris" colspan="4">LUGAR DE UBICACIÓN</td>
            <td class="gris">ESTADO</td>
        </tr>
        <tr>
            <td class="valor" colspan="4">{{ $d->ubicacion }}</td>
            <td class="valor">{{ mb_strtoupper(InventarioDispositivo::ESTADOS[$d->estado_uso] ?? $d->estado_uso) }}</td>
        </tr>
    </table>

    {{-- Resguardante, titular y Vo. Bo.: tres columnas iguales. --}}
    <table class="tarjeta">
        <tr>
            <td class="gris" style="border-top: 0;">DATOS DEL RESGUARDANTE</td>
            <td class="gris" style="border-top: 0;">DATOS DEL TITULAR</td>
            <td class="gris" style="border-top: 0;">Vo. Bo.</td>
        </tr>
        <tr><td class="gris">NOMBRE</td><td class="gris">NOMBRE</td><td class="gris">NOMBRE</td></tr>
        <tr>
            <td class="valor">{{ $d->resguardante_nombre }}</td>
            <td class="valor">{{ $d->titular_nombre }}</td>
            <td class="valor">{{ $d->vobo_nombre }}</td>
        </tr>
        <tr><td class="gris">CARGO</td><td class="gris">CARGO</td><td class="gris">CARGO</td></tr>
        <tr>
            <td class="valor" style="height: 30px;">{{ $d->resguardante_puesto }}</td>
            <td class="valor" style="height: 30px;">{{ $d->titular_puesto }}</td>
            <td class="valor" style="height: 30px;">{{ $d->vobo_puesto }}</td>
        </tr>
        <tr><td class="gris">FIRMA</td><td class="gris">FIRMA</td><td class="gris">FIRMA</td></tr>
        <tr><td class="firma"></td><td class="firma"></td><td class="firma"></td></tr>
    </table>

    <div class="leyenda">
        <p>El bien reflejado en el presente resguardo, se encuentra bajo la responsabilidad del resguardante quien lo firma, quien deberá utilizarlo para asuntos oficiales y en caso de que este sea asignado a otro resguardante deberá notificarlo por escrito al Departamento de Recursos Financieros y Recursos Materiales para el cambio respectivo, en caso de pérdida o robo deberá sujetarse a lo dispuesto en el manual de procedimientos de la Secretaría de Finanzas y Administración apartado I) Dirección de Patrimonio Estatal.</p>
        <p><strong>Nombre del Procedimiento: baja de bienes muebles, Código del Procedimiento: p-sfa-dpe-03, Unidad Responsable: Departamento de Mobiliario y Equipo</strong></p>
        <p>En el caso de bienes que hayan sido robados o extraviados, la baja procederá cuando la coordinación de Contraloría emita su opinión en relación a los hechos, con base en esta opinión se desprenderá la responsabilidad por parte del servidor público, si se determina responsabilidad deberá reponer el bien si no se determina responsabilidad se procederá a la baja, cabe señalar que el resguardante final que esté registrado en el Departamento de Recursos Financieros y Recursos Materiales es el responsable directo de los bienes.</p>
    </div>
</body>
</html>
