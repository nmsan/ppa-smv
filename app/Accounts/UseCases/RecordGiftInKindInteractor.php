<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\GiftInKindRequest;
use App\IAM\Entities\Models\User;

/**
 * Trophies, a generator, a discount on the dinner packs: given instead of
 * money, in place of something the association would have bought. Entered
 * at the value agreed as both Sponsorships in kind and the cost it replaced,
 * in the same fund, so the surplus is unchanged and both sides show in full.
 * No money moves, so it never appears in receipts and payments.
 */
final readonly class RecordGiftInKindInteractor
{
    public function __construct(private AccountsAccess $access, private LineResolver $resolve, private Ledger $ledger, private PaymentApprovals $files) {}

    public function execute(User $user, GiftInKindRequest $request): JournalEntry
    {
        $this->access->ensureCanKeepBooks($user);
        $supporter = $this->resolve->supporter($request->supporterId);
        $giver = $request->giver ?? $supporter?->name ?? throw AccountsException::giftNeedsGiver();
        $account = $this->resolve->account($request->accountId, [AccountGroup::Expenditure]);
        $fund = $this->resolve->fund($account, $request->fundId, $request->eventId);
        $cents = $request->cents();
        if ($cents <= 0) {
            throw AccountsException::amountNeeded('value');
        }

        return $this->ledger->post($user, new EntryDraft(
            kind: EntryKind::InKind,
            enteredOn: $request->receivedOn(),
            description: "Gift in kind from {$giver}: {$request->description}",
            lines: [
                DraftLine::debit($account, $cents, $fund, $request->description),
                DraftLine::credit(LedgerAccount::byCode('sponsorships-in-kind'), $cents, $fund, $request->valuedHow === null ? null : "Valued: {$request->valuedHow}", $supporter),
            ],
            counterparty: $giver,
            evidencePath: $this->files->store($request->evidence),
        ));
    }
}
