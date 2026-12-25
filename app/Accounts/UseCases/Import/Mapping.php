<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Import;

/**
 * The mapping file the treasurer checks before anything is brought in: one
 * row for each line of an entry, rows with the same ref making one entry.
 * Amounts are signed as the money moved: plus for money into the money
 * account, minus for money out. "banked" is what the bank or the cash book
 * shows for the whole entry, on its first row; the rows' amounts must add up
 * to it, which is how a netted line is grossed up and a combined one split.
 */
final class Mapping
{
    public const COLUMNS = [
        'ref', 'date', 'kind', 'money_account', 'account', 'amount', 'banked', 'fund', 'event',
        'party', 'counterparty', 'description', 'memo', 'cheque', 'reverses', 'note',
    ];

    /** A line already in the other file (cash taken from the bank, say), or one not to bring in. */
    public const SKIP = 'skip';

    /** The bank or cash book cancelling an earlier line: "reverses" names its ref. */
    public const REVERSAL = 'reversal';

    /**
     * @param  array<string, string|int|null>  $values
     * @return array<string, string>
     */
    public static function row(array $values): array
    {
        $row = [];
        foreach (self::COLUMNS as $column) {
            $value = $values[$column] ?? '';
            $row[$column] = $value === null ? '' : (string) $value;
        }

        return $row;
    }

    /** Rupees as the file writes them: 1,250.00 or -1,250.00. */
    public static function rupees(int $cents): string
    {
        return ($cents < 0 ? '-' : '').number_format(abs($cents) / 100, 2);
    }

    /** @param  list<array<string, string>>  $rows */
    public static function csv(array $rows): string
    {
        $out = fopen('php://temp', 'r+');
        if ($out === false) {
            throw new \RuntimeException('Could not write the mapping file.');
        }
        fputcsv($out, self::COLUMNS, escape: '');
        foreach ($rows as $row) {
            fputcsv($out, array_values(self::row($row)), escape: '');
        }
        rewind($out);
        $csv = (string) stream_get_contents($out);
        fclose($out);

        return $csv;
    }

    /**
     * The file's rows by column name, with the line number each came from.
     *
     * @param  list<list<string>>  $rows
     * @return list<array{line: int, values: array<string, string>}>
     */
    public static function read(array $rows): array
    {
        $header = array_map(fn (string $h) => strtolower(trim($h)), $rows[0] ?? []);
        $read = [];
        foreach (array_slice($rows, 1) as $i => $cells) {
            if (implode('', array_map('trim', $cells)) === '') {
                continue;
            }
            $values = [];
            foreach ($header as $at => $name) {
                $values[$name] = trim($cells[$at] ?? '');
            }
            $read[] = ['line' => $i + 2, 'values' => self::row($values)];
        }

        return $read;
    }

    /**
     * Any sheet with a heading row, its rows by heading, such as the events file.
     *
     * @param  list<list<string>>  $rows
     * @return list<array{line: int, values: array<string, string>}>
     */
    public static function readAny(array $rows): array
    {
        $header = array_map(fn (string $h) => strtolower(trim($h)), $rows[0] ?? []);
        $read = [];
        foreach (array_slice($rows, 1) as $i => $cells) {
            if (implode('', array_map('trim', $cells)) === '') {
                continue;
            }
            $read[] = ['line' => $i + 2, 'values' => array_combine($header, array_map(fn (int $at) => trim($cells[$at] ?? ''), array_keys($header)))];
        }

        return $read;
    }

    /** @param  list<list<string>>  $rows */
    public static function missingColumns(array $rows): array
    {
        $header = array_map(fn (string $h) => strtolower(trim($h)), $rows[0] ?? []);

        return array_values(array_diff(['ref', 'date', 'money_account', 'account', 'amount', 'banked'], $header));
    }
}
