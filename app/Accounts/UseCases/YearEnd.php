<?php

declare(strict_types=1);

namespace App\Accounts\UseCases;

use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\FinancialYear;
use App\Accounts\Entities\Models\FinancialYearRecord;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\UseCases\Exceptions\AccountsException;
use App\Accounts\UseCases\Reports\FundStatements;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * What a year needs before it can be closed, and the record once it is.
 * A year closes when it has ended, every month in it is closed, the year
 * before is closed and nothing is left in To be placed; closing keeps each
 * fund's result as it stood, and the finance reviewer then signs it off.
 */
final readonly class YearEnd
{
    public function __construct(private Years $years, private Periods $periods, private Books $books, private FundStatements $funds) {}

    public function record(FinancialYear $year): ?FinancialYearRecord
    {
        return FinancialYearRecord::query()->find($year->startYear);
    }

    public function isClosed(FinancialYear $year): bool
    {
        return $this->record($year)?->isClosed() ?? false;
    }

    /** @return list<CarbonImmutable> months of the year, from when the books opened, not yet closed */
    public function openMonths(FinancialYear $year): array
    {
        $first = $this->years->first();
        $opening = $this->books->opening();
        if ($first === null || $opening === null) {
            return [];
        }
        $month = $year->startYear === $first->startYear ? Periods::monthOf($opening->entered_on) : $year->start();
        $open = [];
        for (; $month->lessThanOrEqualTo($year->end()); $month = $month->addMonthNoOverflow()) {
            if (! $this->periods->isClosed($month)) {
                $open[] = $month;
            }
        }

        return $open;
    }

    /** @return list<array{label: string, done: bool, refusal: AccountsException}> */
    public function checklist(FinancialYear $year): array
    {
        $label = $year->label();
        $open = $this->openMonths($year);
        $previous = $year->previous();
        $first = $this->years->first();
        $unplaced = LedgerAccount::query()->where('code', 'to-be-placed')->first();

        return [
            ['label' => 'The year has ended', 'done' => $year->end()->lessThan(CarbonImmutable::now()->startOfDay()), 'refusal' => AccountsException::yearNotEnded($label)],
            ['label' => 'The year before is closed', 'done' => $first === null || $previous->startYear < $first->startYear || $this->isClosed($previous),
                'refusal' => AccountsException::earlierYearOpen($previous->label())],
            ['label' => 'Every month is closed', 'done' => $open === [],
                'refusal' => AccountsException::monthsStillOpen(implode(', ', array_map(fn (CarbonImmutable $m) => $m->format('F Y'), $open)))],
            ['label' => 'Nothing left in To be placed', 'done' => $unplaced === null || $this->books->balance($unplaced, $year->end()) === 0,
                'refusal' => AccountsException::unplacedAtYearEnd()],
        ];
    }

    /** @return array<string, int> fund id => the year's income less its spending */
    public function results(FinancialYear $year): array
    {
        return array_map(fn (array $f) => $f['income'] - $f['spending'], $this->funds->figures($year));
    }

    /** @return Collection<int, JournalEntry> the year's year-end adjustments, with their reversals */
    public function adjustments(FinancialYear $year): Collection
    {
        return JournalEntry::query()->where('kind', EntryKind::YearEnd)
            ->whereDate('entered_on', $year->end()->toDateString())
            ->with(['lines.account', 'lines.fund', 'reversal'])->orderBy('number')->get();
    }

    /** A month can be reopened only while its year is open. */
    public function ensureMonthCanReopen(CarbonImmutable $month): void
    {
        $year = $this->years->of($month);
        if ($this->isClosed($year)) {
            throw AccountsException::monthInClosedYear($year->label());
        }
    }
}
