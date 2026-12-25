<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\CashCount;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\CashCountRequest;
use App\Foundation\Entities\Money;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Cash counted against the books, with a witness. Any difference is posted
 * at once to Cash over/short, so the books show what is really there, and
 * waits for the finance reviewer's sign-off.
 */
final readonly class RecordCashCountInteractor
{
    public function __construct(private AccountsAccess $access, private Books $books, private Ledger $ledger, private Periods $periods) {}

    public function execute(User $user, CashCountRequest $request): CashCount
    {
        $this->access->ensureCanKeepBooks($user);
        $account = LedgerAccount::query()->find($request->accountId);
        if ($account === null || ! $account->isCash()) {
            throw AccountsException::countsOnlyCash();
        }
        $on = $request->countedOn();
        $opening = $this->books->opening() ?? throw AccountsException::needsOpening();
        if ($on->lessThan($opening->entered_on)) {
            throw AccountsException::beforeOpening($opening->entered_on->format('j F Y'));
        }
        $this->periods->ensureOpen($on, 'counted_on');

        return DB::transaction(function () use ($user, $request, $account, $on): CashCount {
            LedgerAccount::query()->whereKey($account->id)->lockForUpdate()->first();
            $book = $this->books->balance($account, $on);
            $counted = $request->cents();
            $difference = $counted - $book;

            $entry = null;
            if ($difference !== 0) {
                $which = $difference > 0 ? 'over' : 'short';
                $entry = $this->ledger->post($user, new EntryDraft(
                    kind: EntryKind::Adjustment,
                    enteredOn: $on,
                    description: "Cash count of {$account->name}: {$which} by ".Money::fromCents(abs($difference))->format().", witnessed by {$request->witness}",
                    lines: [
                        DraftLine::debit($account, $difference),
                        DraftLine::credit(LedgerAccount::byCode('cash-over-short'), $difference, Fund::general()),
                    ],
                ));
            }

            return CashCount::query()->create([
                'ledger_account_id' => $account->id,
                'counted_on' => $on->toDateString(),
                'counted_cents' => $counted,
                'book_cents' => $book,
                'difference_cents' => $difference,
                'witness' => trim($request->witness),
                'note' => $request->note,
                'counted_by' => $user->id,
                'journal_entry_id' => $entry?->id,
            ]);
        });
    }
}
