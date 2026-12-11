<?php

namespace App\Services;

use RuntimeException;
use ZipArchive;

/**
 * Generador liviano de archivos Excel nativos (.xlsx / OOXML) sin dependencias externas.
 * Soporta miles de filas con bajo uso de memoria escribiendo XML en streaming a disco,
 * conservando DNIs/CBUs como texto exacto (sin notación científica) y números con formato de 2 decimales.
 */
class SimpleXlsxWriter
{
    /**
     * Genera un archivo .xlsx temporal y devuelve su ruta absoluta.
     *
     * @param  string[]  $headers     Encabezados de la fila 1
     * @param  iterable  $rows        Filas (cada fila es array indexado 0..N-1)
     * @param  int[]     $numericCols Índices 0-based de columnas que deben guardarse como número (#,##0.00)
     * @param  int[]     $colWidths   Anchos sugeridos por columna (en caracteres)
     * @param  string    $sheetName   Nombre de la hoja (máx. 31 chars)
     */
    public static function writeTempFile(
        array $headers,
        iterable $rows,
        array $numericCols = [],
        array $colWidths = [],
        string $sheetName = 'Clientes'
    ): string {
        if (!class_exists(ZipArchive::class)) {
            throw new RuntimeException('La extensión PHP ZipArchive no está disponible en este servidor.');
        }

        $numericSet = array_flip($numericCols);
        $colCount = count($headers);
        $lastColLetter = self::colLetter($colCount);

        $sheetTmp = tempnam(sys_get_temp_dir(), 'xlsx_sheet_');
        $xlsxTmp = tempnam(sys_get_temp_dir(), 'xlsx_out_') . '.xlsx';

        $fh = fopen($sheetTmp, 'wb');
        if (!$fh) {
            throw new RuntimeException('No se pudo crear archivo temporal para generar Excel.');
        }

        // Cabecera del worksheet
        fwrite($fh, '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>' . "\n");
        fwrite($fh, '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">');
        fwrite($fh, '<sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>');
        fwrite($fh, '<sheetFormatPr defaultRowHeight="16"/>');

        if (!empty($colWidths)) {
            fwrite($fh, '<cols>');
            for ($i = 0; $i < $colCount; $i++) {
                $w = (float) ($colWidths[$i] ?? 16);
                $idx = $i + 1;
                fwrite($fh, '<col min="' . $idx . '" max="' . $idx . '" width="' . $w . '" customWidth="1"/>');
            }
            fwrite($fh, '</cols>');
        }

        fwrite($fh, '<sheetData>');

        // Fila 1: Encabezados con estilo 1 (negrita, fondo azul, texto blanco)
        fwrite($fh, '<row r="1" ht="22" customHeight="1">');
        foreach ($headers as $ci => $h) {
            $ref = self::colLetter($ci + 1) . '1';
            $val = self::xmlEscape((string) $h);
            fwrite($fh, '<c r="' . $ref . '" t="inlineStr" s="1"><is><t>' . $val . '</t></is></c>');
        }
        fwrite($fh, '</row>');

        $rowNum = 1;
        foreach ($rows as $row) {
            $rowNum++;
            $line = '<row r="' . $rowNum . '">';
            for ($ci = 0; $ci < $colCount; $ci++) {
                $ref = self::colLetter($ci + 1) . $rowNum;
                $raw = $row[$ci] ?? '';
                if (isset($numericSet[$ci])) {
                    $num = is_numeric($raw) ? round((float) $raw, 2) : 0.0;
                    $line .= '<c r="' . $ref . '" s="2"><v>' . sprintf('%.2F', $num) . '</v></c>';
                } else {
                    $str = self::sanitizeText((string) $raw);
                    if ($str === '') {
                        $line .= '<c r="' . $ref . '"/>';
                    } else {
                        $line .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . self::xmlEscape($str) . '</t></is></c>';
                    }
                }
            }
            $line .= '</row>';
            fwrite($fh, $line);
        }

        fwrite($fh, '</sheetData>');
        fwrite($fh, '<autoFilter ref="A1:' . $lastColLetter . $rowNum . '"/>');
        fwrite($fh, '</worksheet>');
        fclose($fh);

        $safeSheetName = self::xmlEscape(mb_substr(preg_replace('/[:\\\\\/\?\*\[\]]/', '', $sheetName) ?: 'Datos', 0, 31));

        $zip = new ZipArchive();
        if ($zip->open($xlsxTmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($sheetTmp);
            throw new RuntimeException('No se pudo empaquetar el archivo Excel (.xlsx).');
        }

        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">
  <Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>
  <Default Extension="xml" ContentType="application/xml"/>
  <Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>
  <Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>
  <Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>
</Types>');

        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>
</Relationships>');

        $zip->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">
  <Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>
  <Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>
</Relationships>');

        $zip->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">
  <sheets>
    <sheet name="' . $safeSheetName . '" sheetId="1" r:id="rId1"/>
  </sheets>
</workbook>');

        // Estilos: 0 = default, 1 = header azul negrita blanco, 2 = número con 2 decimales
        $zip->addFromString('xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>
<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">
  <fonts count="2">
    <font><sz val="10"/><name val="Calibri"/></font>
    <font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>
  </fonts>
  <fills count="3">
    <fill><patternFill patternType="none"/></fill>
    <fill><patternFill patternType="gray125"/></fill>
    <fill><patternFill patternType="solid"><fgColor rgb="FF1E3A8A"/><bgColor indexed="64"/></patternFill></fill>
  </fills>
  <borders count="1">
    <border><left/><right/><top/><bottom/><diagonal/></border>
  </borders>
  <cellStyleXfs count="1">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0"/>
  </cellStyleXfs>
  <cellXfs count="3">
    <xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>
    <xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>
    <xf numFmtId="4" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>
  </cellXfs>
</styleSheet>');

        $zip->addFile($sheetTmp, 'xl/worksheets/sheet1.xml');
        $zip->close();
        @unlink($sheetTmp);

        return $xlsxTmp;
    }

    private static function colLetter(int $index1Based): string
    {
        $letter = '';
        while ($index1Based > 0) {
            $rem = ($index1Based - 1) % 26;
            $letter = chr(65 + $rem) . $letter;
            $index1Based = intdiv($index1Based - 1, 26);
        }
        return $letter;
    }

    private static function sanitizeText(string $text): string
    {
        // Quitar caracteres de control inválidos en XML 1.0 y limitar a 32700 chars (límite de celda de Excel = 32767)
        $clean = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $text) ?? '';
        if (mb_strlen($clean, 'UTF-8') > 32700) {
            $clean = mb_substr($clean, 0, 32697, 'UTF-8') . '...';
        }
        return $clean;
    }

    private static function xmlEscape(string $str): string
    {
        return htmlspecialchars($str, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
