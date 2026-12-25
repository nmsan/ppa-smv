<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\EquipmentItem;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\Models\PaymentApproval;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\EquipmentRequest;
use App\Foundation\Entities\Money;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Adds a camera, the projector or the chairs to the register. Bought now, it
 * is paid for and kept on the balance sheet at cost, provided it costs at
 * least the agreed amount (accounting policy 7, ACCOUNTS_EQUIPMENT_LIMIT);
 * owned at the opening, it takes its share of the opening Equipment balance;
 * otherwise it is listed only to keep track of who has it.
 */
final readonly class AddEquipmentInteractor
{
    public function __construct(
        private AccountsAccess $access,
        private LineResolver $resolve,
        private Ledger $ledger,
        private OwnBalances $balances,
        private PaymentApprovals $approvals,
        private Books $books,
    ) {}

    public function execute(User $user, EquipmentRequest $request): EquipmentItem|PaymentApproval
    {
        $this->access->ensureCanKeepBooks($user);
        $cost = $request->costCents();

        if ($request->how === EquipmentRequest::NOT_ON_BOOKS) {
            return $this->item($user, $request, onBooks: false, inOpening: 0);
        }
        if ($cost === null || $cost <= 0) {
            throw AccountsException::equipmentNeedsCost();
        }
        if ($this->books->opening() === null) {
            throw AccountsException::needsOpening();
        }
        if ($request->how === EquipmentRequest::IN_OPENING) {
            return DB::transaction(function () use ($user, $request, $cost): EquipmentItem {
                $this->balances->ensureOpeningCovers(EquipmentItem::class, $cost);

                return $this->item($user, $request, onBooks: true, inOpening: $cost);
            });
        }

        $limit = config('accounts.equipment_limit');
        if ($limit !== null && $cost < (int) $limit * 100) {
            throw AccountsException::belowEquipmentLimit(Money::fromCents((int) $limit * 100)->format());
        }
        $this->resolve->moneyAccount((string) $request->moneyAccountId, 'money_account_id');
        if ($request->evidence === null && $request->noEvidenceReason === null) {
            throw AccountsException::paymentNeedsEvidence();
        }
        if ($this->approvals->needed($cost)) {
            return $this->approvals->request($user, PaymentApproval::FOR_EQUIPMENT, null, $request->payload(), $cost,
                $request->acquiredOn() ?? throw AccountsException::equipmentNeedsCost(), (string) $request->boughtFrom, "Equipment bought: {$request->name}", $request->evidence);
        }

        $entry = $this->post($user, $request, $this->approvals->store($request->evidence));

        return EquipmentItem::query()->findOrFail($entry->lines->firstOrFail(fn ($l) => $l->amount_cents > 0)->source_id);
    }

    /** Buys it: the item, and the payment that puts it on the balance sheet. */
    public function post(User $user, EquipmentRequest $request, ?string $evidence): JournalEntry
    {
        $money = $this->resolve->moneyAccount((string) $request->moneyAccountId, 'money_account_id');
        $cost = (int) $request->costCents();

        return DB::transaction(function () use ($user, $request, $evidence, $money, $cost): JournalEntry {
            $item = $this->item($user, $request, onBooks: true, inOpening: 0);

            return $this->ledger->post($user, new EntryDraft(
                kind: EntryKind::Payment,
                enteredOn: $request->acquiredOn() ?? throw AccountsException::equipmentNeedsCost(),
                description: "Equipment bought: {$item->name}",
                lines: [DraftLine::debit(LedgerAccount::byCode(EquipmentItem::accountCode()), $cost, null, null, $item), DraftLine::credit($money, $cost)],
                counterparty: $request->boughtFrom,
                chequeNumber: $request->chequeNumber,
                evidencePath: $evidence,
                noEvidenceReason: $request->noEvidenceReason,
            ));
        });
    }

    private function item(User $user, EquipmentRequest $request, bool $onBooks, int $inOpening): EquipmentItem
    {
        return EquipmentItem::query()->create([
            'name' => $request->name,
            'description' => $request->description,
            'serial_number' => $request->serialNumber,
            'acquired_on' => $request->acquiredOn,
            'cost_cents' => $request->costCents(),
            'on_books' => $onBooks,
            'in_opening_cents' => $inOpening,
            'holder' => $request->holder,
            'location' => $request->location,
            'recorded_by' => $user->id,
        ]);
    }
}
