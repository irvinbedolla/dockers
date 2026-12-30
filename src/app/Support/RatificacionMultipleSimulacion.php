<?php

namespace App\Support;

use App\Models\Poder;
use App\Models\RatificacionLote;
use App\Models\RatificacionLoteTrabajador;
use App\Models\RatificacionMultiplePrueba;
use App\Models\RatificacionMultiplePruebaTrabajador;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Documentos simulados de una prueba de Ratificación Múltiple.
 *
 * Usa las MISMAS plantillas que la ratificación real (convenio, acta de
 * audiencia, constancia de cumplimiento y el acuse del lote), pero con datos
 * armados en memoria a partir del Excel: no se guarda ni se lee ningún turno,
 * pago o concepto. Todo sale con la marca "SIMULACIÓN · SIN VALIDEZ".
 *
 * Lo que la ratificación real captura en ventanilla y el Excel no trae
 * (identificación del trabajador, horario, días de descanso) sale como
 * "[POR CAPTURAR]", para ver qué falta en el proceso final.
 *
 * asignar() simula el reparto: a cada trabajador, su cita con su
 * ratificador(a) (la agenda real de la sede, sólo leída: los mismos módulos
 * y horarios que usaría la solicitud en línea) y un(a) conciliador(a) al
 * azar; los conciliadores son más mientras más trabajadores haya.
 */
class RatificacionMultipleSimulacion
{
    public const DOCUMENTOS = [
        'convenio'   => 'Convenio de ratificación',
        'acta'       => 'Acta de audiencia',
        'constancia' => 'Constancia de cumplimiento',
        'incumplimiento' => 'Constancia de incumplimiento',
    ];

    private const POR_CAPTURAR = '[POR CAPTURAR]';

    /** Un(a) conciliador(a) por cada tantos trabajadores (y nunca menos que los que coinciden a la misma hora). */
    public const TRABAJADORES_POR_CONCILIADOR = 5;

    /** Delegado de la sede (sólo lectura, como lo busca el convenio real). */
    private const DELEGADOS_ESPECIALES = ['Zitácuaro' => 11, 'Lázaro Cárdenas' => 43, 'Sahuayo' => 26];

    private const IDENTIFICACIONES = [
        'Credencial de elector' => 'Instituto Nacional Electoral',
        'Pasaporte'             => 'Secretaria de Relaciones Exteriores',
        'Cédula profesional'    => 'Autoridad Correspondiente',
        'Licencia de conducir'  => 'Autoridad Correspondiente',
        'Credencial de inapam'  => 'Instituto Nacional de las Personas Adultas Mayores',
        'Cartilla militar'      => 'Secretaria de la Defensa Nacional',
        'Documento migratorio'  => 'Instituto Nacional de Migración',
        'Constancia de identidad' => 'Autoridad Correspondiente',
        'Otro'                  => 'Autoridad Correspondiente',
    ];

    // ------------------------------------------------------------ PDF sueltos

    /** Un documento de un trabajador, en PDF (binario). */
    public static function documento(RatificacionMultiplePrueba $prueba, RatificacionMultiplePruebaTrabajador $t, string $tipo): string
    {
        $d = self::datos($prueba, $t);
        $html = match ($tipo) {
            'convenio'   => view('PDF/convenioRatificacion', $d['convenio'])->render(),
            'acta'       => view('PDF/ActaAudiencia', $d['acta'])->render(),
            'constancia' => view('PDF/ConstanciaCumplimiento', $d['constancia'])->render(),
            'incumplimiento' => view('PDF/Incumplimiento', $d['incumplimiento'])->render(),
        };

        return self::conMarca($html, 'a4');
    }

    /** Todos los documentos de un trabajador, en un solo PDF. */
    public static function trabajador(RatificacionMultiplePrueba $prueba, RatificacionMultiplePruebaTrabajador $t): string
    {
        return UnirPdf::unir(array_map(fn ($tipo) => self::documento($prueba, $t, $tipo), array_keys(self::DOCUMENTOS)));
    }

