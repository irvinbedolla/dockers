<?php

namespace App\Support;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;
use ZipArchive;

/**
 * Escritor sencillo de presentaciones de PowerPoint (.pptx, 16:9) sin
 * dependencias extra: parte de resources/pptx/base.pptx (tema, patrón y
 * diseños vacíos hechos con PowerPoint/python-pptx) y le agrega
 * diapositivas con cuadros de texto, rectángulos, imágenes, tablas y
 * gráficas nativas de PowerPoint (editables: cada gráfica lleva su hoja de
 * Excel con PhpSpreadsheet).
 *
 * Medidas en pulgadas: la diapositiva mide 13.333 × 7.5. Colores en
 * hexadecimal sin #.
 */
class Pptx
{
    public const ANCHO = 13.333;
    public const ALTO = 7.5;

    private const EMU = 914400;
    private const NS = 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"';
    private const REL_IMG = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/image';
    private const REL_CHART = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships/chart';

    public string $fuente = 'Arial';

    /** @var array<int, array{fondo: ?string, formas: string[], rels: array<string, array{0: string, 1: string}>, id: int}> */
    private array $diapositivas = [];

    /** @var array<string, string> ruta en el zip => contenido */
    private array $archivos = [];

    /** @var array<string, string> ruta de la imagen original => ruta en el zip */
    private array $imagenes = [];

    private int $graficas = 0;

    public function __construct(private string $base)
    {
    }

    /** Nueva diapositiva; regresa su número para dibujar en ella. */
    public function diapositiva(?string $fondo = null): int
    {
        $this->diapositivas[] = ['fondo' => $fondo, 'formas' => [], 'rels' => [], 'id' => 2];

        return count($this->diapositivas) - 1;
    }

    /**
     * Cuadro de texto.
     *
     * $contenido: un texto (cada salto de línea es un párrafo) o una lista de
     * párrafos; cada párrafo es un texto, ['t' => texto, + opciones] o una
     * lista de trozos [['t' => ..., 's' => tamaño, 'b' => negrita, 'c' => color, 'i' => cursiva]].
     * Opciones: s (puntos), b, c, i, alinear (l|ctr|r), vertical (t|ctr|b),
     * relleno, borde, redondo, margen (pulgadas), vinetas, espacio (puntos antes de cada párrafo), ajustar.
     */
    public function texto(int $d, float $x, float $y, float $w, float $h, string|array $contenido, array $o = []): void
    {
        $parrafos = is_string($contenido) ? explode("\n", $contenido) : $contenido;
        $p = '';
        foreach ($parrafos as $par) {
            $p .= $this->parrafo($par, $o);
        }
        $m = (int) round(($o['margen'] ?? 0.05) * self::EMU);
        $anclaje = ['t' => 't', 'ctr' => 'ctr', 'b' => 'b'][$o['vertical'] ?? 't'] ?? 't';
        $autoajuste = ! empty($o['ajustar']) ? '<a:normAutofit/>' : '';
        $cuerpo = '<p:txBody><a:bodyPr wrap="square" lIns="'.$m.'" tIns="'.$m.'" rIns="'.$m.'" bIns="'.$m.'" anchor="'.$anclaje.'" rtlCol="0">'.$autoajuste.'</a:bodyPr><a:lstStyle/>'.$p.'</p:txBody>';
        $this->forma($d, $x, $y, $w, $h, $o, $cuerpo, true);
    }

    /** Rectángulo (opcionalmente redondeado) sin texto. */
    public function rect(int $d, float $x, float $y, float $w, float $h, string $relleno, array $o = []): void
    {
        $this->forma($d, $x, $y, $w, $h, ['relleno' => $relleno] + $o, '<p:txBody><a:bodyPr/><a:lstStyle/><a:p><a:endParaRPr lang="es-MX"/></a:p></p:txBody>', false);
    }

    /** Círculo/elipse. */
    public function circulo(int $d, float $x, float $y, float $w, float $h, string $relleno, array $o = []): void
    {
        $this->forma($d, $x, $y, $w, $h, ['relleno' => $relleno, 'figura' => 'ellipse'] + $o, '<p:txBody><a:bodyPr/><a:lstStyle/><a:p><a:endParaRPr lang="es-MX"/></a:p></p:txBody>', false);
    }

