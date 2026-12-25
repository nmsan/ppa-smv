<?php

declare(strict_types=1);

namespace App\Accounts\IO\Reports;

use App\Accounts\UseCases\Contracts\AccountsSpreadsheetWriter;
use App\Accounts\UseCases\Responses\Report;
use App\Accounts\UseCases\Responses\ReportRow;
use App\Accounts\UseCases\Responses\ReportTable;
use Carbon\CarbonImmutable;
use RuntimeException;
use ZipArchive;

/**
 * A plain .xlsx written by hand, as the statement reader reads one: a
 * workbook is a zip of a few XML files, and the reports need nothing more
 * than text, numbers, dates and bold, so no spreadsheet library is needed.
 * Money is written in rupees as numbers, so the auditor can add it up.
 */
final class XlsxAccountsSpreadsheetWriter implements AccountsSpreadsheetWriter
{
    private const PLAIN = 0;

    private const BOLD = 1;

    private const MONEY = 2;

    private const BOLD_MONEY = 3;

    private const DATE = 4;

    private const TITLE = 5;

    private const ITALIC = 6;

    private const ITALIC_MONEY = 7;

    public function reports(Report ...$reports): string
    {
        $path = tempnam(sys_get_temp_dir(), 'ppa-xlsx-');
        if ($path === false) {
            throw new RuntimeException('Could not make a temporary file for the workbook.');
        }
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Could not write the workbook.');
        }

