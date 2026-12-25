<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Reports;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\EntryKind;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\UseCases\Books;
use App\Accounts\UseCases\Responses\Report;
use App\Accounts\UseCases\Responses\ReportRow;
use App\Accounts\UseCases\Responses\ReportTable;
use Carbon\CarbonImmutable;

/**
 * Money in and money out of the bank and cash accounts, by what it was for.
 * Only entries that moved money count: transfers between the association's
 * own accounts, fund transfers, gifts in kind and adjustments that move no
 * money drop out. Money at the start, plus receipts, less payments, is money
 * at the end.
 */
final readonly class ReceiptsAndPayments
{
    public function __construct(private ReportLines $lines, private Books $books) {}

    public function for(CarbonImmutable $from, CarbonImmutable $to): Report
    {
        $money = LedgerAccount::query()->inGroup(AccountGroup::Money)->get();
        $receipts = [];
        $payments = [];
        $lines = $this->lines->between($from, $to);
        // The opening position, when the books opened in the period, is money the association already had.
        $opened = $lines->where('kind', EntryKind::Opening)->where('group', AccountGroup::Money)->groupBy('account_id')->map(fn ($l) => (int) $l->sum('amount_cents'));
        foreach ($lines->where('kind', '!=', EntryKind::Opening)->groupBy('journal_entry_id') as $entry) {
            if (! $entry->contains(fn (object $l) => $l->group === AccountGroup::Money)) {
                continue;
            }
            foreach ($entry->where('group', '!=', AccountGroup::Money) as $l) {
                // A reversal stays on the side of the entry it cancels: a returned receipt lowers receipts.
                $isReceipt = $l->reversal ? $l->amount_cents > 0 : $l->amount_cents < 0;
                $cents = $l->reversal ? -abs($l->amount_cents) : abs($l->amount_cents);
                if ($isReceipt) {
                    $receipts[$l->account] = ($receipts[$l->account] ?? ['position' => $l->position, 'cents' => 0]);
                    $receipts[$l->account]['cents'] += $cents;
                } else {
                    $payments[$l->account] = ($payments[$l->account] ?? ['position' => $l->position, 'cents' => 0]);
                    $payments[$l->account]['cents'] += $cents;
                }
            }
        }

        $start = $money->map(fn (LedgerAccount $a) => [$a->name, $this->books->balanceBefore($a, $from) + ($opened[$a->id] ?? 0)])->filter(fn (array $r) => $r[1] !== 0);
        $end = $money->map(fn (LedgerAccount $a) => [$a->name, $this->books->balance($a, $to)])->filter(fn (array $r) => $r[1] !== 0);

        return new Report('receipts-and-payments', 'Receipts and payments', $from->format('j M Y').' to '.$to->format('j M Y'), [
            $this->table('Money at the start', $start->values()->all(), 'Total at the start'),
            $this->table('Receipts', $this->sorted($receipts), 'Total receipts'),
            $this->table('Payments', $this->sorted($payments), 'Total payments'),
            $this->table('Money at the end', $end->values()->all(), 'Total at the end'),
        ], ['Transfers between the association\'s own accounts, fund transfers, gifts in kind and adjustments that move no money are left out.']);
    }

    /**
     * @param  array<string, array{position: int, cents: int}>  $sums
     * @return list<array{0: string, 1: int}>
     */
    private function sorted(array $sums): array
    {
        $sums = array_filter($sums, fn (array $s) => $s['cents'] !== 0);
        uksort($sums, fn (string $a, string $b) => [$sums[$a]['position'], $a] <=> [$sums[$b]['position'], $b]);

        return array_map(fn (string $name) => [$name, $sums[$name]['cents']], array_keys($sums));
    }

    /** @param  list<array{0: string, 1: int}>  $rows */
    private function table(string $heading, array $rows, string $totalLabel): ReportTable
    {
        return ReportTable::of($heading, ['' => ReportTable::TEXT, 'Rs.' => ReportTable::MONEY], [
            ...array_map(fn (array $r) => ReportRow::line($r), $rows),
            ReportRow::total([$totalLabel, array_sum(array_column($rows, 1))]),
        ]);
    }
}
