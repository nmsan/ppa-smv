<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Reports;

use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\UseCases\Books;
use App\Accounts\UseCases\Responses\Report;
use App\Accounts\UseCases\Responses\ReportRow;
use App\Accounts\UseCases\Responses\ReportTable;
use Carbon\CarbonImmutable;

/** Every line in every account (or one account) over a period, with the balance brought down and carried down: the auditor's ledger. */
final readonly class LedgerListing
{
    public function __construct(private ReportLines $lines, private Books $books) {}

    public function for(CarbonImmutable $from, CarbonImmutable $to, ?LedgerAccount $only = null): Report
    {
        $byAccount = $this->lines->between($from, $to)->groupBy('account_id');
        $funds = Fund::query()->pluck('name', 'id');
        $accounts = $only === null ? LedgerAccount::query()->orderBy('position')->orderBy('name')->get() : collect([$only]);
        $columns = ['Date' => ReportTable::DATE, 'No.' => ReportTable::TEXT, 'Description' => ReportTable::TEXT, 'Fund' => ReportTable::TEXT,
            'Debit' => ReportTable::MONEY, 'Credit' => ReportTable::MONEY, 'Balance' => ReportTable::MONEY];

        $tables = [];
        foreach ($accounts as $account) {
            $lines = $byAccount->get($account->id, collect());
            $balance = $this->books->balanceBefore($account, $from);
            if ($lines->isEmpty() && $balance === 0 && $only === null) {
                continue;
            }
            $rows = [ReportRow::detail([$from->toDateString(), null, 'Brought down', null, null, null, $balance])];
            foreach ($lines as $l) {
                $balance += $l->amount_cents;
                $rows[] = ReportRow::line([$l->entered_on, $l->number, $l->memo ?? $l->description, $l->fund_id === null ? null : $funds[$l->fund_id] ?? null,
                    max($l->amount_cents, 0), max(-$l->amount_cents, 0), $balance], $l->journal_entry_id);
            }
            $rows[] = ReportRow::total([$to->toDateString(), null, 'Carried down', null, (int) $lines->where('amount_cents', '>', 0)->sum('amount_cents'),
                (int) -$lines->where('amount_cents', '<', 0)->sum('amount_cents'), $balance]);
            $tables[] = ReportTable::of($account->name, $columns, $rows);
        }

        return new Report('ledger', 'Ledger listing', $from->format('j M Y').' to '.$to->format('j M Y'), $tables,
            ['Balances are debits as positive amounts and credits as negative.']);
    }
}
