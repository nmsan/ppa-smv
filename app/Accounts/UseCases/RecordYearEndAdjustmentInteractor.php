<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\YearEndAdjustmentRequest;
use App\IAM\Entities\Models\User;

/**
 * The books are kept as money moves, so at the year end the treasurer adds
 * what belongs to the year but has not moved yet: a bill still unpaid
 * (spending, owed under Bills owed) or money owed to us (income, under Money
 * owed to us). It is entered on the year's last day and taken out again on
 * the first day of the next when the year is closed, so the payment or
 * receipt that follows is not counted twice.
 */
final readonly class RecordYearEndAdjustmentInteractor
{
    public function __construct(private AccountsAccess $access, private Years $years, private YearEnd $yearEnd, private LineResolver $resolve, private Ledger $ledger) {}

    public function execute(User $user, int $startYear, YearEndAdjustmentRequest $request): JournalEntry
    {
        $this->access->ensureCanKeepBooks($user);
        $year = $this->years->starting($startYear);
        $first = $this->years->first() ?? throw AccountsException::needsOpening();
        if ($year->startYear < $first->startYear) {
            throw AccountsException::yearBeforeBooks();
        }
        if ($this->yearEnd->isClosed($year)) {
            throw AccountsException::yearAlreadyClosed($year->label());
        }
        $account = $this->resolve->account($request->accountId, [$request->isBill() ? AccountGroup::Expenditure : AccountGroup::Income]);
        $fund = $this->resolve->fund($account, $request->fundId, $request->eventId);
        $cents = $request->cents();
        if ($cents <= 0) {
            throw AccountsException::amountNeeded('amount');
        }
        $who = $request->counterparty === null ? '' : " ({$request->counterparty})";
        $lines = $request->isBill()
            ? [DraftLine::debit($account, $cents, $fund, $request->description), DraftLine::credit(LedgerAccount::byCode('bills-owed'), $cents, null, $request->description)]
            : [DraftLine::debit(LedgerAccount::byCode('owed-to-us'), $cents, null, $request->description), DraftLine::credit($account, $cents, $fund, $request->description)];

        return $this->ledger->post($user, new EntryDraft(
            kind: EntryKind::YearEnd,
            enteredOn: $year->end(),
            description: ($request->isBill() ? 'Unpaid at the year end: ' : 'Owed to us at the year end: ').$request->description.$who,
            lines: $lines,
            counterparty: $request->counterparty,
        ));
    }
}
