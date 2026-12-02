<?php

namespace App\Exports;

use App\Models\InventarioConsumible;
use Illuminate\Support\Collection;

/** Hoja "Existencias" del Excel de consumibles: sólo los verificados, con el formato oficial de inventario. */
class InventarioConsumiblesSheet extends InventarioHojaFormato
{
    private const NIVELES = ['ok' => 'SUFICIENTE', 'bajo' => 'POR AGOTARSE', 'agotado' => 'AGOTADO'];

    public function __construct(private Collection $consumibles)
    {
    }

    public function title(): string
    {
        return 'Consumibles';
    }

    protected function subtitulo(): string
    {
        return 'INVENTARIO DE CONSUMIBLES';
    }

    protected function columnas(): array
    {
        return [
            'EXISTENCIA'                => 12,
            'DESCRIPCIÓN'               => 36,
            'MARCA'                     => 14,
            'MODELO'                    => 14,
            'MÍNIMO'                    => 10,
            'NIVEL DE EXISTENCIA'       => 14,
            'DELEGACIÓN'                => 16,
            'DEPARTAMENTO'              => 16,
            'UBICACIÓN FÍSICA'          => 14,
            'NOMBRE PERSONA A CARGO'    => 20,
            'PUESTO PERSONA A CARGO'    => 20,
            'OBSERVACIONES ADICIONALES' => 50,
        ];
    }

    protected function filas(): array
    {
        return $this->consumibles->map(fn (InventarioConsumible $c) => [
            $c->cantidad.' '.$c->unidad,
            $c->descripcion,
            $c->marca ?? '',
            $c->modelo ?? '',
            $c->minimo !== null ? $c->minimo.' '.$c->unidad : '',
            self::NIVELES[$c->nivel()],
            mb_strtoupper($c->delegacion ?? ''),
            mb_strtoupper($c->departamento ?? ''),
            $c->ubicacion,
            $c->responsable_nombre ?? '',
            $c->responsable_puesto ?? '',
            $c->observaciones ?? '',
        ])->all();
    }
}
