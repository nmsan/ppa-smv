<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\UseCases\Requests\AdjustmentRequest;
use App\IAM\Entities\Models\User;

/** The treasurer's journal, for what Receive, Pay and Transfer don't cover. The Ledger refuses it unless it balances. */
final readonly class RecordAdjustmentInteractor
{
    public function __construct(private AccountsAccess $access, private LineResolver $resolve, private Ledger $ledger) {}

    public function execute(User $user, AdjustmentRequest $request): JournalEntry
    {
        $this->access->ensureCanKeepBooks($user);

        $lines = [];
        foreach ($request->lines as $line) {
            $account = $this->resolve->account((string) $line['account_id'], AccountGroup::cases());
            $fund = $this->resolve->fund($account, $line['fund_id'] ?? null, $line['event_id'] ?? null);
            $debit = $line['debit'] ?? null;
            $lines[] = $debit !== null
                ? DraftLine::debit($account, $this->resolve->cents($debit), $fund, $line['memo'] ?? null)
                : DraftLine::credit($account, $this->resolve->cents($line['credit'] ?? null), $fund, $line['memo'] ?? null);
        }

        return $this->ledger->post($user, new EntryDraft(
            kind: EntryKind::Adjustment,
            enteredOn: $request->enteredOn(),
            description: $request->description,
            lines: $lines,
        ));
    }
}
