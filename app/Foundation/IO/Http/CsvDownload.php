<?php

declare(strict_types=1);

namespace App\Foundation\IO\Http;

use Symfony\Component\HttpFoundation\StreamedResponse;

/** A table sent as a CSV file that opens cleanly in Excel. */
final class CsvDownload
{
    /**
     * @param  list<string>  $headings
     * @param  iterable<list<string>>  $rows
     */
    public static function of(string $filename, array $headings, iterable $rows): StreamedResponse
    {
        return response()->streamDownload(function () use ($headings, $rows): void {
            $out = fopen('php://output', 'w');
            // A byte-order mark so Excel reads Sinhala and Tamil names as UTF-8.
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headings, escape: '');
            foreach ($rows as $row) {
                fputcsv($out, array_map(self::safe(...), $row), escape: '');
            }
            fclose($out);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** A cell starting with = + - @ would run as a formula in a spreadsheet, so it is kept as text. */
    private static function safe(string $cell): string
    {
        return $cell !== '' && in_array($cell[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric($cell) ? "'".$cell : $cell;
    }
}
