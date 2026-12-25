<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\Models\PaymentApproval;
use App\Accounts\Entities\Models\SupplierAdvance;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\MovementRequest;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Money paid to a supplier before their bill. It is not spent yet: it waits
 * in Advances paid, still the association's, until the bill is entered
 * against it.
 */
final readonly class PayAdvanceInteractor
{
    public function __construct(
        private AccountsAccess $access,
        private LineResolver $resolve,
        private Ledger $ledger,
        private PaymentApprovals $approvals,
    ) {}

    public function execute(User $user, string $advanceId, MovementRequest $request): JournalEntry|PaymentApproval
    {
        $this->access->ensureCanKeepBooks($user);
        $advance = SupplierAdvance::query()->find($advanceId) ?? throw AccountsException::advanceNotFound();
        $this->resolve->moneyAccount($request->moneyAccountId, 'money_account_id');
        if ($request->cents() <= 0) {
            throw AccountsException::amountNeeded();
        }
        if ($request->evidence === null && $request->noEvidenceReason === null) {
            throw AccountsException::paymentNeedsEvidence();
        }

        if ($this->approvals->needed($request->cents())) {
            return $this->approvals->request($user, PaymentApproval::FOR_ADVANCE, $advance->id, $request->payload(), $request->cents(),
                $request->enteredOn(), $advance->supplier, "Advance to {$advance->supplier}: {$advance->description}", $request->evidence);
        }

        return $this->post($user, $advance, $request, $this->approvals->store($request->evidence));
    }

    public function post(User $user, SupplierAdvance $advance, MovementRequest $request, ?string $evidence): JournalEntry
    {
        $money = $this->resolve->moneyAccount($request->moneyAccountId, 'money_account_id');

        return DB::transaction(fn (): JournalEntry => $this->ledger->post($user, new EntryDraft(
            kind: EntryKind::Payment,
            enteredOn: $request->enteredOn(),
            description: "Advance to {$advance->supplier}: {$advance->description}",
            lines: [DraftLine::debit(LedgerAccount::byCode(SupplierAdvance::accountCode()), $request->cents(), null, null, $advance), DraftLine::credit($money, $request->cents())],
            counterparty: $advance->supplier,
            reference: $request->reference,
            chequeNumber: $request->chequeNumber,
            evidencePath: $evidence,
            noEvidenceReason: $request->noEvidenceReason,
        )));
    }
}
