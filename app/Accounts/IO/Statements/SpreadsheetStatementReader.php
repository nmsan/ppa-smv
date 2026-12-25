<?php

declare(strict_types=1);

namespace App\Accounts\IO\Statements;

use App\Accounts\UseCases\Contracts\BankStatementReader;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Import\SheetValues;
use App\Accounts\UseCases\StatementRow;
use Carbon\CarbonImmutable;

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
    use ReadsSpreadsheets;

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

    private function unreadable(string $why): AccountsException
    {
        return AccountsException::unreadableStatement($why);
    }

    private function date(string $value): ?CarbonImmutable
    {
        return SheetValues::date($value);
    }

    private function cents(string $value): ?int
    {
        return SheetValues::cents($value);
    }
}
