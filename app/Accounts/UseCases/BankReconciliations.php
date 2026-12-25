<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\BankMatch;
use App\Accounts\Entities\Models\BankReconciliation;
use App\Accounts\Entities\Models\BankStatementLine;
use App\Accounts\Entities\Models\JournalLine;
use App\Accounts\Entities\Models\LedgerAccount;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * The month-end bank reconciliation statement, worked out from the matches:
 *
 *   balance on the statement
 *   less money paid out in the books, not yet presented at the bank
 *   plus money paid in in the books, not yet credited by the bank
 *   = balance in the books.
 *
 * A line in the books has reached the bank by the month end when it is
 * matched to statement lines dated by then. A statement line counted in the
 * opening balance but dated after the month end is still on its way.
 */
final readonly class BankReconciliations
{
    public function __construct(private Books $books, private BankMatcher $matcher) {}

    /** @return array<string, mixed> */
    public function figures(LedgerAccount $bank, CarbonImmutable $month, ?int $statementBalance = null): array
    {
        $end = $month->endOfMonth()->startOfDay();
        $book = $this->books->balance($bank, $end);

        $lines = JournalLine::query()
            ->where('ledger_account_id', $bank->id)
            ->whereHas('entry', fn (Builder $q) => $q->where('kind', '!=', EntryKind::Opening)->whereDate('entered_on', '<=', $end->toDateString()))
            ->with(['entry', 'bankMatches.statementLines', 'bankMatches.bookLines.entry'])
            ->get();

        $outstanding = $lines->reject(fn (JournalLine $l) => $this->clearedBy($l->bankMatches->first(), $end))
            ->sortBy(fn (JournalLine $l) => $l->entry->entered_on->toDateString().$l->entry->number)
            ->map(fn (JournalLine $l) => [
                'id' => $l->id,
                'entry_id' => $l->journal_entry_id,
                'number' => $l->entry->number,
                'date' => $l->entry->entered_on->toDateString(),
                'description' => $l->entry->counterparty ?? $l->entry->description,
                'cheque_number' => $l->entry->cheque_number,
                'amount_cents' => $l->amount_cents,
            ]);

        // Already in the opening balance, but reaching the bank only after this month.
        $fromOpening = BankStatementLine::query()
            ->where('ledger_account_id', $bank->id)
            ->whereDate('line_on', '>', $end->toDateString())
            ->whereHas('match', fn (Builder $q) => $q->where('kind', BankMatch::OPENING))
            ->get()
            ->map(fn (BankStatementLine $s) => [
                'id' => $s->id,
                'entry_id' => null,
                'number' => 'Opening',
                'date' => $s->line_on->toDateString(),
                'description' => $s->description,
                'cheque_number' => $s->reference,
                'amount_cents' => $s->amount_cents,
            ]);

        $all = $outstanding->concat($fromOpening);
        $notPresented = $all->filter(fn (array $i) => $i['amount_cents'] < 0)->values();
        $notCredited = $all->filter(fn (array $i) => $i['amount_cents'] > 0)->values();
        $notPresentedCents = -(int) $notPresented->sum('amount_cents');
        $notCreditedCents = (int) $notCredited->sum('amount_cents');

        $statementBalance ??= $this->statementBalance($bank, $end);
        $adjusted = $statementBalance === null ? null : $statementBalance - $notPresentedCents + $notCreditedCents;
        $unmatched = $this->matcher->unmatchedStatementLines($bank, $end);

        return [
            'month' => $month->format('Y-m'),
            'month_end' => $end->toDateString(),
            'book_balance_cents' => $book,
            'statement_balance_cents' => $statementBalance,
            'not_presented' => $notPresented->all(),
            'not_presented_cents' => $notPresentedCents,
            'not_credited' => $notCredited->all(),
            'not_credited_cents' => $notCreditedCents,
            'adjusted_cents' => $adjusted,
            'difference_cents' => $adjusted === null ? null : $book - $adjusted,
            'statement_not_in_books' => $unmatched->count(),
        ];
    }

    /** The running balance on the last statement line by the day, when the bank's file gives one. */
    public function statementBalance(LedgerAccount $bank, CarbonImmutable $day): ?int
    {
        $line = BankStatementLine::query()
            ->where('ledger_account_id', $bank->id)
            ->whereDate('line_on', '<=', $day->toDateString())
            ->whereNotNull('balance_cents')
            ->orderByDesc('line_on')->orderByDesc('created_at')->orderByDesc('position')
            ->first();

        return $line?->balance_cents;
    }

    /** The reconciliation that counts for the month: the latest prepared. */
    public function latest(LedgerAccount $bank, CarbonImmutable $month): ?BankReconciliation
    {
        return BankReconciliation::query()
            ->where('ledger_account_id', $bank->id)
            ->whereDate('month', $month->startOfMonth()->toDateString())
            ->latest('created_at')->latest('id')
            ->first();
    }

    /** Prepared, and the books have not changed since. */
    public function isCurrent(LedgerAccount $bank, CarbonImmutable $month): bool
    {
        $latest = $this->latest($bank, $month);

        return $latest !== null && $latest->book_balance_cents === $this->books->balance($bank, $month->endOfMonth()->startOfDay());
    }

    private function clearedBy(?BankMatch $match, CarbonImmutable $end): bool
    {
        if ($match === null) {
            return false;
        }
        $days = $match->statementLines->isNotEmpty()
            ? $match->statementLines->map(fn (BankStatementLine $s) => $s->line_on)
            : $match->bookLines->map(fn (JournalLine $j) => $j->entry->entered_on);

        return $days->every(fn (CarbonImmutable $d) => $d->lessThanOrEqualTo($end));
    }
}