    /** Imagen PNG o JPG. Si sólo se da el ancho ($h = null) se respeta la proporción. */
    public function imagen(int $d, string $ruta, float $x, float $y, float $w, ?float $h = null): void
    {
        [$pw, $ph, $tipo] = getimagesize($ruta) ?: [1, 1, IMAGETYPE_PNG];
        $h ??= $w * $ph / max(1, $pw);
        if (! isset($this->imagenes[$ruta])) {
            $ext = $tipo === IMAGETYPE_JPEG ? 'jpeg' : 'png';
            $zip = 'ppt/media/imagen'.(count($this->imagenes) + 1).'.'.$ext;
            $this->imagenes[$ruta] = $zip;
            $this->archivos[$zip] = file_get_contents($ruta);
        }
        $rid = $this->rel($d, self::REL_IMG, '../media/'.basename($this->imagenes[$ruta]));
        $id = $this->id($d);
        $this->diapositivas[$d]['formas'][] = '<p:pic><p:nvPicPr><p:cNvPr id="'.$id.'" name="Imagen '.$id.'"/><p:cNvPicPr><a:picLocks noChangeAspect="1"/></p:cNvPicPr><p:nvPr/></p:nvPicPr>'
            .'<p:blipFill><a:blip r:embed="'.$rid.'"/><a:stretch><a:fillRect/></a:stretch></p:blipFill>'
            .'<p:spPr>'.$this->xfrm($x, $y, $w, $h).'<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></p:spPr></p:pic>';
    }

    /**
     * Tabla. $filas: la primera es el encabezado. Cada celda es un texto o
     * ['t' => texto, 'b' => bool, 'c' => color, 'f' => relleno, 'a' => alinear].
     * Opciones: anchos (pulgadas por columna), s, alto (de cada fila), encabezado (relleno), cebra (relleno de filas pares), linea.
     */
    public function tabla(int $d, float $x, float $y, float $w, array $filas, array $o = []): void
    {
        if (! $filas) {
            return;
        }
        $cols = max(array_map('count', $filas));
        $anchos = $o['anchos'] ?? array_fill(0, $cols, $w / $cols);
        $suma = array_sum($anchos);
        $anchos = array_map(fn ($a) => $a * $w / $suma, $anchos);
        $alto = $o['alto'] ?? 0.32;
        $s = $o['s'] ?? 11;
        $linea = $o['linea'] ?? 'DDE4E4';
        $grid = implode('', array_map(fn ($a) => '<a:gridCol w="'.$this->emu($a).'"/>', $anchos));
        $borde = fn ($lado) => '<a:'.$lado.' w="6350"><a:solidFill><a:srgbClr val="'.$linea.'"/></a:solidFill></a:'.$lado.'>';
        $rows = '';
        foreach ($filas as $i => $fila) {
            $rows .= '<a:tr h="'.$this->emu($alto).'">';
            for ($c = 0; $c < $cols; $c++) {
                $celda = $fila[$c] ?? '';
                $celda = is_array($celda) ? $celda : ['t' => (string) $celda];
                $enc = $i === 0;
                $relleno = $celda['f'] ?? ($enc ? ($o['encabezado'] ?? '354647') : (! empty($o['cebra']) && $i % 2 === 0 ? $o['cebra'] : 'FFFFFF'));
                $color = $celda['c'] ?? ($enc ? 'FFFFFF' : '2E3C3D');
                $alinear = $celda['a'] ?? ($c === 0 ? 'l' : 'ctr');
                $run = $this->run((string) $celda['t'], ['s' => $celda['s'] ?? ($enc ? $s - 1 : $s), 'b' => $celda['b'] ?? $enc, 'c' => $color]);
                $rows .= '<a:tc><a:txBody><a:bodyPr/><a:lstStyle/><a:p><a:pPr algn="'.$alinear.'"/>'.$run.'</a:p></a:txBody>'
                    .'<a:tcPr marL="68580" marR="68580" marT="34290" marB="34290" anchor="ctr">'.$borde('lnL').$borde('lnR').$borde('lnT').$borde('lnB')
                    .'<a:solidFill><a:srgbClr val="'.$relleno.'"/></a:solidFill></a:tcPr></a:tc>';
            }
            $rows .= '</a:tr>';
        }
        $id = $this->id($d);
        $this->diapositivas[$d]['formas'][] = '<p:graphicFrame><p:nvGraphicFramePr><p:cNvPr id="'.$id.'" name="Tabla '.$id.'"/><p:cNvGraphicFramePr><a:graphicFrameLocks noGrp="1"/></p:cNvGraphicFramePr><p:nvPr/></p:nvGraphicFramePr>'
            .'<p:xfrm><a:off x="'.$this->emu($x).'" y="'.$this->emu($y).'"/><a:ext cx="'.$this->emu($w).'" cy="'.$this->emu($alto * count($filas)).'"/></p:xfrm>'
            .'<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/table"><a:tbl><a:tblPr firstRow="1"/><a:tblGrid>'.$grid.'</a:tblGrid>'.$rows.'</a:tbl></a:graphicData></a:graphic></p:graphicFrame>';
    }

