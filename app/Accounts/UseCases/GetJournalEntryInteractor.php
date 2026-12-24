<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\JournalLine;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Events\Entities\Models\EventExpense;
use App\IAM\Entities\Models\User;

/** One entry with all its lines, who entered and signed it off, and what can still be done with it. */
final readonly class GetJournalEntryInteractor
{
    public function __construct(private AccountsAccess $access) {}

    /** @return array<string, mixed> */
    public function execute(User $user, string $entryId): array
    {
        $this->access->ensureCanSeeBooks($user);
        $entry = JournalEntry::query()
            ->with(['lines.account', 'lines.fund', 'lines.source', 'reverses:id,number', 'reversal:id,number,reverses_id', 'enteredBy:id,name', 'signedOffBy:id,name'])
            ->find($entryId) ?? throw AccountsException::entryNotFound();

        $standing = $entry->reversal === null && $entry->kind !== EntryKind::Reversal;

        return [
            'entry' => [
                ...EntrySummary::of($entry),
                'reference' => $entry->reference,
                'cheque_number' => $entry->cheque_number,
                'paper_receipt_number' => $entry->paper_receipt_number,
                'has_evidence' => $entry->evidence_path !== null,
                'no_evidence_reason' => $entry->no_evidence_reason,
                'entered_by' => $entry->enteredBy?->name,
                'entered_at' => $entry->created_at->toIso8601String(),
                'signed_off_at' => $entry->signed_off_at?->toIso8601String(),
                'signed_off_by' => $entry->signedOffBy?->name,
                'reverses' => $entry->reverses === null ? null : ['id' => $entry->reverses->id, 'number' => $entry->reverses->number],
                'reversal' => $entry->reversal === null ? null : ['id' => $entry->reversal->id, 'number' => $entry->reversal->number],
                'lines' => $entry->lines->map(fn (JournalLine $l) => [
                    'account' => $l->account->name,
                    'account_id' => $l->account->id,
                    'group' => $l->account->group->value,
                    'fund' => $l->fund?->name,
                    'event_id' => $l->fund?->event_id,
                    'debit_cents' => max($l->amount_cents, 0),
                    'credit_cents' => max(-$l->amount_cents, 0),
                    'memo' => $l->memo,
                    'source' => $l->source instanceof EventExpense ? ['kind' => 'event_expense', 'label' => 'Event expense', 'event_id' => $l->source->event_id] : null,
                ])->values()->all(),
            ],
            'can' => [
                'reverse' => $standing && $this->access->canKeepBooks($user),
                'sign_off' => ! $entry->isSignedOff() && $this->access->canSignOff($user) && $entry->entered_by !== $user->id,
                'receipt' => $entry->kind === EntryKind::Receipt,
            ],
        ];
    }
}
