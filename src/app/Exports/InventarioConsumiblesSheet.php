<?php

namespace App\Exports;

use App\Models\InventarioConsumible;
use Illuminate\Support\Collection;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithStyles;
use Maatwebsite\Excel\Concerns\WithTitle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

/** Hoja "Existencias" del Excel de consumibles. */
class InventarioConsumiblesSheet implements FromArray, WithHeadings, WithTitle, ShouldAutoSize, WithStyles, WithStrictNullComparison
{
    private const NIVELES = ['ok' => 'Suficiente', 'bajo' => 'Por agotarse', 'agotado' => 'Agotado'];

    public function __construct(private Collection $consumibles)
    {
    }

    public function title(): string
    {
        return 'Existencias';
    }

    public function headings(): array
    {
        return ['#', 'Descripción', 'Marca', 'Modelo', 'Existencia', 'Unidad', 'Mínimo', 'Nivel', 'Ubicación física',
            'Persona a cargo', 'Puesto', 'Observaciones', 'Verificado', 'Verificado por', 'Fecha de verificación', 'Última modificación'];
    }

    public function array(): array
    {
        return $this->consumibles->map(fn (InventarioConsumible $c) => [
            $c->id,
            $c->descripcion,
            $c->marca ?? '',
            $c->modelo ?? '',
            $c->cantidad,
            $c->unidad,
            $c->minimo ?? '',
            self::NIVELES[$c->nivel()],
            $c->ubicacion,
            $c->responsable_nombre ?? '',
            $c->responsable_puesto ?? '',
            $c->observaciones ?? '',
            $c->verificado ? 'Sí' : 'No',
            $c->verificado ? ($c->verificador->name ?? '') : '',
            $c->verificado_at?->format('d/m/Y H:i') ?? '',
            $c->updated_at?->format('d/m/Y H:i') ?? '',
        ])->all();
    }

    public function styles(Worksheet $sheet): array
    {
        $sheet->freezePane('A2');
        $sheet->setAutoFilter($sheet->calculateWorksheetDimension());

        return [1 => ['font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']], 'fill' => ['fillType' => 'solid', 'startColor' => ['rgb' => '496163']]]];
    }
}
