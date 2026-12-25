<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Import;

use App\Accounts\UseCases\Exceptions\AccountsException;
use Carbon\CarbonImmutable;

/**
 * A first mapping drawn from an event's double-column cash book: only the
 * cash columns, because its bank columns repeat the Bank Details tab. A
 * line with cash on one side and bank on the other (a cheque cashed, cash
 * banked) is money moving between the two, already in the bank file, so it
 * is marked skip. A line without a date takes the date above it, and says so.
 */
final class CashBookDraft
{
    /**
     * @param  list<list<string>>  $sheet
     * @return list<array<string, string>>
     */
    public function rows(array $sheet, ?CarbonImmutable $from, string $moneyAccount, string $prefix): array
    {
        [$headerAt, $in, $out] = $this->header($sheet);
        $cell = fn (array $row, ?int $at) => $at === null ? '' : trim($row[$at] ?? '');

        $rows = [];
        $lastDate = ['in' => null, 'out' => null];
        foreach (array_slice($sheet, $headerAt + 1, preserve_keys: true) as $at => $line) {
            $sides = [];
            foreach (['in' => $in, 'out' => $out] as $side => $columns) {
                $date = SheetValues::date($cell($line, $columns['date']));
                $dated = $date !== null;
                $date ??= $lastDate[$side];
                $lastDate[$side] = $date;
                $sides[$side] = [
                    'date' => $date, 'dated' => $dated, 'number' => $cell($line, $columns['number']),
                    'description' => PersonalData::scrub($cell($line, $columns['description'])),
                    'cash' => SheetValues::cents($cell($line, $columns['cash'])), 'bank' => SheetValues::cents($cell($line, $columns['bank'])),
                ];
            }
            ['in' => $left, 'out' => $right] = $sides;

            if (($left['cash'] && $right['bank']) || ($left['bank'] && $right['cash'])) {
                $side = $left['cash'] ? $left : $right;
                $rows[] = $this->row($prefix, $at, $side, $left['cash'] ? $left['cash'] : -(int) $right['cash'], $moneyAccount, $from, 'in')
                    + ['kind' => Mapping::SKIP, 'note' => 'Money moved between cash and the bank: it is in the bank file already.'];

                continue;
            }
            if ($left['cash']) {
                $rows[] = $this->row($prefix, $at, $left, $left['cash'], $moneyAccount, $from, 'in');
            }
            if ($right['cash']) {
                $rows[] = $this->row($prefix, $at, $right, -$right['cash'], $moneyAccount, $from, 'out');
            }
        }

        return array_values(array_filter(array_map(fn (?array $r) => $r === null ? null : Mapping::row($r), $rows)));
    }

    /**
     * @param  array{date: ?CarbonImmutable, dated: bool, number: string, description: ?string}  $side
     * @return array<string, string>|null
     */
    private function row(string $prefix, int $at, array $side, int $cents, string $moneyAccount, ?CarbonImmutable $from, string $way): ?array
    {
        if ($side['date'] !== null && $from !== null && $side['date']->lessThan($from)) {
            return null;
        }
        $notes = [];
        if ($side['date'] === null) {
            $notes[] = 'No date on this line: give one.';
        } elseif (! $side['dated']) {
            $notes[] = 'Dated from the line above.';
        }
        if ($way === 'out' && $cents > 0) {
            $notes[] = 'A payment written as a negative amount: check it.';
        }

        return [
            'ref' => $prefix.'-'.($side['number'] !== '' ? ($way === 'in' ? 'R' : 'V').$side['number'] : 'row-'.($at + 1)),
            'date' => $side['date']?->toDateString(),
            'money_account' => $moneyAccount,
            'amount' => Mapping::rupees($cents),
            'banked' => Mapping::rupees($cents),
            'description' => $side['description'],
            'note' => implode(' ', $notes),
        ];
    }

    /**
     * The two sides' columns: date, number, description, cash and bank, receipts on the left and payments on the right.
     *
     * @param  list<list<string>>  $sheet
     * @return array{int, array<string, ?int>, array<string, ?int>}
     */
    private function header(array $sheet): array
    {
        foreach (array_slice($sheet, 0, 30) as $at => $row) {
            $names = array_map(fn (string $c) => strtolower(trim($c)), $row);
            $cash = array_keys($names, 'cash', true);
            if (count($cash) < 2) {
                continue;
            }
            $find = function (array $wanted, int $from, int $to) use ($names): ?int {
                for ($i = $from; $i < $to; $i++) {
                    foreach ($wanted as $w) {
                        if (str_contains($names[$i] ?? '', $w)) {
                            return $i;
                        }
                    }
                }

                return null;
            };
            // Payments start at the second DATE heading; each side's BANK column follows its CASH column.
            $dates = array_keys($names, 'date', true);
            $split = count($dates) >= 2 ? $dates[1] : $cash[0] + 2;
            $side = fn (int $from, int $to, int $cashAt) => [
                'date' => $find(['date'], $from, $cashAt), 'number' => $find([' no', 'number'], $from, $cashAt),
                'description' => $find(['description', 'details', 'particulars'], $from, $cashAt),
                'cash' => $cashAt, 'bank' => $find(['bank'], $cashAt, min($to, $cashAt + 2)),
            ];

            return [$at, $side(0, $split, $cash[0]), $side($split, count($names), $cash[1])];
        }

        throw AccountsException::unreadableSheet('no heading row with two CASH columns was found. Export the event\'s cash book tab.');
    }
}
