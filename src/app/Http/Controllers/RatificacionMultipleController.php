<?php

namespace App\Http\Controllers;

use App\Mail\RatificacionMultipleMail;
use App\Http\Controllers\RatificacionMultiplePruebasController;
use App\Models\RatificacionLote;
use App\Models\RatificacionMultiplePrueba;
use App\Models\Recepcion;
use App\Support\AgendaRatificacionMultiple;
use App\Support\CitaPatronal;
use App\Support\FolioCita;
use App\Support\RatificacionMultiple;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Solicitud patronal de ratificación múltiple (formato institucional), en
 * línea y sin sesión:
 *
 *   formulario()  datos de la solicitud, el folio de representación (obligatorio),
 *                 el Excel y la declaración bajo protesta.
 *   revisar()     lee el Excel (App\Support\RatificacionMultiple), propone la
 *                 agenda (App\Support\AgendaRatificacionMultiple) y lo enseña.
 *   confirmar()   vuelve a revisar y agenda: folio maestro, una cita por
 *                 trabajador y el acuse por correo.
 *   exito() / acuse()  la confirmación y el acuse en PDF (liga firmada).
 *
 * Entre revisar y confirmar, la solicitud y el archivo quedan en la sesión.
 *
 * Modo prueba (?prueba=1, sólo con sesión de Super Usuario): el mismo
 * formulario y la misma revisión, pero al confirmar NO agenda ni manda
 * correo: guarda una prueba en Trámites > Ratificaciones Múltiples
 * (tablas ratificaciones_multiples_pruebas*). No pide la constancia de
 * situación fiscal y deja seguir aunque el Excel traiga observaciones.
 */
class RatificacionMultipleController extends Controller
{
    private const SESION = 'ratificacion_multiple';

    /**
     * ¿Se ofrece en /generar-cita (aviso "¿Vas a ratificar convenios de 5 o
     * más trabajadores?")? Apagado mientras la función se termina; para
     * volver a mostrarlo basta con ponerlo en true.
     */
    public const EN_GENERAR_CITA = false;

    /**
     * ¿La solicitud real ya está abierta al público? Mientras sea false,
     * /ratificacion-multiple muestra "Próximamente" y sólo funciona el modo
     * prueba (?prueba=1 con sesión de Super Usuario), que no agenda nada.
     */
    public const EN_LINEA = false;

    private const CARPETA = 'ratificaciones_multiples';

    /** El formato vacío que se descarga desde la página. */
    public const FORMATO = 'assets/formatos/Formato_ratificaciones_multiples.xlsx';

    /** ¿Quien está en sesión puede usar el modo prueba? */
    public static function puedeProbar(): bool
    {
        return (bool) auth()->user()?->hasRole('Super Usuario');
    }

    public function formulario(Request $request)
    {
        $prueba = $request->boolean('prueba') && self::puedeProbar();
        if (! $prueba && ! self::EN_LINEA) {
            return view('ratificacion_multiple.proximamente');
        }
        if (! $prueba && ! config('app.citas_en_linea')) {
            return redirect()->route('citas.fuera_servicio');
        }

        return view('ratificacion_multiple.formulario', [
            'prueba'  => $prueba,
            'sedes'   => array_keys(FolioCita::SEDES),
            'motivos' => RatificacionLote::MOTIVOS,
            'minimo'  => RatificacionMultiple::MINIMO_TRABAJADORES,
        ]);
    }

    /** Liga de descarga con la versión del archivo: al cambiar el formato cambia la liga (y ninguna caché sirve el viejo). */
    public static function urlFormato(): string
    {
        return route('ratificacion_multiple.formato', ['v' => @filemtime(public_path(self::FORMATO)) ?: 1]);
    }

    public function formato()
    {
        // Sin caché (ni del navegador ni de CloudFront): cuando se cambia el
        // formato, todos deben bajar el nuevo de inmediato.
        return response()->download(public_path(self::FORMATO), 'Formato para ratificaciones múltiples.xlsx', [
            'Cache-Control' => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma'        => 'no-cache',
            'Expires'       => '0',
        ]);
    }

