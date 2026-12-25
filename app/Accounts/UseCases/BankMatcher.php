<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\BankMatch;
use App\Accounts\Entities\Models\BankStatementLine;
use App\Accounts\Entities\Models\JournalLine;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Foundation\Entities\Money;
use App\IAM\Entities\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Ties the bank's statement to the books. Exact pairs (same amount, within
 * three days, and the same reference when there is one) are matched on their
 * own; groups that add up (four people's money in one deposit) are suggested;
 * the rest are matched by hand. Matched lines always add up to the same amount.
 */
final readonly class BankMatcher
{
    public const DAYS = 3;

    private const LARGEST_GROUP = 4;

    public function __construct(private Periods $periods) {}

    /**
     * Bank lines of the books not yet matched. The opening balance is not a movement, so it is never matched.
     *
     * @return Collection<int, JournalLine>
     */
    public function unmatchedBookLines(LedgerAccount $bank, ?CarbonImmutable $upTo = null): Collection
    {
        return JournalLine::query()
            ->where('ledger_account_id', $bank->id)
            ->whereDoesntHave('bankMatches')
            ->whereHas('entry', function (Builder $q) use ($upTo): void {
                $q->where('kind', '!=', EntryKind::Opening);
                if ($upTo !== null) {
                    $q->whereDate('entered_on', '<=', $upTo->toDateString());
                }
            })
            ->with('entry')
            ->get()
            ->sortBy(fn (JournalLine $l) => $l->entry->entered_on->toDateString().$l->entry->number)
            ->values();
    }

    /** @return Collection<int, BankStatementLine> */
    public function unmatchedStatementLines(LedgerAccount $bank, ?CarbonImmutable $upTo = null): Collection
    {
        return BankStatementLine::query()
            ->where('ledger_account_id', $bank->id)
            ->unmatched()
            ->when($upTo !== null, fn (Builder $q) => $q->whereDate('line_on', '<=', $upTo->toDateString()))
            ->orderBy('line_on')->orderBy('created_at')->orderBy('position')
            ->get();
    }

    /** Matches what can be matched without a person: returns how many matches were made. */
    public function autoMatch(?User $by, LedgerAccount $bank): int
    {
        return DB::transaction(function () use ($by, $bank): int {
            $made = 0;
            $book = $this->unmatchedBookLines($bank)->keyBy('id');

            // An entry and its reversal that are both unmatched never reached the bank: they cancel each other.
            foreach ($book as $line) {
                $original = $line->entry->reverses_id === null ? null
                    : $book->first(fn (JournalLine $o) => $o->journal_entry_id === $line->entry->reverses_id && $o->amount_cents === -$line->amount_cents);
                if ($original !== null && $this->allOpen([], [$line, $original])) {
                    $this->create($by, $bank, BankMatch::CANCELLED, [], [$line, $original]);
                    $book->forget([$line->id, $original->id]);
                    $made++;
                }
            }

            $statement = $this->unmatchedStatementLines($bank);
            foreach ($statement as $s) {
                $candidates = $book->filter(fn (JournalLine $j) => $j->amount_cents === $s->amount_cents && $this->near($j, $s));
                $byReference = $candidates->filter(fn (JournalLine $j) => $this->sameReference($s, $j));
                if ($byReference->count() === 1) {
                    $candidates = $byReference;
                } elseif ($candidates->count() === 1) {
                    // Only when the pair is unique both ways, so two equal payments a day apart are left to a person.
                    $j = $candidates->first();
                    $rivals = $statement->filter(fn (BankStatementLine $o) => $o->bank_match_id === null && $o->id !== $s->id && $o->amount_cents === $j->amount_cents && $this->near($j, $o));
                    if ($rivals->isNotEmpty()) {
                        continue;
                    }
                }
                if ($candidates->count() !== 1) {
                    continue;
                }
                $j = $candidates->first();
                if (! $this->allOpen([$s], [$j])) {
                    continue;
                }
                $this->create($by, $bank, BankMatch::AUTO, [$s], [$j]);
                $s->bank_match_id = 'matched';
                $book->forget($j->id);
                $made++;
            }

            return $made;
        });
    }

    /**
     * Groups that add up, for a person to confirm: one statement line to several
     * lines in the books, several statement lines to one, and equal amounts
     * that were too far apart or too many to match on their own.
     *
     * @param  Collection<int, BankStatementLine>  $statement
     * @param  Collection<int, JournalLine>  $book
     * @return list<array{statement_line_ids: list<string>, journal_line_ids: list<string>, amount_cents: int, why: string}>
     */
    public function suggestions(Collection $statement, Collection $book): array
    {
        $found = [];
        $add = function (array $s, array $j, string $why) use (&$found): void {
            $key = implode(',', $s).'|'.implode(',', $j);
            $found[$key] ??= ['statement_line_ids' => $s, 'journal_line_ids' => $j, 'why' => $why];
        };

        foreach ($statement as $s) {
            $near = $book->filter(fn (JournalLine $j) => $this->sameSign($j->amount_cents, $s->amount_cents) && $this->near($j, $s, 7));
            foreach ($near->filter(fn (JournalLine $j) => $j->amount_cents === $s->amount_cents) as $j) {
                $add([$s->id], [$j->id], 'Same amount');
            }
            $parts = $this->nearest($near->filter(fn (JournalLine $j) => abs($j->amount_cents) < abs($s->amount_cents) && $this->near($j, $s)), $s->line_on, fn (JournalLine $j) => $j->entry->entered_on);
            $group = $this->groupAddingTo($parts, $s->amount_cents, fn (JournalLine $j) => $j->amount_cents);
            if ($group !== null) {
                $add([$s->id], array_map(fn (JournalLine $j) => $j->id, $group), count($group).' entries in one bank line');
            }
        }

        foreach ($book as $j) {
            $parts = $this->nearest($statement->filter(fn (BankStatementLine $s) => $this->sameSign($j->amount_cents, $s->amount_cents) && abs($s->amount_cents) < abs($j->amount_cents) && $this->near($j, $s)), $j->entry->entered_on, fn (BankStatementLine $s) => $s->line_on);
            $group = $this->groupAddingTo($parts, $j->amount_cents, fn (BankStatementLine $s) => $s->amount_cents);
            if ($group !== null) {
                $add(array_map(fn (BankStatementLine $s) => $s->id, $group), [$j->id], 'One entry in '.count($group).' bank lines');
            }
        }

        return array_map(fn (array $f) => [...$f, 'amount_cents' => $this->sumOf($statement->whereIn('id', $f['statement_line_ids']))], array_values(array_slice($found, 0, 30)));
    }

    /**
     * @param  list<string>  $statementIds
     * @param  list<string>  $journalLineIds
     */
    public function match(User $by, LedgerAccount $bank, array $statementIds, array $journalLineIds): BankMatch
    {
        $statementIds = array_values(array_unique($statementIds));
        $journalLineIds = array_values(array_unique($journalLineIds));
        if ($statementIds === [] || $journalLineIds === []) {
            throw AccountsException::matchNeedsBothSides();
        }

        return DB::transaction(function () use ($by, $bank, $statementIds, $journalLineIds): BankMatch {
            $statement = BankStatementLine::query()->where('ledger_account_id', $bank->id)->whereKey($statementIds)->lockForUpdate()->get();
            $book = JournalLine::query()->where('ledger_account_id', $bank->id)->whereKey($journalLineIds)
                ->whereHas('entry', fn (Builder $q) => $q->where('kind', '!=', EntryKind::Opening))->with('entry')->get();
            if ($statement->count() !== count($statementIds) || $book->count() !== count($journalLineIds)) {
                throw AccountsException::statementLineNotFound();
            }
            if ($statement->contains(fn (BankStatementLine $s) => $s->bank_match_id !== null) || $book->contains(fn (JournalLine $j) => $j->bankMatches()->exists())) {
                throw AccountsException::alreadyMatched();
            }
            $onStatement = $this->sumOf($statement);
            $inBooks = (int) $book->sum('amount_cents');
            if ($onStatement !== $inBooks) {
                throw AccountsException::matchMustAgree(Money::fromCents($onStatement)->format(), Money::fromCents($inBooks)->format());
            }
            $this->ensureOpen($statement->all(), $book->all());

            return $this->create($by, $bank, BankMatch::MANUAL, $statement->all(), $book->all());
        });
    }

    /**
     * Statement lines already counted in the opening balance: a cheque written
     * before the books started and presented after, or a deposit credited late.
     *
     * @param  list<string>  $statementIds
     */
    public function inOpening(User $by, LedgerAccount $bank, array $statementIds): BankMatch
    {
        if ($statementIds === []) {
            throw AccountsException::statementLineNotFound();
        }

        return DB::transaction(function () use ($by, $bank, $statementIds): BankMatch {
            $statement = BankStatementLine::query()->where('ledger_account_id', $bank->id)->whereKey(array_unique($statementIds))->lockForUpdate()->get();
            if ($statement->count() !== count(array_unique($statementIds))) {
                throw AccountsException::statementLineNotFound();
            }
            if ($statement->contains(fn (BankStatementLine $s) => $s->bank_match_id !== null)) {
                throw AccountsException::alreadyMatched();
            }
            $this->ensureOpen($statement->all(), []);

            return $this->create($by, $bank, BankMatch::OPENING, $statement->all(), []);
        });
    }

    public function unmatch(BankMatch $match): void
    {
        DB::transaction(function () use ($match): void {
            $match->loadMissing('statementLines', 'bookLines.entry');
            $this->ensureOpen($match->statementLines->all(), $match->bookLines->all());
            BankStatementLine::query()->where('bank_match_id', $match->id)->update(['bank_match_id' => null]);
            $match->bookLines()->detach();
            $match->delete();
        });
    }

    /** The amounts of statement lines, added up. @param  iterable<BankStatementLine>  $lines */
    public function sumOf(iterable $lines): int
    {
        $total = 0;
        foreach ($lines as $line) {
            $total += $line->amount_cents;
        }

        return $total;
    }

    /**
     * @param  list<BankStatementLine>  $statement
     * @param  list<JournalLine>  $book
     */
    private function create(?User $by, LedgerAccount $bank, string $kind, array $statement, array $book): BankMatch
    {
        $match = BankMatch::query()->create(['ledger_account_id' => $bank->id, 'kind' => $kind, 'matched_by' => $by?->id]);
        if ($statement !== []) {
            BankStatementLine::query()->whereKey(array_map(fn (BankStatementLine $s) => $s->id, $statement))->update(['bank_match_id' => $match->id]);
        }
        if ($book !== []) {
            $match->bookLines()->attach(array_map(fn (JournalLine $j) => $j->id, $book));
        }

        return $match;
    }

    /** @param  list<BankStatementLine>  $statement  @param  list<JournalLine>  $book */
    private function ensureOpen(array $statement, array $book): void
    {
        foreach ([...array_map(fn ($s) => $s->line_on, $statement), ...array_map(fn ($j) => $j->entry->entered_on, $book)] as $day) {
            if ($this->periods->isClosed($day)) {
                throw AccountsException::matchInClosedMonth(Periods::label($day));
            }
        }
    }

    /** @param  list<BankStatementLine>  $statement  @param  list<JournalLine>  $book */
    private function allOpen(array $statement, array $book): bool
    {
        try {
            $this->ensureOpen($statement, $book);

            return true;
        } catch (AccountsException) {
            return false;
        }
    }

    private function near(JournalLine $j, BankStatementLine $s, int $days = self::DAYS): bool
    {
        return abs($j->entry->entered_on->diffInDays($s->line_on, false)) <= $days;
    }

    private function sameSign(int $a, int $b): bool
    {
        return ($a > 0) === ($b > 0);
    }

    /** The statement's reference and the entry's (or its cheque number) name the same thing. */
    private function sameReference(BankStatementLine $s, JournalLine $j): bool
    {
        $theirs = $this->normalise($s->reference.' '.$s->description);
        foreach ([$j->entry->cheque_number, $j->entry->reference] as $ours) {
            $ours = $this->normalise((string) $ours);
            if (strlen($ours) >= 3 && str_contains($theirs, $ours)) {
                return true;
            }
        }

        return false;
    }

    private function normalise(string $text): string
    {
        return preg_replace('/[^A-Z0-9]/', '', strtoupper($text)) ?? '';
    }

    /**
     * The twelve closest in date, so the search for a group stays small.
     *
     * @template T
     *
     * @param  Collection<int, T>  $items
     * @param  callable(T): CarbonImmutable  $dayOf
     * @return list<T>
     */
    private function nearest(Collection $items, CarbonImmutable $day, callable $dayOf): array
    {
        return $items->sortBy(fn ($i) => abs($dayOf($i)->diffInDays($day, false)))->take(12)->values()->all();
    }

    /**
     * The first group of two to four items adding up to the total, if any.
     *
     * @template T
     *
     * @param  list<T>  $items
     * @param  callable(T): int  $amountOf
     * @return ?list<T>
     */
    private function groupAddingTo(array $items, int $total, callable $amountOf, int $from = 0, array $chosen = [], int $sum = 0): ?array
    {
        if (count($chosen) >= 2 && $sum === $total) {
            return $chosen;
        }
        if (count($chosen) === self::LARGEST_GROUP) {
            return null;
        }
        for ($i = $from; $i < count($items); $i++) {
            $next = $sum + $amountOf($items[$i]);
            if (abs($next) > abs($total)) {
                continue;
            }
            $found = $this->groupAddingTo($items, $total, $amountOf, $i + 1, [...$chosen, $items[$i]], $next);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }
}