        $names = [];
        foreach (array_values($reports) as $i => $report) {
            $names[] = $this->sheetName($report->title, $names);
            $zip->addFromString('xl/worksheets/sheet'.($i + 1).'.xml', $this->sheet($report));
        }
        $zip->addFromString('[Content_Types].xml', $this->contentTypes(count($names)));
        $zip->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
            .'<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', $this->workbook($names));
        $zip->addFromString('xl/_rels/workbook.xml.rels', $this->workbookRels(count($names)));
        $zip->addFromString('xl/styles.xml', $this->styles());
        $zip->close();

        $contents = (string) file_get_contents($path);
        @unlink($path);

        return $contents;
    }

    private function sheet(Report $report): string
    {
        $rows = [];
        $rows[] = [[$report->title, self::TITLE]];
        $rows[] = [[$report->period, self::PLAIN]];
        $rows[] = [];
        $widest = 1;
        foreach ($report->tables as $table) {
            $widest = max($widest, count($table->columns));
            if ($table->heading !== null) {
                $rows[] = [[$table->heading, self::BOLD]];
            }
            $rows[] = array_map(fn (array $c) => [$c['label'], self::BOLD], $table->columns);
            foreach ($table->rows as $row) {
                $rows[] = $this->cells($table, $row);
            }
            $rows[] = [];
        }
        foreach ($report->notes as $note) {
            $rows[] = [[$note, self::ITALIC]];
        }

        $xml = '';
        foreach ($rows as $r => $cells) {
            $xml .= '<row r="'.($r + 1).'">';
            foreach ($cells as $c => [$value, $style]) {
                $xml .= $this->cell($this->column($c).($r + 1), $value, $style);
            }
            $xml .= '</row>';
        }
        $cols = '<col min="1" max="1" width="42" customWidth="1"/>'.($widest > 1 ? '<col min="2" max="'.$widest.'" width="18" customWidth="1"/>' : '');

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><cols>'.$cols.'</cols><sheetData>'.$xml.'</sheetData></worksheet>';
    }

    /** @return list<array{0: string|int|float|null, 1: int}> */
    private function cells(ReportTable $table, ReportRow $row): array
    {
        $strong = in_array($row->style, [ReportRow::TOTAL, ReportRow::SUBTOTAL, ReportRow::HEADING], true);
        $soft = $row->style === ReportRow::DETAIL;
        $cells = [];
        foreach ($table->columns as $i => $column) {
            $value = $row->cells[$i] ?? null;
            $cells[] = match (true) {
                $value === null => [null, self::PLAIN],
                $column['kind'] === ReportTable::MONEY => [((int) $value) / 100, $strong ? self::BOLD_MONEY : ($soft ? self::ITALIC_MONEY : self::MONEY)],
                $column['kind'] === ReportTable::DATE => [intdiv(CarbonImmutable::createFromFormat('!Y-m-d', substr((string) $value, 0, 10), 'UTC')->getTimestamp(), 86400) + 25569, self::DATE],
                default => [(string) $value, $strong ? self::BOLD : ($soft ? self::ITALIC : self::PLAIN)],
            };
        }

        return $cells;
    }

    private function cell(string $ref, string|int|float|null $value, int $style): string
    {
        if ($value === null) {
            return '';
        }
        if (is_string($value)) {
            return '<c r="'.$ref.'" t="inlineStr" s="'.$style.'"><is><t xml:space="preserve">'.$this->escape($value).'</t></is></c>';
        }

        return '<c r="'.$ref.'" s="'.$style.'"><v>'.$value.'</v></c>';
    }

    private function column(int $index): string
    {
        $name = '';
        for ($n = $index + 1; $n > 0; $n = intdiv($n - 1, 26)) {
            $name = chr(65 + ($n - 1) % 26).$name;
        }

        return $name;
    }

    /** @param  list<string>  $taken */
    private function sheetName(string $title, array $taken): string
    {
        $base = mb_substr(trim((string) preg_replace('/[\[\]:*?\/\\\\]/', ' ', $title)), 0, 28);
        $name = $base;
        for ($i = 2; in_array($name, $taken, true); $i++) {
            $name = $base.' '.$i;
        }

        return $name;
    }

    private function escape(string $text): string
    {
        // Control characters other than tab and newlines are not allowed in XML.
        return htmlspecialchars((string) preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', '', $text), ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }

    private function contentTypes(int $sheets): string
    {
        $overrides = '';
        for ($i = 1; $i <= $sheets; $i++) {
            $overrides .= '<Override PartName="/xl/worksheets/sheet'.$i.'.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
            .'<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
            .'<Default Extension="xml" ContentType="application/xml"/>'
            .'<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
            .'<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
            .$overrides.'</Types>';
    }

    /** @param  list<string>  $names */
    private function workbook(array $names): string
    {
        $sheets = '';
        foreach ($names as $i => $name) {
            $sheets .= '<sheet name="'.$this->escape($name).'" sheetId="'.($i + 1).'" r:id="rId'.($i + 1).'"/>';
        }

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
            .'<sheets>'.$sheets.'</sheets></workbook>';
    }

    private function workbookRels(int $sheets): string
    {
        $rels = '';
        for ($i = 1; $i <= $sheets; $i++) {
            $rels .= '<Relationship Id="rId'.$i.'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet'.$i.'.xml"/>';
        }
        $rels .= '<Relationship Id="rId'.($sheets + 1).'" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'.$rels.'</Relationships>';
    }

    private function styles(): string
    {
        // Fonts: plain, bold, title, italic. Formats: 4 is #,##0.00 and 14 a short date, both built in.
        $xf = fn (int $font, int $format) => '<xf numFmtId="'.$format.'" fontId="'.$font.'" fillId="0" borderId="0" xfId="0"'
            .($format > 0 ? ' applyNumberFormat="1"' : '').($font > 0 ? ' applyFont="1"' : '').'/>';

        return '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
            .'<fonts count="4"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font>'
            .'<font><b/><sz val="14"/><name val="Calibri"/></font><font><i/><sz val="11"/><name val="Calibri"/></font></fonts>'
            .'<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
            .'<borders count="1"><border><left/><right/><top/><bottom/><diagonal/></border></borders>'
            .'<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
            .'<cellXfs count="8">'.$xf(0, 0).$xf(1, 0).$xf(0, 4).$xf(1, 4).$xf(0, 14).$xf(2, 0).$xf(3, 0).$xf(3, 4).'</cellXfs>'
            .'<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
            .'</styleSheet>';
    }
}
