<?php

namespace App\Services;

use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

/**
 * Generator berkas Microsoft Excel (.xlsx / OOXML) murni tanpa dependensi eksternal.
 * Menghasilkan workbook rapi dengan kop judul, header berwarna FTI, lebar kolom otomatis,
 * border tipis, zebra striping, format angka Rupiah (#,##0), freeze panes, auto-filter,
 * dan baris total otomatis (=SUM).
 */
class ExcelXlsxExporter
{
    /**
     * @param  string  $judul  Judul utama di baris 1
     * @param  string  $subjudul  Subjudul/keterangan tanggal & total di baris 2
     * @param  string  $namaSheet  Nama lembar kerja (maks 31 karakter)
     * @param  list<array{label: string, tipe?: 'text'|'int'|'currency', width?: float, sum?: bool}>  $kolom
     * @param  list<list<mixed>>  $baris
     * @param  string  $namaBerkas  Nama file .xlsx
     */
    public static function download(
        string $judul,
        string $subjudul,
        string $namaSheet,
        array $kolom,
        array $baris,
        string $namaBerkas
    ): StreamedResponse {
        $binary = self::buildXlsxBinary($judul, $subjudul, $namaSheet, $kolom, $baris);

        return response()->streamDownload(function () use ($binary) {
            echo $binary;
        }, $namaBerkas, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0',
        ]);
    }

    /**
     * @param  list<array{label: string, tipe?: 'text'|'int'|'currency', width?: float, sum?: bool}>  $kolom
     * @param  list<list<mixed>>  $baris
     */
    public static function buildXlsxBinary(
        string $judul,
        string $subjudul,
        string $namaSheet,
        array $kolom,
        array $baris
    ): string {
        $sheetName = preg_replace('/[\\\\\/\?\*\[\]\:]/', ' ', trim($namaSheet)) ?: 'Data';
        $sheetName = mb_substr($sheetName, 0, 31);

        $tmpFile = tempnam(sys_get_temp_dir(), 'xlsx_');
        if ($tmpFile === false) {
            throw new \RuntimeException('Gagal membuat berkas sementara untuk ekspor Excel.');
        }

        $zip = new ZipArchive();
        if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpFile);
            throw new \RuntimeException('Gagal membuka arsip ZIP untuk berkas Excel.');
        }

        $zip->addFromString('[Content_Types].xml', self::contentTypesXml());
        $zip->addFromString('_rels/.rels', self::rootRelsXml());
        $zip->addFromString('xl/_rels/workbook.xml.rels', self::workbookRelsXml());
        $zip->addFromString('xl/workbook.xml', self::workbookXml($sheetName));
        $zip->addFromString('xl/styles.xml', self::stylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', self::sheetXml($judul, $subjudul, $kolom, $baris));

        $zip->close();

        $binary = (string) file_get_contents($tmpFile);
        @unlink($tmpFile);

        return $binary;
    }

    private static function colLetter(int $index): string
    {
        $letter = '';
        $n = $index + 1;
        while ($n > 0) {
            $rem = ($n - 1) % 26;
            $letter = chr(65 + $rem) . $letter;
            $n = intdiv($n - 1, 26);
        }

        return $letter;
    }

    private static function esc(string $text): string
    {
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    /**
     * @param  list<array{label: string, tipe?: 'text'|'int'|'currency', width?: float, sum?: bool}>  $kolom
     * @param  list<list<mixed>>  $baris
     */
    private static function sheetXml(string $judul, string $subjudul, array $kolom, array $baris): string
    {
        $numCols = count($kolom);
        $lastCol = self::colLetter($numCols - 1);

        // Hitung lebar kolom otomatis dari panjang header & isi data
        $widths = [];
        foreach ($kolom as $ci => $meta) {
            $maxLen = mb_strlen($meta['label']) + 4;
            foreach ($baris as $row) {
                $val = $row[$ci] ?? '';
                if (($meta['tipe'] ?? 'text') === 'currency' && is_numeric($val)) {
                    $len = strlen(number_format((float) $val, 0, ',', '.')) + 4;
                } else {
                    $len = mb_strlen((string) $val) + 3;
                }
                if ($len > $maxLen) {
                    $maxLen = $len;
                }
            }
            $defaultWidth = min(46.0, max(10.0, $maxLen * 1.12));
            $widths[$ci] = isset($meta['width']) ? max((float) $meta['width'], $defaultWidth) : $defaultWidth;
        }

        $colsXml = '<cols>';
        foreach ($widths as $ci => $w) {
            $colNum = $ci + 1;
            $wFmt = number_format($w, 2, '.', '');
            $colsXml .= "<col min=\"{$colNum}\" max=\"{$colNum}\" width=\"{$wFmt}\" customWidth=\"1\"/>";
        }
        $colsXml .= '</cols>';

        $rowsXml = '';

        // Baris 1: Judul Utama (merged)
        $rowsXml .= '<row r="1" ht="26" customHeight="1">'
            . '<c r="A1" t="inlineStr" s="1"><is><t>' . self::esc($judul) . '</t></is></c>'
            . '</row>';

        // Baris 2: Subjudul / Tanggal cetak (merged)
        $rowsXml .= '<row r="2" ht="18" customHeight="1">'
            . '<c r="A2" t="inlineStr" s="2"><is><t>' . self::esc($subjudul) . '</t></is></c>'
            . '</row>';

        // Baris 3: Spasi kosong
        $rowsXml .= '<row r="3" ht="8" customHeight="1"/>';

        // Baris 4: Header Tabel
        $rowsXml .= '<row r="4" ht="24" customHeight="1">';
        foreach ($kolom as $ci => $meta) {
            $ref = self::colLetter($ci) . '4';
            $rowsXml .= '<c r="' . $ref . '" t="inlineStr" s="3"><is><t>' . self::esc($meta['label']) . '</t></is></c>';
        }
        $rowsXml .= '</row>';

        // Baris Data (mulai baris 5)
        $startDataRow = 5;
        $curRow = $startDataRow;
        foreach ($baris as $ri => $row) {
            $zebra = ($ri % 2 === 1);
            $rowsXml .= '<row r="' . $curRow . '" ht="20" customHeight="1">';
            foreach ($kolom as $ci => $meta) {
                $ref = self::colLetter($ci) . $curRow;
                $tipe = $meta['tipe'] ?? 'text';
                $val = $row[$ci] ?? '';

                if ($tipe === 'currency' && is_numeric($val)) {
                    $style = $zebra ? '8' : '5';
                    $num = number_format((float) $val, 0, '.', '');
                    $rowsXml .= '<c r="' . $ref . '" s="' . $style . '"><v>' . $num . '</v></c>';
                } elseif ($tipe === 'int' && is_numeric($val)) {
                    $style = $zebra ? '9' : '6';
                    $rowsXml .= '<c r="' . $ref . '" s="' . $style . '"><v>' . (int) $val . '</v></c>';
                } else {
                    $style = $zebra ? '7' : '4';
                    $rowsXml .= '<c r="' . $ref . '" t="inlineStr" s="' . $style . '"><is><t>' . self::esc((string) $val) . '</t></is></c>';
                }
            }
            $rowsXml .= '</row>';
            $curRow++;
        }

        $endDataRow = max($startDataRow, $curRow - 1);

        // Baris Total jika ada kolom bertanda sum => true
        $punyaTotal = false;
        foreach ($kolom as $meta) {
            if (! empty($meta['sum'])) {
                $punyaTotal = true;
                break;
            }
        }

        if ($punyaTotal && count($baris) > 0) {
            $rowsXml .= '<row r="' . $curRow . '" ht="22" customHeight="1">';
            foreach ($kolom as $ci => $meta) {
                $colL = self::colLetter($ci);
                $ref = $colL . $curRow;
                if ($ci === 0) {
                    $rowsXml .= '<c r="' . $ref . '" t="inlineStr" s="10"><is><t>TOTAL</t></is></c>';
                } elseif (! empty($meta['sum'])) {
                    $tipe = $meta['tipe'] ?? 'currency';
                    $sId = $tipe === 'int' ? '12' : '11';
                    $rowsXml .= '<c r="' . $ref . '" s="' . $sId . '"><f>SUM(' . $colL . $startDataRow . ':' . $colL . $endDataRow . ')</f></c>';
                } else {
                    $rowsXml .= '<c r="' . $ref . '" t="inlineStr" s="10"><is><t></t></is></c>';
                }
            }
            $rowsXml .= '</row>';
        }

        $autoFilterRef = "A4:{$lastCol}{$endDataRow}";

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<sheetViews><sheetView workbookViewId="0">'
            . '<pane ySplit="4" topLeftCell="A5" activePane="bottomLeft" state="frozen"/>'
            . '</sheetView></sheetViews>'
            . '<sheetFormatPr defaultRowHeight="20"/>'
            . $colsXml
            . '<sheetData>' . $rowsXml . '</sheetData>'
            . '<autoFilter ref="' . $autoFilterRef . '"/>'
            . '<mergeCells count="2">'
            . '<mergeCell ref="A1:' . $lastCol . '1"/>'
            . '<mergeCell ref="A2:' . $lastCol . '2"/>'
            . '</mergeCells>'
            . '<pageSetup orientation="landscape" paperSize="9" fitToWidth="1" fitToHeight="0"/>'
            . '</worksheet>';
    }

    /**
     * Style index map:
     * 0 = Default
     * 1 = Title (Bold 13pt, dark emerald)
     * 2 = Subtitle (Italic 9.5pt, muted gray)
     * 3 = Table Header (Bold 10pt white on #1B4D3E, centered, wrap, border)
     * 4 = Data Text (white bg, border, left, wrap)
     * 5 = Data Currency (#,##0, white bg, border, right)
     * 6 = Data Integer (0, white bg, border, center)
     * 7 = Data Text Zebra (#F4F7F5 bg, border, left, wrap)
     * 8 = Data Currency Zebra (#,##0, #F4F7F5 bg, border, right)
     * 9 = Data Integer Zebra (0, #F4F7F5 bg, border, center)
     * 10 = Total Label (Bold, #E6EFEA bg, border, left)
     * 11 = Total Currency (Bold, #,##0, #E6EFEA bg, border, right)
     * 12 = Total Integer (Bold, 0, #E6EFEA bg, border, center)
     */
    private static function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            . '<numFmts count="1">'
            . '<numFmt numFmtId="164" formatCode="#,##0"/>'
            . '</numFmts>'
            . '<fonts count="5">'
            . '<font><sz val="10"/><color rgb="FF1E293B"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="13"/><color rgb="FF1B4D3E"/><name val="Calibri"/></font>'
            . '<font><i/><sz val="9.5"/><color rgb="FF475569"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            . '<font><b/><sz val="10"/><color rgb="FF0F172A"/><name val="Calibri"/></font>'
            . '</fonts>'
            . '<fills count="5">'
            . '<fill><patternFill patternType="none"/></fill>'
            . '<fill><patternFill patternType="gray125"/></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FF1B4D3E"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFF4F7F5"/><bgColor indexed="64"/></patternFill></fill>'
            . '<fill><patternFill patternType="solid"><fgColor rgb="FFE6EFEA"/><bgColor indexed="64"/></patternFill></fill>'
            . '</fills>'
            . '<borders count="2">'
            . '<border><left/><right/><top/><bottom/><diagonal/></border>'
            . '<border>'
            . '<left style="thin"><color rgb="FFCBD5E1"/></left>'
            . '<right style="thin"><color rgb="FFCBD5E1"/></right>'
            . '<top style="thin"><color rgb="FFCBD5E1"/></top>'
            . '<bottom style="thin"><color rgb="FFCBD5E1"/></bottom>'
            . '<diagonal/>'
            . '</border>'
            . '</borders>'
            . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            . '<cellXfs count="13">'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            . '<xf numFmtId="0" fontId="1" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="2" fillId="0" borderId="0" xfId="0" applyFont="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="3" fillId="2" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="0" borderId="1" xfId="0" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="164" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="1" fontId="0" fillId="0" borderId="1" xfId="0" applyNumberFormat="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="0" fillId="3" borderId="1" xfId="0" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center" wrapText="1"/></xf>'
            . '<xf numFmtId="164" fontId="0" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="1" fontId="0" fillId="3" borderId="1" xfId="0" applyNumberFormat="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '<xf numFmtId="0" fontId="4" fillId="4" borderId="1" xfId="0" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="left" vertical="center"/></xf>'
            . '<xf numFmtId="164" fontId="4" fillId="4" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="right" vertical="center"/></xf>'
            . '<xf numFmtId="1" fontId="4" fillId="4" borderId="1" xfId="0" applyNumberFormat="1" applyFont="1" applyFill="1" applyBorder="1" applyAlignment="1"><alignment horizontal="center" vertical="center"/></xf>'
            . '</cellXfs>'
            . '</styleSheet>';
    }

    private static function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            . '<Default Extension="xml" ContentType="application/xml"/>'
            . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            . '</Types>';
    }

    private static function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            . '</Relationships>';
    }

    private static function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            . '</Relationships>';
    }

    private static function workbookXml(string $sheetName): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" '
            . 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            . '<sheets><sheet name="' . self::esc($sheetName) . '" sheetId="1" r:id="rId1"/></sheets>'
            . '</workbook>';
    }

    /**
     * Membaca seluruh baris dari sheet pertama berkas Microsoft Excel (.xlsx)
     * tanpa dependensi eksternal (mendukung sharedStrings maupun inlineStr).
     *
     * @return list<list<string>>
     */
    public static function readRows(string $filePath): array
    {
        $zip = new ZipArchive();
        if ($zip->open($filePath) !== true) {
            throw new \RuntimeException('Berkas Excel (.xlsx) tidak valid atau rusak.');
        }

        // 1. Baca sharedStrings.xml bila ada (digunakan Microsoft Excel / LibreOffice / Google Sheets)
        $sharedStrings = [];
        $ssXml = $zip->getFromName('xl/sharedStrings.xml');
        if (is_string($ssXml) && $ssXml !== '') {
            $dom = new \DOMDocument();
            if (@$dom->loadXML($ssXml)) {
                foreach ($dom->getElementsByTagName('si') as $si) {
                    $text = '';
                    foreach ($si->getElementsByTagName('t') as $t) {
                        $text .= $t->textContent;
                    }
                    $sharedStrings[] = $text;
                }
            }
        }

        // 2. Temukan sheet pertama (xl/worksheets/sheet1.xml)
        $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
        if (! is_string($sheetXml) || $sheetXml === '') {
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (is_string($name) && preg_match('#^xl/worksheets/sheet\d+\.xml$#i', $name)) {
                    $sheetXml = $zip->getFromIndex($i);
                    break;
                }
            }
        }
        $zip->close();

        if (! is_string($sheetXml) || $sheetXml === '') {
            throw new \RuntimeException('Lembar kerja (worksheet) tidak ditemukan di dalam berkas Excel.');
        }

        $dom = new \DOMDocument();
        if (! @$dom->loadXML($sheetXml)) {
            throw new \RuntimeException('Struktur XML di dalam berkas Excel tidak valid.');
        }

        $rows = [];
        foreach ($dom->getElementsByTagName('row') as $rowEl) {
            $rowCells = [];
            $maxCol = -1;

            foreach ($rowEl->childNodes as $cell) {
                if (! ($cell instanceof \DOMElement) || $cell->localName !== 'c') {
                    continue;
                }

                $ref = $cell->getAttribute('r');
                $colIdx = $ref !== '' ? self::colLettersToIndex($ref) : ($maxCol + 1);
                $maxCol = max($maxCol, $colIdx);

                $type = $cell->getAttribute('t');
                $value = '';

                if ($type === 'inlineStr') {
                    foreach ($cell->getElementsByTagName('t') as $t) {
                        $value .= $t->textContent;
                    }
                } elseif ($type === 's') {
                    $vNode = $cell->getElementsByTagName('v')->item(0);
                    $idx = $vNode ? (int) trim($vNode->textContent) : -1;
                    $value = $sharedStrings[$idx] ?? '';
                } else {
                    $vNode = $cell->getElementsByTagName('v')->item(0);
                    $value = $vNode ? trim($vNode->textContent) : '';
                }

                $rowCells[$colIdx] = $value;
            }

            if ($maxCol >= 0) {
                $dense = [];
                for ($c = 0; $c <= $maxCol; $c++) {
                    $dense[] = $rowCells[$c] ?? '';
                }
                $rows[] = $dense;
            }
        }

        return $rows;
    }

    private static function colLettersToIndex(string $cellRef): int
    {
        if (! preg_match('/^([A-Z]+)/i', $cellRef, $m)) {
            return 0;
        }
        $letters = strtoupper($m[1]);
        $num = 0;
        for ($i = 0, $len = strlen($letters); $i < $len; $i++) {
            $num = ($num * 26) + (ord($letters[$i]) - 64);
        }

        return max(0, $num - 1);
    }
}
