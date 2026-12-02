<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Diagnóstico del módulo de poderes (abogados / historial_abogados) para
 * dimensionar Poderes v2. SÓLO LEE: no escribe nada en la BD ni en archivos.
 *
 *   1. Tamaño por tipo y estatus.
 *   2. Un mismo RFC en varios folios: con el mismo representante (duplicado)
 *      o con representantes distintos ("Agregar representante" crea folio).
 *   3. Largo del RFC por tipo (física 13, moral 12).
 *   4. El mismo nombre escrito distinto (comillas, puntos, acentos, régimen
 *      de capital), con una clave aproximada como la que usará v2.
 *   5. Caracteres fuera de los permitidos en los nombres.
 *   6. Trámites (ratificaciones y citados) cuya foto del historial es de
 *      otro poder, no existe o falta.
 *   7. Folios creados con "Agregar representante" y poderes sin ningún uso.
 *
 *   php artisan poderes:diagnostico               con 10 ejemplos por punto
 *   php artisan poderes:diagnostico --muestras=0  sólo conteos (para compartir)
 *
 * Los ejemplos traen folios, nombres y RFC: son datos personales.
 */
class DiagnosticoPoderes extends Command
{
    protected $signature = 'poderes:diagnostico {--muestras=10 : Ejemplos por punto (0 = sólo conteos)}';

    protected $description = 'Sólo lectura: tamaño, duplicados y errores de historial del módulo de poderes';

    // RFC genéricos del SAT (público en general, extranjero): no son duplicados.
    private const RFC_GENERICOS = ['XAXX010101000', 'XEXX010101000'];

    // Lo que se permite en un nombre tal como se imprime (con acentos).
    private const NO_PERMITIDO = '/[^A-ZÁÉÍÓÚÜÑ0-9&.,\- ]/u';

    private const SIN_ACENTO = [
        'Á' => 'A', 'É' => 'E', 'Í' => 'I', 'Ó' => 'O', 'Ú' => 'U', 'Ü' => 'U',
        'À' => 'A', 'È' => 'E', 'Ì' => 'I', 'Ò' => 'O', 'Ù' => 'U',
        'Ä' => 'A', 'Ë' => 'E', 'Ï' => 'I', 'Ö' => 'O',
        'Â' => 'A', 'Ê' => 'E', 'Î' => 'I', 'Ô' => 'O', 'Û' => 'U',
    ];

    // Régimen de capital al final del nombre, ya sin puntos: "SA DE CV",
    // "S DE RL DE CV", "SAPI DE CV", "SC", "AC", "SOCIEDAD ANONIMA..."
    private const REGIMEN = '/\s(?:S ?A ?P ?I|S ?A ?B|S ?A ?S|S ?A|S ?C ?DE ?R ?L|S ?C|A ?C|I ?A ?P|A ?B ?P|S ?DE ?R ?L|S ?P ?R ?DE ?R ?L'
        .'|SOCIEDAD ANONIMA(?: PROMOTORA DE INVERSION| BURSATIL)?|SOCIEDAD CIVIL|ASOCIACION CIVIL'
        .'|SOCIEDAD(?: COOPERATIVA)? DE RESPONSABILIDAD LIMITADA)(?: DE (?:C ?V|R ?L|I ?P|R ?I|CAPITAL VARIABLE))*$/u';

    private const CAMPOS_NOMBRE = [
        'nombres_patronal', 'primer_apellido_patronal', 'segundo_apellido_patronal',
        'nombre_representante', 'primer_apellido_representante', 'segundo_apellido_representante',
    ];

    private int $muestras;

    public function handle(): int
    {
        $this->muestras = max(0, (int) $this->option('muestras'));

        $this->tamano();
        $this->revisarPoderes();
        $this->fotosDeTramites();
        $this->representantesYSinUso();

        $this->newLine();
        $this->info('Listo. No se modificó nada.');

        return self::SUCCESS;
    }

