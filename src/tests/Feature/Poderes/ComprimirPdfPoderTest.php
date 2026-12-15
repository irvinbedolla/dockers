<?php

namespace Tests\Feature\Poderes;

use App\Jobs\ComprimirPdfPoder;
use App\Services\CompresorPdf;
use App\Support\DocumentosPoder;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ComprimirPdfPoderTest extends TestCase
{
    private const GRANDE = CompresorPdf::LIMITE_BYTES + 1024;

    /** @var array<string, UploadedFile> */
    private array $subidos = [];

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('s3');
    }

    public function test_al_guardar_un_pdf_de_mas_de_20_mb_se_encarga_reducirlo(): void
    {
        Queue::fake();
        $docs = DocumentosPoder::preparar($this->envio(['documentoPoder' => self::GRANDE]), ['documentoPoder']);

        $nombre = $docs->guardar('documentoPoder', 'abogados/7', '7_acta.pdf');

        $this->assertSame('7_acta.pdf', $nombre);
        $this->assertSame(self::GRANDE, Storage::disk('s3')->size('abogados/7/7_acta.pdf'), 'se guarda el original');
        Queue::assertPushedOn(ComprimirPdfPoder::CONEXION, ComprimirPdfPoder::class, function (ComprimirPdfPoder $job) {
            return $job->ruta === 'abogados/7/7_acta.pdf'
                && $job->bytes === self::GRANDE
                && $job->connection === ComprimirPdfPoder::CONEXION;
        });
    }

    public function test_un_pdf_de_20_mb_o_menos_no_se_encarga(): void
    {
        Queue::fake();
        $docs = DocumentosPoder::preparar($this->envio(['documentoPoder' => CompresorPdf::LIMITE_BYTES]), ['documentoPoder']);

        $docs->guardar('documentoPoder', 'abogados/7', '7_acta.pdf');

        Queue::assertNothingPushed();
    }

    public function test_el_mismo_pdf_en_dos_campos_se_encarga_una_sola_vez(): void
    {
        Queue::fake();
        $contenido = str_repeat('a', self::GRANDE);
        $docs = DocumentosPoder::preparar($this->envio([
            'documentoIne_Moral' => $contenido,
            'documentoPoder'     => $contenido,
        ]), ['documentoIne_Moral', 'documentoPoder']);

        $docs->guardar('documentoIne_Moral', 'abogados/7', '7_acta.pdf');
        $docs->guardar('documentoPoder', 'abogados/7', '7_poder.pdf');

        Queue::assertPushed(ComprimirPdfPoder::class, 1);
    }

    public function test_el_job_reemplaza_el_pdf_por_el_reducido(): void
    {
        Storage::disk('s3')->put('abogados/7/7_acta.pdf', str_repeat('o', self::GRANDE));

        (new ComprimirPdfPoder('abogados/7/7_acta.pdf', self::GRANDE))->handle($this->compresor('reducido'));

        $this->assertSame('reducido', Storage::disk('s3')->get('abogados/7/7_acta.pdf'));
    }

    public function test_si_no_se_puede_reducir_se_queda_el_original(): void
    {
        Storage::disk('s3')->put('abogados/7/7_acta.pdf', $original = str_repeat('o', self::GRANDE));

        (new ComprimirPdfPoder('abogados/7/7_acta.pdf', self::GRANDE))->handle($this->compresor(null));

        $this->assertSame($original, Storage::disk('s3')->get('abogados/7/7_acta.pdf'));
    }

    public function test_si_el_archivo_ya_cambio_no_se_toca(): void
    {
        // Se reemplazó por otro (o ya se había reducido) antes de que el job corriera.
        Storage::disk('s3')->put('abogados/7/7_acta.pdf', 'otro documento');
        $compresor = $this->compresor('reducido');

        (new ComprimirPdfPoder('abogados/7/7_acta.pdf', self::GRANDE))->handle($compresor);

        $this->assertSame('otro documento', Storage::disk('s3')->get('abogados/7/7_acta.pdf'));
        $this->assertSame(0, $compresor->llamadas);
    }

    public function test_si_el_archivo_ya_no_existe_no_truena(): void
    {
        $compresor = $this->compresor('reducido');

        (new ComprimirPdfPoder('abogados/7/7_acta.pdf', self::GRANDE))->handle($compresor);

        $this->assertFalse(Storage::disk('s3')->exists('abogados/7/7_acta.pdf'));
        $this->assertSame(0, $compresor->llamadas);
    }

    /**
     * @param  array<string, int|string>  $archivos  campo => bytes o contenido
     */
    private function envio(array $archivos): Request
    {
        // Se guardan en la prueba: el archivo temporal de un UploadedFile falso
        // se borra en cuanto nadie tiene el objeto.
        $this->subidos = [];
        foreach ($archivos as $campo => $contenido) {
            $this->subidos[$campo] = UploadedFile::fake()->createWithContent(
                "{$campo}.pdf",
                is_int($contenido) ? str_repeat('x', $contenido) : $contenido,
            );
        }

        return Request::create('/poderes/publico', 'POST', [], [], $this->subidos);
    }

    /** CompresorPdf sin Ghostscript: regresa $resultado como PDF reducido (null = no se pudo). */
    private function compresor(?string $resultado): CompresorPdf
    {
        return new class($resultado) extends CompresorPdf
        {
            public int $llamadas = 0;

            public function __construct(private ?string $resultado) {}

            public function comprimir(array $rutas): array
            {
                $this->llamadas++;

                return array_map(function () {
                    if ($this->resultado === null) {
                        return null;
                    }
                    $salida = tempnam(sys_get_temp_dir(), 'pdfc_');
                    file_put_contents($salida, $this->resultado);

                    return $salida;
                }, $rutas);
            }
        };
    }
}
