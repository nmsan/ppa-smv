<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Import;

use App\Accounts\UseCases\Exceptions\AccountsException;
use Carbon\CarbonImmutable;

/**
 * A first mapping drawn from the Bank Details tab: one row for each line the
 * bank printed, with the association's reference and the reason written
 * beside it. Only what is certain is filled in (bank charges, the cash
 * withdrawals, the bank's credit reversals); every other line is left for
 * the treasurer to say what it was, so nothing is guessed.
 *
 * Whether money came in or went out is read from the running balance, so it
 * does not matter which column the sheet calls credit.
 */
final class BankDetailsDraft
{
    private const HEADINGS = [
        'post' => 'post date', 'effective' => 'eff date', 'serial' => 'serial number', 'code' => 'tc',
        'description' => 'description', 'credit' => 'credit', 'debit' => 'debit', 'balance' => 'balance',
        'reference' => 'our reference', 'reason' => 'reason / details',
    ];

    /**
     * @param  list<list<string>>  $sheet
     * @return list<array<string, string>>
     */
    public function rows(array $sheet, ?CarbonImmutable $from, string $moneyAccount = 'bank'): array
    {
        [$headerAt, $columns] = $this->header($sheet);
        $cell = fn (array $row, string $key) => isset($columns[$key]) ? trim($row[$columns[$key]] ?? '') : '';

        $rows = [];
        $previous = null;
        foreach (array_slice($sheet, $headerAt + 1, preserve_keys: true) as $at => $line) {
            $balance = SheetValues::cents($cell($line, 'balance'));
            $amount = SheetValues::cents($cell($line, 'debit')) ?? SheetValues::cents($cell($line, 'credit'));
            if ($balance === null || $amount === null || $amount === 0) {
                $previous = $balance ?? $previous;

                continue;
            }
            // The tab writes money in under DEBIT; after the first line the balance says which way it went.
            $banked = $previous === null
                ? (SheetValues::cents($cell($line, 'debit')) !== null ? abs($amount) : -abs($amount))
                : $balance - $previous;
            $notes = [];
            if ($previous !== null && abs($banked) !== abs($amount)) {
                $notes[] = 'The running balance moves by '.Mapping::rupees($banked).', not '.Mapping::rupees(abs($amount)).': check the statement.';
            }
            $previous = $balance;

            $date = SheetValues::date($cell($line, 'post')) ?? SheetValues::date($cell($line, 'effective'));
            if ($date !== null && $from !== null && $date->lessThan($from)) {
                continue;
            }
            if ($date === null) {
                $notes[] = 'No date on this line: give one.';
            }
            $bankText = PersonalData::scrub($cell($line, 'description'));
            $reason = PersonalData::scrub($cell($line, 'reason'));
            $row = [
                'ref' => $cell($line, 'reference') !== '' ? $cell($line, 'reference') : 'bank-row-'.($at + 1),
                'date' => $date?->toDateString(),
                'money_account' => $moneyAccount,
                'amount' => Mapping::rupees($banked),
                'banked' => Mapping::rupees($banked),
                'description' => $reason ?? $bankText,
                'cheque' => $cell($line, 'serial'),
                'note' => trim(implode(' ', [$bankText === null ? '' : "Bank: {$bankText}.", ...$notes])),
            ];
            $rows[] = Mapping::row([...$row, ...$this->certain($cell($line, 'code'), (string) $bankText, (string) $reason, $banked, $rows)]);
        }

        return $rows;
    }

    /**
     * What a line certainly is, from the bank's own transaction code and words.
     *
     * @param  list<array<string, string>>  $earlier
     * @return array<string, string>
     */
    private function certain(string $code, string $bankText, string $reason, int $banked, array $earlier): array
    {
        $upper = strtoupper($bankText);
        if (in_array($code, ['094', '061'], true) || str_contains($upper, 'SERVICE CHARGE') || str_contains($upper, 'COST OF CHQ') || str_starts_with($upper, 'CHG ')) {
            return ['account' => 'bank-charges'];
        }
        if ($code === '071' || str_contains($upper, 'CREDIT REVERSAL')) {
            $matches = array_values(array_filter($earlier, fn (array $r) => SheetValues::cents($r['banked']) === -$banked));
            $last = end($matches);

            return $last === false
                ? ['kind' => Mapping::REVERSAL, 'note' => 'The bank reversed a line: say which, in "reverses".']
                : ['kind' => Mapping::REVERSAL, 'reverses' => $last['ref']];
        }
        if (str_contains(strtoupper($reason), 'CASH WITHDRAWAL')) {
            return ['account' => 'cash-treasurer'];
        }

        return [];
    }

    /**
     * @param  list<list<string>>  $sheet
     * @return array{int, array<string, int>}
     */
    private function header(array $sheet): array
    {
        foreach (array_slice($sheet, 0, 30) as $at => $row) {
            $names = array_map(fn (string $c) => strtolower(trim($c)), $row);
            if (in_array('description', $names, true) && in_array('balance', $names, true)) {
                $columns = [];
                foreach (self::HEADINGS as $key => $heading) {
                    $found = array_search($heading, $names, true);
                    if ($found !== false) {
                        $columns[$key] = $found;
                    }
                }

                return [$at, $columns];
            }
        }

        throw AccountsException::unreadableSheet('no heading row with DESCRIPTION and BALANCE was found. Export the Bank Details tab.');
    }
}
