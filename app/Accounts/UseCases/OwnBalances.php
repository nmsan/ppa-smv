<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\Concerns\KeepsOwnBalance;
use App\Accounts\Entities\Models\JournalLine;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Foundation\Entities\Money;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * What each loan, advance or piece of equipment stands at: what it held at
 * the opening plus the lines that name it, counted the way its account runs
 * (a loan is what we still owe, an advance what the supplier still holds,
 * equipment what it cost). The ledger account is the total of them all.
 */
final readonly class OwnBalances
{
    public function __construct(private Books $books) {}

    /** @param  KeepsOwnBalance&Model  $record */
    public function of(KeepsOwnBalance $record): int
    {
        return $this->forAll(collect([$record]))[$record->getKey()] ?? 0;
    }

    /**
     * @param  Collection<int, KeepsOwnBalance&Model>  $records
     * @param  ?CarbonImmutable  $upTo  as at the end of this day; this day on, so its opening share counts
     * @return array<string, int> by id
     */
    public function forAll(Collection $records, ?CarbonImmutable $upTo = null): array
    {
        $first = $records->first();
        if ($first === null) {
            return [];
        }
        $account = LedgerAccount::byCode($first::accountCode());
        $sign = $account->group->isDebitNormal() ? 1 : -1;
        $sums = JournalLine::query()
            ->where('ledger_account_id', $account->id)
            ->where('source_type', $first->getMorphClass())
            ->whereIn('source_id', $records->map->getKey()->all())
            ->when($upTo !== null, fn ($q) => $q->whereHas('entry', fn ($e) => $e->whereDate('entered_on', '<=', $upTo->toDateString())))
            ->groupBy('source_id')
            ->selectRaw('source_id, SUM(amount_cents) as total')
            ->pluck('total', 'source_id');

        return $records->mapWithKeys(fn (Model $r) => [$r->getKey() => (int) $r->getAttribute('in_opening_cents') + $sign * (int) ($sums[$r->getKey()] ?? 0)])->all();
    }

    /**
     * Each line that names the record, with what it was: a reversal counts as
     * the kind of entry it cancels, so "repaid" stays right after a correction.
     *
     * @param  KeepsOwnBalance&Model  $record
     * @return list<array{entry_id: string, number: string, entered_on: string, kind: EntryKind, reversal: bool, cents: int}>
     */
    public function movements(KeepsOwnBalance $record): array
    {
        $account = LedgerAccount::byCode($record::accountCode());
        $sign = $account->group->isDebitNormal() ? 1 : -1;

        return JournalLine::query()
            ->where(['ledger_account_id' => $account->id, 'source_type' => $record->getMorphClass(), 'source_id' => $record->getKey()])
            ->with('entry.reverses:id,kind')
            ->get()
            ->sortBy(fn (JournalLine $l) => $l->entry->entered_on->toDateString().$l->entry->created_at->toIso8601String())
            ->map(fn (JournalLine $l) => [
                'entry_id' => $l->journal_entry_id,
                'number' => $l->entry->number,
                'entered_on' => $l->entry->entered_on->toDateString(),
                'kind' => $l->entry->kind === EntryKind::Reversal ? ($l->entry->reverses?->kind ?? EntryKind::Reversal) : $l->entry->kind,
                'reversal' => $l->entry->kind === EntryKind::Reversal,
                'cents' => $sign * $l->amount_cents,
            ])
            ->values()->all();
    }

    /**
     * What the opening position put in this account that no record has
     * claimed yet: a loan still owed at the opening is given its share of it.
     *
     * @param  class-string<KeepsOwnBalance&Model>  $class
     */
    public function unclaimedOpening(string $class): int
    {
        $opening = $this->books->opening();
        if ($opening === null) {
            return 0;
        }
        $account = LedgerAccount::byCode($class::accountCode());
        $sign = $account->group->isDebitNormal() ? 1 : -1;
        $inOpening = $sign * (int) JournalLine::query()->where(['journal_entry_id' => $opening->id, 'ledger_account_id' => $account->id])->sum('amount_cents');

        return $inOpening - (int) $class::query()->sum('in_opening_cents');
    }

    /** @param  class-string<KeepsOwnBalance&Model>  $class */
    public function ensureOpeningCovers(string $class, int $cents): void
    {
        $left = $this->unclaimedOpening($class);
        if ($cents > $left) {
            throw AccountsException::openingNotThatMuch(LedgerAccount::byCode($class::accountCode())->name, Money::fromCents(max(0, $left))->format());
        }
    }
}
