<?php

namespace App\Exports;

use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** Excel de Administración → Inventario → Consumibles: hoja de existencias y hoja de movimientos. */
class InventarioConsumiblesExport implements WithMultipleSheets
{
    public function __construct(private Collection $consumibles, private Collection $movimientos)
    {
    }

    public function sheets(): array
    {
        return [
            new InventarioConsumiblesSheet($this->consumibles),
            new InventarioConsumiblesMovimientosSheet($this->movimientos),
        ];
    }
}
