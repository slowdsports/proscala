<?php
/**
 * XlsxReader.php
 * -----------------------------------------------------------------------
 * Lector mínimo de archivos .xlsx en PHP puro (sin Composer/PhpSpreadsheet).
 * Un .xlsx es un ZIP con XML adentro; aquí solo leemos lo necesario:
 *   - xl/workbook.xml + xl/_rels/workbook.xml.rels  -> ubicar la hoja por nombre
 *   - xl/sharedStrings.xml                          -> tabla de strings compartidos
 *   - xl/worksheets/sheetN.xml                      -> celdas de la hoja
 *
 * Suficiente para leer la plantilla de carga masiva (sin fórmulas, sin
 * estilos complejos). No pretende ser un lector de Excel genérico.
 */

class XlsxReaderException extends Exception {}

class XlsxReader
{
    private ZipArchive $zip;

    public function __construct(string $rutaArchivo)
    {
        $this->zip = new ZipArchive();
        $abierto = $this->zip->open($rutaArchivo);
        if ($abierto !== true) {
            throw new XlsxReaderException("No se pudo abrir el archivo .xlsx (código {$abierto}). ¿Es un .xlsx válido?");
        }
    }

    public function __destruct()
    {
        @$this->zip->close();
    }

    /**
     * Lee una hoja por nombre y devuelve un array de filas, cada una un
     * array indexado por letra de columna (A, B, C, ...) con el valor como
     * string (las fechas/números también vienen como string, ya formateados
     * si la celda tenía number_format de fecha "yyyy-mm-dd"; si no, vienen
     * como número serial de Excel — ver convertirFechaSerial()).
     *
     * @return array<int, array<string, string>>
     */
    public function leerHoja(string $nombreHoja): array
    {
        $rutaSheet = $this->ubicarArchivoDeHoja($nombreHoja);
        if ($rutaSheet === null) {
            throw new XlsxReaderException("No se encontró la hoja \"{$nombreHoja}\" dentro del archivo.");
        }

        $sharedStrings = $this->leerSharedStrings();
        $xmlSheet = $this->leerEntrada($rutaSheet);
        if ($xmlSheet === null) {
            throw new XlsxReaderException("No se pudo leer el contenido de la hoja \"{$nombreHoja}\".");
        }

        $dom = new SimpleXMLElement($xmlSheet);
        $filas = [];

        foreach ($dom->sheetData->row as $row) {
            $numFila = (int) $row['r'];
            $celdas = [];
            foreach ($row->c as $c) {
                $ref = (string) $c['r']; // p.ej. "A5"
                preg_match('/^([A-Z]+)(\d+)$/', $ref, $m);
                $columna = $m[1] ?? null;
                if ($columna === null) {
                    continue;
                }
                $tipo = (string) $c['t'];
                $valorCrudo = isset($c->v) ? (string) $c->v : '';

                if ($tipo === 's') { // shared string
                    $idx = (int) $valorCrudo;
                    $valor = $sharedStrings[$idx] ?? '';
                } elseif ($tipo === 'inlineStr') {
                    $valor = (string) ($c->is->t ?? '');
                } else {
                    $valor = $valorCrudo;
                }
                $celdas[$columna] = $valor;
            }
            if (!empty($celdas)) {
                $filas[$numFila] = $celdas;
            }
        }

        return $filas;
    }

    /** Convierte un número serial de fecha de Excel (sistema 1900) a 'Y-m-d'. */
    public static function convertirFechaSerial($valor): ?string
    {
        if ($valor === null || $valor === '') {
            return null;
        }
        // Si ya viene como texto con forma de fecha, úsalo tal cual.
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $valor)) {
            return (string) $valor;
        }
        if (preg_match('/^\d{1,2}\/\d{1,2}\/\d{4}$/', (string) $valor)) {
            $f = DateTime::createFromFormat('d/m/Y', (string) $valor);
            return $f ? $f->format('Y-m-d') : null;
        }
        if (is_numeric($valor)) {
            // Excel (sistema 1900): día 1 = 1899-12-31, con el conocido "bug"
            // del año bisiesto 1900 que Excel arrastra históricamente.
            $base = new DateTime('1899-12-30');
            $base->modify('+' . (int) $valor . ' days');
            return $base->format('Y-m-d');
        }
        return null;
    }

    // ---------------------------------------------------------------------

    private function ubicarArchivoDeHoja(string $nombreHoja): ?string
    {
        $workbookXml = $this->leerEntrada('xl/workbook.xml');
        $relsXml = $this->leerEntrada('xl/_rels/workbook.xml.rels');
        if ($workbookXml === null || $relsXml === null) {
            return null;
        }

        $wb = new SimpleXMLElement($workbookXml);
        $wb->registerXPathNamespace('main', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $wb->registerXPathNamespace('r', 'http://schemas.openxmlformats.org/officeDocument/2006/relationships');

        $rId = null;
        foreach ($wb->sheets->sheet as $sheet) {
            $attrs = $sheet->attributes();
            $attrsR = $sheet->attributes('http://schemas.openxmlformats.org/officeDocument/2006/relationships');
            if ((string) $attrs['name'] === $nombreHoja) {
                $rId = (string) $attrsR['id'];
                break;
            }
        }
        if ($rId === null) {
            return null;
        }

        $rels = new SimpleXMLElement($relsXml);
        foreach ($rels->Relationship as $rel) {
            if ((string) $rel['Id'] === $rId) {
                $target = (string) $rel['Target'];
                if ($target === '' ) {
                    return null;
                }
                if ($target[0] === '/') {
                    // Ruta absoluta dentro del paquete (p.ej. "/xl/worksheets/sheet1.xml").
                    return ltrim($target, '/');
                }
                // Ruta relativa a xl/ (p.ej. "worksheets/sheet1.xml").
                return 'xl/' . $target;
            }
        }
        return null;
    }

    private function leerSharedStrings(): array
    {
        $xml = $this->leerEntrada('xl/sharedStrings.xml');
        if ($xml === null) {
            return [];
        }
        $dom = new SimpleXMLElement($xml);
        $strings = [];
        foreach ($dom->si as $si) {
            if (isset($si->t)) {
                $strings[] = (string) $si->t;
            } else {
                // <si> compuesto por varios <r><t>...</t></r> (texto con formato)
                $texto = '';
                foreach ($si->r as $r) {
                    $texto .= (string) $r->t;
                }
                $strings[] = $texto;
            }
        }
        return $strings;
    }

    private function leerEntrada(string $ruta): ?string
    {
        $contenido = $this->zip->getFromName($ruta);
        return $contenido === false ? null : $contenido;
    }
}
