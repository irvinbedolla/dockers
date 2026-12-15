<?php

namespace App\Support;

use App\Jobs\ComprimirPdfPoder;
use App\Services\CompresorPdf;
use Illuminate\Http\File;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Los PDF de un envío de Poderes, listos para guardarse en S3:
 *
 * - Cuando dos campos traen el mismo documento (p. ej. el acta constitutiva
 *   también acredita la personería), se guarda UNA sola vez y los dos campos
 *   quedan apuntando al mismo archivo. Se detecta de dos formas:
 *     1. El navegador ya lo vio (documentos_duplicados.js): manda el archivo en
 *        un solo campo y avisa con documentos_iguales[campo] = campo que sí lo trae.
 *     2. Llegan los dos archivos y su contenido es idéntico (mismo SHA-256).
 * - Los PDF de más de 20 MB se guardan tal cual y se reducen después, en
 *   segundo plano (App\Jobs\ComprimirPdfPoder): Ghostscript puede tardar
 *   minutos y CloudFront corta la petición a los 30 s. Si no se pueden
 *   reducir, se queda el original.
 */
class DocumentosPoder
{
    public const CAMPO_IGUALES = 'documentos_iguales';

    /** campo => campo "dueño" del archivo (él mismo si no está repetido). */
    private array $dueno = [];

    /** campo dueño => ruta del PDF que se va a guardar. */
    private array $rutas = [];

    /** campo dueño => nombre con que ya se guardó en S3. */
    private array $guardados = [];

    /**
     * Campos que el navegador marcó como "el mismo archivo que otro campo".
     * Sólo se aceptan entre los campos de este envío, hacia un campo que sí
     * trae archivo y desde uno que no lo trae (si trae, decide el hash).
     *
     * @return array<string, string> campo => campo que trae el archivo
     */
    public static function enlazadosPorNavegador(Request $request, array $campos): array
    {
        $enlaces = [];
        foreach ((array) $request->input(self::CAMPO_IGUALES, []) as $campo => $origen) {
            if (is_string($campo) && is_string($origen)
                && $campo !== $origen
                && in_array($campo, $campos, true)
                && in_array($origen, $campos, true)
                && ! $request->hasFile($campo)
                && $request->hasFile($origen)) {
                $enlaces[$campo] = $origen;
            }
        }

        return $enlaces;
    }

    /**
     * @param  array<int, string>  $campos  campos de archivo de este envío, en el
     *                                      orden en que se guardan (el primero de
     *                                      un par repetido se queda con el archivo)
     */
    public static function preparar(Request $request, array $campos): self
    {
        $docs = new self();

        // 1. Archivos que sí llegaron. Los repetidos se buscan por hash, y sólo
        //    entre los que pesan lo mismo (dos archivos idénticos por fuerza).
        $porTamano = [];
        foreach ($campos as $campo) {
            if ($request->hasFile($campo) && $request->file($campo)->isValid()) {
                $ruta = $request->file($campo)->getRealPath();
                $porTamano[filesize($ruta)][$campo] = $ruta;
            }
        }

        $porHash = [];
        foreach ($porTamano as $grupo) {
            foreach ($grupo as $campo => $ruta) {
                $huella = count($grupo) > 1 ? hash_file('sha256', $ruta) : $campo;
                if (isset($porHash[$huella])) {
                    $docs->dueno[$campo] = $porHash[$huella];
                } else {
                    $porHash[$huella] = $campo;
                    $docs->dueno[$campo] = $campo;
                    $docs->rutas[$campo] = $ruta;
                }
            }
        }

        // 2. Los que el navegador ya marcó como repetidos.
        foreach (self::enlazadosPorNavegador($request, $campos) as $campo => $origen) {
            if (isset($docs->dueno[$origen])) {
                $docs->dueno[$campo] = $docs->dueno[$origen];
            }
        }

        return $docs;
    }

    /** ¿El campo trae documento (propio o el mismo que otro campo)? */
    public function tiene(string $campo): bool
    {
        return isset($this->dueno[$campo]);
    }

    /**
     * Guarda el documento del campo en $carpeta con $nombre y regresa el nombre
     * guardado. Si su archivo ya se guardó por otro campo, no lo sube otra vez:
     * regresa el nombre de ese, para que los dos campos abran el mismo PDF.
     *
     * Si pesa más de 20 MB, deja encargado reducirlo en segundo plano: el
     * reducido reemplaza al original con el mismo nombre.
     */
    public function guardar(string $campo, string $carpeta, string $nombre): string
    {
        $dueno = $this->dueno[$campo];

        if (! isset($this->guardados[$dueno])) {
            $archivo = $this->rutas[$dueno];
            $ruta = Storage::disk('s3')->putFileAs($carpeta, new File($archivo), $nombre);
            $this->guardados[$dueno] = $nombre;

            $bytes = filesize($archivo);
            if ($ruta && $bytes > CompresorPdf::LIMITE_BYTES) {
                // Si no se puede encargar (p. ej. falta la tabla jobs), el
                // poder se guarda igual, con el original.
                try {
                    ComprimirPdfPoder::dispatch($ruta, $bytes);
                } catch (\Throwable $e) {
                    report($e);
                }
            }
        }

        return $this->guardados[$dueno];
    }
}
