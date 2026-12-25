<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Reports;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\FinancialYear;
use App\Accounts\UseCases\Responses\Report;
use App\Accounts\UseCases\Responses\ReportRow;
use App\Accounts\UseCases\Responses\ReportTable;
use App\Accounts\UseCases\Years;
use Illuminate\Support\Collection;

/**
 * Income and spending for a financial year by category, with the year before
 * alongside. What came in and went out as money comes first; gifts in kind
 * (income and the cost they replaced, equal) and year-end adjustments (bills
 * unpaid and money owed at the year end) are shown apart, so the reader sees
 * what the surplus is made of.
 */
final readonly class IncomeAndExpenditure
{
    public function __construct(private ReportLines $lines, private Years $years) {}

    public function for(FinancialYear $year): Report
    {
        $now = $this->sums($year);
        $before = $this->sums($year->previous());
        $first = $this->years->first();
        // No column for a year before the books opened: it would be all zeros.
        $compare = $first !== null && $year->previous()->startYear >= $first->startYear;
        $columns = ['' => ReportTable::TEXT, $year->label() => ReportTable::MONEY, ...($compare ? [$year->previous()->label() => ReportTable::MONEY] : [])];
        $width = $compare ? 3 : 2;
        $cut = fn (array $cells) => array_slice($cells, 0, $width);

        $tables = [];
        $surplus = [0, 0];
        foreach (['main' => null, 'in_kind' => 'Gifts in kind', 'year_end' => 'Year-end adjustments'] as $part => $heading) {
            $income = $this->rows($now[$part]['income'] ?? [], $before[$part]['income'] ?? []);
            $spending = $this->rows($now[$part]['spending'] ?? [], $before[$part]['spending'] ?? []);
            if ($part !== 'main' && $income === [] && $spending === []) {
                continue;
            }
            $in = [array_sum(array_column($income, 1)), array_sum(array_column($income, 2))];
            $out = [array_sum(array_column($spending, 1)), array_sum(array_column($spending, 2))];
            $net = [$in[0] - $out[0], $in[1] - $out[1]];
            $surplus = [$surplus[0] + $net[0], $surplus[1] + $net[1]];

            $tables[] = ReportTable::of($heading ?? 'Income and spending', $columns, [
                ReportRow::heading('Income', $width),
                ...array_map(fn (array $r) => ReportRow::line($cut($r)), $income),
                ReportRow::subtotal($cut(['Total income', ...$in])),
                ReportRow::heading('Spending', $width),
                ...array_map(fn (array $r) => ReportRow::line($cut($r)), $spending),
                ReportRow::subtotal($cut(['Total spending', ...$out])),
                ReportRow::total($cut([$part === 'main' ? 'Surplus from money received and paid' : ($part === 'in_kind' ? 'Net effect of gifts in kind' : 'Net effect of year-end adjustments'), ...$net])),
            ]);
        }
        $tables[] = ReportTable::of(null, $columns, [ReportRow::total($cut([$surplus[0] >= 0 ? 'Surplus for the year' : 'Deficit for the year', ...$surplus]))]);

        return new Report('income-and-expenditure', 'Income and expenditure', $year->title(), $tables, [
            'A deficit is shown as a negative amount.',
            'Gifts in kind are valued as agreed by the treasurer and replace what the association would otherwise have bought (accounting policy 6).',
        ]);
    }

    /** @return array<string, array<string, array<string, array{position: int, cents: int}>>> part => side => account => sum */
    private function sums(FinancialYear $year): array
    {
        $sums = [];
        /** @var Collection<int, object> $lines */
        $lines = $this->lines->between($year->start(), $year->end())->whereIn('group', [AccountGroup::Income, AccountGroup::Expenditure]);
        foreach ($lines as $l) {
            $part = match ($l->kind) {
                EntryKind::InKind => 'in_kind',
                EntryKind::YearEnd => 'year_end',
                default => 'main',
            };
            $side = $l->group === AccountGroup::Income ? 'income' : 'spending';
            $sums[$part][$side][$l->account] ??= ['position' => $l->position, 'cents' => 0];
            $sums[$part][$side][$l->account]['cents'] += $side === 'income' ? -$l->amount_cents : $l->amount_cents;
        }

        return $sums;
    }

    /**
     * @param  array<string, array{position: int, cents: int}>  $now
     * @param  array<string, array{position: int, cents: int}>  $before
     * @return list<array{0: string, 1: int, 2: int}>
     */
    private function rows(array $now, array $before): array
    {
        $names = array_unique([...array_keys($now), ...array_keys($before)]);
        $position = fn (string $n) => $now[$n]['position'] ?? $before[$n]['position'] ?? 0;
        usort($names, fn (string $a, string $b) => [$position($a), $a] <=> [$position($b), $b]);
        $rows = array_map(fn (string $n) => [$n, $now[$n]['cents'] ?? 0, $before[$n]['cents'] ?? 0], $names);

        return array_values(array_filter($rows, fn (array $r) => $r[1] !== 0 || $r[2] !== 0));
    }
}