    /** Acuse del lote, con la plantilla real del acuse en línea. */
    public static function acuse(RatificacionMultiplePrueba $prueba): string
    {
        $prueba->loadMissing('renglones');
        $sol = $prueba->solicitud ?? [];
        $lote = new RatificacionLote();
        $lote->forceFill([
            'folio'                   => $prueba->folio,
            'delegacion'              => $prueba->delegacion,
            'poder_folio'             => $prueba->poder_folio ?: self::POR_CAPTURAR,
            'empresa'                 => $prueba->empresa,
            'domicilio'               => $prueba->encabezado['domicilio'] ?? null,
            'archivo_nombre'          => $prueba->archivo_nombre,
            'correo'                  => $sol['correo'] ?? 'correo@empresa (simulado)',
            'telefono'                => $sol['telefono'] ?? '—',
            'solicitante'             => $sol['solicitante'] ?? 'SOLICITANTE DE PRUEBA',
            'motivo'                  => $sol['motivo'] ?? 'terminacion',
            'fecha_propuesta'         => Carbon::parse($sol['fecha_propuesta'] ?? $prueba->fecha_audiencia),
            'trabajadores'            => $prueba->renglones->count(),
            'trabajadores_declarados' => $sol['trabajadores_declarados'] ?? $prueba->renglones->count(),
            'monto_total'             => $prueba->monto_total,
            'observaciones'           => trim(($sol['observaciones'] ?? '').' (Documento de prueba: no es una solicitud real.)'),
            'declaracion_at'          => $prueba->created_at,
        ]);
        $lote->created_at = $prueba->created_at;
        $renglones = $prueba->renglones->map(function ($r) {
            $x = new RatificacionLoteTrabajador();
            $x->forceFill([
                'numero'          => $r->numero,
                'nombre_completo' => $r->nombre_completo,
                'puesto'          => $r->datos['puesto'] ?? '',
                'neto'            => $r->datos['neto'] ?? 0,
            ]);

            return $x;
        });
        $lote->setRelation('renglones', $renglones);
        $citas = $prueba->renglones->values()->map(function ($r, $i) use ($prueba, $renglones) {
            $c = self::cita($prueba, $r);

            return [
                'trabajador' => $renglones[$i],
                'cita'       => (object) [
                    'folio_cita' => 'SIM-'.str_pad((string) $prueba->id, 4, '0', STR_PAD_LEFT).'-'.str_pad((string) $r->numero, 3, '0', STR_PAD_LEFT),
                    'fecha'      => $c['fecha'],
                    'hora'       => $c['hora'],
                ],
            ];
        })->sortBy(fn ($x) => $x['cita']->fecha->format('Y-m-d').' '.$x['cita']->hora->format('H:i').' '.str_pad((string) $x['trabajador']->numero, 3, '0', STR_PAD_LEFT))->values();

        $html = view('PDF.ratificacion_multiple_acuse', [
            'lote'      => $lote,
            'citas'     => $citas,
            'motivos'   => RatificacionLote::MOTIVOS,
            'direccion' => HorarioCitas::DIRECCIONES_SEDES[$prueba->delegacion] ?? '',
        ])->render();

        return self::conMarca($html, 'letter');
    }

    /** Todo el lote: solicitud, acuse y, por cada trabajador, sus tres documentos. */
    public static function lote(RatificacionMultiplePrueba $prueba): string
    {
        $prueba->loadMissing('renglones');
        $pdfs = [SolicitudRatificacionMultiple::dePrueba($prueba), self::acuse($prueba)];
        foreach ($prueba->renglones as $t) {
            foreach (array_keys(self::DOCUMENTOS) as $tipo) {
                $pdfs[] = self::documento($prueba, $t, $tipo);
            }
        }

        return UnirPdf::unir($pdfs);
    }

    // ------------------------------------------------------------ datos falsos

    /**
     * Cita simulada del trabajador: fecha y hora (Carbon), ratificador(a),
     * módulo y conciliador(a). Las pruebas anteriores al reparto aleatorio
     * caen a una cita cada tantos minutos y al conciliador único que tenían.
     */
    public static function cita(RatificacionMultiplePrueba $prueba, RatificacionMultiplePruebaTrabajador $t): array
    {
        $s = $t->datos['simulacion'] ?? null;
        if ($s) {
            return [
                'fecha'       => Carbon::parse($s['fecha'])->startOfDay(),
                'hora'        => Carbon::parse($s['fecha'].' '.$s['hora']),
                'ratificador' => $s['ratificador'] ?? null,
                'modulo'      => $s['modulo'] ?? null,
                'conciliador' => $s['conciliador'] ?? null,
            ];
        }
        $prueba->loadMissing('renglones');
        $i = max(0, (int) $prueba->renglones->search(fn ($x) => $x->id === $t->id));
        $hora = Carbon::parse($prueba->fecha_audiencia->toDateString().' '.$prueba->hora_inicio)->addMinutes($i * max(1, (int) $prueba->minutos));

        return ['fecha' => $prueba->fecha_audiencia->copy(), 'hora' => $hora, 'ratificador' => null, 'modulo' => null, 'conciliador' => $prueba->conciliador_nombre];
    }

