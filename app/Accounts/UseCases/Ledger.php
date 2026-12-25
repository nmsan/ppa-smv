<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\Concerns\KeepsOwnBalance;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\JournalLine;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Events\Entities\Models\EventExpense;
use App\Events\Entities\Models\TicketOrder;
use App\Events\Entities\Models\TicketSale;
use App\Fundraising\Entities\Models\Contribution;
use App\IAM\Entities\Models\User;
use App\Membership\Entities\Models\MembershipPayment;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The only way into the books. Every form, and every other module,
 * posts through here, so the rules hold however an entry is made:
 *
 * - the lines balance, and only income, expenditure and fund lines carry a fund;
 * - nothing is dated in the future, before the opening position, or in a closed month;
 * - a cash account and a restricted fund never go below zero on any day
 *   (the WWSena sheet's cash in hand went to -29,977.50: that cannot happen here);
 * - nothing is posted to a closed fund;
 * - a payment has its bill attached or a reason why not;
 * - numbers run on through the financial year and are never reused.
 */
final readonly class Ledger
{
    public function __construct(private Books $books, private JournalNumbers $numbers, private Periods $periods) {}

    /** $by is null only for what arrives on its own, such as an online payment confirmed by the gateway. */
    public function post(?User $by, EntryDraft $draft): JournalEntry
    {
        $this->checkShape($draft);

        return DB::transaction(function () use ($by, $draft): JournalEntry {
            if ($draft->movesIfClosed && $this->periods->isClosed($draft->enteredOn)) {
                // A fee or sale recorded late for a closed month still reaches the books, in the first open day: today.
                $draft = $draft->redatedTo(CarbonImmutable::now()->startOfDay(),
                    $draft->description.' (dated '.$draft->enteredOn->format('j M Y').', after '.Periods::label($draft->enteredOn).' was closed)');
            }
            $this->checkDate($draft);

            // Lock the money accounts being touched, so two payments from the same cash can't both pass the check.
            $moneyIds = array_values(array_unique(array_map(fn (DraftLine $l) => $l->account->id, array_filter($draft->lines, fn (DraftLine $l) => $l->account->isMoney()))));
            if ($moneyIds !== []) {
                LedgerAccount::query()->whereKey($moneyIds)->lockForUpdate()->get();
            }

            $entry = JournalEntry::query()->create([
                'number' => $this->numbers->next($draft->kind, $draft->enteredOn),
                'kind' => $draft->kind,
                'entered_on' => $draft->enteredOn->toDateString(),
                'description' => $draft->description,
                'counterparty' => $draft->counterparty,
                'reference' => $draft->reference,
                'cheque_number' => $draft->chequeNumber,
                'paper_receipt_number' => $draft->paperReceiptNumber,
                'evidence_path' => $draft->evidencePath,
                'no_evidence_reason' => $draft->noEvidenceReason,
                'reverses_id' => $draft->reversesId,
                'import_id' => $draft->importId,
                'entered_by' => $by?->id,
            ]);

            foreach ($draft->lines as $position => $line) {
                JournalLine::query()->create([
                    'journal_entry_id' => $entry->id,
                    'ledger_account_id' => $line->account->id,
                    'fund_id' => $line->fund?->id,
                    'amount_cents' => $line->cents,
                    'memo' => $line->memo === null || trim($line->memo) === '' ? null : trim($line->memo),
                    'source_type' => $line->source?->getMorphClass(),
                    'source_id' => $line->source?->getKey(),
                    'position' => $position,
                ]);
            }

            $this->checkNothingGoesNegative($draft);

            return $entry->load('lines');
        });
    }

    /**
     * Cancels an entry with a new one dated today, the mirror of the old, so the
     * history stays. Event expenses paid through the entry are voided with it.
     *
     * An entry made for a fee, a contribution or a ticket sale is reversed from
     * there, by voiding that record, so the two never disagree; $fromSource
     * says the call comes from that void.
     */
    public function reverse(User $by, JournalEntry $entry, string $reason, CarbonImmutable $now, bool $fromSource = false, ?string $importId = null): JournalEntry
    {
        $reason = trim($reason);
        if ($reason === '') {
            throw AccountsException::reversalNeedsReason();
        }
        if ($entry->kind === EntryKind::Reversal) {
            throw AccountsException::cannotReverseReversal();
        }
        if ($entry->isReversed()) {
            throw AccountsException::alreadyReversed();
        }
        if ($entry->kind === EntryKind::Opening && JournalEntry::query()->whereKeyNot($entry->id)->where('kind', '!=', EntryKind::Opening)->exists()) {
            throw AccountsException::openingInUse();
        }

        $entry->loadMissing('lines.account', 'lines.fund', 'lines.source');
        if (! $fromSource) {
            $this->ensureReversibleHere($entry);
        }

        return DB::transaction(function () use ($by, $entry, $reason, $now, $fromSource, $importId): JournalEntry {
            $reversal = $this->post($by, new EntryDraft(
                kind: EntryKind::Reversal,
                enteredOn: $now->startOfDay(),
                description: "Reversal of {$entry->number}: {$reason}",
                // A loan, advance or piece of equipment is named on the reversal too, so its balance comes back.
                lines: $entry->lines->map(fn (JournalLine $l) => new DraftLine($l->account, -$l->amount_cents, $l->fund, $l->memo, $l->source instanceof KeepsOwnBalance ? $l->source : null))->values()->all(),
                counterparty: $entry->counterparty,
                reversesId: $entry->id,
                importId: $importId,
            ));

            foreach ($fromSource ? [] : $entry->lines as $line) {
                if ($line->source instanceof EventExpense && ! $line->source->isVoided()) {
                    $line->source->void("Payment {$entry->number} reversed: {$reason}", $by, $now);
                    $line->source->save();
                }
            }

            return $reversal;
        });
    }

    private function ensureReversibleHere(JournalEntry $entry): void
    {
        foreach ($entry->lines as $line) {
            match (true) {
                $line->source instanceof MembershipPayment => throw AccountsException::feeCannotBeUndone(),
                $line->source instanceof Contribution => throw AccountsException::reverseAtSource("the supporter's contribution"),
                $line->source instanceof TicketSale => throw AccountsException::reverseAtSource("the event's ticket sales"),
                $line->source instanceof TicketOrder => throw AccountsException::reverseAtSource("the event's online refunds"),
                default => null,
            };
        }
    }

    private function checkShape(EntryDraft $draft): void
    {
        if ($draft->lines === [] && $draft->kind !== EntryKind::Opening) {
            throw AccountsException::needsLines();
        }

        $total = 0;
        foreach ($draft->lines as $line) {
            if ($line->cents === 0) {
                throw AccountsException::lineNeedsAmount();
            }
            if ($line->account->group->needsFund() && $line->fund === null) {
                throw AccountsException::lineNeedsFund($line->account->name);
            }
            if (! $line->account->group->needsFund() && $line->fund !== null) {
                throw AccountsException::lineTakesNoFund($line->account->name);
            }
            if ($line->fund !== null && $line->fund->isClosed()) {
                throw AccountsException::fundClosed($line->fund->name);
            }
            $total += $line->cents;
        }
        if ($total !== 0) {
            throw AccountsException::unbalanced();
        }

        if ($draft->kind === EntryKind::Payment && $draft->evidencePath === null && ($draft->noEvidenceReason === null || trim($draft->noEvidenceReason) === '')) {
            throw AccountsException::paymentNeedsEvidence();
        }
    }

    private function checkDate(EntryDraft $draft): void
    {
        if ($draft->enteredOn->startOfDay()->greaterThan(CarbonImmutable::now()->startOfDay())) {
            throw AccountsException::inFuture();
        }

        $opening = $this->books->opening();
        if ($draft->kind === EntryKind::Opening) {
            if ($opening !== null) {
                throw AccountsException::openingExists();
            }

            return;
        }
        if ($opening === null) {
            throw AccountsException::needsOpening();
        }
        if ($draft->enteredOn->lessThan($opening->entered_on)) {
            throw AccountsException::beforeOpening($opening->entered_on->format('j F Y'));
        }
        $this->periods->ensureOpen($draft->enteredOn);
    }

    private function checkNothingGoesNegative(EntryDraft $draft): void
    {
        $checked = [];
        foreach ($draft->lines as $line) {
            if ($line->account->isCash() && ! isset($checked[$line->account->id])) {
                $checked[$line->account->id] = true;
                if ($this->books->lowestDailyBalance('ledger_account_id', $line->account->id) < 0) {
                    throw AccountsException::cashWouldGoNegative($line->account->name);
                }
            }
            if ($line->fund instanceof Fund && $line->fund->isRestricted() && ! isset($checked[$line->fund->id])) {
                $checked[$line->fund->id] = true;
                if ($this->books->lowestDailyBalance('fund_id', $line->fund->id, -1) < 0) {
                    throw AccountsException::fundWouldGoNegative($line->fund->name);
                }
            }
        }
    }
}
