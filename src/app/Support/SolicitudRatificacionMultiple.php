<?php

namespace App\Support;

use App\Models\Poder;
use App\Models\RatificacionLote;
use App\Models\RatificacionMultiplePrueba;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use NumberToWords\NumberToWords;

/**
 * Escrito de solicitud de ratificación múltiple, en PDF, con los datos que
 * la empresa capturó en /ratificacion-multiple (resources/views/PDF/
 * ratificacion_multiple_solicitud.blade.php).
 *
 * Quién suscribe y con qué carácter sale del folio de representación
 * patronal: su representante legal si lo tiene; si no, la persona patronal
 * por su propio derecho.
 */
class SolicitudRatificacionMultiple
{
    private const POR_CAPTURAR = '[POR CAPTURAR]';

    /** De una solicitud real ya registrada. */
    public static function deLote(RatificacionLote $lote): string
    {
        return self::pdf([
            'empresa'          => $lote->empresa,
            'solicitante'      => $lote->solicitante,
            'poder_folio'      => $lote->poder_folio,
            'domicilio'        => $lote->domicilio_notificaciones,
            'correo'           => $lote->correo,
            'trabajadores'     => $lote->trabajadores,
            'delegacion'       => $lote->delegacion,
            'fecha'            => $lote->created_at,
            'archivo'          => $lote->archivo_nombre,
            'folio_solicitud'  => $lote->folio,
        ]);
    }

    /** De una prueba (Trámites > Ratificaciones Múltiples); sale con la marca de simulación. */
    public static function dePrueba(RatificacionMultiplePrueba $prueba): string
    {
        $s = $prueba->solicitud ?? [];

        return RatificacionMultipleSimulacion::conMarca(view('PDF.ratificacion_multiple_solicitud', self::datos([
            'empresa'         => $prueba->empresa,
            'solicitante'     => $s['solicitante'] ?? null,
            'poder_folio'     => $prueba->poder_folio,
            'domicilio'       => $s['domicilio_notificaciones'] ?? null,
            'correo'          => $s['correo'] ?? null,
            'trabajadores'    => $prueba->trabajadores,
            'delegacion'      => $prueba->delegacion,
            'fecha'           => $prueba->created_at,
            'archivo'         => $prueba->archivo_nombre,
            'folio_solicitud' => $prueba->folio,
        ]))->render(), 'letter');
    }

    public static function pdf(array $s): string
    {
        return Pdf::loadView('PDF.ratificacion_multiple_solicitud', self::datos($s))
            ->setPaper('letter', 'portrait')
            ->setOption('isPhpEnabled', true)
            ->output();
    }

    /** Variables de la plantilla. */
    public static function datos(array $s): array
    {
        $poder = ! empty($s['poder_folio']) ? rescue(fn () => Poder::find((int) $s['poder_folio']), null, false) : null;
        $nombre = fn (...$partes) => trim(preg_replace('/\s+/u', ' ', implode(' ', array_filter($partes))));
        $patronal = $poder ? $nombre($poder->nombres_patronal, $poder->primer_apellido_patronal, $poder->segundo_apellido_patronal) : '';
        $repNombre = $poder ? $nombre($poder->nombre_representante, $poder->primer_apellido_representante, $poder->segundo_apellido_representante) : '';
        $representante = $poder ? ($repNombre !== '' || ($poder->reprecentante ?? null) === 'Si' || ($poder->tipo ?? null) === 'Moral') : true;

        $suscribe = $representante
            ? ($repNombre ?: ($s['solicitante'] ?? '') ?: self::POR_CAPTURAR)
            : ($patronal ?: ($s['solicitante'] ?? '') ?: self::POR_CAPTURAR);
        $folio = $poder ? $poder->idAbogado : ($s['poder_folio'] ?? null);
        $acredita = $poder && trim((string) ($poder->descipcion_poder ?? '')) !== ''
            ? trim($poder->descipcion_poder).($folio ? ', registrada con el folio de representación patronal '.$folio : '')
            : ($folio ? 'el folio de representación patronal '.$folio : self::POR_CAPTURAR);

        $fecha = $s['fecha'] ? Carbon::parse($s['fecha']) : now();
        $n = (int) ($s['trabajadores'] ?? 0);

        return [
            'empresa'           => mb_strtoupper(($s['empresa'] ?? '') ?: $patronal ?: self::POR_CAPTURAR),
            'suscribe'          => mb_strtoupper($suscribe),
            'representante'     => $representante,
            'acredita'          => $representante || $folio ? $acredita : null,
            'domicilio'         => mb_strtoupper(($s['domicilio'] ?? '') ?: self::POR_CAPTURAR),
            'correo'            => ($s['correo'] ?? '') ?: self::POR_CAPTURAR,
            'trabajadores'      => $n,
            'trabajadoresLetra' => mb_strtoupper((new NumberToWords())->getNumberTransformer('es')->toWords($n)),
            'lugarFecha'        => ($s['delegacion'] ?? 'Morelia').', Michoacán a '.$fecha->day.' de '.$fecha->locale('es')->monthName.' del año '.$fecha->year,
            'archivo'           => ($s['archivo'] ?? '') ?: 'relación de trabajadores',
            'folio'             => $folio,
            'folioSolicitud'    => $s['folio_solicitud'] ?? null,
        ];
    }
}