    /**
     * Reparte citas, ratificadores y conciliadores al azar y lo guarda en
     * cada renglón (datos.simulacion). Nada de esto se guarda en la agenda.
     *
     * @param array|null $citas las que propuso la agenda en /ratificacion-multiple
     *                          ([fecha, hora, modulo, ratificador_id, ratificador]); si no vienen, se calculan
     */
    public static function asignar(RatificacionMultiplePrueba $prueba, ?array $citas = null): void
    {
        $prueba->load('renglones');
        $n = $prueba->renglones->count();
        if ($n === 0) {
            return;
        }
        $desde = $prueba->fecha_audiencia->toDateString();

        // 1. Citas y ratificadores: los de la agenda real de la sede (sólo se lee).
        if (! $citas || count($citas) < $n) {
            $agenda = rescue(fn () => AgendaRatificacionMultiple::proponer($prueba->delegacion, $desde, $n), null, false);
            $citas = collect($agenda['citas'] ?? [])->map(fn ($c) => [
                'fecha'          => Carbon::parse($c['fecha'])->toDateString(),
                'hora'           => substr((string) $c['hora'], 0, 5),
                'modulo'         => $c['modulo']->nombre ?? null,
                'ratificador_id' => $c['modulo']->user_id ?? null,
                'ratificador'    => $c['modulo']->persona->name ?? null,
            ])->all();
        }
        // Sin agenda (sede sin módulos u horarios): auxiliares de la sede al azar, hasta 3 a la misma hora.
        if (count($citas) < $n) {
            $auxiliares = self::personas('Auxiliar', $prueba->delegacion);
            $porHora = max(1, min(AgendaRatificacionMultiple::POR_HORARIO, $auxiliares->count() ?: AgendaRatificacionMultiple::POR_HORARIO));
            $citas = [];
            for ($i = 0; $i < $n; $i++) {
                $aux = $auxiliares->isNotEmpty() ? $auxiliares[$i % $auxiliares->count()] : null;
                $citas[] = [
                    'fecha'          => $desde,
                    'hora'           => Carbon::parse($desde.' 09:00')->addMinutes(intdiv($i, $porHora) * RatificacionMultiple::MINUTOS_CITA)->format('H:i'),
                    'modulo'         => null,
                    'ratificador_id' => $aux['id'] ?? null,
                    'ratificador'    => $aux['name'] ?? 'AUXILIAR DE PRUEBA '.(($i % $porHora) + 1),
                ];
            }
        }
        $citas = array_values(array_slice($citas, 0, $n));

        // 2. Conciliadores al azar: uno por cada TRABAJADORES_POR_CONCILIADOR y al menos tantos como
        //    trabajadores coincidan a la misma hora (para que nadie tenga dos a la vez).
        $simultaneos = max(array_count_values(array_map(fn ($c) => $c['fecha'].' '.$c['hora'], $citas)));
        $querer = max((int) ceil($n / self::TRABAJADORES_POR_CONCILIADOR), $simultaneos);
        $pool = self::personas('Conciliador', $prueba->delegacion);
        $conciliadores = $pool->isNotEmpty()
            ? $pool->take($querer)->values()
            : collect(range(1, $querer))->map(fn ($k) => ['id' => null, 'name' => 'CONCILIADOR(A) DE PRUEBA '.$k]);

        // Se recorren las citas en orden; a la misma hora, conciliadores distintos.
        $orden = array_keys($citas);
        usort($orden, fn ($a, $b) => strcmp($citas[$a]['fecha'].$citas[$a]['hora'], $citas[$b]['fecha'].$citas[$b]['hora']) ?: $a <=> $b);
        $k = 0;
        foreach ($orden as $i) {
            $citas[$i]['conciliador_id'] = $conciliadores[$k % $conciliadores->count()]['id'];
            $citas[$i]['conciliador'] = $conciliadores[$k % $conciliadores->count()]['name'];
            $k++;
        }

        foreach ($prueba->renglones->values() as $i => $r) {
            $datos = $r->datos;
            $datos['simulacion'] = $citas[$i];
            $r->update(['datos' => $datos]);
        }
        $primera = collect($citas)->sortBy(fn ($c) => $c['fecha'].' '.$c['hora'])->first();
        $prueba->update([
            'fecha_audiencia'    => $primera['fecha'],
            'hora_inicio'        => $primera['hora'].':00',
            'minutos'            => RatificacionMultiple::MINUTOS_CITA,
            'conciliador_nombre' => $conciliadores->count().' asignados al azar',
        ]);
    }

