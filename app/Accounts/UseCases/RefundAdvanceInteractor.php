<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\Models\SupplierAdvance;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\MovementRequest;
use App\Foundation\Entities\Money;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/** What a supplier gives back of an advance the bill did not use up. */
final readonly class RefundAdvanceInteractor
{
    public function __construct(private AccountsAccess $access, private LineResolver $resolve, private Ledger $ledger, private OwnBalances $balances) {}

    public function execute(User $user, string $advanceId, MovementRequest $request): JournalEntry
    {
        $this->access->ensureCanKeepBooks($user);
        $advance = SupplierAdvance::query()->find($advanceId) ?? throw AccountsException::advanceNotFound();
        $money = $this->resolve->moneyAccount($request->moneyAccountId, 'money_account_id');
        $cents = $request->cents();
        if ($cents <= 0) {
            throw AccountsException::amountNeeded();
        }

        return DB::transaction(function () use ($user, $advance, $request, $money, $cents): JournalEntry {
            SupplierAdvance::query()->whereKey($advance->id)->lockForUpdate()->first();
            $left = $this->balances->of($advance);
            if ($cents > $left) {
                throw AccountsException::moreThanAdvanceHolds(Money::fromCents(max(0, $left))->format());
            }

            return $this->ledger->post($user, new EntryDraft(
                kind: EntryKind::Receipt,
                enteredOn: $request->enteredOn(),
                description: "Advance returned by {$advance->supplier}: {$advance->description}",
                lines: [DraftLine::debit($money, $cents), DraftLine::credit(LedgerAccount::byCode(SupplierAdvance::accountCode()), $cents, null, null, $advance)],
                counterparty: $advance->supplier,
                reference: $request->reference,
            ));
        });
    }
}
