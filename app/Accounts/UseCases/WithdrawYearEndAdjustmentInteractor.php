<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\ReasonRequest;
use App\IAM\Entities\Models\User;

/**
 * Takes back a year-end adjustment entered by mistake, while its year is
 * open. The reversal is dated the same last day, so the year's accounts
 * never counted it; an ordinary reversal would land in the next year.
 */
final readonly class WithdrawYearEndAdjustmentInteractor
{
    public function __construct(private AccountsAccess $access, private Years $years, private YearEnd $yearEnd, private Ledger $ledger) {}

    public function execute(User $user, string $entryId, ReasonRequest $request): JournalEntry
    {
        $this->access->ensureCanKeepBooks($user);
        $entry = JournalEntry::query()->where('kind', EntryKind::YearEnd)->find($entryId) ?? throw AccountsException::yearEndAdjustmentNotFound();
        $year = $this->years->of($entry->entered_on);
        if ($this->yearEnd->isClosed($year)) {
            throw AccountsException::yearAlreadyClosed($year->label());
        }
        if ($entry->isReversed()) {
            throw AccountsException::yearEndAlreadyWithdrawn();
        }

        return $this->ledger->reverse($user, $entry, $request->reason ?? '', $entry->entered_on);
    }
}