    /**
     * Gráfica nativa de PowerPoint.
     *
     * $tipo: col (columnas), colApilada, barra (horizontal), linea, dona.
     * $series: [['nombre' => ..., 'valores' => [...], 'color' => 'hex', 'colores' => [hex por punto]]].
     * Opciones: etiquetas (valores sobre las barras), leyenda (b|r|t|false),
     * max, formato (de número, p. ej. '0%' o '#,##0'), s (tamaño de letra),
     * hueco (dona, %), separacion (barras, %), lineaSuave.
     */
    public function grafica(int $d, string $tipo, float $x, float $y, float $w, float $h, array $categorias, array $series, array $o = []): void
    {
        $n = ++$this->graficas;
        $categorias = array_values(array_map('strval', $categorias));
        $this->archivos['ppt/charts/chart'.$n.'.xml'] = $this->xmlGrafica($tipo, $categorias, $series, $o);
        $this->archivos['ppt/embeddings/Microsoft_Excel_Worksheet'.$n.'.xlsx'] = $this->libro($categorias, $series);
        $this->archivos['ppt/charts/_rels/chart'.$n.'.xml.rels'] = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/package" Target="../embeddings/Microsoft_Excel_Worksheet'.$n.'.xlsx"/></Relationships>';
        $rid = $this->rel($d, self::REL_CHART, '../charts/chart'.$n.'.xml');
        $id = $this->id($d);
        $this->diapositivas[$d]['formas'][] = '<p:graphicFrame><p:nvGraphicFramePr><p:cNvPr id="'.$id.'" name="Gráfica '.$id.'"/><p:cNvGraphicFramePr><a:graphicFrameLocks noGrp="1"/></p:cNvGraphicFramePr><p:nvPr/></p:nvGraphicFramePr>'
            .'<p:xfrm><a:off x="'.$this->emu($x).'" y="'.$this->emu($y).'"/><a:ext cx="'.$this->emu($w).'" cy="'.$this->emu($h).'"/></p:xfrm>'
            .'<a:graphic><a:graphicData uri="http://schemas.openxmlformats.org/drawingml/2006/chart"><c:chart xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" r:id="'.$rid.'"/></a:graphicData></a:graphic></p:graphicFrame>';
    }

