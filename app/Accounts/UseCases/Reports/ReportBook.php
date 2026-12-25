<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Reports;

use App\Accounts\Entities\FinancialYear;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\ReportRequest;
use App\Accounts\UseCases\Responses\Report;
use App\Accounts\UseCases\Years;
use Carbon\CarbonImmutable;

/**
 * Every report by its key, and the yearly accounts as one set: what the
 * page shows is what the PDF and the workbook hold. A year is chosen by the
 * year it starts in; receipts and payments and the ledger also take dates.
 */
final readonly class ReportBook
{
    public const KEYS = [
        'receipts-and-payments' => 'Receipts and payments',
        'income-and-expenditure' => 'Income and expenditure',
        'balance-sheet' => 'Balance sheet',
        'funds' => 'Fund statements',
        'event-funds' => 'Event funds',
        'trial-balance' => 'Trial balance',
        'ledger' => 'Ledger listing',
        'registers' => 'Registers',
        'policies' => 'Accounting policies',
    ];

    /** The yearly accounts, in the order they are printed. */
    public const ACCOUNTS = ['policies', 'receipts-and-payments', 'income-and-expenditure', 'balance-sheet', 'funds'];

    public function __construct(
        private Years $years,
        private ReceiptsAndPayments $receiptsAndPayments,
        private IncomeAndExpenditure $incomeAndExpenditure,
        private BalanceSheet $balanceSheet,
        private FundStatements $funds,
        private EventFunds $eventFunds,
        private YearTrialBalance $trialBalance,
        private LedgerListing $ledger,
        private Registers $registers,
        private Policies $policies,
    ) {}

    public function make(string $key, ReportRequest $request): Report
    {
        $year = $this->years->chosen($request->startYear());
        [$from, $to] = $this->dates($year, $request);

        return match ($key) {
            'receipts-and-payments' => $this->receiptsAndPayments->for($from, $to),
            'income-and-expenditure' => $this->incomeAndExpenditure->for($year),
            'balance-sheet' => $this->balanceSheet->asAt($request->toDate() ?? $year->end()),
            'funds' => $this->funds->for($year),
            'event-funds' => $this->eventFunds->for($request->allYears() ? null : $year),
            'trial-balance' => $this->trialBalance->for($year),
            'ledger' => $this->ledger->for($from, $to, $request->accountId === null ? null : LedgerAccount::query()->find($request->accountId) ?? throw AccountsException::accountNotFound()),
            'registers' => $this->registers->for($year),
            'policies' => $this->policies->report(),
            default => throw AccountsException::reportNotFound(),
        };
    }

    /** @return list<Report> */
    public function accounts(FinancialYear $year): array
    {
        $request = new ReportRequest(year: (string) $year->startYear);

        return array_map(fn (string $key) => $this->make($key, $request), self::ACCOUNTS);
    }

    /** @return array{0: CarbonImmutable, 1: CarbonImmutable} */
    public function dates(FinancialYear $year, ReportRequest $request): array
    {
        return [$request->fromDate() ?? $year->start(), $request->toDate() ?? $year->end()];
    }
}
