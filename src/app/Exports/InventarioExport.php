<?php

namespace App\Exports;

use App\Models\InventarioDispositivo;
use Illuminate\Support\Collection;

/** Excel de Administración → Inventario: dispositivos verificados, con el formato oficial de inventario. */
class InventarioExport extends InventarioHojaFormato
{
    public function __construct(private Collection $dispositivos)
    {
    }

    public function title(): string
    {
        return 'Inventario';
    }

    protected function subtitulo(): string
    {
        return 'INVENTARIO DE MOBILIARIO Y EQUIPO DE OFICINA';
    }

    protected function columnas(): array
    {
        return [
            'NUM.'                           => 9,
            'DESCRIPCIÓN'                    => 40,
            'MARCA'                          => 14,
            'MODELO'                         => 14,
            'NO. DE SERIE'                   => 14,
            'ESTADO DE USO'                  => 14,
            'DELEGACIÓN'                     => 16,
            'DEPARTAMENTO'                   => 16,
            'UBICACIÓN FÍSICA'               => 14,
            'NOMBRE USUARIO RESGUARDANTE'    => 20,
            'PUESTO USUARIO RESGUARDANTE'    => 20,
            'CARACTERÍSTICAS ESPECÍFICAS'    => 18,
            'OBSERVACIONES ADICIONALES'      => 50,
        ];
    }

    protected function filas(): array
    {
        return $this->dispositivos->map(function (InventarioDispositivo $d) {
            // La razón del mal estado no tiene columna propia en el formato: va al inicio de las observaciones.
            $observaciones = collect([
                $d->estado_uso === 'malo' && $d->razon_malo ? 'MAL ESTADO: '.$d->razon_malo : null,
                $d->observaciones,
            ])->filter()->implode(' / ');

            return [
                '1PZA',
                $d->descripcion,
                $d->marca,
                $d->modelo,
                $d->numero_serie ?: 'SN',
                mb_strtoupper(InventarioDispositivo::ESTADOS[$d->estado_uso] ?? $d->estado_uso),
                mb_strtoupper($d->delegacion ?? ''),
                mb_strtoupper($d->departamento ?? ''),
                $d->ubicacion,
                $d->resguardante_nombre ?? '',
                $d->resguardante_puesto ?? '',
                $d->caracteristicas ?? '',
                $observaciones,
            ];
        })->all();
    }
}
