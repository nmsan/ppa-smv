<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\JournalLine;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\Models\SupplierAdvance;
use App\Accounts\Entities\MoneyKind;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Events\Entities\Models\Event;
use App\Events\Entities\Models\EventExpense;
use App\Events\Entities\Models\TicketOrder;
use App\Events\Entities\Models\TicketSale;
use App\Events\Entities\PaymentMethod;
use App\Foundation\Entities\Money;
use App\Fundraising\Entities\ContributionType;
use App\Fundraising\Entities\Models\Contribution;
use App\IAM\Entities\Models\User;
use App\Membership\Entities\Models\MembershipPayment;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * The entry each money record elsewhere in the platform causes. The other
 * module stays the record of why (a fee, a contribution, a sale, an expense);
 * this records where the money went and whose it is, in the same transaction,
 * pointing back at the record through the line's source.
 *
 * Nothing is posted until the books are opened, nor for a record dated before
 * they open (its money is in the opening balances). Records skipped that way,
 * or made before this phase, are posted later by the backfill. A record is
 * posted once: asking again for a record that has a standing entry does nothing.
 */
final readonly class PlatformPostings
{
    /** Starts the value of "Paid from" when the bill is set against an advance paid to the supplier earlier. */
    public const FROM_ADVANCE = 'advance:';

    public function __construct(private Books $books, private Ledger $ledger, private MoneyAccounts $money, private AccountsAccess $access, private OwnBalances $balances) {}

    public function isOpenOn(CarbonInterface $day): bool
    {
        $opening = $this->books->opening();

        return $opening !== null && $day->toDateString() >= $opening->entered_on->toDateString();
    }

    public function fee(MembershipPayment $payment, User $by, ?string $chosenAccount): ?JournalEntry
    {
        if (! $this->wanted($payment, $payment->received_on)) {
            return null;
        }

        return $this->postFee($payment, $by, $this->money->resolve($by, $chosenAccount, $payment->channel->value));
    }

    public function postFee(MembershipPayment $payment, ?User $by, LedgerAccount $into): JournalEntry
    {
        $member = $payment->member;

        return $this->receipt($by, $into, $payment->received_on, 'Membership fee', trim($member->full_name.($member->membership_number ? " ({$member->membership_number})" : '')),
            $payment->reference, LedgerAccount::byCode('membership-fees'), Fund::general(), $payment->amount_cents, $payment);
    }

    public function contribution(Contribution $contribution, User $by, ?string $chosenAccount, ?string $chosenFund): ?JournalEntry
    {
        if (! $this->wanted($contribution, $this->dayOf($contribution))) {
            return null;
        }

        return $this->postContribution($contribution, $by, $this->money->resolve($by, $chosenAccount, 'bank_transfer'), $this->fundFor($contribution, $chosenFund));
    }

    public function postContribution(Contribution $contribution, ?User $by, LedgerAccount $into, ?Fund $fund = null): JournalEntry
    {
        $fund ??= $this->fundFor($contribution, null);
        $income = LedgerAccount::byCode($contribution->type === ContributionType::Sponsorship ? 'sponsorships' : 'donations');
        $what = $contribution->type->label().($contribution->event ? ': '.$contribution->event->name : '');

        return $this->receipt($by, $into, $this->dayOf($contribution), $what, $contribution->supporter->name,
            $contribution->reference, $income, $fund, $contribution->amount_cents, $contribution);
    }

    /** A sale at the gate or the office, or one bought online (then the money is with the payment provider until it pays out). */
    public function ticketSale(TicketSale $sale, ?User $by, ?string $chosenAccount): ?JournalEntry
    {
        if (! $this->wanted($sale, $sale->created_at)) {
            return null;
        }
        $into = $sale->payment_method === PaymentMethod::Online || $by === null
            ? LedgerAccount::byCode('provider')
            : $this->money->resolve($by, $chosenAccount, $sale->payment_method->value);

        return $this->postTicketSale($sale, $by, $into);
    }

    public function postTicketSale(TicketSale $sale, ?User $by, LedgerAccount $into): JournalEntry
    {
        $event = $sale->event;

        return $this->receipt($by, $into, $sale->created_at, 'Tickets: '.$event->name.($sale->payment_method === PaymentMethod::Online ? ' (online)' : ''),
            $sale->buyer_name, $sale->reference, LedgerAccount::byCode('tickets'), Fund::forEvent($event), $sale->total_cents, $sale);
    }

    /**
     * Money the provider took for an order that could not be filled (paid after
     * the hold ran out and the places went). It is the buyer's, not ours, until refunded.
     */
    public function latePayment(TicketOrder $order): ?JournalEntry
    {
        $paidOn = $order->paid_at ?? CarbonImmutable::now();
        if (! $this->wanted($order, $paidOn)) {
            return null;
        }

        return $this->ledger->post(null, new EntryDraft(
            kind: EntryKind::Receipt,
            enteredOn: $paidOn->startOfDay(),
            description: 'Online payment to refund: '.$order->event->name,
            lines: [
                DraftLine::debit(LedgerAccount::byCode('provider'), $order->total_cents),
                DraftLine::credit(LedgerAccount::byCode('held-for-others'), $order->total_cents, null, null, $order),
            ],
            counterparty: $order->buyer_name,
            reference: $order->code,
            movesIfClosed: true,
        ));
    }

    /** The refund of a late payment, from the provider unless the treasurer paid it some other way. */
    public function refund(TicketOrder $order, User $by, ?string $chosenAccount): ?JournalEntry
    {
        $held = JournalLine::query()->where(['source_type' => $order->getMorphClass(), 'source_id' => $order->id])->where('amount_cents', '<', 0)->exists();
        if (! $held) {
            return null;
        }
        $from = $chosenAccount === null || trim($chosenAccount) === '' ? LedgerAccount::byCode('provider') : $this->money->resolve($by, $chosenAccount, 'bank_transfer');

        return $this->ledger->post($by, new EntryDraft(
            kind: EntryKind::Payment,
            enteredOn: CarbonImmutable::now()->startOfDay(),
            description: 'Refund of an online payment: '.$order->event->name,
            lines: [
                DraftLine::debit(LedgerAccount::byCode('held-for-others'), $order->total_cents, null, null, $order),
                DraftLine::credit($from, $order->total_cents),
            ],
            counterparty: $order->buyer_name,
            reference: $order->refund_reference,
            noEvidenceReason: 'Refunded to the buyer; reference '.($order->refund_reference ?? 'not given'),
        ));
    }

    /** An event's bill, posted when the treasurer verifies it, from the account that paid it. */
    public function expense(EventExpense $expense, User $by, ?string $chosenAccount): ?JournalEntry
    {
        if (! $this->wanted($expense, $expense->spent_on)) {
            return null;
        }

        if ($chosenAccount !== null && str_starts_with($chosenAccount, self::FROM_ADVANCE)) {
            return $this->expenseFromAdvance($expense, $by, substr($chosenAccount, strlen(self::FROM_ADVANCE)));
        }

        return $this->postExpense($expense, $by, $this->money->resolve($by, $chosenAccount, 'bank_transfer', 'paid_from_account_id'));
    }

    /**
     * The band's bill, paid earlier in advances: the cost is spent in the
     * event's fund and the advance goes down; no money moves today. Only up
     * to what the advance holds: the rest is a separate expense paid now.
     */
    private function expenseFromAdvance(EventExpense $expense, User $by, string $advanceId): JournalEntry
    {
        if (! $this->access->canKeepBooks($by)) {
            throw AccountsException::accountNotYours('paid_from_account_id');
        }
        $advance = SupplierAdvance::query()->with('fund')->lockForUpdate()->find($advanceId);
        if ($advance === null || $advance->fund?->event_id !== $expense->event_id) {
            throw AccountsException::advanceNotForThisEvent('paid_from_account_id');
        }
        $left = $this->balances->of($advance);
        if ($expense->amount_cents > $left) {
            throw AccountsException::moreThanAdvanceHolds(Money::fromCents(max(0, $left))->format(), 'paid_from_account_id');
        }

        return $this->ledger->post($by, new EntryDraft(
            kind: EntryKind::Adjustment,
            enteredOn: $expense->spent_on->startOfDay(),
            description: ($expense->description ?: $expense->category->label().': '.$expense->event->name).", set against the advance to {$advance->supplier}",
            lines: [
                DraftLine::debit($this->expenseAccount($expense), $expense->amount_cents, Fund::forEvent($expense->event), null, $expense),
                DraftLine::credit(LedgerAccount::byCode(SupplierAdvance::accountCode()), $expense->amount_cents, null, null, $advance),
            ],
            counterparty: $expense->payee,
            evidencePath: $expense->receipt_path,
            noEvidenceReason: $expense->receipt_path === null ? 'Entered on the event without a receipt' : null,
            movesIfClosed: true,
        ));
    }

    private function expenseAccount(EventExpense $expense): LedgerAccount
    {
        return LedgerAccount::query()->inGroup(AccountGroup::Expenditure)->where('expense_category', $expense->category)->first()
            ?? LedgerAccount::byCode('other-expenses');
    }

    public function postExpense(EventExpense $expense, ?User $by, LedgerAccount $from): JournalEntry
    {
        $account = $this->expenseAccount($expense);

        return $this->ledger->post($by, new EntryDraft(
            kind: EntryKind::Payment,
            enteredOn: $expense->spent_on->startOfDay(),
            description: $expense->description ?: $expense->category->label().': '.$expense->event->name,
            lines: [
                DraftLine::debit($account, $expense->amount_cents, Fund::forEvent($expense->event), null, $expense),
                DraftLine::credit($from, $expense->amount_cents),
            ],
            counterparty: $expense->payee,
            evidencePath: $expense->receipt_path,
            noEvidenceReason: $expense->receipt_path === null ? 'Entered on the event without a receipt' : null,
            movesIfClosed: true,
        ));
    }

    /** A record voided where it was made: its entry is reversed with it, dated today. */
    public function voided(Model $source, User $by, string $reason): ?JournalEntry
    {
        $entry = $this->standingEntryFor($source);

        return $entry === null ? null : $this->ledger->reverse($by, $entry, 'voided: '.$reason, CarbonImmutable::now(), fromSource: true);
    }

    public function standingEntryFor(Model $source): ?JournalEntry
    {
        return JournalEntry::query()
            ->whereHas('lines', fn ($q) => $q->where(['source_type' => $source->getMorphClass(), 'source_id' => $source->getKey()]))
            ->whereDoesntHave('reversal')
            ->where('kind', '!=', EntryKind::Reversal)
            ->oldest('created_at')
            ->first();
    }

    /** The fund a contribution belongs to: the one chosen, else its event's, else the general fund. */
    public function fundFor(Contribution $contribution, ?string $chosen): Fund
    {
        if ($chosen !== null && trim($chosen) !== '') {
            $fund = Fund::query()->find($chosen);
            if ($fund === null || $fund->isClosed()) {
                throw AccountsException::fundNotAllowed();
            }

            return $fund;
        }

        $event = $contribution->event_id === null ? null : Event::query()->where('fundraising_event_id', $contribution->event_id)->first();

        return $event === null ? Fund::general() : Fund::forEvent($event);
    }

    private function wanted(Model $source, ?CarbonInterface $day): bool
    {
        return $day !== null && $this->isOpenOn($day) && $this->standingEntryFor($source) === null;
    }

    private function dayOf(Contribution $contribution): CarbonImmutable
    {
        return CarbonImmutable::parse($contribution->received_on ?? $contribution->created_at);
    }

    private function receipt(?User $by, LedgerAccount $into, CarbonInterface $on, string $what, ?string $from, ?string $reference, LedgerAccount $income, Fund $fund, int $cents, Model $source): JournalEntry
    {
        if ($into->kind === MoneyKind::Unplaced) {
            $what .= ' (recorded before the books took it in)';
        }

        return $this->ledger->post($by, new EntryDraft(
            kind: EntryKind::Receipt,
            enteredOn: CarbonImmutable::parse($on)->startOfDay(),
            description: $what,
            lines: [
                DraftLine::debit($into, $cents),
                DraftLine::credit($income, $cents, $fund, null, $source),
            ],
            counterparty: $from,
            reference: $reference,
            movesIfClosed: true,
        ));
    }
}
