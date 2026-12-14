<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\WithMultipleSheets;

/** Excel de "Exportar datos" del inventario: un libro con las hojas de las tablas elegidas. */
class InventarioLibro implements WithMultipleSheets
{
    public function __construct(private array $hojas)
    {
    }

    public function sheets(): array
    {
        return $this->hojas;
    }
}