    /** Personas con ese rol en la sede (si no hay, de cualquier sede), revueltas. */
    private static function personas(string $rol, string $sede): Collection
    {
        $todos = rescue(fn () => User::whereHas('roles', fn ($q) => $q->where('name', $rol))->get(['id', 'name', 'delegacion']), collect(), false);
        $deSede = $todos->filter(fn ($u) => mb_strtolower(trim((string) $u->delegacion)) === mb_strtolower($sede));

        return ($deSede->isNotEmpty() ? $deSede : $todos)->shuffle()->map(fn ($u) => ['id' => $u->id, 'name' => $u->name])->values();
    }

    /** NUE de muestra: con PRUEBA al frente para que no se confunda con uno real. */
    public static function nue(RatificacionMultiplePrueba $prueba, RatificacionMultiplePruebaTrabajador $t): string
    {
        $sede = FolioCita::SEDES[$prueba->delegacion] ?? 'SIM';

        return 'PRUEBA/'.$sede.'/RAT/'.$prueba->created_at->year.'/'.str_pad((string) $prueba->id, 4, '0', STR_PAD_LEFT).'-'.str_pad((string) $t->numero, 3, '0', STR_PAD_LEFT);
    }

    /** Variables de cada plantilla, como las arma TurnosController para una ratificación real. */
    private static function datos(RatificacionMultiplePrueba $prueba, RatificacionMultiplePruebaTrabajador $t): array
    {
        $prueba->loadMissing('renglones');
        $r = $t->datos;
        $cita = self::cita($prueba, $t);
        $hora = $cita['hora'];
        // Fecha de captura de los documentos: el día que se subió el Excel (la cita
        // de la agenda se muestra aparte, en la tabla y en el acuse).
        $fechaCaptura = $prueba->created_at->copy()->startOfDay();
        $partes = CitaPatronal::desglosarNombre($t->nombre_completo);
        $empresa = $prueba->empresa ?: self::POR_CAPTURAR;
        $dom = $prueba->encabezado['domicilio'] ?? [];
        $salario = (float) ($r['salario_diario'] ?? 0);
        $anios = ! empty($r['fecha_ingreso']) && ! empty($r['fecha_termino'])
            ? (int) Carbon::parse($r['fecha_ingreso'])->diffInYears(Carbon::parse($r['fecha_termino'])) : 0;

        $solicitud = (object) [
            'id'                       => $t->id,
            'NUE'                      => self::nue($prueba, $t),
            'delegacion'               => $prueba->delegacion,
            'fecha'                    => $fechaCaptura->toDateString(),
            'hora'                     => $hora->format('H:i'),
            'trabajador'               => $partes['nombre'] ?? $t->nombre_completo,
            'primero_trabajador'       => $partes['primer_apellido'] ?? null,
            'segundo_trabajador'       => $partes['segundo_apellido'] ?? null,
            'empresa'                  => $empresa,
            'nombre_empresa'           => $empresa,
            'primero_empresa'          => null,
            'segundo_empresa'          => null,
            'primera_empresa'          => null,
            'segunda_empresa'          => null,
            'tipo_identificacion'      => 'Credencial de elector',
            'num_identificacion'       => self::POR_CAPTURAR,
            'fecha_inicio'             => $r['fecha_ingreso'] ?? null,
            'fecha_termino'            => $r['fecha_termino'] ?? null,
            'categoria'                => $r['puesto'] ?? '',
            'salario'                  => $salario,
            'frecuencia'               => 'Diario',
            'vacaciones_dias'          => RatificacionMultiple::diasVacaciones(min($anios, 40)),
            'aguinaldo_dias'           => $r['aguinaldo_dias'] ?? 15,
            'Otras'                    => implode(', ', array_map(fn ($o) => $o['tipo'], $r['otras'] ?? [])) ?: null,
            'horario'                  => self::POR_CAPTURAR,
            'comida'                   => self::POR_CAPTURAR,
            'tipo_vialidad'            => '',
            'calle'                    => $dom['calle'] ?? self::POR_CAPTURAR,
            'num_ext'                  => $dom['numero'] ?? '',
            'n_int'                    => null,
            'colonia'                  => $dom['colonia'] ?? self::POR_CAPTURAR,
            'codigo_postal'            => $dom['cp'] ?? self::POR_CAPTURAR,
            'resolucion_justificacion' => null,
            'resolucion_primera'       => null,
            'resolucion_segunda'       => null,
            'resolucion_trabajadores'  => null,
            'tipo_solicitud'           => null,
            'fecha_conclucion'         => null,
            'monto'                    => $r['neto'] ?? 0,
        ];

        // Conceptos del Excel → prestaciones; el impuesto → deducción.
        $n = 0;
        $prestaciones = new Collection();
        foreach (RatificacionMultiple::NOMBRES as $clave => $nombre) {
            $monto = (float) ($r['conceptos'][$clave] ?? 0);
            if ($monto > 0) {
                $prestaciones->push((object) ['id' => ++$n, 'descripcion' => mb_strtoupper($nombre), 'monto' => $monto]);
            }
        }
        foreach ($r['otras'] ?? [] as $o) {
            $prestaciones->push((object) ['id' => ++$n, 'descripcion' => $o['tipo'] ?: 'OTRA PRESTACIÓN', 'monto' => (float) $o['monto']]);
        }
        $deducciones = new Collection();
        if ((float) ($r['impuesto'] ?? 0) > 0) {
            $deducciones->push((object) ['id' => ++$n, 'descripcion' => 'IMPUESTO A RETENER', 'monto' => (float) $r['impuesto']]);
        }
        $letra = fn ($v) => MontoEnLetras::texto($v, true);
        $conceptosTexto = $prestaciones->mapWithKeys(fn ($c) => [$c->id => $letra($c->monto)])->all();
        $deduccionesTexto = $deducciones->mapWithKeys(fn ($c) => [$c->id => $letra($c->monto)])->all();
        $neto = round((float) $prestaciones->sum('monto') - (float) $deducciones->sum('monto'), 2);

        // Un solo pago, el día de la audiencia (así lo propone el formato).
        $pago = (object) [
            'id_solicitud' => $t->id,
            'descripcion'  => 'Pago 1',
            'fecha'        => $fechaCaptura->toDateString(),
            'hora'         => $hora->format('H:i'),
            'monto'        => $neto,
            'observaciones' => 'Pago en una sola exhibición (simulado)',
            'fecha_conclucion' => $fechaCaptura->toDateString(),
            'updated_at'   => $fechaCaptura->copy()->setTimeFrom($hora),
        ];
        $pagos = new Collection([$pago]);

        $conciliador = (object) ['name' => $cita['conciliador'] ?: 'CONCILIADOR(A) DE PRUEBA'];
        $abogado = self::abogado($prueba);
        $delegado = self::delegado($prueba->delegacion);

        $comun = [
            'id' => $t->id, 'solicitud' => $solicitud, 'conciliador' => $conciliador,
            'inicialesConcluye' => '', 'etiquetaIniciales' => '',
        ];
        $identS = self::IDENTIFICACIONES[$solicitud->tipo_identificacion] ?? 'Autoridad Correspondiente';
        $identP = self::IDENTIFICACIONES[$abogado->tipo_identificacion] ?? 'Autoridad Correspondiente';

        return [
            'convenio' => $comun + [
                'dias_descanso'   => self::POR_CAPTURAR,
                'salario_diario'  => $salario,
                'salario_mensual' => $salario * 30,
                'pagos'           => $pagos,
                'diarioTexto'     => $letra($salario),
                'mensualTexto'    => $letra($salario * 30),
                'montoTexto'      => $letra($neto),
                'conceptosTexto'  => $conceptosTexto,
                'deduccionesTexto' => $deduccionesTexto,
                'pagosDif'        => (object) ['C_pagos' => 1],
                'abogado'         => $abogado,
                'municipioEmpresa' => $dom['municipio'] ?? self::POR_CAPTURAR,
                'estadoEmpresa'   => $dom['estado'] ?? 'MICHOACÁN',
                'pagoTotal'       => $neto,
                'montoConvenio'   => $neto,
                'descripcionIdentificacionS' => $identS,
                'descripcionIdentificacionP' => $identP,
                'prestaciones'    => $prestaciones,
                'deducciones'     => $deducciones,
                'delegado'        => $delegado,
            ],
            'acta' => $comun + [
                'prestaciones'     => $prestaciones,
                'deducciones'      => $deducciones,
                'deduccionesTexto' => $deduccionesTexto,
                'conceptosTexto'   => $conceptosTexto,
                'pagoTotal'        => $neto,
                'descripcionIdentificacionS' => $identS,
                'descripcionIdentificacionP' => $identP,
                'abogado'          => $abogado,
            ],
            'constancia' => $comun + [
                'pagos'    => $pagos,
                'delegado' => $delegado,
            ],
            'incumplimiento' => $comun + [
                'salario_diario' => $salario,
                'pagos'          => $pago,
            ],
        ];
    }

