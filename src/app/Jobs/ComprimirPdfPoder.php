<?php

namespace App\Jobs;

use App\Services\CompresorPdf;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Reduce en segundo plano un PDF de Poderes que se guardó pesando más de
 * CompresorPdf::LIMITE_BYTES, y lo reemplaza en S3 con el mismo nombre, así el
 * registro no cambia (ver App\Support\DocumentosPoder::guardar()).
 *
 * Se hace aquí y no al recibir el formulario porque Ghostscript puede tardar
 * minutos con un escaneo grande, y CloudFront corta la petición a los 30 s con
 * un 504 aunque el servidor siga trabajando.
 *
 * Si el PDF no se puede reducir, o el job falla después de sus intentos, se
 * queda el original: el poder nunca se queda sin documento.
 *
 * Lo procesa el worker "siconcilio-queue" (docker-compose.yml), por la conexión
 * "poderes" de config/queue.php.
 */
class ComprimirPdfPoder implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public const CONEXION = 'poderes';

    /** Reintentos si falla algo que no es Ghostscript (S3, la base, el worker). */
    public int $tries = 3;

    /** Segundos de espera antes del 2.º y 3.er intento. */
    public array $backoff = [60, 300];

    /**
     * Ghostscript prueba hasta 3 resoluciones de 240 s cada una (CompresorPdf),
     * más bajar y subir el archivo. Debe ser menor que retry_after de la conexión.
     */
    public int $timeout = 900;

    /** Si se pasó del tiempo, repetirlo tardaría lo mismo: se deja el original. */
    public bool $failOnTimeout = true;

    /**
     * @param  string  $ruta   ruta del PDF en el disco s3 (carpeta/nombre)
     * @param  int     $bytes  lo que pesaba al guardarse: si al comprimirlo ya
     *                         pesa otra cosa, alguien lo reemplazó y no se toca
     */
    public function __construct(public string $ruta, public int $bytes)
    {
        $this->onConnection(self::CONEXION);
        $this->onQueue(self::CONEXION);
    }

    public function handle(CompresorPdf $compresor): void
    {
        $disco = Storage::disk('s3');

        if (! $this->sigueIgual($disco)) {
            Log::info("ComprimirPdfPoder: {$this->ruta} ya no es el que se guardó (se reemplazó, se borró o ya se redujo); no se toca.");

            return;
        }

        $original = tempnam(sys_get_temp_dir(), 'pdfo_');
        $listo = null;

        try {
            $this->descargar($disco, $original);

            $listo = $compresor->comprimir(['pdf' => $original])['pdf'];

            if ($listo === null) {
                Log::warning("ComprimirPdfPoder: {$this->ruta} no se pudo reducir a 20 MB; se queda el original.", ['bytes' => $this->bytes]);

                return;
            }

            if ($listo === $original) {
                return;
            }

            // Ghostscript pudo tardar minutos: se revisa otra vez antes de reemplazar.
            if (! $this->sigueIgual($disco)) {
                Log::info("ComprimirPdfPoder: {$this->ruta} se reemplazó mientras se comprimía; se deja el nuevo.");

                return;
            }

            $this->subir($disco, $listo);

            Log::info("ComprimirPdfPoder: {$this->ruta} reducido.", ['antes' => $this->bytes, 'despues' => filesize($listo)]);
        } finally {
            @unlink($original);
            if ($listo !== null && $listo !== $original) {
                @unlink($listo);
            }
        }
    }

    /** Después de los intentos: el original sigue guardado, sólo se avisa. */
    public function failed(?Throwable $e): void
    {
        Log::warning("ComprimirPdfPoder: no se pudo comprimir {$this->ruta}; se queda el original.", [
            'bytes' => $this->bytes,
            'error' => $e?->getMessage(),
        ]);
    }

    private function sigueIgual(Filesystem $disco): bool
    {
        return $disco->exists($this->ruta) && $disco->size($this->ruta) === $this->bytes;
    }

    private function descargar(Filesystem $disco, string $destino): void
    {
        $entrada = $disco->readStream($this->ruta);
        if (! is_resource($entrada)) {
            throw new RuntimeException("No se pudo leer {$this->ruta} del disco s3.");
        }

        $salida = fopen($destino, 'wb');
        try {
            stream_copy_to_stream($entrada, $salida);
        } finally {
            fclose($salida);
            fclose($entrada);
        }

        clearstatcache(true, $destino);
        if (filesize($destino) !== $this->bytes) {
            throw new RuntimeException("{$this->ruta} se descargó incompleto.");
        }
    }

    private function subir(Filesystem $disco, string $archivo): void
    {
        $entrada = fopen($archivo, 'rb');
        try {
            if (! $disco->put($this->ruta, $entrada)) {
                throw new RuntimeException("No se pudo guardar {$this->ruta} reducido en el disco s3.");
            }
        } finally {
            if (is_resource($entrada)) {
                fclose($entrada);
            }
        }
    }
}