    private function tamano(): void
    {
        $this->titulo('1. Tamaño');

        $filas = DB::table('abogados')->select('tipo', 'estatus')->selectRaw('COUNT(*) as total')
            ->groupBy('tipo', 'estatus')->orderBy('tipo')->orderBy('estatus')->get();

        $this->table(['Tipo', 'Estatus', 'Folios'], $filas->map(fn ($f) => [$f->tipo ?? '(vacío)', $f->estatus ?? '(vacío)', $f->total])->all());
        $this->line(sprintf('Folios: %d · fotos en historial_abogados: %d · folio más alto: %d',
            $filas->sum('total'), DB::table('historial_abogados')->count(), (int) DB::table('abogados')->max('idAbogado')));
    }

    /** Puntos 2 a 5: una sola pasada por abogados, de 2000 en 2000. */
    private function revisarPoderes(): void
    {
        $porRfc = [];        // rfc => [folio => representante]
        $largos = [];        // tipo|largo => folios
        $porClave = [];      // clave => [folio => [nombre, rfc]]
        $porCurp = [];       // curp de persona física => [folios]
        $genericos = 0;
        $raros = [];         // [folio, campo, valor]
        $foliosRaros = [];
        $caracteres = [];    // etiqueta => veces
        $espacios = 0;

        $consulta = DB::table('abogados')->select(array_merge(
            ['idAbogado', 'tipo', 'rfc_patronal', 'curp_patronal', 'curp_representante'], self::CAMPOS_NOMBRE));

        foreach ($consulta->lazyById(2000, 'idAbogado') as $p) {
            $folio = (int) $p->idAbogado;
            $nombre = $this->unir([$p->nombres_patronal, $p->primer_apellido_patronal, $p->segundo_apellido_patronal]);

            $rfc = mb_strtoupper(preg_replace('/[\s\-]+/u', '', (string) $p->rfc_patronal), 'UTF-8');
            $llave = ($p->tipo ?: '(vacío)').'|'.mb_strlen($rfc, 'UTF-8');
            $largos[$llave] = ($largos[$llave] ?? 0) + 1;

            if (in_array($rfc, self::RFC_GENERICOS, true)) {
                $genericos++;
            } elseif ($rfc !== '') {
                $porRfc[$rfc][$folio] = $this->representante($p);
            }

            if ($p->tipo === 'Fisica') {
                $curp = mb_strtoupper(preg_replace('/\s+/u', '', (string) $p->curp_patronal), 'UTF-8');
                if ($curp !== '') {
                    $porCurp[$curp][] = $folio;
                }
            }

            $clave = $this->claveCanonica($nombre);
            if ($clave !== '') {
                $porClave[$clave][$folio] = [$nombre, $rfc];
            }

            foreach (self::CAMPOS_NOMBRE as $campo) {
                $valor = (string) $p->{$campo};
                if ($valor === '') {
                    continue;
                }
                if ($valor !== trim($valor) || str_contains($valor, '  ')) {
                    $espacios++;
                }
                if (preg_match_all(self::NO_PERMITIDO, $valor, $m)) {
                    foreach ($m[0] as $c) {
                        $etiqueta = $this->etiqueta($c);
                        $caracteres[$etiqueta] = ($caracteres[$etiqueta] ?? 0) + 1;
                    }
                    $foliosRaros[$folio] = true;
                    $raros[] = [$folio, $campo, json_encode($valor, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)];
                }
            }
        }

        $this->reporteRfc($porRfc, $porCurp, $genericos);
        $this->reporteLargos($largos);
        $this->reporteClaves($porClave);
        $this->reporteCaracteres($caracteres, $raros, count($foliosRaros), $espacios);
    }

