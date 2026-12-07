<?php
/**
 * 极简原生 Excel (.xlsx) 生成器（基于 PHP ZipArchive，无第三方依赖）
 * 使用 inlineStr 写入字符串，兼容 Excel / WPS / LibreOffice 且中文零乱码
 */
final class Xlsx
{
    /**
     * @param array<int, array{name:string, headers:string[], widths?:int[], rows:array<int, array<int, scalar|null>>}> $sheets
     */
    public static function generate(array $sheets): string
    {
        if (!class_exists('ZipArchive')) {
            throw new RuntimeException('服务器未启用 ZipArchive 扩展');
        }
        $tmp = StoragePath::tempFile('syxlsx');
        if ($tmp === false) {
            throw new RuntimeException('无法创建临时文件');
        }

        $zip = new ZipArchive();
        if ($zip->open($tmp, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmp);
            throw new RuntimeException('无法生成 Excel 压缩包');
        }

        $sheetOverrides = '';
        $wbSheets = '';
        $wbRels = '';
        foreach ($sheets as $idx => $sheet) {
            $num = $idx + 1;
            $title = self::cleanSheetName((string) ($sheet['name'] ?? ('Sheet' . $num)), $num);
            $sheetOverrides .= '<Override PartName="/xl/worksheets/sheet' . $num . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
            $wbSheets .= '<sheet name="' . self::esc($title) . '" sheetId="' . $num . '" r:id="rId' . $num . '"/>';
            $wbRels .= '<Relationship Id="rId' . $num . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $num . '.xml"/>';
            $zip->addFromString('xl/worksheets/sheet' . $num . '.xml', self::buildSheet($sheet));
        }

        $styleRid = count($sheets) + 1;
        $wbRels .= '<Relationship Id="rId' . $styleRid . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . $sheetOverrides
            . '</Types>';

        $rootRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';

        $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets>' . $wbSheets . '</sheets>'
            . '</workbook>';

        $workbookRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . $wbRels
            . '</Relationships>';

        $zip->addFromString('[Content_Types].xml', $contentTypes);
        $zip->addFromString('_rels/.rels', $rootRels);
        $zip->addFromString('xl/workbook.xml', $workbook);
        $zip->addFromString('xl/_rels/workbook.xml.rels', $workbookRels);
        $zip->addFromString('xl/styles.xml', self::stylesXml());
        $zip->close();

        return $tmp;
    }

    private static function buildSheet(array $sheet): string
    {
        $headers = array_values($sheet['headers'] ?? []);
        $rows = $sheet['rows'] ?? [];
        $widths = $sheet['widths'] ?? [];

        $colsXml = '';
        if ($widths) {
            $colsXml .= '<cols>';
            foreach (array_values($widths) as $i => $w) {
                $colNum = $i + 1;
                $colsXml .= '<col min="' . $colNum . '" max="' . $colNum . '" width="' . max(6, (int) $w) . '" customWidth="1"/>';
            }
            $colsXml .= '</cols>';
        }

        $body = '';
        $r = 1;
        if ($headers) {
            $body .= self::rowXml($r++, $headers, 1);
        }
        foreach ($rows as $row) {
            $body .= self::rowXml($r++, array_values($row), 2);
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0"><pane ySplit="' . ($headers ? 1 : 0) . '" topLeftCell="A' . ($headers ? 2 : 1) . '" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews>'
            . $colsXml
            . '<sheetData>' . $body . '</sheetData>'
            . '</worksheet>';
    }

    private static function rowXml(int $rowIndex, array $cells, int $styleId): string
    {
        $out = '<row r="' . $rowIndex . '">';
        foreach ($cells as $cIdx => $val) {
            $ref = self::colName($cIdx) . $rowIndex;
            if (is_int($val) || is_float($val)) {
                $out .= '<c r="' . $ref . '" s="' . $styleId . '"><v>' . $val . '</v></c>';
            } else {
                $str = self::cleanStr((string) ($val ?? ''));
                $out .= '<c r="' . $ref . '" s="' . $styleId . '" t="inlineStr"><is><t xml:space="preserve">' . self::esc($str) . '</t></is></c>';
            }
        }
        return $out . '</row>';
    }

    private static function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<fonts count="2">'
            . '<font><sz val="11"/><name val="Microsoft YaHei"/></font>'
            . '<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Microsoft YaHei"/></font>'
            . '</fonts>'
            . '<fills count="3">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF8B3A3A"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border>'
            . '<left style="thin"><color rgb="FFDCD3B2"/></left>'
            . '<right style="thin"><color rgb="FFDCD3B2"/></right>'
            . '<top style="thin"><color rgb="FFDCD3B2"/></top>'
            . '<bottom style="thin"><color rgb="FFDCD3B2"/></bottom>'
            . '<diagonal/>'
            . '</border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="3">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1"><alignment vertical="center" horizontal="center"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1"><alignment vertical="center" wrapText="1"/></xf>'
            . '</cellXfs>'
            . '</styleSheet>';
    }

    private static function colName(int $index): string
    {
        $name = '';
        $n = $index + 1;
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $name = chr(65 + $rem) . $name;
            $n = intdiv($n - 1, 26);
        }
        return $name;
    }

    private static function cleanSheetName(string $name, int $fallback): string
    {
        $name = preg_replace('/[\\\\\/\?\*\[\]:]/u', '', self::cleanStr($name));
        $name = trim($name);
        if ($name === '') {
            return 'Sheet' . $fallback;
        }
        return function_exists('mb_substr') ? mb_substr($name, 0, 31, 'UTF-8') : substr($name, 0, 31);
    }

    private static function cleanStr(string $s): string
    {
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/u', '', $s) ?? '';
    }

    private static function esc(string $s): string
    {
        return htmlspecialchars($s, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}
