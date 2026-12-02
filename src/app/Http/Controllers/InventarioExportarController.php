<?php

namespace App\Http\Controllers;

use App\Exports\InventarioConsumiblesSheet;
use App\Exports\InventarioExport;
use App\Exports\InventarioLibro;
use App\Exports\InventarioNoLocalizadosSheet;
use App\Models\InventarioConsumible;
use App\Models\InventarioDispositivo;
use App\Support\InventarioPdf;
use Illuminate\Http\Request;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Administración → Inventario → "Exportar datos" (sólo Super Usuario; lo pide la ruta).
 *
 * Un solo archivo, PDF para firma o Excel, con las tablas que se elijan en el
 * modal (administracion.inventario._exportar):
 *  - dispositivos: inventario de dispositivos, sólo lo verificado y no dado de baja;
 *  - consumibles: existencias verificadas;
 *  - no_localizados: dispositivos no localizados, con su explicación.
 */
class InventarioExportarController extends Controller
{
    /** Tablas que se pueden exportar, en el orden en que salen en el archivo. */
    public const TABLAS = [
        'dispositivos'   => 'Inventario de dispositivos',
        'consumibles'    => 'Inventario de consumibles',
        'no_localizados' => 'Dispositivos no localizados',
    ];

    /** Nombre del archivo cuando sólo se exporta una tabla. */
    private const ARCHIVOS = [
        'dispositivos'   => 'inventario_dispositivos',
        'consumibles'    => 'inventario_consumibles',
        'no_localizados' => 'no_localizados',
    ];

    public function __invoke(Request $request)
    {
        $pedido = $request->validate([
            'formato'  => 'required|in:pdf,excel',
            'tablas'   => 'required|array|min:1',
            'tablas.*' => 'in:'.implode(',', array_keys(self::TABLAS)),
        ], [
            'formato.*' => 'Elige si se exporta en PDF o en Excel.',
            'tablas.*'  => 'Elige al menos una tabla para exportar.',
        ]);

        $tablas = array_values(array_intersect(array_keys(self::TABLAS), $pedido['tablas']));
        $datos = $this->datos($tablas);
        $archivo = (count($tablas) === 1 ? self::ARCHIVOS[$tablas[0]] : 'inventario').'_'.now()->format('Y-m-d_His');

        if ($pedido['formato'] === 'pdf') {
            return InventarioPdf::listado($tablas, $datos, $archivo.'.pdf');
        }

        $hojas = [];
        foreach ($tablas as $tabla) {
            switch ($tabla) {
                case 'dispositivos':
                    $hojas[] = new InventarioExport($datos['dispositivos']);
                    break;
                case 'consumibles':
                    $hojas[] = new InventarioConsumiblesSheet($datos['consumibles']);
                    break;
                case 'no_localizados':
                    $hojas[] = new InventarioNoLocalizadosSheet($datos['noLocalizados']);
                    break;
            }
        }

        return Excel::download(new InventarioLibro($hojas), $archivo.'.xlsx');
    }

    /** Sólo se consulta lo que se va a exportar. */
    private function datos(array $tablas): array
    {
        $datos = [];

        if (in_array('dispositivos', $tablas, true)) {
            // El inventario oficial: lo pendiente de revisar no sale.
            $datos['dispositivos'] = InventarioDispositivo::activos()->where('verificado', true)->orderBy('id')->get();
        }
        if (in_array('consumibles', $tablas, true)) {
            $datos['consumibles'] = InventarioConsumible::where('verificado', true)->orderBy('id')->get();
        }
        if (in_array('no_localizados', $tablas, true)) {
            $datos['noLocalizados'] = InventarioDispositivo::activos()->where('no_localizado', true)
                ->with('reportoNoLocalizado:id,name')
                ->orderBy('no_localizado_at')->orderBy('id')->get();
        }

        return $datos;
    }
}