    public function revisar(Request $request)
    {
        $prueba = $request->boolean('prueba') && self::puedeProbar();
        if (! $prueba && ! self::EN_LINEA) {
            return redirect()->route('ratificacion_multiple');
        }
        if (! $prueba && ! config('app.citas_en_linea')) {
            return redirect()->route('citas.fuera_servicio');
        }

        $datos = $request->validate([
            'poder_folio'             => ['required', 'digits_between:1,10'],
            'delegacion'              => ['required', Rule::in(array_keys(FolioCita::SEDES))],
            'motivo'                  => ['required', Rule::in(array_keys(RatificacionLote::MOTIVOS))],
            'fecha_propuesta'         => ['required', 'date_format:Y-m-d', 'after:today', 'before:'.now()->addDays(60)->toDateString()],
            'trabajadores_declarados' => ['required', 'integer', 'min:'.RatificacionMultiple::MINIMO_TRABAJADORES, 'max:'.RatificacionMultiple::MAXIMO_TRABAJADORES],
            'solicitante'             => ['required', 'string', 'max:150'],
            'correo'                  => ['required', 'email', 'max:150', 'confirmed'],
            'telefono'                => ['required', 'regex:/^\d{10}$/'],
            'domicilio_notificaciones' => ['required', 'string', 'max:255'],
            'observaciones'           => ['nullable', 'string', 'max:1000'],
            'archivo'                 => ['required', 'file', 'mimes:xlsx', 'max:10240'],
            'constancia'              => ['nullable', 'file', 'mimes:pdf', 'max:5120'],
            'declaracion'             => ['accepted'],
            'acepta_privacidad'       => ['accepted'],
        ], [
            'poder_folio.required'      => 'Escribe tu folio de representación patronal. Si no lo tienes, primero registra tu poder.',
            'fecha_propuesta.after'     => 'La fecha propuesta debe ser a partir de mañana.',
            'fecha_propuesta.before'    => 'La fecha propuesta no puede ser a más de 60 días.',
            'trabajadores_declarados.min' => 'La ratificación múltiple es para '.RatificacionMultiple::MINIMO_TRABAJADORES.' trabajadores o más.',
            'correo.confirmed'          => 'Los dos correos no coinciden.',
            'telefono.regex'            => 'El teléfono debe tener 10 dígitos.',
            'domicilio_notificaciones.required' => 'Escribe el domicilio para oír y recibir notificaciones.',
            'archivo.required'          => 'Adjunta el formato de ratificaciones múltiples en Excel.',
            'archivo.mimes'             => 'El formato debe ser un archivo de Excel (.xlsx).',
            'constancia.mimes'          => 'La constancia de situación fiscal debe ser PDF.',
            'declaracion.accepted'      => 'Debes aceptar la declaración bajo protesta de decir verdad.',
            'acepta_privacidad.accepted' => 'Debes aceptar el aviso de privacidad.',
        ]);

        // Lista negra de correos (Administración → Módulos).
        if (! $prueba && \App\Support\LimiteCitas::enListaNegra($datos['correo'])) {
            return back()->withInput()->withErrors(['correo' => \App\Support\LimiteCitas::MENSAJE_NEGRA]);
        }

        [$poder, $error] = CitaPatronal::poderElegible($datos['poder_folio']);
        if ($error) {
            return back()->withInput()->withErrors(['poder_folio' => $error]);
        }

        // El archivo se guarda aparte (no público) mientras se revisa.
        $token = (string) Str::uuid();
        $excel = $request->file('archivo')->storeAs(self::CARPETA.'/pendientes', $token.'.xlsx', 'local');
        $constancia = ! $prueba && $request->hasFile('constancia')
            ? $request->file('constancia')->storeAs(self::CARPETA.'/pendientes', $token.'-constancia.pdf', 'local')
            : null;

        $leido = RatificacionMultiple::leer(Storage::disk('local')->path($excel), (string) $poder->idAbogado);
        $n = count($leido['trabajadores']);
        if ($n && $n !== (int) $datos['trabajadores_declarados']) {
            $leido['errores'][] = 'Declaraste '.$datos['trabajadores_declarados'].' trabajadores, pero el Excel trae '.$n.'. Corrige uno de los dos.';
        }
        foreach (AgendaRatificacionMultiple::yaRegistrados($poder, $leido['trabajadores']) as $i => $aviso) {
            $leido['trabajadores'][$i]['avisos'][] = $aviso;
        }

        $valido = RatificacionMultiple::valido($leido);
        $agenda = $valido ? AgendaRatificacionMultiple::proponer($datos['delegacion'], $datos['fecha_propuesta'], $n) : null;
        $alcanza = $agenda && count($agenda['citas']) >= $n;

        unset($datos['archivo'], $datos['constancia'], $datos['correo_confirmation']);
        // En prueba se deja seguir aunque haya observaciones (para ver los documentos).
        if (($valido && $alcanza) || ($prueba && $n > 0)) {
            $primera = $agenda['citas'][0] ?? null;
            session([self::SESION => [
                'prueba'     => $prueba,
                'primera'    => $primera ? ['fecha' => (string) $primera['fecha'], 'hora' => (string) $primera['hora']] : null,
                // Para la prueba: las citas propuestas con su ratificador(a) (módulo y persona).
                'citas'      => $prueba ? collect($agenda['citas'] ?? [])->map(fn ($c) => [
                    'fecha'          => Carbon::parse($c['fecha'])->toDateString(),
                    'hora'           => substr((string) $c['hora'], 0, 5),
                    'modulo'         => $c['modulo']->nombre ?? null,
                    'ratificador_id' => $c['modulo']->user_id ?? null,
                    'ratificador'    => $c['modulo']->persona->name ?? null,
                ])->all() : null,
                'token'      => $token,
                'datos'      => $datos,
                'excel'      => $excel,
                'nombre'     => $request->file('archivo')->getClientOriginalName(),
                'constancia' => $constancia,
                'en'         => now()->timestamp,
            ]]);
        } else {
            Storage::disk('local')->delete(array_filter([$excel, $constancia]));
        }

        return view('ratificacion_multiple.revisar', [
            'datos'   => $datos,
            'poder'   => $poder,
            'leido'   => $leido,
            'valido'  => $valido,
            'agenda'  => $agenda,
            'alcanza' => $alcanza,
            'token'   => $token,
            'motivos' => RatificacionLote::MOTIVOS,
            'prueba'  => $prueba,
        ]);
    }