    /**
     * Parte empleadora: si se dio un folio de representación que existe, se
     * leen sus datos (sólo lectura); si no, un representante de muestra.
     */
    private static function abogado(RatificacionMultiplePrueba $prueba): object
    {
        $poder = $prueba->poder_folio ? Poder::find($prueba->poder_folio) : null;
        if ($poder) {
            $a = (object) $poder->getAttributes();
            $a->tipo_identificacion = $a->tipo_identificacion ?? 'Credencial de elector';

            return $a;
        }

        return (object) [
            'reprecentante'                  => 'Si',
            'tipo'                           => 'Moral',
            'nombres_patronal'               => $prueba->empresa ?: self::POR_CAPTURAR,
            'primer_apellido_patronal'       => null,
            'segundo_apellido_patronal'      => null,
            'nombre_representante'           => 'REPRESENTANTE LEGAL',
            'primer_apellido_representante'  => 'DE',
            'segundo_apellido_representante' => 'PRUEBA',
            'tipo_identificacion'            => 'Credencial de elector',
            'num_identificacion'             => self::POR_CAPTURAR,
            'descipcion_poder'               => 'lo acredita con el poder del folio de representación patronal '.self::POR_CAPTURAR,
        ];
    }

    private static function delegado(string $sede): object
    {
        $u = rescue(fn () => isset(self::DELEGADOS_ESPECIALES[$sede])
            ? User::select('id', 'name')->find(self::DELEGADOS_ESPECIALES[$sede])
            : User::where('delegacion', $sede)->whereHas('roles', fn ($q) => $q->where('name', 'Delegado'))->select('users.id', 'users.name')->first(), null, false);

        return (object) ['name' => $u->name ?? 'DELEGADO(A) DE PRUEBA'];
    }

