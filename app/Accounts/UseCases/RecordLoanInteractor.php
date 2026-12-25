<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\Models\Loan;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\LoanRequest;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Money lent to the association, received into a bank or cash account; or a
 * loan still owed when the books were opened, given its share of the opening
 * balance of Loans received so each lender's balance is known.
 */
final readonly class RecordLoanInteractor
{
    public function __construct(
        private AccountsAccess $access,
        private LineResolver $resolve,
        private Ledger $ledger,
        private OwnBalances $balances,
        private Books $books,
    ) {}

    public function execute(User $user, LoanRequest $request): Loan
    {
        $this->access->ensureCanKeepBooks($user);
        $supporter = $this->resolve->supporter($request->supporterId);
        $lender = $request->lender ?? $supporter?->name ?? throw AccountsException::loanNeedsLender();
        $fund = $this->resolve->purpose($request->fundId, $request->eventId);
        $cents = $request->cents();
        if ($cents <= 0) {
            throw AccountsException::amountNeeded();
        }
        if ($this->books->opening() === null) {
            throw AccountsException::needsOpening();
        }
        $money = $request->inOpening ? null : $this->resolve->moneyAccount((string) $request->moneyAccountId, 'money_account_id');

        return DB::transaction(function () use ($user, $request, $supporter, $lender, $fund, $cents, $money): Loan {
            if ($money === null) {
                $this->balances->ensureOpeningCovers(Loan::class, $cents);
            }
            $loan = Loan::query()->create([
                'lender' => $lender,
                'supporter_id' => $supporter?->id,
                'fund_id' => $fund->id,
                'received_on' => $request->receivedOn()->toDateString(),
                'in_opening_cents' => $money === null ? $cents : 0,
                'terms' => $request->terms,
                'recorded_by' => $user->id,
            ]);

            if ($money !== null) {
                $this->ledger->post($user, new EntryDraft(
                    kind: EntryKind::Receipt,
                    enteredOn: $request->receivedOn(),
                    description: "Loan from {$loan->lender}".($fund->isGeneral() ? '' : " for {$fund->name}").($request->terms === null ? '' : " ({$request->terms})"),
                    lines: [DraftLine::debit($money, $cents), DraftLine::credit(LedgerAccount::byCode(Loan::accountCode()), $cents, null, null, $loan)],
                    counterparty: $loan->lender,
                    reference: $request->reference,
                ));
            }

            return $loan;
        });
    }
}