    public function confirmar(Request $request)
    {
        $pendiente = session(self::SESION);
        if (! $pendiente || $request->input('token') !== $pendiente['token'] || now()->timestamp - $pendiente['en'] > 3600) {
            return redirect()->route('ratificacion_multiple')->with('error', 'La revisión ya venció. Vuelve a subir tu formato.');
        }

        $datos = $pendiente['datos'];
        if (! empty($pendiente['prueba'])) {
            return $this->guardarPrueba($pendiente);
        }
        if (! self::EN_LINEA) {
            session()->forget(self::SESION);

            return redirect()->route('ratificacion_multiple');
        }
        [$poder, $error] = CitaPatronal::poderElegible($datos['poder_folio']);
        if ($error) {
            return redirect()->route('ratificacion_multiple')->with('error', $error);
        }
        $leido = RatificacionMultiple::leer(Storage::disk('local')->path($pendiente['excel']), (string) $poder->idAbogado);
        if (! RatificacionMultiple::valido($leido)) {
            return redirect()->route('ratificacion_multiple')->with('error', 'El formato ya no pasa la revisión. Vuelve a subirlo.');
        }

        // Los archivos pasan a la carpeta del lote.
        $destino = self::CARPETA.'/'.now()->format('Y').'/'.$pendiente['token'];
        Storage::disk('local')->move($pendiente['excel'], $destino.'/relacion_trabajadores.xlsx');
        $constancia = null;
        if ($pendiente['constancia']) {
            Storage::disk('local')->move($pendiente['constancia'], $constancia = $destino.'/constancia_situacion_fiscal.pdf');
        }

        // Si no se agenda, el archivo regresa a pendientes (por si se elige otra fecha).
        $regresar = function () use ($destino, $constancia, $pendiente) {
            Storage::disk('local')->move($destino.'/relacion_trabajadores.xlsx', $pendiente['excel']);
            if ($constancia) {
                Storage::disk('local')->move($constancia, $pendiente['constancia']);
            }
        };

        try {
            $lote = AgendaRatificacionMultiple::crear($datos, $leido, $poder, [
                'excel'        => $destino.'/relacion_trabajadores.xlsx',
                'excel_nombre' => $pendiente['nombre'],
                'constancia'   => $constancia,
            ], $request->ip(), $request->userAgent());
        } catch (\Throwable $e) {
            $regresar();
            throw $e;
        }

        if (is_string($lote)) {
            $regresar();

            return redirect()->route('ratificacion_multiple')->withInput($datos)->with('error', $lote);
        }

        session()->forget(self::SESION);

        try {
            Mail::to($lote->correo)->send(new RatificacionMultipleMail($lote, $this->pdf($lote)));
        } catch (\Throwable $e) {
            Log::error('No se envió el acuse de ratificación múltiple', ['lote' => $lote->folio, 'error' => $e->getMessage()]);
        }

        return redirect()->route('ratificacion_multiple.exito')->with('lote', $lote->id);
    }