    // ------------------------------------------------------------ dompdf

    /** Renderiza con la marca de agua de simulación en todas las hojas. */
    public static function conMarca(string $html, string $papel = 'a4'): string
    {
        $marca = '<div style="position: fixed; top: 0; left: 0; right: 0; z-index: 1000; background: #B42318; color: #fff; '
            .'font-family: DejaVu Sans, sans-serif; font-size: 9px; font-weight: bold; text-align: center; padding: 3px 0; letter-spacing: 1px;">'
            .'DOCUMENTO DE PRUEBA · RATIFICACIÓN MÚLTIPLE SIMULADA · SIN VALIDEZ OFICIAL</div>'
            .'<div style="position: fixed; top: 42%; left: -10%; right: -10%; z-index: 1000; text-align: center; '
            .'font-family: DejaVu Sans, sans-serif; font-size: 78px; font-weight: bold; color: #B42318; opacity: 0.12; transform: rotate(-35deg);">'
            .'SIMULACIÓN</div>';
        $html = preg_replace('/<body([^>]*)>/i', '<body$1>'.$marca, $html, 1, $hecho);
        if (! $hecho) {
            $html = $marca.$html;
        }

        return Pdf::loadHTML($html)
            ->setPaper($papel, 'portrait')
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isPhpEnabled', true)
            ->output();
    }
}
