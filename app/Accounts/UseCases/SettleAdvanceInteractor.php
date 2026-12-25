<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\FundKind;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\Models\SupplierAdvance;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\SettleAdvanceRequest;
use App\Foundation\Entities\Money;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * A supplier's bill set against their advance: the cost is spent now and no
 * money moves. An event's bill is entered on the event instead, paid from
 * the advance, so the event's own accounts show it.
 */
final readonly class SettleAdvanceInteractor
{
    public function __construct(
        private AccountsAccess $access,
        private LineResolver $resolve,
        private Ledger $ledger,
        private OwnBalances $balances,
        private PaymentApprovals $approvals,
    ) {}

    public function execute(User $user, string $advanceId, SettleAdvanceRequest $request): JournalEntry
    {
        $this->access->ensureCanKeepBooks($user);
        $advance = SupplierAdvance::query()->with('fund.event')->find($advanceId) ?? throw AccountsException::advanceNotFound();
        if ($advance->fund?->kind === FundKind::Event) {
            throw AccountsException::advanceForEvent($advance->fund->event?->name ?? $advance->fund->name);
        }
        $account = $this->resolve->account($request->accountId, [AccountGroup::Expenditure]);
        $cents = $request->cents();
        if ($cents <= 0) {
            throw AccountsException::amountNeeded();
        }

        return DB::transaction(function () use ($user, $advance, $request, $account, $cents): JournalEntry {
            SupplierAdvance::query()->whereKey($advance->id)->lockForUpdate()->first();
            $left = $this->balances->of($advance);
            if ($cents > $left) {
                throw AccountsException::moreThanAdvanceHolds(Money::fromCents(max(0, $left))->format());
            }
            $fund = $advance->fund === null || $advance->fund->isClosed() ? Fund::general() : $advance->fund;

            return $this->ledger->post($user, new EntryDraft(
                kind: EntryKind::Adjustment,
                enteredOn: $request->enteredOn(),
                description: "Bill from {$advance->supplier} set against the advance: ".($request->memo ?? $advance->description),
                lines: [
                    DraftLine::debit($account, $cents, $fund, $request->memo),
                    DraftLine::credit(LedgerAccount::byCode(SupplierAdvance::accountCode()), $cents, null, null, $advance),
                ],
                counterparty: $advance->supplier,
                evidencePath: $this->approvals->store($request->evidence),
                noEvidenceReason: $request->noEvidenceReason,
            ));
        });
    }
}
