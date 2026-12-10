<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * Formato oficial de las hojas de inventario: encabezado institucional en tres
 * renglones, renglón de títulos alto con filtros y renglones de datos con fondo
 * gris alterno, todo centrado.
 */
abstract class InventarioHojaFormato extends DefaultValueBinder implements FromArray, WithTitle, WithEvents, WithCustomValueBinder, WithStrictNullComparison
{
    private const INSTITUCION = 'CENTRO DE CONCILIACIÓN LABORAL DEL ESTADO DE MICHOACÁN DE OCAMPO';

    private const FILA_TITULOS = 4;

    private const GRIS        = 'D9D9D9';
    private const GRIS_CLARO  = 'F2F2F2';
    private const GRIS_BORDE  = 'BFBFBF';

    /** Segundo renglón del encabezado, p. ej. "INVENTARIO DE MOBILIARIO Y EQUIPO DE OFICINA". */
    abstract protected function subtitulo(): string;

    /** Títulos de columna => ancho de la columna. */
    abstract protected function columnas(): array;

    /** Renglones de datos, en el mismo orden que columnas(). */
    abstract protected function filas(): array;

    /** Letras de las columnas que se escriben como número; el resto va como texto para que Excel no altere series ni folios. */
    protected function columnasNumericas(): array
    {
        return [];
    }

    public function array(): array
    {
        return [
            [self::INSTITUCION],
            [$this->subtitulo()],
            ['', 'ÁREA ADMINISTRATIVA:'],
            array_keys($this->columnas()),
            ...$this->filas(),
        ];
    }

    public function bindValue(Cell $cell, $value): bool
    {
        if ($value !== null && $value !== '' && !in_array($cell->getColumn(), $this->columnasNumericas(), true)) {
            $cell->setValueExplicit((string) $value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => fn (AfterSheet $e) => $this->darFormato($e->sheet->getDelegate())];
    }

    private function darFormato($hoja): void
    {
        $anchos   = array_values($this->columnas());
        $ultima   = Coordinate::stringFromColumnIndex(count($anchos));
        $titulos  = self::FILA_TITULOS;
        $final    = max($titulos, $hoja->getHighestRow());

        $hoja->getParent()->getDefaultStyle()->getFont()->setName('Arial')->setSize(8);
        $hoja->setShowGridlines(false);

        foreach ($anchos as $i => $ancho) {
            $hoja->getColumnDimension(Coordinate::stringFromColumnIndex($i + 1))->setWidth($ancho);
        }

        // Renglones 1 y 2: institución y nombre del inventario, de lado a lado.
        foreach ([1, 2] as $fila) {
            $hoja->mergeCells("A{$fila}:{$ultima}{$fila}");
            $hoja->getRowDimension($fila)->setRowHeight(20);
        }
        $hoja->getStyle('A1')->getFont()->setBold(true)->setSize(11);
        $hoja->getStyle('A2')->getFont()->setBold(true)->setSize(9);
        $hoja->getStyle("A1:{$ultima}2")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $this->rellenar($hoja, "A1:{$ultima}1", self::GRIS);

        // Renglón 3: área administrativa (se deja la etiqueta para llenarla a mano o al imprimir).
        $this->rellenar($hoja, "A3:{$ultima}3", self::GRIS);
        $hoja->getStyle('B3')->getFont()->setBold(true);
        $hoja->getStyle('B3')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

        // Renglón de títulos: alto, en negritas, con ajuste de texto y filtros.
        $rangoTitulos = "A{$titulos}:{$ultima}{$titulos}";
        $hoja->getRowDimension($titulos)->setRowHeight(90);
        $hoja->getStyle($rangoTitulos)->getFont()->setBold(true);
        $hoja->getStyle($rangoTitulos)->getAlignment()->setWrapText(true)
            ->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);
        $this->rellenar($hoja, $rangoTitulos, self::GRIS);
        $hoja->setAutoFilter("A{$titulos}:{$ultima}{$final}");
        $hoja->freezePane('A'.($titulos + 1));

        // Datos: centrados, con ajuste de texto y gris alterno.
        if ($final > $titulos) {
            $rangoDatos = 'A'.($titulos + 1).":{$ultima}{$final}";
            $hoja->getStyle($rangoDatos)->getAlignment()->setWrapText(true)
                ->setHorizontal(Alignment::HORIZONTAL_CENTER)->setVertical(Alignment::VERTICAL_CENTER);

            for ($fila = $titulos + 1; $fila <= $final; $fila++) {
                $hoja->getRowDimension($fila)->setRowHeight(22);
                $this->rellenar($hoja, "A{$fila}:{$ultima}{$fila}", ($fila - $titulos) % 2 ? self::GRIS : self::GRIS_CLARO);
            }
        }

        $hoja->getStyle("A{$titulos}:{$ultima}{$final}")->getBorders()->getAllBorders()
            ->setBorderStyle(Border::BORDER_THIN)->getColor()->setRGB(self::GRIS_BORDE);

        // Al imprimir: horizontal, a lo ancho de una hoja y repitiendo los encabezados.
        $hoja->getPageSetup()->setOrientation('landscape')->setFitToWidth(1)->setFitToHeight(0)
            ->setRowsToRepeatAtTopByStartAndEnd(1, $titulos);
    }

    private function rellenar($hoja, string $rango, string $color): void
    {
        $hoja->getStyle($rango)->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB($color);
    }
}
