<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\Models\Loan;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\ForgiveLoanRequest;
use App\Foundation\Entities\Money;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/** A loan the lender does not want back becomes a donation, on the day they say so, to what it was lent for (accounting policy 9). */
final readonly class ForgiveLoanInteractor
{
    public function __construct(private AccountsAccess $access, private Ledger $ledger, private OwnBalances $balances) {}

    public function execute(User $user, string $loanId, ForgiveLoanRequest $request): JournalEntry
    {
        $this->access->ensureCanKeepBooks($user);
        $loan = Loan::query()->with('fund')->find($loanId) ?? throw AccountsException::loanNotFound();
        $cents = $request->cents();
        if ($cents <= 0) {
            throw AccountsException::amountNeeded();
        }

        return DB::transaction(function () use ($user, $loan, $request, $cents): JournalEntry {
            Loan::query()->whereKey($loan->id)->lockForUpdate()->first();
            $owed = $this->balances->of($loan);
            if ($cents > $owed) {
                throw AccountsException::repaysMoreThanOwed(Money::fromCents(max(0, $owed))->format());
            }
            $fund = $loan->fund === null || $loan->fund->isClosed() ? Fund::general() : $loan->fund;

            return $this->ledger->post($user, new EntryDraft(
                kind: EntryKind::Adjustment,
                enteredOn: $request->enteredOn(),
                description: "Loan from {$loan->lender} forgiven by the lender, so it becomes a donation".($request->note === null ? '' : ": {$request->note}"),
                lines: [
                    DraftLine::debit(LedgerAccount::byCode(Loan::accountCode()), $cents, null, null, $loan),
                    DraftLine::credit(LedgerAccount::byCode('donations'), $cents, $fund, 'Forgiven loan'),
                ],
                counterparty: $loan->lender,
            ));
        });
    }
}
