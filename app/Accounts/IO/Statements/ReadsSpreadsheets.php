<?php

declare(strict_types=1);

namespace App\Accounts\IO\Statements;

use App\Accounts\UseCases\Exceptions\AccountsException;
use SimpleXMLElement;
use SplFileObject;
use ZipArchive;

/**
 * Rows of text from a CSV file or the first sheet of an .xlsx workbook,
 * read by hand: a workbook is a zip of XML files and these readers need
 * only the cells' text.
 */
trait ReadsSpreadsheets
{
    abstract private function unreadable(string $why): AccountsException;

    /** @return list<list<string>> */
    private function csvRows(string $path): array
    {
        $file = new SplFileObject($path);
        $file->setFlags(SplFileObject::READ_CSV | SplFileObject::SKIP_EMPTY | SplFileObject::READ_AHEAD);
        $rows = [];
        foreach ($file as $row) {
            if (is_array($row) && $row !== [null]) {
                $rows[] = array_map(fn ($cell) => $this->clean((string) $cell), $row);
            }
        }

        return $rows;
    }

    /** The first sheet of a workbook, its cells as text (dates stay as Excel's day numbers). @return list<list<string>> */
    private function xlsxRows(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw $this->unreadable('the Excel file is damaged.');
        }
        $strings = [];
        $shared = $zip->getFromName('xl/sharedStrings.xml');
        if ($shared !== false) {
            foreach ((new SimpleXMLElement($shared))->si as $si) {
                $strings[] = isset($si->t) ? (string) $si->t : implode('', array_map(fn ($r) => (string) $r->t, iterator_to_array($si->r, false)));
            }
        }
        $sheet = $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        if ($sheet === false) {
            throw $this->unreadable('the Excel file has no sheet.');
        }

        $rows = [];
        foreach ((new SimpleXMLElement($sheet))->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $c) {
                $index = $this->columnIndex((string) $c['r']);
                $type = (string) $c['t'];
                $value = match ($type) {
                    's' => $strings[(int) $c->v] ?? '',
                    'inlineStr' => (string) $c->is->t,
                    default => (string) $c->v,
                };
                $cells[$index ?? count($cells)] = $this->clean($value);
            }
            if ($cells !== []) {
                $filled = array_fill(0, max(array_keys($cells)) + 1, '');
                $rows[] = array_replace($filled, $cells);
            }
        }

        return $rows;
    }

    private function columnIndex(string $reference): ?int
    {
        if (preg_match('/^([A-Z]+)/', $reference, $m) !== 1) {
            return null;
        }
        $index = 0;
        foreach (str_split($m[1]) as $letter) {
            $index = $index * 26 + (ord($letter) - 64);
        }

        return $index - 1;
    }

    private function clean(string $value): string
    {
        return trim(preg_replace('/^\xEF\xBB\xBF/', '', $value) ?? $value);
    }
}
