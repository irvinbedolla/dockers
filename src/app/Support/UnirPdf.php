<?php

namespace App\Support;

use RuntimeException;

/**
 * Une varios PDF en uno solo, sin librerías extra.
 *
 * Pensado para los PDF que genera dompdf (tabla xref clásica, sin flujos de
 * objetos ni cifrado): toma los objetos de cada archivo, los renumera para
 * que no choquen y arma un árbol de páginas nuevo con todas las hojas en el
 * orden recibido. Las fuentes y las imágenes de cada documento viajan con
 * él, así que cada hoja se ve igual que en su PDF original.
 */
class UnirPdf
{
    /** @param string[] $pdfs contenido binario de cada PDF */
    public static function unir(array $pdfs): string
    {
        $pdfs = array_values(array_filter($pdfs, fn ($p) => is_string($p) && $p !== ''));
        if (count($pdfs) === 1) {
            return $pdfs[0];
        }
        if (! $pdfs) {
            throw new RuntimeException('No hay PDF que unir.');
        }

        $salida = [];   // número nuevo => cuerpo del objeto (sin "n 0 obj"/"endobj")
        $paginas = [];  // números nuevos de cada hoja, en orden
        $siguiente = 2; // el 1 es el catálogo y el 2 el árbol de páginas nuevos

        foreach ($pdfs as $i => $pdf) {
            $objetos = self::objetos($pdf, $i + 1);
            $mapa = [];
            foreach (array_keys($objetos) as $n) {
                $mapa[$n] = ++$siguiente;
            }
            $renumerar = fn (string $texto) => preg_replace_callback(
                '/\b(\d+) 0 R\b/',
                fn ($m) => isset($mapa[(int) $m[1]]) ? $mapa[(int) $m[1]].' 0 R' : $m[0],
                $texto
            );

            $raiz = self::raiz($pdf, $i + 1);
            $catalogo = $objetos[$raiz] ?? throw new RuntimeException('El PDF '.($i + 1).' no tiene catálogo.');
            if (! preg_match('/\/Pages\s+(\d+)\s+0\s+R/', $catalogo, $m)) {
                throw new RuntimeException('El PDF '.($i + 1).' no tiene árbol de páginas.');
            }
            $heredado = [];
            $hojas = self::hojas($objetos, (int) $m[1], [], $heredado);

            foreach ($objetos as $n => $cuerpo) {
                // Sólo se renumera el diccionario; el contenido de los streams va intacto.
                $pos = self::inicioStream($cuerpo);
                $dic = $pos === null ? $cuerpo : substr($cuerpo, 0, $pos);
                $resto = $pos === null ? '' : substr($cuerpo, $pos);
                $dic = $renumerar($dic);
                if (in_array($n, $hojas, true)) {
                    $dic = preg_replace('/\/Parent\s+\d+\s+0\s+R/', '/Parent 2 0 R', $dic);
                    // Lo que la hoja heredaba de su árbol (fuentes, tamaño) se le copia.
                    foreach ($heredado[$n] ?? [] as $clave => $valor) {
                        if (self::valor($dic, $clave) === null) {
                            $dic = preg_replace('/^<</', '<< /'.$clave.' '.$renumerar($valor), $dic, 1);
                        }
                    }
                }
                $salida[$mapa[$n]] = $dic.$resto;
            }
            foreach ($hojas as $h) {
                $paginas[] = $mapa[$h];
            }
        }

        $salida[1] = '<< /Type /Catalog /Pages 2 0 R >>';
        $salida[2] = '<< /Type /Pages /Kids ['.implode(' ', array_map(fn ($p) => "$p 0 R", $paginas)).'] /Count '.count($paginas).' >>';
        ksort($salida);

        $out = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($salida as $n => $cuerpo) {
            $offsets[$n] = strlen($out);
            $out .= $n." 0 obj\n".$cuerpo."\nendobj\n";
        }
        $total = max(array_keys($salida)) + 1;
        $xref = strlen($out);
        $out .= "xref\n0 $total\n0000000000 65535 f \n";
        for ($n = 1; $n < $total; $n++) {
            $out .= isset($offsets[$n]) ? sprintf("%010d 00000 n \n", $offsets[$n]) : "0000000000 65535 f \n";
        }
        $out .= "trailer\n<< /Size $total /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";

        return $out;
    }

