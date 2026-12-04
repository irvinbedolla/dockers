<?php

namespace App\Exports;

use App\Models\InventarioConsumible;
use Illuminate\Support\Collection;

/** Hoja "Consumibles no localizados": consumibles que no se encontraron, con su explicación, en el formato oficial de inventario. */
class InventarioConsumiblesNoLocalizadosSheet extends InventarioHojaFormato
{
    public function __construct(private Collection $consumibles)
    {
    }

    public function title(): string
    {
        return 'Consumibles no localizados';
    }

    protected function subtitulo(): string
    {
        return 'RELACIÓN DE CONSUMIBLES NO LOCALIZADOS';
    }

    protected function columnas(): array
    {
        return [
            'EXISTENCIA REGISTRADA'       => 12,
            'DESCRIPCIÓN'                 => 30,
            'MARCA'                       => 14,
            'MODELO'                      => 14,
            'DELEGACIÓN'                  => 16,
            'ÚLTIMA UBICACIÓN REGISTRADA' => 16,
            'NOMBRE PERSONA A CARGO'      => 20,
            'PUESTO PERSONA A CARGO'      => 20,
            'EXPLICACIÓN'                 => 50,
            'FECHA DEL REPORTE'           => 14,
            'REPORTÓ'                     => 20,
        ];
    }

    protected function filas(): array
    {
        return $this->consumibles->map(fn (InventarioConsumible $c) => [
            $c->cantidad.' '.$c->unidad,
            $c->descripcion,
            $c->marca ?? '',
            $c->modelo ?? '',
            mb_strtoupper($c->delegacion ?? ''),
            $c->ubicacion,
            $c->responsable_nombre ?? '',
            $c->responsable_puesto ?? '',
            $c->no_localizado_motivo ?? '',
            $c->no_localizado_at?->format('d/m/Y') ?? '',
            $c->reportoNoLocalizado ? mb_strtoupper($c->reportoNoLocalizado->name) : '',
        ])->all();
    }
}
