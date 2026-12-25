<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Reports;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\FinancialYear;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\UseCases\Books;
use App\Accounts\UseCases\Responses\Report;
use App\Accounts\UseCases\Responses\ReportRow;
use App\Accounts\UseCases\Responses\ReportTable;

/**
 * For each fund over a year: what it held at the start, its income, its
 * spending, what was moved in or out by fund transfers, and what it holds at
 * the end. The opening position, when the books opened in the year, counts
 * as what the fund held at the start.
 */
final readonly class FundStatements
{
    public function __construct(private ReportLines $lines, private Books $books) {}

    /** @return array<string, array{name: string, kind: string, start: int, income: int, spending: int, transfers: int, end: int}> by fund id */
    public function figures(FinancialYear $year): array
    {
        $lines = $this->lines->between($year->start(), $year->end())->whereNotNull('fund_id')->groupBy('fund_id');
        $figures = [];
        foreach (Fund::query()->orderBy('kind')->orderBy('name')->get() as $fund) {
            $mine = $lines->get($fund->id, collect());
            $opening = -$mine->where('kind', EntryKind::Opening)->sum('amount_cents');
            $start = $this->books->fundBalance($fund, $year->start()->subDay()) + $opening;
            $income = -$mine->where('group', AccountGroup::Income)->sum('amount_cents');
            $spending = $mine->where('group', AccountGroup::Expenditure)->sum('amount_cents');
            $transfers = -$mine->where('group', AccountGroup::Funds)->where('kind', '!=', EntryKind::Opening)->sum('amount_cents');
            if ($start === 0 && $mine->isEmpty()) {
                continue;
            }
            $figures[$fund->id] = [
                'name' => $fund->name, 'kind' => $fund->kind->value, 'start' => (int) $start, 'income' => (int) $income,
                'spending' => (int) $spending, 'transfers' => (int) $transfers, 'end' => $this->books->fundBalance($fund, $year->end()),
            ];
        }

        return $figures;
    }

    public function for(FinancialYear $year): Report
    {
        $figures = $this->figures($year);
        $rows = array_map(fn (array $f) => ReportRow::line([$f['name'], $f['start'], $f['income'], $f['spending'], $f['transfers'], $f['end']]), array_values($figures));
        $sum = fn (string $k) => array_sum(array_column($figures, $k));

        return new Report('funds', 'Fund statements', $year->title(), [
            ReportTable::of(null, [
                'Fund' => ReportTable::TEXT, 'At the start' => ReportTable::MONEY, 'Income' => ReportTable::MONEY,
                'Spending' => ReportTable::MONEY, 'Transfers' => ReportTable::MONEY, 'At the end' => ReportTable::MONEY,
            ], [...$rows, ReportRow::total(['All funds', $sum('start'), $sum('income'), $sum('spending'), $sum('transfers'), $sum('end')])]),
        ], ['A fund is a share of the association\'s money, not money of its own. Money given for a set purpose is spent only on it (accounting policy 8).']);
    }
}
