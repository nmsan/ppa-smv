<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\Fund;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\JournalLine;
use App\Accounts\Entities\Models\LedgerAccount;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;

/**
 * Balances, worked out from the lines each time and never stored, as the
 * event statement is. Reversed entries stay in the sums; their reversals
 * cancel them, so the history and the balances agree.
 */
final class Books
{
    /** An account's balance in cents, debit positive, up to and including a day (or all of it). */
    public function balance(LedgerAccount $account, ?CarbonImmutable $upTo = null): int
    {
        return (int) $this->linesOf($account, $upTo)->sum('amount_cents');
    }

    /** What an account held at the start of a day: the balance brought down. */
    public function balanceBefore(LedgerAccount $account, CarbonImmutable $day): int
    {
        return (int) JournalLine::query()
            ->where('ledger_account_id', $account->id)
            ->whereHas('entry', fn (Builder $q) => $q->whereDate('entered_on', '<', $day->toDateString()))
            ->sum('amount_cents');
    }

    /** A fund's balance: its income and fund balances less its spending (credits are negative, so the sum is negated). */
    public function fundBalance(Fund $fund, ?CarbonImmutable $upTo = null): int
    {
        $query = JournalLine::query()->where('fund_id', $fund->id);
        if ($upTo !== null) {
            $query->whereHas('entry', fn (Builder $q) => $q->whereDate('entered_on', '<=', $upTo->toDateString()));
        }

        return -(int) $query->sum('amount_cents');
    }

    /** The opening position the books start from: the latest one not reversed. */
    public function opening(): ?JournalEntry
    {
        return JournalEntry::query()
            ->where('kind', EntryKind::Opening)
            ->whereDoesntHave('reversal')
            ->latest('created_at')
            ->first();
    }

    /**
     * The lowest end-of-day balance from the first day on: used to make sure
     * a cash account (or, negated, a restricted fund) never dips below zero,
     * even when a payment is dated before money that came in later.
     *
     * @param  'ledger_account_id'|'fund_id'  $column
     */
    public function lowestDailyBalance(string $column, string $id, int $sign = 1): int
    {
        $byDay = JournalLine::query()
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.journal_entry_id')
            ->where("journal_lines.{$column}", $id)
            ->groupBy('journal_entries.entered_on')
            ->orderBy('journal_entries.entered_on')
            ->selectRaw('journal_entries.entered_on as day, SUM(journal_lines.amount_cents) as total')
            ->pluck('total', 'day');

        $running = 0;
        $lowest = PHP_INT_MAX;
        foreach ($byDay as $total) {
            $running += $sign * (int) $total;
            $lowest = min($lowest, $running);
        }

        return $lowest === PHP_INT_MAX ? 0 : $lowest;
    }

    /** @return Builder<JournalLine> */
    private function linesOf(LedgerAccount $account, ?CarbonImmutable $upTo): Builder
    {
        $query = JournalLine::query()->where('ledger_account_id', $account->id);
        if ($upTo !== null) {
            $query->whereHas('entry', fn (Builder $q) => $q->whereDate('entered_on', '<=', $upTo->toDateString()));
        }

        return $query;
    }
}
