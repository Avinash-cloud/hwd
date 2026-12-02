<?php

namespace App\Services;

use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use ZipArchive;

class ExcelExportService
{
    /**
     * Stream an XLSX Excel workbook download for the given headers and rows.
     *
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, scalar|null>>  $rows
     */
    public function downloadXlsx(
        string $filename,
        string $sheetTitle,
        array $headers,
        iterable $rows
    ): StreamedResponse {
        $xlsxPath = $this->buildWorkbookFile($sheetTitle, $headers, $rows);

        return response()->streamDownload(
            function () use ($xlsxPath): void {
                try {
                    if (is_file($xlsxPath)) {
                        readfile($xlsxPath);
                    }
                } finally {
                    if (is_file($xlsxPath)) {
                        @unlink($xlsxPath);
                    }
                }
            },
            $filename,
            [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'max-age=0, no-cache, no-store, must-revalidate',
            ]
        );
    }

    /**
     * Build a temporary ECMA-376 OpenXML (.xlsx) workbook file on disk and return its path.
     *
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, scalar|null>>  $rows
     */
    public function buildWorkbookFile(string $sheetTitle, array $headers, iterable $rows): string
    {
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException('PHP ZipArchive extension is required to generate Excel (.xlsx) files.');
        }

        $tmpFile = tempnam(sys_get_temp_dir(), 'hb_xlsx_');
        if ($tmpFile === false) {
            throw new RuntimeException('Unable to allocate temporary file for Excel export.');
        }

        $zip = new ZipArchive;
        if ($zip->open($tmpFile, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            @unlink($tmpFile);
            throw new RuntimeException('Unable to open temporary Excel archive.');
        }

        $safeSheetName = $this->sanitizeSheetTitle($sheetTitle);
        $sheetXml = $this->buildSheetXml($headers, $rows);

        $zip->addFromString('[Content_Types].xml', $this->contentTypesXml());
        $zip->addFromString('_rels/.rels', $this->rootRelsXml());
        $zip->addFromString('xl/workbook.xml', $this->workbookXml($safeSheetName));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRelsXml());
        $zip->addFromString('xl/styles.xml', $this->stylesXml());
        $zip->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $zip->close();

        return $tmpFile;
    }

    /**
     * @param  array<int, string>  $headers
     * @param  iterable<int, array<int, scalar|null>>  $rows
     */
    protected function buildSheetXml(array $headers, iterable $rows): string
    {
        $columnWidths = array_map(
            static fn (string $header): int => max(12, min(48, mb_strlen($header) + 4)),
            array_values($headers)
        );

        $rowsXml = '';
        $rowNumber = 1;

        if (! empty($headers)) {
            $rowsXml .= $this->buildRowXml($rowNumber, array_values($headers), true, $columnWidths);
            $rowNumber++;
        }

        foreach ($rows as $row) {
            $values = array_values($row);
            $rowsXml .= $this->buildRowXml($rowNumber, $values, false, $columnWidths);
            $rowNumber++;
        }

        $colsXml = '<cols>';
        foreach ($columnWidths as $index => $width) {
            $colNum = $index + 1;
            $colsXml .= '<col min="'.$colNum.'" max="'.$colNum.'" width="'.$width.'" customWidth="1"/>';
        }
        $colsXml .= '</cols>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<sheetViews><sheetView workbookViewId="0">'
            .'<pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/>'
            .'</sheetView></sheetViews>'
            .'<sheetFormatPr defaultRowHeight="18"/>'
            .$colsXml
            .'<sheetData>'.$rowsXml.'</sheetData>'
            .'</worksheet>';
    }

    /**
     * @param  array<int, scalar|null>  $values
     * @param  array<int, int>  $columnWidths
     */
    protected function buildRowXml(int $rowNumber, array $values, bool $isHeader, array &$columnWidths): string
    {
        $styleAttr = $isHeader ? ' s="1"' : '';
        $cellsXml = '';

        foreach ($values as $colIndex => $value) {
            $cellRef = $this->columnLetter($colIndex + 1).$rowNumber;

            if (! $isHeader && (is_int($value) || is_float($value))) {
                $numStr = (string) $value;
                $columnWidths[$colIndex] = max($columnWidths[$colIndex] ?? 12, min(48, strlen($numStr) + 3));
                $cellsXml .= '<c r="'.$cellRef.'" t="n"'.$styleAttr.'><v>'.$numStr.'</v></c>';

                continue;
            }

            $text = $this->sanitizeXmlString($value === null ? '' : (string) $value);
            $columnWidths[$colIndex] = max($columnWidths[$colIndex] ?? 12, min(48, mb_strlen($text) + 3));
            $cellsXml .= '<c r="'.$cellRef.'" t="inlineStr"'.$styleAttr.'><is><t xml:space="preserve">'.$text.'</t></is></c>';
        }

        return '<row r="'.$rowNumber.'">'.$cellsXml.'</row>';
    }

    protected function columnLetter(int $index): string
    {
        $letter = '';
        while ($index > 0) {
            $mod = ($index - 1) % 26;
            $letter = chr(65 + $mod).$letter;
            $index = intdiv($index - 1, 26);
        }

        return $letter;
    }

    protected function sanitizeSheetTitle(string $title): string
    {
        $cleaned = preg_replace('/[\\\\\/\?\*\[\]:]/', ' ', $title) ?? 'Sheet1';
        $cleaned = trim(preg_replace('/\s+/', ' ', $cleaned) ?? 'Sheet1');

        return mb_substr($cleaned === '' ? 'Sheet1' : $cleaned, 0, 31);
    }

    protected function sanitizeXmlString(string $value): string
    {
        $cleaned = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value) ?? '';

        return htmlspecialchars($cleaned, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    protected function contentTypesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .'</Types>';
    }

    protected function rootRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
            .'</Relationships>';
    }

    protected function workbookXml(string $sheetTitle): string
    {
        $escapedTitle = $this->sanitizeXmlString($sheetTitle);

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets><sheet name="'.$escapedTitle.'" sheetId="1" r:id="rId1"/></sheets>'
            .'</workbook>';
    }

    protected function workbookRelsXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
            .'<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
            .'</Relationships>';
    }

    protected function stylesXml(): string
    {
        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="2">'
            .'<font><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="11"/><color rgb="FFFFFFFF"/><name val="Calibri"/></font>'
            .'</fonts>'
            .'<fills count="3">'
            .'<fill><patternFill patternType="none"/></fill>'
            .'<fill><patternFill patternType="gray125"/></fill>'
            .'<fill><patternFill patternType="solid"><fgColor rgb="FF881337"/></patternFill></fill>'
            .'</fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="2">'
            .'<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
            .'<xf numFmtId="0" fontId="1" fillId="2" borderId="0" xfId="0" applyFont="1" applyFill="1"/>'
            .'</cellXfs>'
            .'</styleSheet>';
    }
}
