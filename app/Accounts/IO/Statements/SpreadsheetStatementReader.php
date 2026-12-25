<?php

declare(strict_types=1);

namespace App\Accounts\IO\Statements;

use App\Accounts\UseCases\Contracts\BankStatementReader;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\StatementRow;
use Carbon\CarbonImmutable;
use DateTimeImmutable;
use SimpleXMLElement;
use SplFileObject;
use ZipArchive;

/**
 * Reads a bank statement saved as CSV or Excel (.xlsx). Banks name their
 * columns differently and put a few lines of account details above them, so
 * the header row is looked for among the first rows by the usual names:
 * a date, a description, and either debit and credit columns or one signed
 * amount; a reference (or cheque number) and the running balance if there.
 * Dates are read day first, as Sri Lankan banks print them.
 */
final class SpreadsheetStatementReader implements BankStatementReader
{
    private const COLUMNS = [
        'date' => ['date', 'txn date', 'transaction date', 'trans date', 'tran date', 'posting date', 'post date', 'booking date', 'value date'],
        'description' => ['description', 'narration', 'particulars', 'details', 'transaction details', 'transaction description', 'remarks', 'narrative'],
        'reference' => ['reference', 'ref', 'ref no', 'reference no', 'reference number', 'cheque no', 'cheque number', 'chq no', 'cheque', 'instrument no'],
        'debit' => ['debit', 'debits', 'withdrawal', 'withdrawals', 'dr', 'debit amount', 'paid out', 'money out'],
        'credit' => ['credit', 'credits', 'deposit', 'deposits', 'cr', 'credit amount', 'paid in', 'money in'],
        'amount' => ['amount', 'transaction amount', 'txn amount'],
        'balance' => ['balance', 'running balance', 'closing balance', 'available balance', 'ledger balance'],
    ];

    public function read(string $path, string $fileName): array
    {
        $rows = match (strtolower(pathinfo($fileName, PATHINFO_EXTENSION))) {
            'csv', 'txt' => $this->csvRows($path),
            'xlsx' => $this->xlsxRows($path),
            default => throw AccountsException::unreadableStatement('save it as CSV or Excel (.xlsx) from online banking.'),
        };

        [$headerAt, $columns] = $this->findHeader($rows);
        $read = [];
        foreach (array_slice($rows, $headerAt + 1) as $row) {
            $line = $this->line($row, $columns);
            if ($line !== null) {
                $read[] = $line;
            }
        }
        if ($read === []) {
            throw AccountsException::unreadableStatement('it has no transactions under its headings.');
        }

        return $read;
    }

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
            throw AccountsException::unreadableStatement('the Excel file is damaged.');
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
            throw AccountsException::unreadableStatement('the Excel file has no sheet.');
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

    /**
     * @param  list<list<string>>  $rows
     * @return array{int, array<string, int>}
     */
    private function findHeader(array $rows): array
    {
        foreach (array_slice($rows, 0, 25) as $at => $row) {
            $columns = [];
            foreach ($row as $i => $cell) {
                $name = trim(preg_replace('/[^a-z ]/', ' ', strtolower($cell)) ?? '');
                $name = preg_replace('/\s+/', ' ', $name) ?? $name;
                foreach (self::COLUMNS as $key => $names) {
                    if (! isset($columns[$key]) && in_array($name, $names, true)) {
                        $columns[$key] = $i;
                        break;
                    }
                }
            }
            $hasMoney = isset($columns['amount']) || (isset($columns['debit']) && isset($columns['credit']));
            if (isset($columns['date'], $columns['description']) && $hasMoney) {
                return [$at, $columns];
            }
        }

        throw AccountsException::unreadableStatement('no row of headings with a date, a description and the amounts was found.');
    }

    /** @param  list<string>  $row  @param  array<string, int>  $columns */
    private function line(array $row, array $columns): ?StatementRow
    {
        $date = $this->date($row[$columns['date']] ?? '');
        if ($date === null) {
            return null; // a total, a page footer or a blank line
        }

        if (isset($columns['debit'], $columns['credit'])) {
            $out = $this->cents($row[$columns['debit']] ?? '');
            $in = $this->cents($row[$columns['credit']] ?? '');
            $amount = ($in ?? 0) - abs($out ?? 0);
        } else {
            $amount = $this->cents($row[$columns['amount']] ?? '') ?? 0;
        }
        if ($amount === 0) {
            return null;
        }

        $reference = isset($columns['reference']) ? ($row[$columns['reference']] ?? '') : '';
        $balance = isset($columns['balance']) ? $this->cents($row[$columns['balance']] ?? '') : null;

        return new StatementRow(
            on: $date,
            description: mb_substr($row[$columns['description']] ?? '' ?: 'No description', 0, 255),
            amountCents: $amount,
            reference: $reference === '' ? null : mb_substr($reference, 0, 255),
            balanceCents: $balance,
        );
    }

    private function date(string $value): ?CarbonImmutable
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }
        if (preg_match('/^\d{5}(\.\d+)?$/', $value) === 1) {
            // Excel counts days from 30 December 1899.
            return CarbonImmutable::create(1899, 12, 30)->addDays((int) $value)->startOfDay();
        }
        $value = preg_replace('/\s+\d{1,2}:\d{2}(:\d{2})?.*$/', '', $value) ?? $value;
        foreach (['!d/m/Y', '!d-m-Y', '!d.m.Y', '!Y-m-d', '!Y/m/d', '!d/m/y', '!d-m-y', '!d-M-Y', '!d M Y', '!d-M-y', '!d M y'] as $format) {
            $date = DateTimeImmutable::createFromFormat($format, $value);
            $errors = DateTimeImmutable::getLastErrors();
            if ($date !== false && ($errors === false || ($errors['warning_count'] === 0 && $errors['error_count'] === 0))) {
                return CarbonImmutable::instance($date)->startOfDay();
            }
        }

        return null;
    }

    /** "1,250.00", "(500.00)", "500.00 DR", "Rs. 75" to signed cents; blank is null. */
    private function cents(string $value): ?int
    {
        $value = strtoupper(trim($value));
        if ($value === '' || $value === '-') {
            return null;
        }
        $negative = str_starts_with($value, '(') || str_starts_with($value, '-') || str_ends_with($value, 'DR');
        $number = preg_replace('/[^0-9.]/', '', $value) ?? '';
        if ($number === '' || ! is_numeric($number)) {
            return null;
        }
        $cents = (int) round((float) $number * 100);

        return $negative ? -$cents : $cents;
    }

    private function clean(string $value): string
    {
        return trim(preg_replace('/^\xEF\xBB\xBF/', '', $value) ?? $value);
    }
}
