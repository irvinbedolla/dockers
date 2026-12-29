{{--
    Escrito de solicitud de ratificación múltiple (formato institucional
    "FORMATO SOLICITUD MÚLTIPLE"), llenado con lo que la empresa capturó en
    /ratificacion-multiple. Lo arma App\Support\SolicitudRatificacionMultiple.
--}}
<!DOCTYPE html>
<html lang="es">
<head>
    <meta http-equiv="Content-Type" content="text/html; charset=utf-8"/>
    <title>Solicitud de ratificación de convenios</title>
    <style>
        @page { size: letter portrait; margin: 2.7cm 2.4cm 2.4cm 2.9cm; }
        body { font-family: Helvetica, Arial, sans-serif; font-size: 10pt; color: #111; line-height: 1.35; }
        .fondo { position: fixed; top: -2.7cm; left: -2.9cm; width: 21.59cm; height: 27.94cm; z-index: -1; }
        .datos { width: 58%; margin: 18px 0 0 42%; border-collapse: separate; border-spacing: 0 3px; font-size: 7.5pt; font-weight: bold; }
        .datos td { background: #E7E9EA; padding: 5px 8px; }
        h1 { font-size: 11pt; margin: 20px 0 0; }
        .presente { font-weight: bold; margin: 0 0 14px; }
        p { text-align: justify; margin: 0 0 8px; }
        .campo { font-weight: bold; }
        .firma { margin-top: 26px; text-align: center; page-break-inside: avoid; }
        .firma .linea { width: 7cm; border-top: 1px solid #000; margin: 40px auto 4px; }
        .anexos { font-size: 8pt; color: #444; text-align: center; margin-top: 6px; }
        .pie { position: fixed; bottom: -1.2cm; right: 0; font-size: 8pt; }
    </style>
</head>
<body>
    <img class="fondo" src="{{ public_path('assets/images/pdf_Siconcilio.jpg') }}" alt="">

    <table class="datos">
        <tr><td>SOLICITANTE: {{ $empresa }}</td></tr>
        <tr><td>FECHA: {{ $lugarFecha }}</td></tr>
        <tr><td>ASUNTO: SOLICITUD DE RATIFICACIÓN DE CONVENIOS</td></tr>
    </table>

    <h1>Centro de Conciliación Laboral del Estado de Michoacán de Ocampo</h1>
    <p class="presente">Presente.-</p>

    <p>
        Quien suscribe, <span class="campo">{{ $suscribe }}</span>,
        @if ($representante)
            en mi carácter de Representante Legal de <span class="campo">{{ $empresa }}</span>,
            personalidad que acredito en términos de <span class="campo">{{ $acredita }}</span>;
        @else
            por mi propio derecho{{ $acredita ? ', con '.$acredita : '' }};
        @endif
        señalando como domicilio para oír y recibir notificaciones el ubicado en
        <span class="campo">{{ $domicilio }}</span>
        y el correo electrónico <span class="campo">{{ $correo }}</span>;
        comparezco a efecto de solicitar lo siguiente:
    </p>

    <p>
        Con fundamento en los artículos 33 y 987 de la Ley Federal del Trabajo, y toda vez que hemos llegado a un acuerdo de conciliación
        laboral con <span class="campo">{{ $trabajadores }} ({{ $trabajadoresLetra }})</span> trabajadores, solicito la intervención de este
        Centro de Conciliación Laboral, con el fin de ratificar los convenios alcanzados de conformidad con la plantilla de liquidación que en
        formato Excel se adjunta a la presente solicitud, mismo que comprende el nombre y desglose de cantidades a pagar correspondiente a cada
        uno de los trabajadores.
    </p>

    <p>
        Asimismo, manifiesto <b>BAJO PROTESTA DE DECIR VERDAD</b> que la información proporcionada es verídica y que los cálculos contenidos en
        la planilla anexa han sido realizados conforme a las disposiciones legales aplicables, sin que los conceptos, cantidades o condiciones
        convenidas impliquen renuncia alguna a los derechos que legalmente correspondan a las personas trabajadoras, por lo que solicito su
        aprobación y ratificación, y en su momento elevarlo a la categoría de Cosa Juzgada.
    </p>

    <p>
        De igual manera, manifiesto mi disposición para proporcionar la información y documentación que resulte necesaria para la debida
        atención de la presente solicitud, así como para dar cumplimiento a los requisitos previstos en las disposiciones legales aplicables.
    </p>

    <p>Por lo anteriormente expuesto, solicito:</p>

    <p><b>PRIMERO</b>.- Reconocer el carácter con el que me ostento, así como por señalando domicilio y correo electrónico para oír y recibir notificaciones.</p>
    <p><b>SEGUNDO</b>.- Dar trámite a la presente solicitud y señalar fecha y hora para la ratificación de convenios.</p>

    <div class="firma">
        <b>ATENTAMENTE</b>
        <div class="linea"></div>
        <b>{{ $suscribe }}</b><br>
        {{ $representante ? 'Representante Legal de '.$empresa : 'Por mi propio derecho' }}
        <div class="anexos">
            Anexos: planilla de liquidación en Excel ({{ $archivo }}){{ $folio ? '; identificación oficial y documento de personalidad registrados con el folio de representación patronal '.$folio : '' }}.
            @if ($folioSolicitud)<br>Folio de la solicitud: {{ $folioSolicitud }}@endif
        </div>
    </div>

    <script type="text/php">
        if (isset($pdf)) {
            $font = $fontMetrics->get_font("Helvetica", "normal");
            $pdf->page_text($pdf->get_width() - 140, $pdf->get_height() - 62, "Página {PAGE_NUM} de {PAGE_COUNT}", $font, 8, [0, 0, 0]);
        }
    </script>
</body>
</html>