    /** Objetos del PDF (número => cuerpo) según su tabla xref. */
    private static function objetos(string $pdf, int $cual): array
    {
        if (! preg_match_all('/startxref\s+(\d+)/', $pdf, $m)) {
            throw new RuntimeException("El PDF $cual no tiene tabla xref.");
        }
        $pos = (int) end($m[1]);
        if (substr($pdf, $pos, 4) !== 'xref') {
            throw new RuntimeException("El PDF $cual usa un formato de xref que no se puede unir.");
        }
        $offsets = [];
        $linea = strtok(substr($pdf, $pos + 4, strpos($pdf, 'trailer', $pos) - $pos - 4), "\r\n");
        $n = 0;
        while ($linea !== false) {
            $linea = trim($linea);
            if (preg_match('/^(\d+)\s+(\d+)$/', $linea, $s)) {
                $n = (int) $s[1];
            } elseif (preg_match('/^(\d{10})\s+(\d{5})\s+([nf])$/', $linea, $e)) {
                if ($e[3] === 'n') {
                    $offsets[$n] = (int) $e[1];
                }
                $n++;
            }
            $linea = strtok("\r\n");
        }
        if (! $offsets) {
            throw new RuntimeException("El PDF $cual no tiene objetos.");
        }

        asort($offsets);
        $orden = array_keys($offsets);
        $objetos = [];
        foreach ($orden as $k => $num) {
            $ini = $offsets[$num];
            $fin = isset($orden[$k + 1]) ? $offsets[$orden[$k + 1]] : $pos;
            $texto = substr($pdf, $ini, $fin - $ini);
            if (! preg_match('/^\s*\d+\s+\d+\s+obj\b/', $texto, $h)) {
                throw new RuntimeException("El PDF $cual tiene un objeto ilegible ($num).");
            }
            $texto = substr($texto, strlen($h[0]));
            $texto = preg_replace('/\s*endobj\s*$/', '', $texto);
            $objetos[$num] = trim($texto, "\r\n");
        }

        return $objetos;
    }

    private static function raiz(string $pdf, int $cual): int
    {
        if (! preg_match_all('/trailer\s*<<.*?\/Root\s+(\d+)\s+0\s+R/s', $pdf, $m)) {
            throw new RuntimeException("El PDF $cual no indica su catálogo.");
        }

        return (int) end($m[1]);
    }

    private const HEREDABLES = ['Resources', 'MediaBox', 'CropBox', 'Rotate'];

    /** Hojas en orden, recorriendo el árbol de páginas; $heredado guarda lo que cada una hereda. */
    private static function hojas(array $objetos, int $nodo, array $arriba, array &$heredado, int $nivel = 0): array
    {
        if ($nivel > 20 || ! isset($objetos[$nodo])) {
            return [];
        }
        $dic = $objetos[$nodo];
        if (preg_match('/\/Type\s*\/Page\b(?!s)/', $dic)) {
            $heredado[$nodo] = $arriba;

            return [$nodo];
        }
        foreach (self::HEREDABLES as $clave) {
            $v = self::valor($dic, $clave);
            if ($v !== null) {
                $arriba[$clave] = $v;
            }
        }
        if (! preg_match('/\/Kids\s*\[([^\]]*)\]/', $dic, $m)) {
            return [];
        }
        preg_match_all('/(\d+)\s+0\s+R/', $m[1], $k);
        $r = [];
        foreach ($k[1] as $hijo) {
            array_push($r, ...self::hojas($objetos, (int) $hijo, $arriba, $heredado, $nivel + 1));
        }

        return $r;
    }

    /** Valor de /Clave en un diccionario (respeta << >> y [ ] anidados). */
    private static function valor(string $dic, string $clave): ?string
    {
        if (! preg_match('/\/'.$clave.'(?![A-Za-z])\s*/', $dic, $m, PREG_OFFSET_CAPTURE)) {
            return null;
        }
        $i = $m[0][1] + strlen($m[0][0]);
        $n = strlen($dic);
        if (substr($dic, $i, 2) === '<<' || $dic[$i] === '[') {
            $prof = 0;
            for ($j = $i; $j < $n; $j++) {
                if (substr($dic, $j, 2) === '<<') { $prof++; $j++; continue; }
                if (substr($dic, $j, 2) === '>>') { $prof--; $j++; if ($prof === 0) { return substr($dic, $i, $j - $i + 1); } continue; }
                if ($dic[$j] === '[') { $prof++; continue; }
                if ($dic[$j] === ']') { $prof--; if ($prof === 0) { return substr($dic, $i, $j - $i + 1); } }
            }

            return null;
        }
        return preg_match('/\G(\d+\s+0\s+R|[^\/>\s]+)/', $dic, $v, 0, $i) ? $v[1] : null;
    }

    private static function inicioStream(string $cuerpo): ?int
    {
        return preg_match('/>>\s*stream\r?\n/', $cuerpo, $m, PREG_OFFSET_CAPTURE) ? $m[0][1] + 2 : null;
    }
}
