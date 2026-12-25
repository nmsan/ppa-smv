<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\Models\Loan;
use App\Accounts\Entities\Models\PaymentApproval;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\MovementRequest;
use App\Foundation\Entities\Money;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Money paid back to a lender. It is a payment, never an expense: the loan
 * was never income, so repaying an event's loan does not change its surplus.
 */
final readonly class RepayLoanInteractor
{
    public function __construct(
        private AccountsAccess $access,
        private LineResolver $resolve,
        private Ledger $ledger,
        private OwnBalances $balances,
        private PaymentApprovals $approvals,
    ) {}

    public function execute(User $user, string $loanId, MovementRequest $request): JournalEntry|PaymentApproval
    {
        $this->access->ensureCanKeepBooks($user);
        $loan = Loan::query()->find($loanId) ?? throw AccountsException::loanNotFound();
        $this->resolve->moneyAccount($request->moneyAccountId, 'money_account_id');
        $this->check($loan, $request);
        if ($request->evidence === null && $request->noEvidenceReason === null) {
            throw AccountsException::paymentNeedsEvidence();
        }

        if ($this->approvals->needed($request->cents())) {
            return $this->approvals->request($user, PaymentApproval::FOR_LOAN, $loan->id, $request->payload(), $request->cents(),
                $request->enteredOn(), $loan->lender, "Repayment of the loan from {$loan->lender}", $request->evidence);
        }

        return $this->post($user, $loan, $request, $this->approvals->store($request->evidence));
    }

    public function post(User $user, Loan $loan, MovementRequest $request, ?string $evidence): JournalEntry
    {
        $money = $this->resolve->moneyAccount($request->moneyAccountId, 'money_account_id');

        return DB::transaction(function () use ($user, $loan, $request, $evidence, $money): JournalEntry {
            Loan::query()->whereKey($loan->id)->lockForUpdate()->first();
            $this->check($loan, $request);

            return $this->ledger->post($user, new EntryDraft(
                kind: EntryKind::Payment,
                enteredOn: $request->enteredOn(),
                description: "Repayment of the loan from {$loan->lender}",
                lines: [DraftLine::debit(LedgerAccount::byCode(Loan::accountCode()), $request->cents(), null, null, $loan), DraftLine::credit($money, $request->cents())],
                counterparty: $loan->lender,
                reference: $request->reference,
                chequeNumber: $request->chequeNumber,
                evidencePath: $evidence,
                noEvidenceReason: $request->noEvidenceReason,
            ));
        });
    }

    private function check(Loan $loan, MovementRequest $request): void
    {
        if ($request->cents() <= 0) {
            throw AccountsException::amountNeeded();
        }
        $owed = $this->balances->of($loan);
        if ($request->cents() > $owed) {
            throw AccountsException::repaysMoreThanOwed(Money::fromCents(max(0, $owed))->format());
        }
    }
}
