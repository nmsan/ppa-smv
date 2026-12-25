<?php

declare(strict_types=1);

namespace App\Accounts\UseCases\Reports;

use App\Accounts\Entities\AccountGroup;
use App\Accounts\Entities\FinancialYear;
use App\Accounts\Entities\Models\EquipmentItem;
use App\Accounts\Entities\Models\JournalEntry;
use App\Accounts\Entities\Models\JournalLine;
use App\Accounts\Entities\Models\LedgerAccount;
use App\Accounts\Entities\Models\Loan;
use App\Accounts\Entities\Models\SupplierAdvance;
use App\Accounts\Entities\MoneyKind;
use App\Accounts\UseCases\Books;
use App\Accounts\UseCases\OwnBalances;
use App\Accounts\UseCases\Responses\Report;
use App\Accounts\UseCases\Responses\ReportRow;
use App\Accounts\UseCases\Responses\ReportTable;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * The registers an auditor checks: the receipt, voucher and journal numbers
 * used in the year with any gaps, the cheques written, and at the year end
 * the loans, advances, equipment and cash held by collectors.
 */
final readonly class Registers
{
    private const SERIES = ['R' => 'Receipts', 'V' => 'Payment vouchers', 'J' => 'Journals'];

    public function __construct(private OwnBalances $balances, private Books $books) {}

    public function for(FinancialYear $year): Report
    {
        $end = $year->end();

        return new Report('registers', 'Registers', $year->title(), [
            $this->numbers($year),
            $this->cheques($year),
            $this->loans($end),
            $this->advances($end),
            $this->equipment($end),
            $this->collectors($end),
        ]);
    }

    private function numbers(FinancialYear $year): ReportTable
    {
        $rows = [];
        foreach (self::SERIES as $series => $label) {
            $prefix = "{$series}{$year->startYear}-";
            $used = JournalEntry::query()->where('number', 'like', $prefix.'%')->pluck('number')
                ->map(fn (string $n) => (int) substr($n, strlen($prefix)))->sort()->values();
            // The counter is the last number handed out, even if its entry did not survive.
            $last = max((int) DB::table('journal_sequences')->where(['series' => $series, 'year' => $year->startYear])->value('last_number'), (int) $used->max());
            $missing = $last === 0 ? [] : array_values(array_diff(range(1, $last), $used->all()));
            $rows[] = ReportRow::line([
                $label,
                $last === 0 ? '—' : sprintf('%s%04d to %s%04d', $prefix, 1, $prefix, $last),
                (string) $used->count(),
                $missing === [] ? 'None' : implode(', ', array_map(fn (int $n) => sprintf('%s%04d', $prefix, $n), $missing)),
            ]);
        }

        return ReportTable::of('Numbers used', ['Series' => ReportTable::TEXT, 'Range' => ReportTable::TEXT, 'Used' => ReportTable::TEXT, 'Missing' => ReportTable::TEXT], $rows);
    }

    private function cheques(FinancialYear $year): ReportTable
    {
        $rows = JournalEntry::query()->whereNotNull('cheque_number')
            ->whereDate('entered_on', '>=', $year->start()->toDateString())->whereDate('entered_on', '<=', $year->end()->toDateString())
            ->with(['lines.account', 'reversal:id,reverses_id'])->get()
            ->sortBy('cheque_number')
            ->map(function (JournalEntry $e): ReportRow {
                $money = $e->lines->first(fn (JournalLine $l) => $l->account->group === AccountGroup::Money);

                return ReportRow::line([$e->cheque_number, $e->entered_on->toDateString(), $e->number, $e->counterparty.($e->reversal !== null ? ' (reversed)' : ''),
                    $money?->account->name, abs((int) $money?->amount_cents)], $e->id);
            })->values()->all();

        return ReportTable::of('Cheques', ['Cheque' => ReportTable::TEXT, 'Date' => ReportTable::DATE, 'Entry' => ReportTable::TEXT, 'Paid to' => ReportTable::TEXT,
            'From' => ReportTable::TEXT, 'Amount' => ReportTable::MONEY], $rows);
    }

    private function loans(CarbonImmutable $end): ReportTable
    {
        $loans = Loan::query()->orderBy('received_on')->get();
        $owed = $this->balances->forAll($loans, $end);
        $rows = $loans->filter(fn (Loan $l) => $l->received_on->lessThanOrEqualTo($end))
            ->map(fn (Loan $l) => ReportRow::line([$l->lender, $l->received_on->toDateString(), $l->terms, $owed[$l->id]]))->values()->all();

        return ReportTable::of('Loans owed at the year end', ['Lender' => ReportTable::TEXT, 'Lent on' => ReportTable::DATE, 'Terms' => ReportTable::TEXT, 'Owed' => ReportTable::MONEY],
            [...$rows, ReportRow::total(['Total', null, null, array_sum(array_map(fn (ReportRow $r) => (int) $r->cells[3], $rows))])]);
    }

    private function advances(CarbonImmutable $end): ReportTable
    {
        $advances = SupplierAdvance::query()->orderBy('supplier')->get();
        $held = $this->balances->forAll($advances, $end);
        $rows = $advances->filter(fn (SupplierAdvance $a) => $held[$a->id] !== 0)
            ->map(fn (SupplierAdvance $a) => ReportRow::line([$a->supplier, $a->description, $a->agreed_cents, $held[$a->id]]))->values()->all();

        return ReportTable::of('Advances held by suppliers at the year end', ['Supplier' => ReportTable::TEXT, 'For' => ReportTable::TEXT,
            'Agreed fee' => ReportTable::MONEY, 'Held' => ReportTable::MONEY], [...$rows, ReportRow::total(['Total', null, null, array_sum(array_map(fn (ReportRow $r) => (int) $r->cells[3], $rows))])]);
    }

    private function equipment(CarbonImmutable $end): ReportTable
    {
        $items = EquipmentItem::query()->orderBy('name')->get()
            ->filter(fn (EquipmentItem $i) => $i->disposed_on === null || $i->disposed_on->greaterThan($end));
        $cost = $this->balances->forAll($items->values(), $end);
        $rows = $items->map(fn (EquipmentItem $i) => ReportRow::line([$i->name, $i->serial_number, $i->holder, $i->acquired_on?->toDateString(),
            $i->on_books ? $cost[$i->id] : null]))->values()->all();

        return ReportTable::of('Equipment at the year end', ['Item' => ReportTable::TEXT, 'Serial number' => ReportTable::TEXT, 'Held by' => ReportTable::TEXT,
            'Acquired' => ReportTable::DATE, 'On the balance sheet' => ReportTable::MONEY], $rows);
    }

    private function collectors(CarbonImmutable $end): ReportTable
    {
        $rows = LedgerAccount::query()->inGroup(AccountGroup::Money)->where('kind', MoneyKind::Cash)->with('holder:id,name')->get()
            ->map(fn (LedgerAccount $a) => [$a->name, $a->holder?->name ?? 'The treasurer', $this->books->balance($a, $end)])
            ->filter(fn (array $r) => $r[2] !== 0)
            ->map(fn (array $r) => ReportRow::line($r))->values()->all();

        return ReportTable::of('Cash held at the year end', ['Account' => ReportTable::TEXT, 'Held by' => ReportTable::TEXT, 'Amount' => ReportTable::MONEY], $rows);
    }
}
