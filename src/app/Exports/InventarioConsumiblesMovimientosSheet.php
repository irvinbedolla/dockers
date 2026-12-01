<?php

namespace App\Exports;

use App\Models\InventarioConsumibleMovimiento;
use Illuminate\Support\Collection;

/** Hoja "Movimientos" del Excel de consumibles: entradas, salidas y ajustes (no las ediciones de datos). */
class InventarioConsumiblesMovimientosSheet extends InventarioHojaFormato
{
    public function __construct(private Collection $movimientos)
    {
    }

    public function title(): string
    {
        return 'Movimientos';
    }

    protected function subtitulo(): string
    {
        return 'MOVIMIENTOS DE CONSUMIBLES';
    }

    protected function columnas(): array
    {
        return [
            'FECHA'              => 15,
            'CONSUMIBLE'         => 36,
            'MOVIMIENTO'         => 12,
            'CANTIDAD'           => 10,
            'EXISTENCIA ANTES'   => 11,
            'EXISTENCIA DESPUÉS' => 11,
            'UNIDAD'             => 10,
            'ENTREGADO A'        => 22,
            'NOTA'               => 40,
            'REGISTRÓ'           => 22,
        ];
    }

    protected function columnasNumericas(): array
    {
        return ['D', 'E', 'F'];
    }

    protected function filas(): array
    {
        return $this->movimientos
            ->whereIn('movimiento', ['alta', 'entrada', 'salida', 'ajuste'])
            ->map(function (InventarioConsumibleMovimiento $m) {
                $c = $m->consumible;

                return [
                    $m->created_at->format('d/m/Y H:i'),
                    $c ? trim($c->descripcion.' '.$c->marca.' '.$c->modelo) : '#'.$m->consumible_id,
                    mb_strtoupper(InventarioConsumibleMovimiento::MOVIMIENTOS[$m->movimiento] ?? $m->movimiento),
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
}
