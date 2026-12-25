<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Reports;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\FinancialYear;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\UseCases\Responses\Report;
use App\Accounts\UseCases\Responses\ReportRow;
use App\Accounts\UseCases\Responses\ReportTable;

/**
 * The trial balance an auditor asks for: what the association has and owes
 * at the year end, income and spending for the year only, and each fund as
 * brought forward from earlier years (with the year's transfers). Debits
 * equal credits, because every entry balances.
 */
final readonly class YearTrialBalance
{
    public function __construct(private ReportLines $lines) {}

    public function for(FinancialYear $year): Report
    {
        $accounts = [];
        $funds = [];
        foreach ($this->lines->between(null, $year->end()) as $l) {
            $inYear = $l->entered_on >= $year->start()->toDateString();
            $result = in_array($l->group, [AccountGroup::Income, AccountGroup::Expenditure], true);
            if ($result && ! $inYear) {
                // Earlier years' income and spending are in the funds they belong to by now.
                $funds[$l->fund_id] = ($funds[$l->fund_id] ?? 0) + $l->amount_cents;

                continue;
            }
            if ($l->group === AccountGroup::Funds) {
                $funds[$l->fund_id] = ($funds[$l->fund_id] ?? 0) + $l->amount_cents;

                continue;
            }
            $accounts[$l->account_id] ??= ['name' => $l->account, 'position' => $l->position, 'cents' => 0];
            $accounts[$l->account_id]['cents'] += $l->amount_cents;
        }
        uasort($accounts, fn (array $a, array $b) => [$a['position'], $a['name']] <=> [$b['position'], $b['name']]);
        $names = Fund::query()->pluck('name', 'id');

        $rows = [];
        foreach ($accounts as $a) {
            if ($a['cents'] !== 0) {
                $rows[] = [$a['name'], max($a['cents'], 0), max(-$a['cents'], 0)];
            }
        }
        foreach ($funds as $id => $cents) {
            if ($cents !== 0) {
                $rows[] = [($names[$id] ?? 'Fund').' (brought forward and transfers)', max($cents, 0), max(-$cents, 0)];
            }
        }

        return new Report('trial-balance', 'Trial balance', $year->title(), [
            ReportTable::of(null, ['Account' => ReportTable::TEXT, 'Debit' => ReportTable::MONEY, 'Credit' => ReportTable::MONEY], [
                ...array_map(fn (array $r) => ReportRow::line($r), $rows),
                ReportRow::total(['Total', array_sum(array_column($rows, 1)), array_sum(array_column($rows, 2))]),
            ]),
        ]);
    }
}