    private function reporteRfc(array $porRfc, array $porCurp, int $genericos): void
    {
        $this->titulo('2. Un mismo RFC en varios folios');

        $grupos = array_filter($porRfc, fn ($folios) => count($folios) > 1);
        $puros = array_filter($grupos, fn ($folios) => count(array_unique($folios)) === 1);
        $folios = array_sum(array_map('count', $grupos));

        $this->line(sprintf('RFC repetidos: %d, en %d folios (sobran %d si queda uno por RFC).', count($grupos), $folios, $folios - count($grupos)));
        $this->line(sprintf('  · con el mismo representante (duplicado tal cual): %d', count($puros)));
        $this->line(sprintf('  · con representantes distintos (un folio por representante): %d', count($grupos) - count($puros)));
        $this->line(sprintf('RFC genérico XAXX/XEXX (no se cuentan arriba): %d folios', $genericos));

        $curps = array_filter($porCurp, fn ($f) => count($f) > 1);
        $this->line(sprintf('Personas físicas con la misma CURP en varios folios: %d (%d folios)', count($curps), array_sum(array_map('count', $curps))));

        if ($this->muestras) {
            uasort($grupos, fn ($a, $b) => count($b) <=> count($a));
            $this->table(['RFC', 'Folios', 'Representantes distintos', 'Cuáles'], collect($grupos)->take($this->muestras)
                ->map(fn ($f, $rfc) => [$rfc, count($f), count(array_unique($f)), $this->lista(array_keys($f))])->values()->all());
        }
    }

    private function reporteLargos(array $largos): void
    {
        $this->titulo('3. Largo del RFC por tipo (física 13, moral 12)');

        ksort($largos);
        $this->table(['Tipo', 'Caracteres', 'Folios', ''], collect($largos)->map(function ($total, $llave) {
            [$tipo, $largo] = explode('|', $llave);
            $correcto = ($tipo === 'Fisica' && $largo === '13') || ($tipo === 'Moral' && $largo === '12');

            return [$tipo, $largo, $total, $correcto ? 'bien' : ($largo === '0' ? 'sin RFC' : 'REVISAR')];
        })->values()->all());
    }

    private function reporteClaves(array $porClave): void
    {
        $this->titulo('4. El mismo nombre escrito distinto (clave aproximada)');

        $grupos = array_filter($porClave, fn ($folios) => count($folios) > 1);
        $folios = array_sum(array_map('count', $grupos));
        $conRfcDistinto = array_filter($grupos, fn ($f) => count(array_unique(array_filter(array_column($f, 1)))) > 1);

        $this->line(sprintf('Nombres repetidos: %d, en %d folios.', count($grupos), $folios));
        $this->line(sprintf('  · con RFC distinto entre sí (¿homónimos o RFC mal capturado?): %d', count($conRfcDistinto)));
        $this->line('La clave quita acentos, comillas, puntos, espacios y el régimen de capital. Es aproximada: revisar antes de unir.');

        if ($this->muestras) {
            uasort($grupos, fn ($a, $b) => count($b) <=> count($a));
            $this->table(['Folios', 'Cuáles', 'Cómo está escrito'], collect($grupos)->take($this->muestras)
                ->map(fn ($f) => [count($f), $this->lista(array_keys($f)), $this->lista(array_unique(array_column($f, 0)), 4, ' | ')])->values()->all());
        }
    }

    private function reporteCaracteres(array $caracteres, array $raros, int $folios, int $espacios): void
    {
        $this->titulo('5. Caracteres no permitidos en nombres (patronal y representante)');

        $this->line(sprintf('Folios con algún carácter fuera de A-Z, acentos, Ñ, 0-9, & . , - y espacio: %d', $folios));
        $this->line(sprintf('Campos con espacios de más (al inicio, al final o dobles): %d', $espacios));

        arsort($caracteres);
        if ($caracteres) {
            $this->table(['Carácter', 'Veces'], collect($caracteres)->map(fn ($n, $c) => [$c, $n])->values()->all());
        }
        if ($this->muestras && $raros) {
            $this->table(['Folio', 'Campo', 'Valor (\t = tabulador, \n = salto)'], array_slice(array_reverse($raros), 0, $this->muestras));
        }
    }

