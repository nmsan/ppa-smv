<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\TransferRequest;
use App\IAM\Entities\Models\User;

/** Money moved between the association's own accounts. One entry, both sides; no fund changes, no income or expense. */
final readonly class RecordTransferInteractor
{
    public function __construct(private AccountsAccess $access, private LineResolver $resolve, private Ledger $ledger) {}

    public function execute(User $user, TransferRequest $request): JournalEntry
    {
        $this->access->ensureCanKeepBooks($user);
        $from = $this->resolve->moneyAccount($request->fromAccountId, 'from_account_id');
        $to = $this->resolve->moneyAccount($request->toAccountId, 'to_account_id');
        if ($from->is($to)) {
            throw AccountsException::sameAccount();
        }
        $cents = $request->cents();
        if ($cents <= 0) {
            throw AccountsException::lineNeedsAmount();
        }

        return $this->ledger->post($user, new EntryDraft(
            kind: EntryKind::Transfer,
            enteredOn: $request->enteredOn(),
            description: $request->description,
            lines: [DraftLine::debit($to, $cents), DraftLine::credit($from, $cents)],
            reference: $request->reference,
            chequeNumber: $request->chequeNumber,
        ));
    }
}
