<?php

namespace App\Http\Controllers;

use App\Exports\InventarioConsumiblesNoLocalizadosSheet;
use App\Exports\InventarioConsumiblesSheet;
use App\Exports\InventarioExport;
use App\Exports\InventarioLibro;
use App\Exports\InventarioNoLocalizadosSheet;
use App\Models\InventarioConsumible;
use App\Models\InventarioDispositivo;
use App\Support\InventarioPdf;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

/**
 * Administración → Inventario → "Exportar datos" (sólo Super Usuario; lo pide la ruta).
 *
 * Un solo archivo, PDF para firma o Excel, con las tablas que se elijan en el
 * modal (administracion.inventario._exportar):
 *  - dispositivos: inventario de dispositivos, sólo lo verificado y no dado de baja;
 *  - consumibles: existencias verificadas;
 *  - no_localizados: dispositivos no localizados, con su explicación;
 *  - consumibles_no_localizados: consumibles no localizados, con su explicación.
 * Se puede filtrar por delegación y por departamento (éste no se imprime). En
 * PDF se puede escribir quién revisará el inventario: va en la firma de Revisó.
 * Con "sermich" sólo salen los bienes encontrados en la documentación del SERMICH.
 */
class InventarioExportarController extends Controller
{
    /** Tablas que se pueden exportar, en el orden en que salen en el archivo. */
    public const TABLAS = [
        'dispositivos'   => 'Inventario de dispositivos',
        'consumibles'    => 'Inventario de consumibles',
        'no_localizados' => 'Dispositivos no localizados',
        'consumibles_no_localizados' => 'Consumibles no localizados',
    ];

    /** Nombre del archivo cuando sólo se exporta una tabla. */
    private const ARCHIVOS = [
        'dispositivos'   => 'inventario_dispositivos',
        'consumibles'    => 'inventario_consumibles',
        'no_localizados' => 'no_localizados',
        'consumibles_no_localizados' => 'consumibles_no_localizados',
    ];

    /** Lo que sale de cada tabla, antes de filtrar por delegación y departamento. También da los conteos del modal. */
    public static function consulta(string $tabla): Builder
    {
        return match ($tabla) {
            // El inventario oficial: lo pendiente de revisar no sale.
            'dispositivos'   => InventarioDispositivo::activos()->where('verificado', true),
            'consumibles'    => InventarioConsumible::where('verificado', true),
            'no_localizados' => InventarioDispositivo::activos()->where('no_localizado', true),
            'consumibles_no_localizados' => InventarioConsumible::where('no_localizado', true),
        };
    }

    public function __invoke(Request $request)
    {
        $request->merge(['reviso' => is_string($request->input('reviso')) ? mb_strtoupper(trim($request->input('reviso'))) : null]);
        $pedido = $request->validate([
            'formato'      => 'required|in:pdf,excel',
            'tablas'       => 'required|array|min:1',
            'tablas.*'     => 'in:'.implode(',', array_keys(self::TABLAS)),
            'delegacion'   => ['nullable', Rule::in(InventarioDispositivo::DELEGACIONES)],
            'departamento' => ['nullable', Rule::in(InventarioDispositivo::DEPARTAMENTOS)],
            'reviso'       => 'nullable|string|max:191',
            'sermich'      => 'nullable|boolean',
        ], [
            'formato.*'      => 'Elige si se exporta en PDF o en Excel.',
            'tablas.*'       => 'Elige al menos una tabla para exportar.',
            'delegacion.*'   => 'Elige una delegación de la lista.',
            'departamento.*' => 'El departamento debe ser Sistemas o Administrativo.',
            'reviso.*'       => 'El nombre de quien revisa es demasiado largo.',
        ]);

        $tablas = array_values(array_intersect(array_keys(self::TABLAS), $pedido['tablas']));
        $delegacion = $pedido['delegacion'] ?? null;
        $datos = $this->datos($tablas, $delegacion, $pedido['departamento'] ?? null, $request->boolean('sermich'));
        $archivo = (count($tablas) === 1 ? self::ARCHIVOS[$tablas[0]] : 'inventario')
            .($delegacion ? '_'.Str::slug($delegacion, '_') : '')
            .'_'.now()->format('Y-m-d_His');

        if ($pedido['formato'] === 'pdf') {
            // El departamento filtra pero no se imprime; la delegación sí, en el renglón de la fecha.
            return InventarioPdf::listado($tablas, $datos + [
                'delegacion' => $delegacion,
                'reviso'     => $pedido['reviso'] ?? null,
            ], $archivo.'.pdf');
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
                case 'consumibles_no_localizados':
                    $hojas[] = new InventarioConsumiblesNoLocalizadosSheet($datos['consumiblesNoLocalizados']);
                    break;
            }
        }

        return Excel::download(new InventarioLibro($hojas), $archivo.'.xlsx');
    }

    /**
     * Sólo se consulta lo que se va a exportar; sin delegación o departamento, salen todos.
     * $soloSermich: sólo los encontrados en la documentación del SERMICH (en todas las tablas).
     */
    private function datos(array $tablas, ?string $delegacion, ?string $departamento, bool $soloSermich = false): array
    {
        $filtrada = fn (string $tabla) => self::consulta($tabla)
            ->when($delegacion, fn ($q) => $q->where('delegacion', $delegacion))
            ->when($departamento, fn ($q) => $q->where('departamento', $departamento))
            ->when($soloSermich, fn ($q) => $q->where('sermich', true));

        $datos = [];
        if (in_array('dispositivos', $tablas, true)) {
            $datos['dispositivos'] = $filtrada('dispositivos')->orderBy('id')->get();
        }
        if (in_array('consumibles', $tablas, true)) {
            $datos['consumibles'] = $filtrada('consumibles')->orderBy('id')->get();
        }
        if (in_array('no_localizados', $tablas, true)) {
            $datos['noLocalizados'] = $filtrada('no_localizados')
                ->with('reportoNoLocalizado:id,name')
                ->orderBy('no_localizado_at')->orderBy('id')->get();
        }
        if (in_array('consumibles_no_localizados', $tablas, true)) {
            $datos['consumiblesNoLocalizados'] = $filtrada('consumibles_no_localizados')
                ->with('reportoNoLocalizado:id,name')
                ->orderBy('no_localizado_at')->orderBy('id')->get();
        }

        return $datos;
    }
}