    /**
     * Modo prueba: en lugar de agendar, guarda la solicitud como prueba de
     * Trámites > Ratificaciones Múltiples. No crea lote, citas ni correo.
     */
    private function guardarPrueba(array $pendiente)
    {
        abort_unless(self::puedeProbar(), 403);

        $datos = $pendiente['datos'];
        $leido = RatificacionMultiple::leer(Storage::disk('local')->path($pendiente['excel']), (string) $datos['poder_folio']);
        $archivo = RatificacionMultiplePruebasController::CARPETA.'/'.$pendiente['token'].'.xlsx';
        Storage::disk('local')->move($pendiente['excel'], $archivo);

        $poder = \App\Models\Poder::find((int) $datos['poder_folio']);
        $empresa = $poder ? trim(implode(' ', array_filter([$poder->nombres_patronal, $poder->primer_apellido_patronal, $poder->segundo_apellido_patronal]))) : null;
        $primera = $pendiente['primera'] ?? null;

        $prueba = RatificacionMultiplePrueba::desdeLeido($leido, [
            'user_id'        => auth()->id(),
            'delegacion'     => $datos['delegacion'],
            'fecha'          => $primera['fecha'] ?? $datos['fecha_propuesta'],
            'hora'           => $primera['hora'] ?? '09:00',
            'minutos'        => RatificacionMultiple::MINUTOS_CITA,
            'poder_folio'    => $datos['poder_folio'],
            'empresa'        => $leido['encabezado']['empresa'] ?: $empresa,
            'archivo'        => $archivo,
            'archivo_nombre' => $pendiente['nombre'],
            'solicitud'      => $datos,
        ]);
        \App\Support\RatificacionMultipleSimulacion::asignar($prueba, $pendiente['citas'] ?? null);
        session()->forget(self::SESION);

        return redirect()->route('rm_pruebas.ver', $prueba)
            ->with('aviso', 'Se guardó como prueba desde /ratificacion-multiple. No se agendó nada ni se envió correo.');
    }

    public function exito()
    {
        $lote = session('lote') ? RatificacionLote::with('renglones')->find(session('lote')) : null;
        if (! $lote) {
            return redirect()->route('ratificacion_multiple');
        }

        return view('ratificacion_multiple.exito', [
            'lote'  => $lote,
            'citas' => $this->citas($lote),
            'acuse' => URL::temporarySignedRoute('ratificacion_multiple.acuse', now()->addDays(30), ['lote' => $lote->id]),
            'solicitud' => URL::temporarySignedRoute('ratificacion_multiple.solicitud', now()->addDays(30), ['lote' => $lote->id]),
        ]);
    }

    /** El escrito de solicitud en PDF, con los datos capturados (liga firmada). */
    public function escrito(RatificacionLote $lote)
    {
        return response(\App\Support\SolicitudRatificacionMultiple::deLote($lote), 200, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="Solicitud '.$lote->folio.'.pdf"',
        ]);
    }

    /** Acuse en PDF (liga firmada que va en la página de éxito y en el correo). */
    public function acuse(RatificacionLote $lote)
    {
        return $this->pdf($lote)->stream('Acuse '.$lote->folio.'.pdf');
    }

    public function pdf(RatificacionLote $lote)
    {
        return Pdf::loadView('PDF.ratificacion_multiple_acuse', [
            'lote'      => $lote->loadMissing('renglones'),
            'citas'     => $this->citas($lote),
            'motivos'   => RatificacionLote::MOTIVOS,
            'direccion' => \App\Support\HorarioCitas::DIRECCIONES_SEDES[$lote->delegacion] ?? '',
        ])->setPaper('letter');
    }

    /** Las citas del lote, en el orden de los trabajadores. */
    private function citas(RatificacionLote $lote)
    {
        $porId = Recepcion::whereIn('id', $lote->renglones->pluck('recepcion_id')->filter())->get()->keyBy('id');

        return $lote->renglones->map(fn ($r) => ['trabajador' => $r, 'cita' => $porId->get($r->recepcion_id)])
            ->sortBy(fn ($x) => $x['cita'] ? $x['cita']->fecha->format('Y-m-d').' '.$x['cita']->hora->format('H:i').' '.str_pad($x['trabajador']->numero, 3, '0', STR_PAD_LEFT) : 'z')
            ->values();
    }
}
