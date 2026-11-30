<?php

namespace App\Exports;

use App\Models\InventarioConsumibleMovimiento;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Hoja "Movimientos" del Excel de consumibles: entradas, salidas y ajustes (no las ediciones de datos). */
class InventarioConsumiblesMovimientosSheet implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithStyles, WithStrictNullComparison
{
    public function __construct(private Collection $movimientos)
    {
    }

    public function title(): string
    {
        return 'Movimientos';
    }

    public function headings(): array
    {
        return ['Fecha', 'Consumible', 'Movimiento', 'Cantidad', 'Existencia antes', 'Existencia después', 'Unidad', 'Entregado a', 'Nota', 'Registró'];
    }

    public function array(): array
    {
        return $this->movimientos
            ->whereIn('movimiento', ['alta', 'entrada', 'salida', 'ajuste'])
            ->map(function (InventarioConsumibleMovimiento $m) {
                $c = $m->consumible;

                return [
                    $m->created_at->format('d/m/Y H:i'),
                    $c ? trim($c->descripcion.' '.$c->marca.' '.$c->modelo) : '#'.$m->consumible_id,
                    InventarioConsumibleMovimiento::MOVIMIENTOS[$m->movimiento] ?? $m->movimiento,
                    $m->cantidad,
                    $m->existencia_antes,
                    $m->existencia_despues,
                    $c->unidad ?? '',
                    $m->entregado_a ?? '',
                    $m->nota ?? '',
                    $m->user_nombre ?? '',
                ];
            })->values()->all();
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->freezePane('A2');
        $sheet->setAutoFilter($sheet->calculateWorksheetDimension());

        return [1 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '496163']]]];
    }
}
