<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Reports;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\Models\Loan;
use App\Accounts\Entities\Models\SupplierAdvance;
use App\Accounts\UseCases\Books;
use App\Accounts\UseCases\OwnBalances;
use App\Accounts\UseCases\Responses\Report;
use App\Accounts\UseCases\Responses\ReportRow;
use App\Accounts\UseCases\Responses\ReportTable;
use Carbon\CarbonImmutable;

/**
 * What the association had and owed on a day, and whose money the
 * difference is: the money in each account, advances, equipment and money
 * owed to it; loans (by lender), unpaid bills and money held for others; and
 * each fund. What it has less what it owes always equals its funds.
 */
final readonly class BalanceSheet
{
    public function __construct(private Books $books, private OwnBalances $balances) {}

    public function asAt(CarbonImmutable $day): Report
    {
        $columns = ['' => ReportTable::TEXT, 'Rs.' => ReportTable::MONEY];
        $has = $this->side($day, [AccountGroup::Money, AccountGroup::OwedToUs], 1);
        $owes = $this->side($day, [AccountGroup::WeOwe], -1);
        $hasTotal = array_sum(array_map(fn (ReportRow $r) => $r->style === ReportRow::LINE ? (int) $r->cells[1] : 0, $has));
        $owesTotal = array_sum(array_map(fn (ReportRow $r) => $r->style === ReportRow::LINE ? (int) $r->cells[1] : 0, $owes));

        $funds = Fund::query()->orderBy('kind')->orderBy('name')->get()
            ->map(fn (Fund $f) => [$f->name, $this->books->fundBalance($f, $day)])
            ->filter(fn (array $r) => $r[1] !== 0)->values()->all();

        return new Report('balance-sheet', 'Balance sheet', 'At '.$day->format('j F Y'), [
            ReportTable::of('What the association has', $columns, [...$has, ReportRow::total(['Total', $hasTotal])]),
            ReportTable::of('What it owes', $columns, [...$owes, ReportRow::total(['Total', $owesTotal])]),
            ReportTable::of(null, $columns, [ReportRow::total(['What it has less what it owes', $hasTotal - $owesTotal])]),
            ReportTable::of('Whose money it is: the funds', $columns, [
                ...array_map(fn (array $r) => ReportRow::line($r), $funds),
                ReportRow::total(['Total funds', array_sum(array_column($funds, 1))]),
            ]),
        ], ['Equipment is shown at what it cost and is not depreciated (accounting policy 7).']);
    }

    /**
     * @param  list<AccountGroup>  $groups
     * @return list<ReportRow>
     */
    private function side(CarbonImmutable $day, array $groups, int $sign): array
    {
        $rows = [];
        foreach (LedgerAccount::query()->inGroup(...$groups)->get() as $account) {
            $cents = $sign * $this->books->balance($account, $day);
            if ($cents === 0) {
                continue;
            }
            $rows[] = ReportRow::line([$account->name, $cents]);
            foreach ($this->details($account, $day) as $detail) {
                $rows[] = ReportRow::detail($detail);
            }
        }

        return $rows;
    }

    /** @return list<array{0: string, 1: int}> who owes or is owed what, under Loans received and Advances paid */
    private function details(LedgerAccount $account, CarbonImmutable $day): array
    {
        $records = match ($account->code) {
            Loan::accountCode() => Loan::query()->orderBy('lender')->get(),
            SupplierAdvance::accountCode() => SupplierAdvance::query()->orderBy('supplier')->get(),
            default => null,
        };
        if ($records === null || $records->isEmpty()) {
            return [];
        }
        $amounts = $this->balances->forAll($records, $day);

        return $records->map(fn ($r) => [$r instanceof Loan ? $r->lender : $r->label(), $amounts[$r->getKey()]])
            ->filter(fn (array $d) => $d[1] !== 0)->values()->all();
    }
}
