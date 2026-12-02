<?php

namespace App\Exports;

use App\Models\InventarioDispositivo;
use Illuminate\Support\Collection;

/** Hoja "No localizados": dispositivos que no se encontraron, con su explicación, en el formato oficial de inventario. */
class InventarioNoLocalizadosSheet extends InventarioHojaFormato
{
    public function __construct(private Collection $dispositivos)
    {
    }

    public function title(): string
    {
        return 'No localizados';
    }

    protected function subtitulo(): string
    {
        return 'RELACIÓN DE BIENES NO LOCALIZADOS';
    }

    protected function columnas(): array
    {
        return [
            'NUM.'                          => 9,
            'DESCRIPCIÓN'                   => 30,
            'MARCA'                         => 14,
            'MODELO'                        => 14,
            'NO. DE SERIE'                  => 14,
            'DELEGACIÓN'                    => 16,
            'DEPARTAMENTO'                  => 16,
            'ÚLTIMA UBICACIÓN REGISTRADA'   => 16,
            'NOMBRE USUARIO RESGUARDANTE'   => 20,
            'PUESTO USUARIO RESGUARDANTE'   => 20,
            'EXPLICACIÓN'                   => 50,
            'FECHA DEL REPORTE'             => 14,
            'REPORTÓ'                       => 20,
        ];
    }

    protected function filas(): array
    {
        return $this->dispositivos->map(fn (InventarioDispositivo $d) => [
            '1PZA',
            $d->descripcion,
            $d->marca,
            $d->modelo,
            $d->numero_serie ?: 'SN',
            mb_strtoupper($d->delegacion ?? ''),
            mb_strtoupper($d->departamento ?? ''),
            $d->ubicacion,
            $d->resguardante_nombre ?? '',
            $d->resguardante_puesto ?? '',
            $d->no_localizado_motivo ?? '',
            $d->no_localizado_at?->format('d/m/Y') ?? '',
            $d->reportoNoLocalizado ? mb_strtoupper($d->reportoNoLocalizado->name) : '',
        ])->all();
    }
}
