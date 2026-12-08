<?php

namespace App\Exports;

use Illuminate\Contracts\View\View;
use Maatwebsite\Excel\Concerns\FromView;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithMultipleSheets;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;

/**
 * Casos de excepción (App\Support\ReporteExcepcion::armar) en Excel. Todas
 * las hojas salen de la vista excel.casos_excepcion con $hoja.
 *
 *   completo  el reporte de /estadisticas/excepciones: resumen, el periodo,
 *             por motivo, por sede, perfil y la lista de casos;
 *   datos     lo que se descarga desde el Panel estadístico: resumen y la
 *             lista de casos.
 */
class CasosExcepcionExport implements WithMultipleSheets
{
    public const HOJAS = [
        'resumen' => 'Resumen',
        'periodo' => null, // "Por día", "Por semana", "Por mes" o "Por año"
        'motivos' => 'Por motivo',
        'sedes'   => 'Por sede',
        'perfil'  => 'Perfil de los atendidos',
        'casos'   => 'Casos',
    ];

    public function __construct(private array $datos, private bool $soloDatos = false)
    {
    }

    public function sheets(): array
    {
        $hojas = [];
        foreach (self::HOJAS as $hoja => $titulo) {
            if ($this->soloDatos && ! in_array($hoja, ['resumen', 'casos'], true)) {
                continue;
            }
            // Con una sola sede no hay hoja por sede.
            if ($hoja === 'sedes' && $this->datos['porSede']->isEmpty()) {
                continue;
            }
            $hojas[] = new class($this->datos, $hoja, $titulo ?? $this->datos['serie']['texto']) implements FromView, WithTitle, WithEvents {
                public function __construct(private array $datos, private string $hoja, private string $titulo)
                {
                }

                public function view(): View
                {
                    return view('excel.casos_excepcion', $this->datos + ['hoja' => $this->hoja]);
                }

                public function title(): string
                {
                    return mb_substr($this->titulo, 0, 31);
                }

                public function registerEvents(): array
                {
                    return [
                        AfterSheet::class => function (AfterSheet $e) {
                            $s = $e->sheet->getDelegate();
                            $s->setShowGridlines(false);
                            $ultima = $s->getHighestRow();
                            $col = $s->getHighestColumn();
                            $s->getStyle("A6:{$col}{$ultima}")->getAlignment()->setWrapText(true)->setVertical('center');
                            if (in_array($this->hoja, ['periodo', 'motivos', 'casos'], true)) {
                                $s->freezePane('B7');
                            }
                            if ($this->hoja === 'casos' && $ultima > 6) {
                                $s->setAutoFilter("A6:{$col}{$ultima}");
                            }
                            $s->getPageSetup()
                                ->setOrientation(PageSetup::ORIENTATION_LANDSCAPE)
                                ->setPaperSize(PageSetup::PAPERSIZE_LETTER)
                                ->setFitToWidth(1)->setFitToHeight(0);
                        },
                    ];
                }
            };
        }

        return $hojas;
    }
}
