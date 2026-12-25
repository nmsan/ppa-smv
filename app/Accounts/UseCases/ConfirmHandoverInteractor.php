<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\CashHandover;
use App\Accounts\UseCases\Concerns\ReceivesHandovers;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/** The receiver confirms they got the cash; the handover is posted as a transfer on the day it was handed over. */
final readonly class ConfirmHandoverInteractor
{
    use ReceivesHandovers;

    public function __construct(private AccountsAccess $access, private Ledger $ledger) {}

    public function execute(User $user, string $handoverId): CashHandover
    {
        return DB::transaction(function () use ($user, $handoverId): CashHandover {
            $handover = CashHandover::query()->with(['from.holder', 'to'])->lockForUpdate()->find($handoverId) ?? throw AccountsException::handoverNotFound();
            if (! $handover->isPending()) {
                throw AccountsException::handoverDone();
            }
            if (! $this->receives($user, $handover->to)) {
                throw AccountsException::notYoursToConfirm();
            }
            if ($handover->started_by === $user->id) {
                throw AccountsException::confirmOwnHandover();
            }

            $entry = $this->ledger->post($user, new EntryDraft(
                kind: EntryKind::Transfer,
                enteredOn: $handover->handed_on->startOfDay(),
                description: "Handover from {$handover->from->name} to {$handover->to->name}",
                lines: [DraftLine::debit($handover->to, $handover->amount_cents), DraftLine::credit($handover->from, $handover->amount_cents)],
                counterparty: $handover->from->holder?->name,
                reference: $handover->note,
                movesIfClosed: true,
            ));

            $handover->forceFill(['confirmed_at' => CarbonImmutable::now(), 'confirmed_by' => $user->id, 'journal_entry_id' => $entry->id])->save();

            return $handover;
        });
    }
}
