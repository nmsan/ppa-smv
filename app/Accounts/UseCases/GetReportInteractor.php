<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Reports\ReportBook;
use App\Accounts\UseCases\Requests\ReportRequest;
use App\IAM\Entities\Models\User;

/**
 * One report on the Reports page. Committee members read the statements;
 * the trial balance, the ledger and the registers, which list every entry,
 * are for those who keep or check the books.
 */
final readonly class GetReportInteractor
{
    /** Reports that list every entry or record, for the books' keepers and the reviewer. */
    public const FOR_BOOKKEEPERS = ['trial-balance', 'ledger', 'registers'];

    public function __construct(private AccountsAccess $access, private ReportBook $book, private Years $years) {}

    /** @return array<string, mixed> */
    public function execute(User $user, string $key, ReportRequest $request): array
    {
        $this->ensureCanSee($user, $key);
        $report = $this->book->make($key, $request);
        $year = $this->years->chosen($request->startYear());
        [$from, $to] = $this->book->dates($year, $request);
        $books = $this->access->canSeeBooks($user);

        return [
            'report' => $report->toArray(),
            'reports' => collect(ReportBook::KEYS)
                ->filter(fn (string $label, string $k) => $books || ! in_array($k, self::FOR_BOOKKEEPERS, true))
                ->map(fn (string $label, string $k) => ['key' => $k, 'label' => $label])->values()->all(),
            'filters' => [
                'year' => $request->allYears() ? 'all' : (string) $year->startYear,
                'from' => $from->toDateString(),
                'to' => $to->toDateString(),
                'account_id' => $request->accountId,
            ],
            'years' => $this->years->choices(),
            'accounts' => $key === 'ledger'
                ? LedgerAccount::query()->orderBy('position')->orderBy('name')->get(['id', 'name'])->map(fn (LedgerAccount $a) => ['id' => $a->id, 'name' => $a->name])->all()
                : [],
            'can' => ['see_books' => $books],
        ];
    }

    public function ensureCanSee(User $user, string $key): void
    {
        $this->access->ensureCanSeeReports($user);
        if (! isset(ReportBook::KEYS[$key])) {
            throw AccountsException::reportNotFound();
        }
        if (in_array($key, self::FOR_BOOKKEEPERS, true)) {
            $this->access->ensureCanSeeBooks($user);
        }
    }
}