    /** Punto 6: id_historial de ratificaciones (turnos) y citados (seer_citados). */
    private function fotosDeTramites(): void
    {
        $this->titulo('6. Foto del historial (id_historial) de cada trámite');

        $ultimas = DB::table('historial_abogados')->select('id_abogado')->selectRaw('MAX(id) as ultima')->groupBy('id_abogado');
        $tramites = [
            ['turnos',       'idAbogado',  'Ratificaciones', "CONCAT('ratificación ', t.id)"],
            ['seer_citados', 'id_abogado', 'Citados',        "CONCAT('citado ', t.id, ' · solicitud ', t.id_solicitud)"],
        ];

        $filas = [];
        $ejemplos = [];
        foreach ($tramites as [$tabla, $poder, $nombre, $referencia]) {
            $base = fn () => DB::table("{$tabla} as t")->where("t.{$poder}", '>', 0);
            $deOtro = fn () => $base()->join('historial_abogados as h', 'h.id', '=', 't.id_historial')->whereColumn('h.id_abogado', '<>', "t.{$poder}");

            $filas[] = [
                $nombre,
                $base()->count(),
                $deOtro()->count(),
                $base()->whereNotNull('t.id_historial')->leftJoin('historial_abogados as h', 'h.id', '=', 't.id_historial')->whereNull('h.id')->count(),
                $base()->whereNull('t.id_historial')->count(),
                $base()->join('historial_abogados as h', 'h.id', '=', 't.id_historial')->whereColumn('h.id_abogado', "t.{$poder}")
                    ->joinSub($ultimas, 'u', 'u.id_abogado', '=', "t.{$poder}")->whereColumn('t.id_historial', '<', 'u.ultima')->count(),
            ];

            if ($this->muestras) {
                $ejemplos = array_merge($ejemplos, $deOtro()->orderByDesc('t.id')->limit($this->muestras)
                    ->get([DB::raw("{$referencia} as tramite"), "t.{$poder} as poder", 'h.id_abogado as poder_de_la_foto', 't.id_historial'])
                    ->map(fn ($e) => [$e->tramite, $e->poder, $e->poder_de_la_foto, $e->id_historial])->all());
            }
        }

        $this->table(['Trámite', 'Con poder', 'Foto de OTRO poder', 'Foto que no existe', 'Sin foto', 'Foto anterior del mismo poder'], $filas);
        $this->line('"Foto de OTRO poder" y "que no existe" son errores: el acta, el convenio y la revisión toman datos y documentos ajenos.');
        $this->line('"Foto anterior del mismo poder" es lo esperado si el poder cambió después del trámite: es lo que se actualizará con el botón de v2.');

        if ($ejemplos) {
            $this->table(['Trámite', 'Poder asignado', 'Poder de la foto', 'id_historial'], $ejemplos);
        }
    }