    /** Guarda el .pptx en $ruta. */
    public function guardar(string $ruta): void
    {
        if (! copy($this->base, $ruta)) {
            throw new RuntimeException('No se pudo copiar la plantilla de la presentación.');
        }
        $zip = new ZipArchive();
        if ($zip->open($ruta) !== true) {
            throw new RuntimeException('No se pudo abrir la presentación.');
        }

        $tipos = $zip->getFromName('[Content_Types].xml');
        $pres = $zip->getFromName('ppt/presentation.xml');
        $presRels = $zip->getFromName('ppt/_rels/presentation.xml.rels');
        $extra = '';
        $ids = '';
        $rels = '';
        foreach ($this->diapositivas as $i => $s) {
            $n = $i + 1;
            $zip->addFromString('ppt/slides/slide'.$n.'.xml', $this->xmlDiapositiva($s));
            $r = '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slideLayout" Target="../slideLayouts/slideLayout7.xml"/>';
            foreach ($s['rels'] as $rid => [$tipo, $destino]) {
                $r .= '<Relationship Id="'.$rid.'" Type="'.$tipo.'" Target="'.$destino.'"/>';
            }
            $zip->addFromString('ppt/slides/_rels/slide'.$n.'.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$r.'</Relationships>');
            $extra .= '<Override PartName="/ppt/slides/slide'.$n.'.xml" ContentType="application/vnd.openxmlformats-officedocument.presentationml.slide+xml"/>';
            $ids .= '<p:sldId id="'.(255 + $n).'" r:id="rIdS'.$n.'"/>';
            $rels .= '<Relationship Id="rIdS'.$n.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/slide" Target="slides/slide'.$n.'.xml"/>';
        }
        for ($n = 1; $n <= $this->graficas; $n++) {
            $extra .= '<Override PartName="/ppt/charts/chart'.$n.'.xml" ContentType="application/vnd.openxmlformats-officedocument.drawingml.chart+xml"/>';
        }
        foreach ($this->archivos as $nombre => $contenido) {
            $zip->addFromString($nombre, $contenido);
        }
        if (! str_contains($tipos, 'Extension="xlsx"')) {
            $extra .= '<Default Extension="xlsx" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"/>';
        }
        if (! str_contains($tipos, 'Extension="png"')) {
            $extra .= '<Default Extension="png" ContentType="image/png"/>';
        }
        $zip->addFromString('[Content_Types].xml', str_replace('</Types>', $extra.'</Types>', $tipos));
        $pres = preg_replace('#<p:sldIdLst>.*?</p:sldIdLst>#s', '', $pres);
        $zip->addFromString('ppt/presentation.xml', str_replace('</p:sldMasterIdLst>', '</p:sldMasterIdLst><p:sldIdLst>'.$ids.'</p:sldIdLst>', $pres));
        $zip->addFromString('ppt/_rels/presentation.xml.rels', str_replace('</Relationships>', $rels.'</Relationships>', $presRels));
        $zip->close();
    }

    // ------------------------------------------------------------------

    private function forma(int $d, float $x, float $y, float $w, float $h, array $o, string $cuerpo, bool $esTexto): void
    {
        $id = $this->id($d);
        $figura = $o['figura'] ?? (! empty($o['redondo']) ? 'roundRect' : 'rect');
        $ajuste = $figura === 'roundRect' ? '<a:avLst><a:gd name="adj" fmla="val '.(int) ($o['redondo'] === true ? 8000 : $o['redondo']).'"/></a:avLst>' : '<a:avLst/>';
        $relleno = isset($o['relleno']) ? '<a:solidFill><a:srgbClr val="'.$o['relleno'].'"'.(isset($o['alfa']) ? '><a:alpha val="'.((int) $o['alfa'] * 1000).'"/></a:srgbClr>' : '/>').'</a:solidFill>' : '<a:noFill/>';
        $linea = isset($o['borde']) ? '<a:ln w="'.(int) (($o['grosor'] ?? 1) * 12700).'"><a:solidFill><a:srgbClr val="'.$o['borde'].'"/></a:solidFill></a:ln>' : '<a:ln><a:noFill/></a:ln>';
        $this->diapositivas[$d]['formas'][] = '<p:sp><p:nvSpPr><p:cNvPr id="'.$id.'" name="'.($esTexto ? 'Texto ' : 'Forma ').$id.'"/><p:cNvSpPr'.($esTexto ? ' txBox="1"' : '').'/><p:nvPr/></p:nvSpPr>'
            .'<p:spPr>'.$this->xfrm($x, $y, $w, $h).'<a:prstGeom prst="'.$figura.'">'.$ajuste.'</a:prstGeom>'.$relleno.$linea.'</p:spPr>'.$cuerpo.'</p:sp>';
    }

    private function parrafo(string|array $par, array $o): string
    {
        if (is_string($par)) {
            $par = ['t' => $par];
        }
        $runs = isset($par['t']) || $par === [] ? [$par] : $par;
        $base = array_merge($o, isset($par['t']) ? $par : []);
        $alinear = $base['alinear'] ?? 'l';
        $espacio = isset($base['espacio']) ? '<a:spcBef><a:spcPts val="'.(int) ($base['espacio'] * 100).'"/></a:spcBef>' : '';
        $vineta = ! empty($base['vinetas']);
        $pPr = '<a:pPr algn="'.$alinear.'"'.($vineta ? ' marL="228600" indent="-228600"' : '').'>'.$espacio
            .($vineta ? '<a:buClr><a:srgbClr val="'.($base['cv'] ?? 'CEA845').'"/></a:buClr><a:buFont typeface="Arial"/><a:buChar char="•"/>' : '<a:buNone/>').'</a:pPr>';
        $xml = '';
        foreach ($runs as $r) {
            $xml .= $this->run((string) ($r['t'] ?? ''), array_merge($base, $r));
        }

        return '<a:p>'.$pPr.$xml.'<a:endParaRPr lang="es-MX" sz="'.(int) (($base['s'] ?? 14) * 100).'"/></a:p>';
    }

    private function run(string $t, array $o): string
    {
        $attrs = ' lang="es-MX" sz="'.(int) round(($o['s'] ?? 14) * 100).'"'.(! empty($o['b']) ? ' b="1"' : ' b="0"').(! empty($o['i']) ? ' i="1"' : '');
        $fuente = $o['fuente'] ?? $this->fuente;

        return '<a:r><a:rPr'.$attrs.' dirty="0"><a:solidFill><a:srgbClr val="'.($o['c'] ?? '2E3C3D').'"/></a:solidFill><a:latin typeface="'.$this->e($fuente).'"/><a:cs typeface="'.$this->e($fuente).'"/></a:rPr><a:t>'.$this->e($t).'</a:t></a:r>';
    }

    private function xmlDiapositiva(array $s): string
    {
        $fondo = $s['fondo'] ? '<p:bg><p:bgPr><a:solidFill><a:srgbClr val="'.$s['fondo'].'"/></a:solidFill><a:effectLst/></p:bgPr></p:bg>' : '';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><p:sld '.self::NS.'><p:cSld>'.$fondo.'<p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr>'
            .'<p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr>'
            .implode('', $s['formas']).'</p:spTree></p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sld>';
    }

    private function xmlGrafica(string $tipo, array $cats, array $series, array $o): string
    {
        $s = (int) (($o['s'] ?? 10) * 100);
        $nc = count($cats);
        $col = fn (int $i) => chr(66 + $i); // B, C, D...
        $catXml = '<c:cat><c:strRef><c:f>Datos!$A$2:$A$'.($nc + 1).'</c:f><c:strCache><c:ptCount val="'.$nc.'"/>';
        foreach ($cats as $i => $c) {
            $catXml .= '<c:pt idx="'.$i.'"><c:v>'.$this->e($c).'</c:v></c:pt>';
        }
        $catXml .= '</c:strCache></c:strRef></c:cat>';
        $relleno = fn ($c) => '<a:solidFill><a:srgbClr val="'.$c.'"/></a:solidFill>';
        $esLinea = $tipo === 'linea';
        $esDona = $tipo === 'dona';
        $formato = $o['formato'] ?? 'General';
        $etiquetas = $o['etiquetas'] ?? true;
        $txt = fn ($sz, $color = '5E6E6F', $b = false) => '<c:txPr><a:bodyPr/><a:lstStyle/><a:p><a:pPr><a:defRPr sz="'.$sz.'" b="'.($b ? 1 : 0).'"><a:solidFill><a:srgbClr val="'.$color.'"/></a:solidFill><a:latin typeface="'.$this->e($this->fuente).'"/></a:defRPr></a:pPr><a:endParaRPr lang="es-MX"/></a:p></c:txPr>';

        $ser = '';
        foreach (array_values($series) as $i => $se) {
            $color = $se['color'] ?? '496163';
            $valores = array_values($se['valores']);
            $sp = $esLinea
                ? '<c:spPr><a:ln w="31750" cap="rnd"><a:solidFill><a:srgbClr val="'.$color.'"/></a:solidFill><a:round/></a:ln></c:spPr><c:marker><c:symbol val="circle"/><c:size val="'.($nc > 30 ? 3 : 6).'"/><c:spPr>'.$relleno($color).'<a:ln w="9525"><a:solidFill><a:srgbClr val="FFFFFF"/></a:solidFill></a:ln></c:spPr></c:marker>'
                : '<c:spPr>'.$relleno($color).'<a:ln><a:noFill/></a:ln></c:spPr>'.($esDona ? '' : '<c:invertIfNegative val="0"/>');
            $puntos = '';
            foreach (($se['colores'] ?? []) as $p => $cp) {
                $puntos .= '<c:dPt><c:idx val="'.$p.'"/>'.($esDona ? '' : '<c:invertIfNegative val="0"/>').'<c:bubble3D val="0"/><c:spPr>'.$relleno($cp).'<a:ln w="19050"><a:solidFill><a:srgbClr val="FFFFFF"/></a:solidFill></a:ln></c:spPr></c:dPt>';
            }
            $lbl = $etiquetas
                ? '<c:dLbls><c:numFmt formatCode="'.$this->e($esDona ? '0%' : $formato).'" sourceLinked="0"/><c:spPr><a:noFill/><a:ln><a:noFill/></a:ln></c:spPr>'.$txt($s, $esDona || $tipo === 'colApilada' ? 'FFFFFF' : '2E3C3D', true)
                    .($esDona ? '' : ($esLinea ? '<c:dLblPos val="t"/>' : ($tipo === 'colApilada' ? '<c:dLblPos val="ctr"/>' : '<c:dLblPos val="outEnd"/>')))
                    .'<c:showLegendKey val="0"/><c:showVal val="'.($esDona ? 0 : 1).'"/><c:showCatName val="0"/><c:showSerName val="0"/><c:showPercent val="'.($esDona ? 1 : 0).'"/><c:showBubbleSize val="0"/></c:dLbls>'
                : '';
            $vals = '<c:val><c:numRef><c:f>Datos!$'.$col($i).'$2:$'.$col($i).'$'.($nc + 1).'</c:f><c:numCache><c:formatCode>General</c:formatCode><c:ptCount val="'.$nc.'"/>';
            foreach ($valores as $p => $v) {
                if ($v !== null) {
                    $vals .= '<c:pt idx="'.$p.'"><c:v>'.(0 + $v).'</c:v></c:pt>';
                }
            }
            $vals .= '</c:numCache></c:numRef></c:val>';
            $ser .= '<c:ser><c:idx val="'.$i.'"/><c:order val="'.$i.'"/><c:tx><c:strRef><c:f>Datos!$'.$col($i).'$1</c:f><c:strCache><c:ptCount val="1"/><c:pt idx="0"><c:v>'.$this->e($se['nombre']).'</c:v></c:pt></c:strCache></c:strRef></c:tx>'
                .$sp.$puntos.$lbl.$catXml.$vals.($esLinea ? '<c:smooth val="'.(! empty($o['lineaSuave']) ? 1 : 0).'"/>' : '').'</c:ser>';
        }

        $ejes = '<c:axId val="111111"/><c:axId val="222222"/>';
        if ($esDona) {
            $plot = '<c:doughnutChart><c:varyColors val="1"/>'.$ser.'<c:firstSliceAng val="0"/><c:holeSize val="'.(int) ($o['hueco'] ?? 58).'"/></c:doughnutChart>';
        } elseif ($esLinea) {
            $plot = '<c:lineChart><c:grouping val="standard"/><c:varyColors val="0"/>'.$ser.'<c:marker val="1"/>'.$ejes.'</c:lineChart>';
        } else {
            $apilada = $tipo === 'colApilada';
            $plot = '<c:barChart><c:barDir val="'.($tipo === 'barra' ? 'bar' : 'col').'"/><c:grouping val="'.($apilada ? 'stacked' : 'clustered').'"/><c:varyColors val="0"/>'.$ser
                .'<c:gapWidth val="'.(int) ($o['separacion'] ?? 60).'"/>'.($apilada ? '<c:overlap val="100"/>' : '<c:overlap val="-10"/>').$ejes.'</c:barChart>';
        }
        if (! $esDona) {
            $horizontal = $tipo === 'barra';
            $lineaEje = '<c:spPr><a:noFill/><a:ln w="9525"><a:solidFill><a:srgbClr val="C9D3D3"/></a:solidFill></a:ln></c:spPr>';
            $plot .= '<c:catAx><c:axId val="111111"/><c:scaling><c:orientation val="'.($horizontal ? 'maxMin' : 'minMax').'"/></c:scaling><c:delete val="0"/><c:axPos val="'.($horizontal ? 'l' : 'b').'"/><c:numFmt formatCode="General" sourceLinked="0"/><c:majorTickMark val="none"/><c:minorTickMark val="none"/><c:tickLblPos val="nextTo"/>'.$lineaEje.$txt($s).'<c:crossAx val="222222"/><c:crosses val="autoZero"/><c:auto val="1"/><c:lblAlgn val="ctr"/><c:lblOffset val="100"/>'.($nc > 16 && ! $horizontal ? '<c:tickLblSkip val="'.(int) ceil($nc / 14).'"/>' : '').'<c:noMultiLvlLbl val="0"/></c:catAx>'
                .'<c:valAx><c:axId val="222222"/><c:scaling><c:orientation val="minMax"/>'.(isset($o['max']) ? '<c:max val="'.$o['max'].'"/>' : '').'<c:min val="0"/></c:scaling><c:delete val="'.(($o['sinEjeValores'] ?? $horizontal) ? 1 : 0).'"/><c:axPos val="'.($horizontal ? 'b' : 'l').'"/>'
                .'<c:majorGridlines><c:spPr><a:ln w="6350"><a:solidFill><a:srgbClr val="E6ECEC"/></a:solidFill></a:ln></c:spPr></c:majorGridlines><c:numFmt formatCode="'.$this->e($formato).'" sourceLinked="0"/><c:majorTickMark val="none"/><c:minorTickMark val="none"/><c:tickLblPos val="nextTo"/><c:spPr><a:noFill/><a:ln><a:noFill/></a:ln></c:spPr>'.$txt($s).'<c:crossAx val="111111"/><c:crosses val="'.($horizontal ? 'autoZero' : 'autoZero').'"/><c:crossBetween val="between"/></c:valAx>';
        }
        $leyenda = $o['leyenda'] ?? (count($series) > 1 || $esDona ? ($esDona ? 'r' : 'b') : false);
        $leyendaXml = $leyenda ? '<c:legend><c:legendPos val="'.$leyenda.'"/><c:overlay val="0"/>'.$txt($s).'</c:legend>' : '';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><c:chartSpace xmlns:c="http://schemas.openxmlformats.org/drawingml/2006/chart" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<c:date1904 val="0"/><c:lang val="es-MX"/><c:roundedCorners val="0"/><c:chart><c:autoTitleDeleted val="1"/><c:plotArea><c:layout/>'.$plot.'<c:spPr><a:noFill/><a:ln><a:noFill/></a:ln></c:spPr></c:plotArea>'.$leyendaXml.'<c:plotVisOnly val="1"/><c:dispBlanksAs val="gap"/></c:chart>'
            .'<c:spPr><a:noFill/><a:ln><a:noFill/></a:ln></c:spPr>'.$txt($s).'<c:externalData r:id="rId1"><c:autoUpdate val="0"/></c:externalData></c:chartSpace>';
    }

    /** Hoja de Excel con los datos de la gráfica (para "Editar datos" en PowerPoint). */
    private function libro(array $cats, array $series): string
    {
        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet()->setTitle('Datos');
        foreach (array_values($series) as $i => $se) {
            $hoja->setCellValue([$i + 2, 1], $se['nombre']);
            foreach (array_values($se['valores']) as $p => $v) {
                $hoja->setCellValue([$i + 2, $p + 2], $v);
            }
        }
        foreach ($cats as $p => $c) {
            $hoja->setCellValueExplicit([1, $p + 2], $c, \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING);
        }
        $tmp = tempnam(sys_get_temp_dir(), 'pptx');
        (new Xlsx($libro))->save($tmp);
        $bin = file_get_contents($tmp);
        @unlink($tmp);

        return $bin;
    }

    private function rel(int $d, string $tipo, string $destino): string
    {
        $rid = 'rId'.(count($this->diapositivas[$d]['rels']) + 2);
        $this->diapositivas[$d]['rels'][$rid] = [$tipo, $destino];

        return $rid;
    }

    private function id(int $d): int
    {
        return $this->diapositivas[$d]['id']++;
    }

    private function xfrm(float $x, float $y, float $w, float $h): string
    {
        return '<a:xfrm><a:off x="'.$this->emu($x).'" y="'.$this->emu($y).'"/><a:ext cx="'.$this->emu($w).'" cy="'.$this->emu($h).'"/></a:xfrm>';
    }

    private function emu(float $pulgadas): int
    {
        return (int) round($pulgadas * self::EMU);
    }

    private function e(string $t): string
    {
        return htmlspecialchars($t, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
