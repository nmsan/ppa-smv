<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\BankStatementLine;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Requests\StatementEntryRequest;
use App\IAM\Entities\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * One click for what only the statement shows: the bank's charges, interest,
 * or a deposit nobody has explained yet (kept apart until it is). The entry
 * is matched to the line at once.
 */
final readonly class EnterStatementLineInteractor
{
    public function __construct(private AccountsAccess $access, private Ledger $ledger, private BankMatcher $matcher) {}

    public function execute(User $user, string $lineId, StatementEntryRequest $request): JournalEntry
    {
        $this->access->ensureCanKeepBooks($user);
        $line = BankStatementLine::query()->find($lineId) ?? throw AccountsException::statementLineNotFound();
        if ($line->bank_match_id !== null) {
            throw AccountsException::alreadyMatched();
        }
        $bank = LedgerAccount::query()->findOrFail($line->ledger_account_id);
        $cents = abs($line->amount_cents);

        $draft = match ($request->as) {
            StatementEntryRequest::CHARGES => $line->amount_cents < 0 ? new EntryDraft(
                kind: EntryKind::Payment,
                enteredOn: $line->line_on,
                description: 'Bank charges: '.$line->description,
                lines: [DraftLine::debit(LedgerAccount::byCode('bank-charges'), $cents, Fund::general()), DraftLine::credit($bank, $cents)],
                counterparty: 'The bank',
                reference: $line->reference,
                noEvidenceReason: 'Shown on the bank statement',
            ) : throw AccountsException::wrongWayForEntry('bank charges'),
            StatementEntryRequest::INTEREST => $line->amount_cents > 0 ? new EntryDraft(
                kind: EntryKind::Receipt,
                enteredOn: $line->line_on,
                description: 'Interest: '.$line->description,
                lines: [DraftLine::debit($bank, $cents), DraftLine::credit(LedgerAccount::byCode('interest'), $cents, Fund::general())],
                counterparty: 'The bank',
                reference: $line->reference,
            ) : throw AccountsException::wrongWayForEntry('interest'),
            default => $line->amount_cents > 0 ? new EntryDraft(
                kind: EntryKind::Receipt,
                enteredOn: $line->line_on,
                description: 'Deposit to identify: '.$line->description,
                lines: [DraftLine::debit($bank, $cents), DraftLine::credit(LedgerAccount::byCode('to-identify'), $cents)],
                reference: $line->reference,
            ) : throw AccountsException::wrongWayForEntry('a deposit'),
        };

        return DB::transaction(function () use ($user, $draft, $bank, $line): JournalEntry {
            $entry = $this->ledger->post($user, $draft);
            $bankLine = $entry->lines->firstOrFail(fn ($l) => $l->ledger_account_id === $bank->id);
            $this->matcher->match($user, $bank, [$line->id], [$bankLine->id]);

            return $entry;
        });
    }
}