    /** Punto 7. */
    private function representantesYSinUso(): void
    {
        $this->titulo('7. "Agregar representante" y poderes sin uso');

        if (Schema::hasColumn('historial_abogados', 'accion')) {
            $acciones = DB::table('historial_abogados')->select('accion')->selectRaw('COUNT(*) as total')
                ->groupBy('accion')->orderByDesc('total')->get();
            $this->table(['Acción en historial_abogados', 'Fotos'], $acciones->map(fn ($a) => [$a->accion ?? '(sin acción)', $a->total])->all());

            $representante = DB::table('historial_abogados')->where('accion', 'representante');
            $this->line(sprintf('Folios nuevos creados con "Agregar representante": %d, a partir de %d folios.',
                (clone $representante)->distinct()->count('id_abogado'), (clone $representante)->distinct()->count('origen_abogado')));
        } else {
            $this->warn('historial_abogados no tiene la columna accion (falta la migración 2026_10_27_100000).');
        }

        $usados = [];
        $fuentes = [['turnos', 'idAbogado'], ['seer_solicitante', 'poder_id'], ['seer_citados', 'id_abogado'], ['audiencias', 'poder_id'], ['recepcion', 'poder_folio'], ['ratificaciones_lotes', 'poder_folio']];
        foreach ($fuentes as [$tabla, $columna]) {
            if (! Schema::hasColumn($tabla, $columna)) {
                continue;
            }
            foreach (DB::table($tabla)->whereNotNull($columna)->distinct()->pluck($columna) as $folio) {
                if (ctype_digit((string) $folio)) {
                    $usados[(int) $folio] = true;
                }
            }
        }

        $sinUso = DB::table('abogados')->where('created_at', '<', now()->subDays(30))->get(['idAbogado', 'tipo'])
            ->reject(fn ($p) => isset($usados[(int) $p->idAbogado]))
            ->countBy(fn ($p) => $p->tipo ?? '(vacío)');

        $this->line(sprintf('Poderes de hace más de 30 días que no se han usado en ningún trámite: %d (%s).',
            $sinUso->sum(), $sinUso->map(fn ($n, $tipo) => "{$tipo}: {$n}")->implode(', ') ?: 'ninguno'));
    }

    // Clave para comparar nombres: sin acentos (la Ñ se queda), sin comillas,
    // puntos ni espacios, y sin el régimen de capital.
    private function claveCanonica(string $texto): string
    {
        $t = strtr(mb_strtoupper($texto, 'UTF-8'), self::SIN_ACENTO);
        $t = preg_replace('/["\'`´.,“”‘’]/u', '', $t);
        $t = trim(preg_replace('/[^A-ZÑ0-9]+/u', ' ', $t));
        $t = preg_replace(self::REGIMEN, '', $t);

        return preg_replace('/[^A-ZÑ0-9]/u', '', $t);
    }

    // Quién representa: la CURP si la tiene completa; si no, el nombre. Vacío
    // es "por propio derecho".
    private function representante(object $p): string
    {
        $curp = mb_strtoupper(preg_replace('/\s+/u', '', (string) $p->curp_representante), 'UTF-8');
        if (mb_strlen($curp, 'UTF-8') === 18) {
            return $curp;
        }

        return $this->claveCanonica($this->unir([$p->nombre_representante, $p->primer_apellido_representante, $p->segundo_apellido_representante]));
    }

    private function unir(array $partes): string
    {
        return trim(implode(' ', array_filter(array_map(fn ($v) => trim((string) $v), $partes), fn ($v) => $v !== '')));
    }

    private function etiqueta(string $c): string
    {
        $nombres = [
            "\t" => 'tabulador', "\n" => 'salto de línea', "\r" => 'retorno de carro', "\u{00A0}" => 'espacio duro (U+00A0)',
            '"' => 'comilla doble "', "'" => "comilla simple '", '“' => 'comilla “', '”' => 'comilla ”', '‘' => 'comilla ‘', '’' => 'comilla ’',
            '´' => 'acento suelto ´', '`' => 'acento grave `',
        ];
        if (isset($nombres[$c])) {
            return $nombres[$c];
        }
        if (preg_match('/\p{Ll}/u', $c)) {
            return 'minúsculas';
        }
        if (preg_match('/\p{C}/u', $c)) {
            return sprintf('control U+%04X', mb_ord($c, 'UTF-8'));
        }

        return sprintf('%s (U+%04X)', $c, mb_ord($c, 'UTF-8'));
    }

    private function lista(array $valores, int $maximo = 12, string $separador = ', '): string
    {
        $texto = implode($separador, array_slice($valores, 0, $maximo));

        return count($valores) > $maximo ? $texto.$separador.'…' : $texto;
    }

    private function titulo(string $texto): void
    {
        $this->newLine();
        $this->line("<options=bold>{$texto}</>");
    }
}
