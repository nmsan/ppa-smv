<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\MoneyKind;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\ProviderPayoutRequest;
use App\Events\Entities\Models\Event;
use App\IAM\Entities\Models\User;

/**
 * The payment provider pays out what it held for online sales. Recorded gross
 * (accounting policy 3): the bank gets the amount less the fee, the fee is an
 * expense of its own, and the provider's balance drops by the full amount, so
 * nothing is netted and the provider's account clears to what it still holds.
 */
final readonly class RecordProviderPayoutInteractor
{
    public function __construct(private AccountsAccess $access, private LineResolver $resolve, private Ledger $ledger) {}

    public function execute(User $user, ProviderPayoutRequest $request): JournalEntry
    {
        $this->access->ensureCanKeepBooks($user);
        $bank = $this->resolve->moneyAccount($request->bankAccountId, 'bank_account_id');
        if ($bank->kind !== MoneyKind::Bank) {
            throw AccountsException::notMoneyAccount('bank_account_id');
        }
        $gross = $request->cents();
        $fee = $request->feeCents();
        if ($gross <= 0) {
            throw AccountsException::lineNeedsAmount();
        }
        if ($fee >= $gross) {
            throw AccountsException::payoutFeeTooLarge();
        }

        $lines = [DraftLine::debit($bank, $gross - $fee, null, 'Paid into the bank')];
        if ($fee > 0) {
            $event = $request->eventId === null ? null : (Event::query()->find($request->eventId) ?? throw AccountsException::eventNotFound());
            $lines[] = DraftLine::debit(LedgerAccount::byCode('provider-fees'), $fee, $event === null ? Fund::general() : Fund::forEvent($event), "Provider's fee");
        }
        $lines[] = DraftLine::credit(LedgerAccount::byCode('provider'), $gross, null, 'Paid out by the provider');

        return $this->ledger->post($user, new EntryDraft(
            kind: EntryKind::Transfer,
            enteredOn: $request->enteredOn(),
            description: 'Payout from the payment provider',
            lines: $lines,
            reference: $request->reference,
        ));
    }
}
